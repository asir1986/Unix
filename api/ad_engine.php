<?php
require_once __DIR__ . '/../includes/bootstrap.php';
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

$trackId = filter_var($_POST['track_id'] ?? null, FILTER_VALIDATE_INT);
if (!$trackId || $trackId < 1) {
    http_response_code(422);
    echo json_encode(['error' => 'A valid track is required.']);
    exit;
}
$trackQuery = $pdo->prepare("SELECT id FROM tracks WHERE id = ? AND partner_id = ? AND status = 'active'");
$trackQuery->execute([$trackId, $user['id']]);
if (!$trackQuery->fetchColumn()) {
    http_response_code(404);
    echo json_encode(['error' => 'Track not found.']);
    exit;
}

$pdo->beginTransaction();
try {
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

    $type = $paidCount >= 2 ? 'default_uniks' : 'campaign';
    $adQuery = $pdo->prepare("SELECT id, title, ad_type, audio_file_path, duration, payout_rate FROM ads WHERE ad_type = ? AND status = 'active' ORDER BY impressions_count ASC, id ASC LIMIT 1");
    $adQuery->execute([$type]);
    $ad = $adQuery->fetch();
    if (!$ad) {
        $pdo->rollBack();
        http_response_code(503);
        echo json_encode(['error' => 'No active ad is available for this ad slot.']);
        exit;
    }

    $token = bin2hex(random_bytes(32));
    $sessionInsert = $pdo->prepare('INSERT INTO ad_playback_sessions (token_hash, ad_id, partner_id, listener_id, track_id, expires_at) VALUES (?, ?, ?, ?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 MINUTE))');
    $sessionInsert->execute([hash('sha256', $token), $ad['id'], $user['id'], $user['id'], $trackId]);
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
