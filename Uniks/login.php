<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect(dashboard_for_role(current_user()['role']));
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $query = $pdo->prepare('SELECT id, name, email, password_hash, role, status FROM users WHERE email = ? LIMIT 1');
    $query->execute([$email]);
    $user = $query->fetch();

    if ($user && $user['status'] === 'active' && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        unset($user['password_hash']);
        $_SESSION['user'] = $user;
        redirect(dashboard_for_role($user['role']));
    }
    $error = 'Email or password is incorrect, or this account is inactive.';
}
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Sign in · EchoLoop</title><link rel="stylesheet" href="<?= e(asset_url('assets/css/app.css')) ?>"></head>
<body class="auth-page">
<div class="auth-brand"><a class="brand" href="<?= e(app_url('')) ?>"><span class="brand-mark">e</span><span>Echo<span class="brand-light">Loop</span><small>PARTNER PORTAL</small></span></a></div>
<main class="auth-wrap">
    <section class="auth-card">
        <div class="eyebrow">WELCOME BACK</div><h1>Your sound, <span>your business.</span></h1><p class="muted">Sign in to manage your stations, earnings, and partner profile.</p>
        <?php if ($error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="form-stack">
            <?= csrf_field() ?>
            <label>Email address<input type="email" name="email" autocomplete="email" required value="<?= e($_POST['email'] ?? '') ?>"></label>
            <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
            <button class="button button-primary full-button" type="submit">Sign in <span>→</span></button>
        </form>
        <p class="auth-switch">Audio partner accounts are created by the Uniks sales team. Contact your representative if you need access.</p>
    </section>
    <div class="auth-foot">© <?= date('Y') ?> EchoLoop · Built for independent audio partners</div>
</main>
<script src="<?= e(asset_url('assets/js/app.js')) ?>" defer></script>
</body></html>
