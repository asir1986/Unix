<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('audio_partner');
$profileQuery = $pdo->prepare('SELECT bank_name, account_name, account_number, upi_id FROM partner_payout_profiles WHERE user_id = ?');
$profileQuery->execute([$user['id']]);
$profile = $profileQuery->fetch() ?: [];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'profile');
    if ($action === 'password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $check = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $check->execute([$user['id']]);
        $hash = (string) $check->fetchColumn();
        if (!password_verify($currentPassword, $hash) || strlen($newPassword) < 10) {
            $error = 'Check your current password and use a new password with at least 10 characters.';
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($newPassword, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            flash('success', 'Your password has been updated.');
            redirect('/partner/profile.php');
        }
    } else {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $bankName = trim((string) ($_POST['bank_name'] ?? ''));
        $accountName = trim((string) ($_POST['account_name'] ?? ''));
        $accountNumber = trim((string) ($_POST['account_number'] ?? ''));
        $upiId = trim((string) ($_POST['upi_id'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid name and email address.';
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?')->execute([$name, $email, $user['id']]);
                $pdo->prepare('INSERT INTO partner_payout_profiles (user_id, bank_name, account_name, account_number, upi_id) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE bank_name = VALUES(bank_name), account_name = VALUES(account_name), account_number = VALUES(account_number), upi_id = VALUES(upi_id)')
                    ->execute([$user['id'], $bankName ?: null, $accountName ?: null, $accountNumber ?: null, $upiId ?: null]);
                $pdo->commit();
                $_SESSION['user']['name'] = $name;
                $_SESSION['user']['email'] = $email;
                flash('success', 'Your profile and payout details have been saved.');
                redirect('/partner/profile.php');
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = $exception->getCode() === '23000' ? 'That email address is already in use.' : 'Your profile could not be saved.';
                if ($exception->getCode() !== '23000') {
                    error_log('Profile update failed: ' . $exception->getMessage());
                }
            }
        }
        $user['name'] = $name;
        $user['email'] = $email;
        $profile = ['bank_name' => $bankName, 'account_name' => $accountName, 'account_number' => $accountNumber, 'upi_id' => $upiId];
    }
}
render_header('Profile', 'profile');
?>
<section class="welcome-row page-title-row"><div><div class="eyebrow">YOUR ACCOUNT</div><h1>Partner <span>profile.</span></h1><p class="muted">Keep your account and payout information up to date.</p></div></section>
<?php if ($error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif; ?>
<div class="profile-layout">
    <section class="panel profile-card">
        <div class="section-head"><div><div class="eyebrow">PERSONAL DETAILS</div><h2>Account information</h2></div><div class="profile-avatar"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></div></div>
        <form method="post" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="profile">
            <label class="span-two">Full name<input type="text" name="name" maxlength="120" value="<?= e($user['name']) ?>" required></label>
            <label class="span-two">Email address<input type="email" name="email" value="<?= e($user['email']) ?>" required></label>
            <div class="span-two form-section-label">Payout details <span>Used to process your withdrawals</span></div>
            <label>Bank name<input type="text" name="bank_name" maxlength="120" value="<?= e($profile['bank_name'] ?? '') ?>" placeholder="e.g. HDFC Bank"></label>
            <label>Account holder<input type="text" name="account_name" maxlength="120" value="<?= e($profile['account_name'] ?? '') ?>"></label>
            <label>Account number<input type="text" name="account_number" maxlength="80" value="<?= e($profile['account_number'] ?? '') ?>"></label>
            <label>UPI ID<input type="text" name="upi_id" maxlength="120" value="<?= e($profile['upi_id'] ?? '') ?>" placeholder="name@bank"></label>
            <div class="span-two form-submit"><button class="button button-primary" type="submit">Save changes <span>→</span></button></div>
        </form>
    </section>
    <section class="panel password-card"><div class="eyebrow">SECURITY</div><h2>Change password</h2><p class="muted">Use a unique password with at least 10 characters.</p>
        <form method="post" class="form-stack"><?= csrf_field() ?><input type="hidden" name="action" value="password">
            <label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label>
            <label>New password<input type="password" name="new_password" minlength="10" autocomplete="new-password" required></label>
            <button class="button button-outline full-button" type="submit">Update password</button>
        </form>
    </section>
</div>
<?php render_footer(); ?>
