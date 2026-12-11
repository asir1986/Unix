<?php
declare(strict_types=1);

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        redirect('/login.php');
    }

    global $pdo;
    $query = $pdo->prepare("SELECT id, name, email, role, status FROM users WHERE id = ? AND status = 'active' LIMIT 1");
    $query->execute([$user['id']]);
    $freshUser = $query->fetch();
    if (!$freshUser) {
        unset($_SESSION['user']);
        redirect('/login.php');
    }

    $_SESSION['user'] = $freshUser;
    return $freshUser;
}

function require_role(string ...$roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }

    return $user;
}

function dashboard_for_role(string $role): string
{
    return match ($role) {
        'audio_partner' => '/partner/dashboard.php',
        'admin' => '/staff/routes.php',
        'audio_partner_sales' => '/staff/partners.php',
        'advertiser' => '/advertiser/campaigns.php',
        default => '/role-unavailable.php',
    };
}
