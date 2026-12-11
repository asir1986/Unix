<?php
declare(strict_types=1);

function render_header(string $title, string $active = ''): void
{
    $user = current_user();
    $notice = pull_flash();
    $nav = [
        ['home', 'Home', 'partner/dashboard.php', '◈'],
        ['wallet', 'Wallet', 'partner/wallet.php', '＄'],
        ['tickets', 'Tickets', 'partner/tickets.php', '✉'],
        ['profile', 'Profile', 'partner/profile.php', '◎'],
    ];
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($title) ?> · EchoLoop Partner</title>
    <link rel="stylesheet" href="<?= e(app_url('assets/css/app.css')) ?>">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <a class="brand" href="<?= e(app_url('partner/dashboard.php')) ?>"><span class="brand-mark">e</span><span>Echo<span class="brand-light">Loop</span><small>PARTNER PORTAL</small></span></a>
        <div class="nav-caption">WORKSPACE</div>
        <nav class="side-nav">
            <?php foreach ($nav as [$key, $label, $url, $icon]): ?>
                <a class="<?= $active === $key ? 'active' : '' ?>" href="<?= e(app_url($url)) ?>"><span class="nav-icon"><?= e($icon) ?></span><?= e($label) ?><?= $active === $key ? '<span class="nav-dot"></span>' : '' ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-bottom">
            <div class="help-card"><span class="help-icon">?</span><strong>Need a hand?</strong><span>Our partner team is here to help.</span><a href="<?= e(app_url('partner/tickets.php')) ?>">Contact support <span>↗</span></a></div>
            <a class="logout-link" href="<?= e(app_url('logout.php')) ?>">↪ <span>Sign out</span></a>
        </div>
    </aside>
    <main class="main-area">
        <header class="topbar">
            <div class="breadcrumb"><span>EchoLoop</span><i>/</i><strong><?= e($title) ?></strong></div>
            <div class="top-actions">
                <div class="device-pill" id="device-status"><span class="bluetooth">ᛒ</span><span><strong id="device-name">Checking audio output</strong><small id="device-detail">Bluetooth availability</small></span><button type="button" class="device-action" id="device-action" aria-label="Connect Bluetooth audio device">⌄</button></div>
                <span class="top-divider"></span>
                <div class="avatar"><?= e(strtoupper(substr($user['name'] ?? 'P', 0, 1))) ?></div>
                <div class="user-label"><strong><?= e($user['name'] ?? 'Partner') ?></strong><small>Audio Partner</small></div>
            </div>
        </header>
        <?php if ($notice): ?><div class="flash <?= e($notice['type']) ?>" role="status"><?= e($notice['message']) ?></div><?php endif; ?>
        <div class="page-content">
<?php
}

function render_footer(bool $includePlayer = false): void
{
    ?>
        </div>
    </main>
</div>
<?php if ($includePlayer): ?>
<section class="player-bar" id="player-bar" aria-label="Locked audio player">
    <div class="now-playing">
        <div class="mini-art" id="player-art">♫</div>
        <div><strong id="player-title">Choose a station</strong><span id="player-artist">Your music starts here</span></div>
    </div>
    <div class="player-center">
        <div class="player-controls"><span class="live-label" id="player-state">READY</span><button class="play-button" id="play-toggle" type="button" aria-label="Play">▶</button></div>
        <div class="progress-row"><span id="elapsed-time">0:00</span><div class="progress-track" aria-label="Playback progress (read-only)"><div id="progress-fill"></div></div><span id="duration-time">0:00</span></div>
    </div>
    <div class="player-volume"><span>◖</span><input id="volume-control" type="range" min="0" max="1" step="0.01" value="0.8" aria-label="Volume"></div>
    <audio id="audio-element" preload="none"></audio>
</section>
<?php endif; ?>
<script>window.ECHO_BASE = <?= json_encode(APP_BASE, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= e(app_url('assets/js/app.js')) ?>" defer></script>
<?php if ($includePlayer): ?><script src="<?= e(app_url('assets/js/player.js')) ?>" defer></script><?php endif; ?>
</body>
</html>
<?php
}
