<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login();

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}
$trackId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$trackId || $trackId < 1) {
    http_response_code(404);
    exit;
}

$query = $pdo->prepare('SELECT id, partner_id, file_path, status FROM tracks WHERE id = ? LIMIT 1');
$query->execute([$trackId]);
$track = $query->fetch();
if (!$track) {
    http_response_code(404);
    exit;
}

$isStaff = in_array($user['role'], ['admin', 'audio_partner_sales'], true);
$isOwner = $user['role'] === 'audio_partner'
    && ($track['partner_id'] === null || (int)$track['partner_id'] === (int)$user['id']);
$canPlay = ($isStaff && in_array($track['status'], ['pending', 'active', 'inactive', 'rejected'], true))
    || ($isOwner && $track['status'] === 'active');

if (!$canPlay) {
    http_response_code(403);
    exit;
}

$relative = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string)$track['file_path']);
$file = realpath(__DIR__ . '/../' . $relative);
$allowedRoots = array_filter([
    realpath(__DIR__ . '/../uploads/music'),
    realpath(__DIR__ . '/../uploads/tracks'), // legacy track location
]);
$insideAllowedRoot = false;
if ($file && is_file($file)) {
    foreach ($allowedRoots as $allowedRoot) {
        if (str_starts_with($file, $allowedRoot . DIRECTORY_SEPARATOR)) {
            $insideAllowedRoot = true;
            break;
        }
    }
}
if (!$insideAllowedRoot) {
    http_response_code(404);
    exit;
}

$extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$mimeTypes = [
    'mp3' => 'audio/mpeg',
    'wav' => 'audio/wav',
    'ogg' => 'audio/ogg',
    'm4a' => 'audio/mp4',
    'aac' => 'audio/aac',
    'flac' => 'audio/flac',
];
if (!isset($mimeTypes[$extension])) {
    http_response_code(415);
    exit;
}

$size = filesize($file);
$start = 0;
$end = $size > 0 ? $size - 1 : 0;
$statusCode = 200;
$range = $_SERVER['HTTP_RANGE'] ?? '';
if ($range !== '' && preg_match('/bytes=(\d*)-(\d*)/', $range, $matches)) {
    if ($matches[1] === '' && $matches[2] !== '') {
        $suffix = (int)$matches[2];
        $start = max(0, $size - $suffix);
    } else {
        $start = (int)$matches[1];
        if ($matches[2] !== '') $end = min($end, (int)$matches[2]);
    }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }
    $statusCode = 206;
}

$length = $end - $start + 1;
http_response_code($statusCode);
header('Content-Type: ' . $mimeTypes[$extension]);
header('Content-Length: ' . $length);
header('Accept-Ranges: bytes');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="track.' . $extension . '"');
if ($statusCode === 206) {
    header("Content-Range: bytes {$start}-{$end}/{$size}");
}
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') exit;

$handle = fopen($file, 'rb');
if ($handle === false) {
    http_response_code(500);
    exit;
}
fseek($handle, $start);
$remaining = $length;
while ($remaining > 0 && !feof($handle)) {
    $chunk = fread($handle, min(8192, $remaining));
    if ($chunk === false || $chunk === '') break;
    echo $chunk;
    $remaining -= strlen($chunk);
    flush();
}
fclose($handle);
