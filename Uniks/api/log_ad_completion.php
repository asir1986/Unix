<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/route_guard.php';
$user = require_role('audio_partner');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}
verify_csrf();

$token = (string) ($_POST['token'] ?? '');
$action = (string) ($_POST['action'] ?? 'complete');
if (!in_array($action, ['complete', 'cancel'], true)) {
    http_response_code(422);
    echo json_encode(['error' => 'Unsupported ad slot action.']);
    exit;
}
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    http_response_code(422);
    echo json_encode(['error' => 'A valid ad completion token is required.']);
    exit;
}

try {
    $pdo->beginTransaction();
    $sessionQuery = $pdo->prepare('SELECT s.id, s.ad_id, s.track_id, s.route_id, a.ad_type, a.payout_rate, a.title FROM ad_playback_sessions s JOIN ads a ON a.id = s.ad_id WHERE s.token_hash = ? AND s.partner_id = ? AND s.listener_id = ? AND s.completed_at IS NULL AND s.cancelled_at IS NULL AND s.expires_at >= UTC_TIMESTAMP() FOR UPDATE');
    $sessionQuery->execute([hash('sha256', $token), $user['id'], $user['id']]);
    $playback = $sessionQuery->fetch();
    if (!$playback) {
        $pdo->rollBack();
        http_response_code(409);
        echo json_encode(['error' => 'This ad slot is invalid, expired, or already completed.']);
        exit;
    }

    if ($action === 'cancel') {
        $pdo->prepare('UPDATE ad_playback_sessions SET cancelled_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$playback['id']]);
        $pdo->commit();
        echo json_encode(['success' => true, 'cancelled' => true]);
        exit;
    }

    $routeQuery = $pdo->prepare("SELECT r.id, r.route_name, r.waypoints_json, r.corridor_meters FROM partner_routes pr JOIN routes r ON r.id = pr.route_id WHERE pr.partner_id = ? AND pr.route_id = ? AND r.status = 'active' LIMIT 1 FOR UPDATE");
    $routeQuery->execute([$user['id'], $playback['route_id']]);
    $route = $routeQuery->fetch();
    $timestamp = filter_var($_POST['timestamp'] ?? null, FILTER_VALIDATE_FLOAT);
    $locationValid = $route && $timestamp !== false &&
        abs((microtime(true) * 1000) - (float) $timestamp) <= 30000 &&
        verify_route_location($route, $_POST['latitude'] ?? null, $_POST['longitude'] ?? null, $_POST['accuracy'] ?? null)['valid'];
    $deviceQuery = $pdo->prepare('SELECT audio_output_device_id FROM partner_devices WHERE partner_id = ? LIMIT 1');
    $deviceQuery->execute([$user['id']]);
    $deviceReady = $deviceQuery->fetchColumn() !== false;
    $targetQuery = $pdo->prepare("SELECT 1 FROM ad_route_targets WHERE ad_id = ? AND route_id = ? LIMIT 1");
    $targetQuery->execute([$playback['ad_id'], $playback['route_id']]);
    $campaignTargeted = $targetQuery->fetchColumn() !== false;
    if (!$locationValid || !$deviceReady || ($playback['ad_type'] === 'campaign' && !$campaignTargeted)) {
        $pdo->prepare('UPDATE ad_playback_sessions SET cancelled_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$playback['id']]);
        $pdo->commit();
        http_response_code(403);
        echo json_encode(['error' => !$locationValid
            ? 'The route could not be verified at ad completion. No credit was issued.'
            : 'The assigned audio output or campaign route is no longer valid. No credit was issued.']);
        exit;
    }

    $credit = 0.0;
    if ($playback['ad_type'] === 'campaign') {
        $settingsQuery = $pdo->prepare("SELECT setting_value FROM platform_settings WHERE setting_key = 'payout_per_paid_ad' LIMIT 1");
        $settingsQuery->execute();
        $configuredPayout = $settingsQuery->fetchColumn();
        $credit = (float) ($configuredPayout === false ? $playback['payout_rate'] : $configuredPayout);
        $walletQuery = $pdo->prepare('SELECT id FROM wallets WHERE user_id = ? FOR UPDATE');
        $walletQuery->execute([$user['id']]);
        $walletId = $walletQuery->fetchColumn();
        if (!$walletId) {
            $pdo->prepare('INSERT INTO wallets (user_id) VALUES (?)')->execute([$user['id']]);
            $walletId = (int) $pdo->lastInsertId();
        }
        $pdo->prepare('UPDATE wallets SET total_earned = total_earned + ?, available_balance = available_balance + ? WHERE id = ?')
            ->execute([$credit, $credit, $walletId]);
        $pdo->prepare("INSERT INTO transactions (wallet_id, amount, type, description, status) VALUES (?, ?, 'ad_earning', ?, 'completed')")
            ->execute([$walletId, $credit, 'Paid campaign ad: ' . $playback['title']]);
        $pdo->prepare('UPDATE users SET paid_ads_cycle_count = LEAST(paid_ads_cycle_count + 1, 2) WHERE id = ?')->execute([$user['id']]);
    } else {
        $pdo->prepare('UPDATE users SET paid_ads_cycle_count = 0 WHERE id = ?')->execute([$user['id']]);
    }

    $pdo->prepare('INSERT INTO playback_logs (track_id, ad_id, route_id, ad_type, partner_id, listener_id, credited_amount, completion_token) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$playback['track_id'], $playback['ad_id'], $playback['route_id'], $playback['ad_type'], $user['id'], $user['id'], $credit, hash('sha256', $token)]);
    $pdo->prepare('UPDATE ads SET impressions_count = impressions_count + 1 WHERE id = ?')->execute([$playback['ad_id']]);
    $pdo->prepare('UPDATE ad_playback_sessions SET completed_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$playback['id']]);
    if ($playback['track_id']) {
        $pdo->prepare('UPDATE tracks SET plays_count = plays_count + 1 WHERE id = ?')->execute([$playback['track_id']]);
    }
    $pdo->commit();
    echo json_encode(['success' => true, 'credited' => $credit, 'type' => $playback['ad_type']]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Ad completion failed: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Could not record this ad completion.']);
}
