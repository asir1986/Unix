<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$staff = require_role('admin', 'audio_partner_sales');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}
verify_csrf();
$payload = json_decode(file_get_contents('php://input'), true);
$partnerId = filter_var(is_array($payload) ? ($payload['partner_id'] ?? null) : null, FILTER_VALIDATE_INT);
if (!$partnerId) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Choose a valid partner.']);
    exit;
}

try {
    $pdo->beginTransaction();
    $query = $pdo->prepare('SELECT audio_output_device_id, device_name FROM partner_devices WHERE partner_id = ? FOR UPDATE');
    $query->execute([$partnerId]);
    $device = $query->fetch();
    if (!$device) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'This partner has no locked audio output.']);
        exit;
    }
    $pdo->prepare('DELETE FROM partner_devices WHERE partner_id = ?')->execute([$partnerId]);
    $pdo->prepare("INSERT INTO partner_device_history (partner_id, previous_audio_output_device_id, new_audio_output_device_id, device_name, changed_by, action) VALUES (?, ?, NULL, ?, ?, 'reset')")
        ->execute([$partnerId, $device['audio_output_device_id'], $device['device_name'], $staff['id']]);
    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'Device lock reset. The partner can register one new audio output.']);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Audio output reset failed: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'The device lock could not be reset.']);
}
