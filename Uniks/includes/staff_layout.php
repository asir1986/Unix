<?php
declare(strict_types=1);

function render_staff_header(string $title, array $staff, string $active): void
{
    $links = $staff['role'] === 'admin'
        ? [
            ['routes', 'Overview', 'staff/routes.php'],
            ['partners', 'Partners', 'staff/partners.php'],
            ['music', 'Music review', 'staff/music.php'],
            ['sales', 'Sales team', 'staff/create-sales.php'],
        ]
        : [
            ['partners', 'My dashboard', 'staff/partners.php'],
            ['music', 'Song review', 'staff/music.php'],
        ];
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($title) ?> · Uniks Staff</title>
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/app.css')) ?>">
</head>
<body class="staff-body">
<div class="staff-shell">
    <header class="staff-topbar">
        <a class="staff-brand" href="<?= e(app_url($staff['role'] === 'admin' ? 'staff/routes.php' : 'staff/partners.php')) ?>">
            <span class="staff-brand-mark">U</span>
            <span>UNIKS<small>STAFF WORKSPACE</small></span>
        </a>
        <nav class="staff-nav" aria-label="Staff navigation">
            <?php foreach ($links as [$key, $label, $url]): ?>
                <a class="<?= $active === $key ? 'active' : '' ?>" href="<?= e(app_url($url)) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="staff-user">
            <span class="staff-avatar"><?= e(strtoupper(substr((string) ($staff['name'] ?? 'S'), 0, 1))) ?></span>
            <span class="staff-user-copy"><strong><?= e($staff['name'] ?? 'Staff') ?></strong><small><?= e(ucwords(str_replace('_', ' ', $staff['role']))) ?></small></span>
            <a class="staff-signout" href="<?= e(app_url('logout.php')) ?>">Sign out</a>
        </div>
    </header>
    <main class="staff-main">
        <section class="staff-hero">
            <div>
                <div class="eyebrow"><?= $staff['role'] === 'admin' ? 'ADMIN CONSOLE' : 'SALES WORKSPACE' ?></div>
                <h1><?= e($title) ?></h1>
                <p>Manage your music operations and partner relationships from one place.</p>
            </div>
            <span class="staff-role-pill"><?= e(ucwords(str_replace('_', ' ', $staff['role']))) ?></span>
        </section>
<?php
}

function render_staff_footer(bool $includeDeviceScript = false): void
{
    ?>
    </main>
</div>
<script>window.ECHO_BASE = <?= json_encode(APP_BASE, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<?php if ($includeDeviceScript): ?><script src="<?= e(asset_url('assets/js/staff-devices.js')) ?>" defer></script><?php endif; ?>
</body>
</html>
<?php
}
