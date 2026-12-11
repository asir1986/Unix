<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/staff_layout.php';
$admin = require_role('admin');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10) {
        $error = 'Enter a valid name, email and password of at least 10 characters.';
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, role, status) VALUES (?, ?, ?, 'audio_partner_sales', 'active')");
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
            flash('success', 'Sales-team account created.');
            redirect('/staff/partners.php');
        } catch (PDOException $exception) {
            $error = $exception->getCode() === '23000' ? 'That email address is already in use.' : 'Sales account could not be created.';
            if ($exception->getCode() !== '23000') error_log('Sales account creation failed: ' . $exception->getMessage());
        }
    }
}
?>
<?php render_staff_header('Create sales account', $admin, 'sales'); ?>
<?php if ($error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="panel staff-panel staff-sales-form">
    <div class="staff-section-heading"><div><div class="eyebrow">TEAM ACCESS</div><h2>Add a sales manager</h2><p class="muted">Sales managers can create partner accounts and review music from partners assigned to them.</p></div><span class="staff-section-mark">+</span></div>
    <form method="post" class="form-grid">
        <?= csrf_field() ?>
        <label>Full name<input name="name" maxlength="120" required value="<?= e($_POST['name'] ?? '') ?>"></label>
        <label>Email<input type="email" name="email" maxlength="190" required value="<?= e($_POST['email'] ?? '') ?>"></label>
        <label class="span-two">Temporary password <span class="field-hint">At least 10 characters</span><input type="password" name="password" minlength="10" required autocomplete="new-password"></label>
        <div class="span-two staff-form-actions"><button class="button button-primary" type="submit">Create sales account <span>→</span></button></div>
    </form>
</section>
<?php render_staff_footer(); ?>
