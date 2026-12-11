<?php
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
if ($user['role'] === 'audio_partner') {
    redirect('/partner/dashboard.php');
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Portal coming soon · EchoLoop</title><link rel="stylesheet" href="<?= e(asset_url('assets/css/app.css')) ?>"></head>
<body class="auth-page"><main class="auth-wrap"><section class="auth-card"><div class="eyebrow">SIGNED IN</div><h1>Your portal is <span>coming soon.</span></h1><p class="muted">The <?= e(str_replace('_', ' ', $user['role'])) ?> workspace is not part of this phase yet.</p><a class="button button-primary full-button" href="<?= e(app_url('logout.php')) ?>">Sign out</a></section></main></body></html>
