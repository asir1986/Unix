<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/staff_layout.php';
$staff = require_role('admin', 'audio_partner_sales');
$error = '';

$salesReps = $pdo->query("SELECT id, name, email FROM users WHERE role = 'audio_partner_sales' AND status = 'active' ORDER BY name")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign_rm') {
    verify_csrf();
    if ($staff['role'] !== 'admin') {
        http_response_code(403);
        exit('Only an administrator can reassign relationship managers.');
    }
    $partnerId = filter_var($_POST['partner_id'] ?? null, FILTER_VALIDATE_INT);
    $rmValue = (string)($_POST['relationship_manager_id'] ?? '');
    $rmId = $rmValue === '' ? null : filter_var($rmValue, FILTER_VALIDATE_INT);
    if (!$partnerId || ($rmValue !== '' && !$rmId)) {
        $error = 'Choose a valid partner and relationship manager.';
    } else {
        if ($rmId) {
            $checkRm = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'audio_partner_sales' AND status = 'active'");
            $checkRm->execute([$rmId]);
            if (!$checkRm->fetchColumn()) $error = 'The selected relationship manager is not active.';
        }
        if (!$error) {
            $update = $pdo->prepare("UPDATE users SET relationship_manager_id = ? WHERE id = ? AND role = 'audio_partner'");
            $update->execute([$rmId, $partnerId]);
            flash('success', 'Relationship manager assignment updated.');
            redirect('/staff/partners.php');
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_partner') {
    verify_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $rmId = null;

    if ($staff['role'] === 'audio_partner_sales') {
        $rmId = (int)$staff['id'];
    } elseif ($staff['role'] === 'admin' && ($_POST['relationship_manager_id'] ?? '') !== '') {
        $candidate = filter_var($_POST['relationship_manager_id'], FILTER_VALIDATE_INT);
        if (!$candidate) {
            $error = 'Choose a valid relationship manager.';
        } else {
            $checkRm = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'audio_partner_sales' AND status = 'active'");
            $checkRm->execute([$candidate]);
            if (!$checkRm->fetchColumn()) {
                $error = 'The selected relationship manager is not active.';
            } else {
                $rmId = (int)$candidate;
            }
        }
    }

    if (!$error && (mb_strlen($name) < 2 || mb_strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10)) {
        $error = 'Enter a valid name, email and password (at least 10 characters).';
    }

    if (!$error) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, role, status, relationship_manager_id) VALUES (?, ?, ?, 'audio_partner', 'active', ?)");
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $rmId]);
            $partnerId = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO wallets (user_id) VALUES (?)')->execute([$partnerId]);
            $pdo->prepare('INSERT INTO partner_payout_profiles (user_id) VALUES (?)')->execute([$partnerId]);
            $pdo->commit();
            flash('success', 'Audio partner account created and assigned to ' . ($rmId ? 'their relationship manager.' : 'Admin review.'));
            redirect('/staff/partners.php');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $exception->getCode() === '23000' ? 'That email address is already registered.' : 'The account could not be created.';
            if ($exception->getCode() !== '23000') error_log('Partner creation failed: ' . $exception->getMessage());
        }
    }
}

$partnerSql = "SELECT u.id, u.name, u.email, u.status, u.created_at, u.relationship_manager_id, rm.name AS rm_name, d.audio_output_device_id, d.device_name, d.assigned_at
    FROM users u
    LEFT JOIN users rm ON rm.id = u.relationship_manager_id
    LEFT JOIN partner_devices d ON d.partner_id = u.id
    WHERE u.role = 'audio_partner'";
if ($staff['role'] === 'audio_partner_sales') {
    $partnerSql .= ' AND u.relationship_manager_id = ?';
    $query = $pdo->prepare($partnerSql . ' ORDER BY u.created_at DESC');
    $query->execute([(int) $staff['id']]);
} else {
    $query = $pdo->query($partnerSql . ' ORDER BY u.created_at DESC');
}
$partners = $query->fetchAll();

$pendingSql = "SELECT t.id, t.title, t.artist, t.genre, t.album, t.created_at,
        u.name AS partner_name, u.email AS partner_email
    FROM tracks t JOIN users u ON u.id = t.partner_id
    WHERE t.source = 'partner' AND t.status = 'pending'";
if ($staff['role'] === 'audio_partner_sales') {
    $pendingSql .= ' AND u.relationship_manager_id = ?';
    $pendingQuery = $pdo->prepare($pendingSql . ' ORDER BY t.created_at ASC LIMIT 5');
    $pendingQuery->execute([(int) $staff['id']]);
} else {
    $pendingQuery = $pdo->query($pendingSql . ' ORDER BY t.created_at ASC LIMIT 5');
}
$pendingTracks = $pendingQuery->fetchAll();
$pendingCountSql = "SELECT COUNT(*) FROM tracks t JOIN users u ON u.id = t.partner_id
    WHERE t.source = 'partner' AND t.status = 'pending'";
if ($staff['role'] === 'audio_partner_sales') {
    $pendingCountSql .= ' AND u.relationship_manager_id = ?';
    $pendingCountQuery = $pdo->prepare($pendingCountSql);
    $pendingCountQuery->execute([(int) $staff['id']]);
} else {
    $pendingCountQuery = $pdo->query($pendingCountSql);
}
$pendingCount = (int) $pendingCountQuery->fetchColumn();
?>
<?php render_staff_header($staff['role'] === 'admin' ? 'Partner operations' : 'My partner dashboard', $staff, 'partners'); ?>
<?php if ($notice = pull_flash()): ?><div class="flash <?= e($notice['type']) ?>" role="status"><?= e($notice['message']) ?></div><?php endif; ?>
<?php if ($error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="staff-stats">
    <article class="staff-stat"><span class="staff-stat-icon">♬</span><div><strong><?= $pendingCount ?></strong><small>Pending songs in queue</small></div></article>
    <article class="staff-stat"><span class="staff-stat-icon mint">◎</span><div><strong><?= count($partners) ?></strong><small><?= $staff['role'] === 'admin' ? 'Audio partners' : 'Your assigned partners' ?></small></div></article>
    <a class="staff-stat staff-stat-action" href="<?= e(app_url('staff/music.php#review-queue')) ?>"><span class="staff-stat-icon purple">→</span><div><strong>Review music</strong><small>Open the full review workspace</small></div></a>
</section>
<section class="panel staff-panel staff-create-panel"><div class="staff-section-heading"><div><div class="eyebrow">PARTNER ACCOUNTS</div><h2>Create an audio partner</h2></div><span class="staff-section-mark">01</span></div><form method="post" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="create_partner">
<label>Full name<input name="name" maxlength="120" required value="<?= e($_POST['name'] ?? '') ?>"></label>
<label>Email<input type="email" name="email" maxlength="190" required value="<?= e($_POST['email'] ?? '') ?>"></label>
<label class="span-two">Temporary password <span class="field-hint">At least 10 characters</span><input type="password" name="password" minlength="10" required></label>
<?php if ($staff['role'] === 'admin'): ?>
<label class="span-two">Assign relationship manager (RM)
<select name="relationship_manager_id"><option value="">Unassigned — Admin review only</option><?php foreach ($salesReps as $rep): ?><option value="<?= (int)$rep['id'] ?>" <?= (string)($_POST['relationship_manager_id'] ?? '') === (string)$rep['id'] ? 'selected' : '' ?>><?= e($rep['name']) ?> · <?= e($rep['email']) ?></option><?php endforeach; ?></select></label>
<?php else: ?><p class="staff-assignment-note span-two">New partner accounts you create are assigned to you automatically, and their music submissions appear in your review queue.</p><?php endif; ?>
<div class="span-two staff-form-actions"><button class="button button-primary" type="submit">Create partner account <span>→</span></button></div></form></section>
<section class="panel staff-panel">
    <div class="staff-section-heading"><div><div class="eyebrow">REVIEW QUEUE</div><h2>Partner song submissions</h2></div><a class="button button-outline" href="<?= e(app_url('staff/music.php#review-queue')) ?>">Open review workspace <span>↗</span></a></div>
    <?php if (!$pendingTracks): ?><div class="staff-empty"><span>♫</span><strong>You're all caught up</strong><p>New submissions from your assigned partners will show up here.</p></div>
    <?php else: ?><div class="staff-review-list">
        <?php foreach ($pendingTracks as $track): ?>
        <article class="staff-review-card">
            <div class="staff-track-icon">♫</div>
            <div class="staff-track-info"><strong><?= e($track['title']) ?></strong><span><?= e($track['artist']) ?><?= $track['genre'] ? ' · ' . e($track['genre']) : '' ?></span><small>From <?= e($track['partner_name']) ?> · <?= e(date('M j, Y', strtotime($track['created_at']))) ?></small></div>
            <audio controls preload="none" src="<?= e(app_url('api/stream_track.php?id=' . (int) $track['id'])) ?>">Your browser does not support audio playback.</audio>
            <form method="post" action="<?= e(app_url('staff/music.php')) ?>" class="staff-review-actions">
                <?= csrf_field() ?><input type="hidden" name="action" value="review_track"><input type="hidden" name="track_id" value="<?= (int) $track['id'] ?>">
                <label class="staff-review-note"><span class="sr-only">Review note for <?= e($track['title']) ?></span><input name="review_note" maxlength="1000" placeholder="Note required if rejecting"></label>
                <button class="button button-approve" name="decision" value="approve" type="submit">Approve</button>
                <button class="button button-reject" name="decision" value="reject" type="submit">Reject</button>
            </form>
        </article>
        <?php endforeach; ?>
    </div><?php endif; ?>
</section>
<section class="panel staff-panel">
    <div class="staff-section-heading"><div><div class="eyebrow">ACCOUNT MANAGEMENT</div><h2><?= $staff['role'] === 'admin' ? 'All partner accounts' : 'Your partner accounts' ?></h2></div><span class="count-pill"><?= count($partners) ?> partners</span></div>
    <div class="table-scroll"><table class="data-table staff-table"><thead><tr><th>Partner</th><th>Relationship manager</th><th>Status</th><th>Audio output</th><th>Device action</th></tr></thead><tbody>
    <?php foreach ($partners as $partner): ?><tr><td><strong><?= e($partner['name']) ?></strong><small class="staff-table-sub"><?= e($partner['email']) ?></small></td><td><?php if ($staff['role'] === 'admin'): ?><form method="post" class="staff-inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="assign_rm"><input type="hidden" name="partner_id" value="<?= (int) $partner['id'] ?>"><select name="relationship_manager_id"><option value="">Admin only</option><?php foreach ($salesReps as $rep): ?><option value="<?= (int) $rep['id'] ?>" <?= (string) ($partner['relationship_manager_id'] ?? '') === (string) $rep['id'] ? 'selected' : '' ?>><?= e($rep['name']) ?></option><?php endforeach; ?></select><button class="button button-outline" type="submit">Save</button></form><?php else: ?><?= e($partner['rm_name'] ?: 'You') ?><?php endif; ?></td><td><span class="status-badge <?= $partner['status'] === 'active' ? 'completed' : 'rejected' ?>"><?= e(ucfirst($partner['status'])) ?></span></td><td><?= e($partner['device_name'] ?: ($partner['audio_output_device_id'] ? 'Registered' : 'Not registered')) ?><?php if ($partner['assigned_at']): ?><small class="staff-table-sub">Since <?= e(date('M j, Y', strtotime($partner['assigned_at']))) ?></small><?php endif; ?></td><td><?php if ($partner['audio_output_device_id']): ?><button type="button" class="button button-outline js-reset-device" data-partner-id="<?= (int) $partner['id'] ?>" data-partner-name="<?= e($partner['name']) ?>">Reset lock</button><?php else: ?><span class="muted">Not registered</span><?php endif; ?></td></tr><?php endforeach; ?>
    <?php if (!$partners): ?><tr><td class="table-empty" colspan="5">No partner accounts yet.</td></tr><?php endif; ?></tbody></table></div>
    <p id="device-message" class="staff-help-text" role="status" aria-live="polite">Partners register their audio output once. Only staff can reset an account lock.</p>
</section>
<?php render_staff_footer(true); ?>
