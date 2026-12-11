<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin', 'audio_partner_sales');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}
verify_csrf();
$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid JSON request.']);
    exit;
}
$partnerId = filter_var($payload['partner_id'] ?? null, FILTER_VALIDATE_INT);
$deviceId = trim((string) ($payload['bluetooth_device_id'] ?? ''));
$deviceName = trim((string) ($payload['device_name'] ?? ''));
$staff = current_user();

if (!$partnerId || $deviceId === '' || strlen($deviceId) > 255 || mb_strlen($deviceName) > 180) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid partner or Bluetooth device details.']);
    exit;
}

$partnerQuery = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'audio_partner' AND status = 'active'");
$partnerQuery->execute([$partnerId]);
if (!$partnerQuery->fetchColumn()) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Active audio partner not found.']);
    exit;
}

try {
    $pdo->beginTransaction();
    $existingQuery = $pdo->prepare('SELECT bluetooth_device_id FROM partner_devices WHERE partner_id = ? FOR UPDATE');
    $existingQuery->execute([$partnerId]);
    $previousId = $existingQuery->fetchColumn();

    // A Bluetooth identifier may belong to only one partner at a time.
    $ownerQuery = $pdo->prepare('SELECT partner_id FROM partner_devices WHERE bluetooth_device_id = ? AND partner_id <> ? LIMIT 1');
    $ownerQuery->execute([$deviceId, $partnerId]);
    if ($ownerQuery->fetchColumn()) {
        $pdo->rollBack();
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'This browser Bluetooth identifier is already assigned to another partner.']);
        exit;
    }

    $upsert = $pdo->prepare('INSERT INTO partner_devices (partner_id, bluetooth_device_id, device_name, assigned_by) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE bluetooth_device_id = VALUES(bluetooth_device_id), device_name = VALUES(device_name), assigned_by = VALUES(assigned_by), assigned_at = CURRENT_TIMESTAMP');
    $upsert->execute([$partnerId, $deviceId, $deviceName ?: null, $staff['id']]);
    $history = $pdo->prepare('INSERT INTO partner_device_history (partner_id, previous_bluetooth_device_id, new_bluetooth_device_id, device_name, changed_by) VALUES (?, ?, ?, ?, ?)');
    $history->execute([$partnerId, $previousId !== false ? $previousId : null, $deviceId, $deviceName ?: null, $staff['id']]);
    $pdo->commit();
    echo json_encode(['success' => true, 'message' => $previousId !== false ? 'Bluetooth device successfully replaced.' : 'Bluetooth device successfully assigned.']);
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Bluetooth assignment failed: ' . $exception->getMessage());
    http_response_code($exception->getCode() === '23000' ? 409 : 500);
    echo json_encode(['success' => false, 'message' => $exception->getCode() === '23000' ? 'This Bluetooth identifier is already registered.' : 'Device assignment could not be saved.']);
}
