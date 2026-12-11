<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect(dashboard_for_role(current_user()['role']));
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10) {
        $error = 'Enter a valid name and email. Passwords must be at least 10 characters.';
    } else {
        try {
            $pdo->beginTransaction();
            $insert = $pdo->prepare("INSERT INTO users (name, email, password_hash, role, status) VALUES (?, ?, ?, 'audio_partner', 'active')");
            $insert->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO wallets (user_id) VALUES (?)')->execute([$userId]);
            $pdo->prepare('INSERT INTO partner_payout_profiles (user_id) VALUES (?)')->execute([$userId]);
            $pdo->commit();
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => $userId, 'name' => $name, 'email' => $email, 'role' => 'audio_partner', 'status' => 'active'];
            redirect('/partner/dashboard.php');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception->getCode() === '23000') {
                $error = 'An account with that email already exists.';
            } else {
                error_log('Partner registration failed: ' . $exception->getMessage());
                $error = 'Registration could not be completed. Please try again.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Create account · EchoLoop</title><link rel="stylesheet" href="<?= e(app_url('assets/css/app.css')) ?>"></head>
<body class="auth-page">
<div class="auth-brand"><a class="brand" href="<?= e(app_url('')) ?>"><span class="brand-mark">e</span><span>Echo<span class="brand-light">Loop</span><small>PARTNER PORTAL</small></span></a></div>
<main class="auth-wrap"><section class="auth-card">
    <div class="eyebrow">JOIN THE NETWORK</div><h1>Make room for <span>your sound.</span></h1><p class="muted">Create an audio partner account to start managing your music and earnings.</p>
    <?php if ($error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form-stack">
        <?= csrf_field() ?>
        <label>Full name<input type="text" name="name" autocomplete="name" maxlength="120" required value="<?= e($_POST['name'] ?? '') ?>"></label>
        <label>Email address<input type="email" name="email" autocomplete="email" required value="<?= e($_POST['email'] ?? '') ?>"></label>
        <label>Password <span class="field-hint">At least 10 characters</span><input type="password" name="password" autocomplete="new-password" minlength="10" required></label>
        <button class="button button-primary full-button" type="submit">Create account <span>→</span></button>
    </form>
    <p class="auth-switch">Already have an account? <a href="<?= e(app_url('login.php')) ?>">Sign in</a></p>
</section><div class="auth-foot">© <?= date('Y') ?> EchoLoop · Built for independent audio partners</div></main>
<script src="<?= e(app_url('assets/js/app.js')) ?>" defer></script>
</body></html>
