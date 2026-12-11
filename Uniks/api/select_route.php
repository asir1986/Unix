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
$routeId = filter_var(is_array($payload) ? ($payload['route_id'] ?? null) : null, FILTER_VALIDATE_INT);
if (!$routeId) {
    http_response_code(422);
    echo json_encode(['error' => 'Choose your work route from the list.']);
    exit;
}
$routeQuery = $pdo->prepare("SELECT id, route_name FROM routes WHERE id = ? AND status = 'active'");
$routeQuery->execute([$routeId]);
$route = $routeQuery->fetch();
if (!$route) {
    http_response_code(404);
    echo json_encode(['error' => 'That route is no longer available. Refresh the page or contact your manager.']);
    exit;
}
$save = $pdo->prepare('INSERT INTO partner_routes (partner_id, route_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE route_id = VALUES(route_id), selected_at = CURRENT_TIMESTAMP');
$save->execute([$user['id'], $routeId]);
echo json_encode(['success' => true, 'route_id' => (int) $route['id'], 'route_name' => $route['route_name']]);
