<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('audio_partner');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}
verify_csrf();
$payload = json_decode(file_get_contents('php://input'), true);
$deviceId = trim((string) (is_array($payload) ? ($payload['device_id'] ?? '') : ''));
$deviceName = trim((string) (is_array($payload) ? ($payload['device_name'] ?? '') : ''));
$defaultDeviceId = 'default:' . (int) $user['id'];
if ($deviceId === '' || strlen($deviceId) > 255 || mb_strlen($deviceName) > 180 ||
    (strpos($deviceId, 'default:') === 0 && $deviceId !== $defaultDeviceId)) {
    http_response_code(422);
    echo json_encode(['error' => 'Choose a valid audio output device.']);
    exit;
}

try {
    $pdo->beginTransaction();
    $existing = $pdo->prepare('SELECT audio_output_device_id FROM partner_devices WHERE partner_id = ? FOR UPDATE');
    $existing->execute([$user['id']]);
    $existingDeviceId = $existing->fetchColumn();
    if ($existingDeviceId === false) {
        $pdo->prepare('INSERT INTO partner_devices (partner_id, audio_output_device_id, device_name, assigned_by) VALUES (?, ?, ?, ?)')
            ->execute([$user['id'], $deviceId, $deviceName ?: null, $user['id']]);
        $pdo->prepare("INSERT INTO partner_device_history (partner_id, previous_audio_output_device_id, new_audio_output_device_id, device_name, changed_by, action) VALUES (?, NULL, ?, ?, ?, 'assigned')")
            ->execute([$user['id'], $deviceId, $deviceName ?: null, $user['id']]);
    } elseif ($existingDeviceId === $deviceId) {
        $pdo->commit();
        echo json_encode(['success' => true, 'device_name' => $deviceName]);
        exit;
    } elseif ($existingDeviceId === $defaultDeviceId || $deviceId === $defaultDeviceId) {
        $pdo->prepare('UPDATE partner_devices SET audio_output_device_id = ?, device_name = ?, assigned_by = ? WHERE partner_id = ?')
            ->execute([$deviceId, $deviceName ?: null, $user['id'], $user['id']]);
        $pdo->prepare("INSERT INTO partner_device_history (partner_id, previous_audio_output_device_id, new_audio_output_device_id, device_name, changed_by, action) VALUES (?, ?, ?, ?, ?, 'replaced')")
            ->execute([$user['id'], $existingDeviceId, $deviceId, $deviceName ?: null, $user['id']]);
    } else {
        $pdo->rollBack();
        http_response_code(409);
        echo json_encode(['error' => 'Your speaker is saved to this account. Ask an administrator to reset it before choosing another speaker.']);
        exit;
    }

    $pdo->commit();
    echo json_encode(['success' => true, 'device_name' => $deviceName]);
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Audio output registration failed: ' . $exception->getMessage());
    http_response_code($exception->getCode() === '23000' ? 409 : 500);
    echo json_encode(['error' => $exception->getCode() === '23000' ? 'That audio output is already registered.' : 'The audio output could not be registered.']);
}
