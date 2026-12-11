<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/route_guard.php';
$user = require_role('audio_partner');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}
verify_csrf();

$trackId = filter_var($_POST['track_id'] ?? null, FILTER_VALIDATE_INT);
$routeId = filter_var($_POST['route_id'] ?? null, FILTER_VALIDATE_INT);
$timestamp = filter_var($_POST['timestamp'] ?? null, FILTER_VALIDATE_FLOAT);
if (!$trackId || !$routeId || $timestamp === false ||
    abs((microtime(true) * 1000) - (float) $timestamp) > 30000) {
    http_response_code(422);
    echo json_encode(['error' => 'A valid track, selected route, and fresh GPS reading are required.']);
    exit;
}

$trackQuery = $pdo->prepare("SELECT id FROM tracks WHERE id = ? AND (partner_id = ? OR partner_id IS NULL) AND status = 'active'");
$trackQuery->execute([$trackId, $user['id']]);
if (!$trackQuery->fetchColumn()) {
    http_response_code(404);
    echo json_encode(['error' => 'Track not found.']);
    exit;
}

$pdo->beginTransaction();
try {
    $deviceQuery = $pdo->prepare('SELECT audio_output_device_id FROM partner_devices WHERE partner_id = ? FOR UPDATE');
    $deviceQuery->execute([$user['id']]);
    if (!$deviceQuery->fetchColumn()) {
        $pdo->rollBack();
        http_response_code(403);
        echo json_encode(['error' => 'Register and connect your locked audio output before playback.']);
        exit;
    }

    $routeQuery = $pdo->prepare("SELECT r.id, r.route_name, r.waypoints_json, r.corridor_meters FROM partner_routes pr JOIN routes r ON r.id = pr.route_id WHERE pr.partner_id = ? AND pr.route_id = ? AND r.status = 'active' FOR UPDATE");
    $routeQuery->execute([$user['id'], $routeId]);
    $route = $routeQuery->fetch();
    if (!$route) {
        $pdo->rollBack();
        http_response_code(403);
        echo json_encode(['error' => 'Select an active route before playback.']);
        exit;
    }

    $location = verify_route_location($route, $_POST['latitude'] ?? null, $_POST['longitude'] ?? null, $_POST['accuracy'] ?? null);
    if (!$location['valid']) {
        $pdo->rollBack();
        http_response_code(403);
        echo json_encode(['error' => $location['message']]);
        exit;
    }

    $userQuery = $pdo->prepare('SELECT paid_ads_cycle_count FROM users WHERE id = ? FOR UPDATE');
    $userQuery->execute([$user['id']]);
    $paidCount = (int) $userQuery->fetchColumn();
    $pendingQuery = $pdo->prepare('SELECT id FROM ad_playback_sessions WHERE partner_id = ? AND completed_at IS NULL AND cancelled_at IS NULL AND expires_at >= UTC_TIMESTAMP() LIMIT 1 FOR UPDATE');
    $pendingQuery->execute([$user['id']]);
    if ($pendingQuery->fetchColumn()) {
        $pdo->rollBack();
        http_response_code(409);
        echo json_encode(['error' => 'Finish the current ad before requesting another one.']);
        exit;
    }

    if ($paidCount >= 2) {
        $adQuery = $pdo->prepare("SELECT a.id, a.title, a.ad_type, a.audio_file_path, a.duration, a.payout_rate FROM ads a WHERE a.ad_type = 'default_uniks' AND a.status = 'active' ORDER BY a.impressions_count ASC, a.id ASC LIMIT 1");
        $adQuery->execute();
    } else {
        $adQuery = $pdo->prepare("SELECT a.id, a.title, a.ad_type, a.audio_file_path, a.duration, a.payout_rate FROM ads a JOIN ad_route_targets art ON art.ad_id = a.id WHERE art.route_id = ? AND a.ad_type = 'campaign' AND a.status = 'active' ORDER BY a.impressions_count ASC, a.id ASC LIMIT 1");
        $adQuery->execute([$routeId]);
    }
    $ad = $adQuery->fetch();
    if (!$ad) {
        $pdo->rollBack();
        http_response_code(503);
        echo json_encode(['error' => $paidCount >= 2
            ? 'No active Uniks default ad is available.'
            : 'No active paid campaign is available for this route.']);
        exit;
    }

    $token = bin2hex(random_bytes(32));
    $sessionInsert = $pdo->prepare('INSERT INTO ad_playback_sessions (token_hash, ad_id, partner_id, listener_id, track_id, route_id, expires_at) VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 MINUTE))');
    $sessionInsert->execute([hash('sha256', $token), $ad['id'], $user['id'], $user['id'], $trackId, $routeId]);
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Ad selection failed: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Could not select an ad for this slot.']);
    exit;
}

echo json_encode([
    'id' => (int) $ad['id'],
    'title' => $ad['title'],
    'type' => $ad['ad_type'],
    'src' => $ad['audio_file_path'],
    'duration' => (int) $ad['duration'],
    'token' => $token,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
