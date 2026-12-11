<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/route_guard.php';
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
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid location request.']);
    exit;
}
$routeId = filter_var($payload['route_id'] ?? null, FILTER_VALIDATE_INT);
$timestamp = filter_var($payload['timestamp'] ?? null, FILTER_VALIDATE_FLOAT);
if (!$routeId || $timestamp === false || abs((microtime(true) * 1000) - (float) $timestamp) > 30000) {
    http_response_code(422);
    echo json_encode(['valid' => false, 'message' => 'Your location changed. Please check it again.']);
    exit;
}

$query = $pdo->prepare("SELECT r.id, r.route_name, r.waypoints_json, r.corridor_meters FROM partner_routes pr JOIN routes r ON r.id = pr.route_id WHERE pr.partner_id = ? AND pr.route_id = ? AND r.status = 'active' LIMIT 1");
$query->execute([$user['id'], $routeId]);
$route = $query->fetch();
if (!$route) {
    http_response_code(403);
    echo json_encode(['valid' => false, 'message' => 'Choose an available work route before starting music.']);
    exit;
}

$result = verify_route_location($route, $payload['latitude'] ?? null, $payload['longitude'] ?? null, $payload['accuracy'] ?? null);
echo json_encode([
    'valid' => $result['valid'],
    'route_id' => (int) $route['id'],
    'route_name' => $route['route_name'],
    'distance_m' => $result['distance_m'],
    'message' => $result['message'],
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
