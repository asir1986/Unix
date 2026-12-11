<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/music.php';
require_once __DIR__ . '/../includes/staff_layout.php';
$staff = require_role('admin', 'audio_partner_sales');
$error = '';
$notice = pull_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'upload_single' || $action === 'upload_bulk') {
            if ($staff['role'] !== 'admin') {
                http_response_code(403);
                throw new RuntimeException('Only an administrator can upload and publish platform music.');
            }
            $files = $action === 'upload_single'
                ? [[
                    'name' => (string) ($_FILES['audio_file']['name'] ?? ''),
                    'type' => (string) ($_FILES['audio_file']['type'] ?? ''),
                    'tmp_name' => (string) ($_FILES['audio_file']['tmp_name'] ?? ''),
                    'error' => (int) ($_FILES['audio_file']['error'] ?? UPLOAD_ERR_NO_FILE),
                    'size' => (int) ($_FILES['audio_file']['size'] ?? 0),
                ]]
                : music_normalize_files($_FILES['audio_files'] ?? []);

            $count = music_store_files($pdo, $files, [
                'title' => $_POST['title'] ?? '',
                'artist' => $_POST['artist'] ?? '',
                'genre' => $_POST['genre'] ?? '',
                'album' => $_POST['album'] ?? '',
                'rights_confirmed' => $_POST['rights_confirmed'] ?? null,
            ], $staff, 'admin', null, 'active');

            flash('success', $count . ' track(s) added to the platform library and published.');
            redirect('/staff/music.php');
        }

        if ($action === 'review_track') {
            $trackId = filter_var($_POST['track_id'] ?? null, FILTER_VALIDATE_INT);
            $decision = (string) ($_POST['decision'] ?? '');
            $note = trim((string) ($_POST['review_note'] ?? ''));
            if (!$trackId || !in_array($decision, ['approve', 'reject'], true) || mb_strlen($note) > 1000) {
                throw new RuntimeException('Invalid review request.');
            }
            if ($decision === 'reject' && $note === '') {
                throw new RuntimeException('Add a short review note when rejecting a track.');
            }
            $pdo->beginTransaction();
            if ($staff['role'] === 'admin') {
                $lock = $pdo->prepare("SELECT id FROM tracks WHERE id = ? AND source = 'partner' AND status = 'pending' FOR UPDATE");
                $lock->execute([$trackId]);
            } else {
                $lock = $pdo->prepare("SELECT t.id FROM tracks t JOIN users u ON u.id = t.partner_id
                    WHERE t.id = ? AND t.source = 'partner' AND t.status = 'pending'
                    AND u.relationship_manager_id = ? FOR UPDATE");
                $lock->execute([$trackId, (int)$staff['id']]);
            }
            if (!$lock->fetchColumn()) {
                throw new RuntimeException('This submission has already been reviewed or no longer exists.');
            }
            $newStatus = $decision === 'approve' ? 'active' : 'rejected';
            $update = $pdo->prepare('UPDATE tracks SET status = ?, review_note = ?, reviewed_by = ?, reviewed_at = UTC_TIMESTAMP() WHERE id = ?');
            $update->execute([$newStatus, $note !== '' ? $note : null, (int) $staff['id'], $trackId]);
            $pdo->commit();
            flash('success', $decision === 'approve' ? 'Track approved and published.' : 'Track rejected. The partner can see the review note.');
            redirect('/staff/music.php#review-queue');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'The music operation failed. Please try again.';
        if (!$exception instanceof RuntimeException) error_log('Staff music operation failed: ' . $exception->getMessage());
    }
}

$pendingSql = "SELECT t.id, t.title, t.artist, t.genre, t.album, t.file_path, t.created_at, u.name AS partner_name, u.email AS partner_email
    FROM tracks t JOIN users u ON u.id = t.partner_id
    WHERE t.source = 'partner' AND t.status = 'pending'";
if ($staff['role'] === 'audio_partner_sales') {
    $pendingSql .= ' AND u.relationship_manager_id = ' . (int)$staff['id'];
}
$pendingSql .= ' ORDER BY t.created_at ASC';
$pending = $pdo->query($pendingSql)->fetchAll();
$recentSql = "SELECT t.id, t.title, t.artist, t.status, t.source, t.created_at, u.name AS partner_name
    FROM tracks t LEFT JOIN users u ON u.id = t.partner_id";
if ($staff['role'] === 'audio_partner_sales') {
    $recentQuery = $pdo->prepare($recentSql . " WHERE t.source = 'partner' AND u.relationship_manager_id = ? ORDER BY t.created_at DESC LIMIT 30");
    $recentQuery->execute([(int) $staff['id']]);
} else {
    $recentQuery = $pdo->query($recentSql . ' ORDER BY t.created_at DESC LIMIT 30');
}
$recent = $recentQuery->fetchAll();
?>
<?php render_staff_header($staff['role'] === 'admin' ? 'Music management' : 'Song review', $staff, 'music'); ?>
<?php if ($notice): ?><div class="flash <?= e($notice['type']) ?>" role="status"><?= e($notice['message']) ?></div><?php endif; ?>
<?php if ($error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif; ?>

<?php if ($staff['role'] === 'admin'): ?>
<section class="panel staff-panel staff-create-panel">
 <div class="staff-section-heading"><div><div class="eyebrow">PLATFORM LIBRARY</div><h2>Add one track</h2></div><span class="staff-section-mark">01</span></div>
 <p class="muted">Staff uploads are published immediately to the shared platform library.</p>
 <form method="post" enctype="multipart/form-data" class="form-grid">
 <?= csrf_field() ?><input type="hidden" name="action" value="upload_single">
 <label>Track title<input name="title" maxlength="180" required></label>
 <label>Artist<input name="artist" maxlength="180" required></label>
 <label>Genre (optional)<input name="genre" maxlength="100"></label>
 <label>Album (optional)<input name="album" maxlength="180"></label>
 <label class="span-two">Audio file (MP3, WAV, OGG, M4A, AAC or FLAC; max 30 MB)<input type="file" name="audio_file" accept=".mp3,.wav,.ogg,.m4a,.aac,.flac,audio/*" required></label>
 <label class="span-two" style="display:flex;gap:10px;align-items:flex-start"><input type="checkbox" name="rights_confirmed" value="1" required style="width:auto;margin-top:4px"> I confirm Uniks has the rights or authorization to use this recording.</label>
 <div class="span-two"><button class="button button-primary" type="submit">Upload and publish track</button></div>
 </form>
</section>

<section class="panel staff-panel staff-create-panel">
 <div class="staff-section-heading"><div><div class="eyebrow">BULK UPLOAD</div><h2>Upload multiple tracks</h2></div><span class="staff-section-mark">02</span></div>
 <p class="muted">Each filename becomes its track title. Artist, genre and album are shared across this batch.</p>
 <form method="post" enctype="multipart/form-data" class="form-grid">
 <?= csrf_field() ?><input type="hidden" name="action" value="upload_bulk">
 <label>Artist<input name="artist" maxlength="180" required></label>
 <label>Genre (optional)<input name="genre" maxlength="100"></label>
 <label class="span-two">Album (optional)<input name="album" maxlength="180"></label>
 <label class="span-two">Audio files (maximum 20 files, 30 MB each)<input type="file" name="audio_files[]" accept=".mp3,.wav,.ogg,.m4a,.aac,.flac,audio/*" multiple required></label>
 <label class="span-two" style="display:flex;gap:10px;align-items:flex-start"><input type="checkbox" name="rights_confirmed" value="1" required style="width:auto;margin-top:4px"> I confirm Uniks has the rights or authorization to use every recording in this upload.</label>
 <div class="span-two"><button class="button button-primary" type="submit">Upload and publish all tracks</button></div>
 </form>
</section>

<?php endif; ?>

<section class="panel staff-panel" id="review-queue">
 <div class="staff-section-heading"><div><div class="eyebrow"><?= $staff['role'] === 'admin' ? 'ADMIN REVIEW QUEUE' : 'YOUR PARTNERS’ SUBMISSIONS' ?></div><h2>Pending song submissions</h2><p class="muted"><?= $staff['role'] === 'admin' ? 'Review partner uploads from across the platform.' : 'You can approve or reject music submitted by partners assigned to you.' ?></p></div><span class="count-pill"><?= count($pending) ?> pending</span></div>
 <?php if (!$pending): ?><div class="staff-empty"><span>♫</span><strong>Nothing waiting for review</strong><p>New partner submissions will appear here.</p></div><?php else: ?>
 <div class="staff-review-list">
 <?php foreach ($pending as $track): ?>
  <article class="staff-review-card">
   <div class="staff-track-icon">♫</div>
   <div class="staff-track-info"><strong><?= e($track['title']) ?></strong><span><?= e($track['artist']) ?><?= $track['genre'] ? ' · ' . e($track['genre']) : '' ?><?= $track['album'] ? ' · ' . e($track['album']) : '' ?></span><small>Submitted by <?= e($track['partner_name']) ?> · <?= e(date('M j, Y H:i', strtotime($track['created_at']))) ?></small></div>
   <audio controls preload="none" src="<?= e(app_url('api/stream_track.php?id=' . (int) $track['id'])) ?>">Your browser does not support audio playback.</audio>
   <form method="post" class="staff-review-actions">
    <?= csrf_field() ?><input type="hidden" name="action" value="review_track"><input type="hidden" name="track_id" value="<?= (int) $track['id'] ?>">
    <label class="staff-review-note"><span class="sr-only">Review note for <?= e($track['title']) ?></span><input name="review_note" maxlength="1000" placeholder="Note required if rejecting"></label>
    <button class="button button-approve" name="decision" value="approve" type="submit">Approve</button><button class="button button-reject" name="decision" value="reject" type="submit">Reject</button>
   </form>
  </article>
 <?php endforeach; ?>
 </div><?php endif; ?>
</section>

<section class="panel staff-panel">
 <div class="staff-section-heading"><div><div class="eyebrow">LIBRARY ACTIVITY</div><h2>Recent tracks</h2></div><span class="count-pill"><?= count($recent) ?> tracks</span></div>
 <div class="table-scroll"><table class="data-table staff-table"><thead><tr><th>Track</th><th>Owner</th><th>Source</th><th>Status</th></tr></thead><tbody>
 <?php foreach ($recent as $track): ?><tr><td><strong><?= e($track['title']) ?></strong><small class="staff-table-sub"><?= e($track['artist']) ?></small></td><td><?= e($track['partner_name'] ?: 'Shared library') ?></td><td><?= e(ucfirst($track['source'])) ?></td><td><span class="status-badge <?= $track['status'] === 'active' ? 'completed' : ($track['status'] === 'rejected' ? 'rejected' : 'pending') ?>"><?= e(ucfirst($track['status'])) ?></span></td></tr><?php endforeach; ?>
 <?php if (!$recent): ?><tr><td class="table-empty" colspan="4">No tracks found.</td></tr><?php endif; ?>
 </tbody></table></div>
</section>
<?php render_staff_footer(); ?>
