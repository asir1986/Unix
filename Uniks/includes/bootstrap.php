<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    session_start();
}

$projectRoot = realpath(__DIR__ . '/..');
$documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
$basePath = '';
if ($projectRoot !== false && $documentRoot !== false) {
    $normalizedProject = str_replace('\\', '/', $projectRoot);
    $normalizedDocument = rtrim(str_replace('\\', '/', $documentRoot), '/');
    if (strcasecmp($normalizedProject, $normalizedDocument) === 0) {
        $relativePath = '';
    } elseif (strncasecmp($normalizedProject, $normalizedDocument . '/', strlen($normalizedDocument) + 1) === 0) {
        $relativePath = substr($normalizedProject, strlen($normalizedDocument) + 1);
    } else {
        $relativePath = null;
    }

    if ($relativePath !== null) {
        $segments = $relativePath === '' ? [] : explode('/', $relativePath);
        $basePath = $segments ? '/' . implode('/', array_map('rawurlencode', $segments)) : '';
    }
}
define('APP_BASE', $basePath);

$envLoader = __DIR__ . '/../load-env.php';
if (is_file($envLoader)) {
    require_once $envLoader;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money(float $amount): string
{
    return '$' . number_format($amount, 2);
}

function setting(PDO $pdo, string $key, string $default = ''): string
{
    $query = $pdo->prepare('SELECT setting_value FROM platform_settings WHERE setting_key = ? LIMIT 1');
    $query->execute([$key]);
    $value = $query->fetchColumn();
    return $value === false ? $default : (string) $value;
}

function redirect(string $location): never
{
    header('Location: ' . app_url($location));
    exit;
}

function app_url(string $path): string
{
    return APP_BASE . '/' . ltrim($path, '/');
}

function asset_url(string $path): string
{
    $relativePath = ltrim($path, '/');
    $filePath = __DIR__ . '/../' . $relativePath;
    $url = app_url($relativePath);
    return is_file($filePath) ? $url . '?v=' . substr(hash_file('sha256', $filePath), 0, 12) : $url;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function pull_flash(): ?array
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $message;
}

require_once __DIR__ . '/layout.php';
