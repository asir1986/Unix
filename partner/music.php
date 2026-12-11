<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/music.php';
$user = require_role('audio_partner');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if (!in_array($action, ['submit_single', 'submit_bulk'], true)) {
        http_response_code(400);
        exit('Invalid request.');
    }
    try {
        $files = $action === 'submit_single'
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
        ], $user, 'partner', (int)$user['id'], 'pending');

        flash('success', $count . ' track(s) submitted. They will appear in your playable library after Admin or your RM approves them.');
        redirect('/partner/music.php');
    } catch (Throwable $exception) {
        $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'Your music could not be submitted. Please try again.';
        if (!$exception instanceof RuntimeException) error_log('Partner music submission failed: ' . $exception->getMessage());
    }
}

$query = $pdo->prepare("SELECT id, title, artist, genre, album, status, review_note, created_at, reviewed_at
    FROM tracks WHERE partner_id = ? AND source = 'partner' ORDER BY created_at DESC");
$query->execute([$user['id']]);
$submissions = $query->fetchAll();
render_header('My music', 'music');
?>
<section class="welcome-row">
 <div><div class="eyebrow">MUSIC PARTNER WORKSPACE</div><h1>Submit your <span>music.</span></h1><p class="muted">Your tracks are reviewed by Uniks Admin or your assigned audio partner sales RM before they become playable.</p></div>
 <div class="date-chip"><span class="date-icon">♫</span><span><strong><?= count($submissions) ?> submissions</strong><small>Your music catalogue</small></span></div>
</section>
<?php if ($error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif; ?>

<section class="panel" style="padding:24px;margin-bottom:22px">
 <div class="eyebrow">NEW SUBMISSION</div><h2>Submit one track</h2>
 <form method="post" enctype="multipart/form-data" class="form-grid">
 <?= csrf_field() ?><input type="hidden" name="action" value="submit_single">
 <label>Track title<input name="title" maxlength="180" required></label>
 <label>Artist<input name="artist" maxlength="180" required></label>
 <label>Genre (optional)<input name="genre" maxlength="100"></label>
 <label>Album (optional)<input name="album" maxlength="180"></label>
 <label class="span-two">Audio file (MP3, WAV, OGG, M4A, AAC or FLAC; max 30 MB)<input type="file" name="audio_file" accept=".mp3,.wav,.ogg,.m4a,.aac,.flac,audio/*" required></label>
 <label class="span-two" style="display:flex;gap:10px;align-items:flex-start"><input type="checkbox" name="rights_confirmed" value="1" required style="width:auto;margin-top:4px"> I confirm I own this recording or have permission to submit and distribute it.</label>
 <div class="span-two"><button class="button button-primary" type="submit">Submit for review</button></div>
 </form>
</section>

<section class="panel" style="padding:24px;margin-bottom:22px">
 <div class="eyebrow">BULK SUBMISSION</div><h2>Submit multiple tracks</h2>
 <p class="muted">The filename is used as each track title. Artist, genre and album details apply to every file in this batch.</p>
 <form method="post" enctype="multipart/form-data" class="form-grid">
 <?= csrf_field() ?><input type="hidden" name="action" value="submit_bulk">
 <label>Artist<input name="artist" maxlength="180" required></label>
 <label>Genre (optional)<input name="genre" maxlength="100"></label>
 <label class="span-two">Album (optional)<input name="album" maxlength="180"></label>
 <label class="span-two">Audio files (maximum 20 files, 30 MB each)<input type="file" name="audio_files[]" accept=".mp3,.wav,.ogg,.m4a,.aac,.flac,audio/*" multiple required></label>
 <label class="span-two" style="display:flex;gap:10px;align-items:flex-start"><input type="checkbox" name="rights_confirmed" value="1" required style="width:auto;margin-top:4px"> I confirm I own or am authorized to submit every recording in this upload.</label>
 <div class="span-two"><button class="button button-primary" type="submit">Submit all tracks for review</button></div>
 </form>
</section>

<section class="panel" style="padding:24px">
 <div class="section-head"><div><div class="eyebrow">SUBMISSION HISTORY</div><h2>My submitted tracks</h2></div><span class="count-pill"><?= count($submissions) ?> tracks</span></div>
 <?php if (!$submissions): ?><div class="empty-state"><div>♫</div><strong>No submissions yet</strong><p>Upload a track above to send it to your RM for review.</p></div>
 <?php else: ?>
 <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;text-align:left"><thead><tr><th style="padding:10px">Track</th><th style="padding:10px">Submitted</th><th style="padding:10px">Status</th><th style="padding:10px">Review feedback</th></tr></thead><tbody>
 <?php foreach ($submissions as $track): ?><tr style="border-top:1px solid #e5e5e5"><td style="padding:10px"><strong><?= e($track['title']) ?></strong><br><small><?= e($track['artist']) ?><?= $track['genre'] ? ' · '.e($track['genre']) : '' ?></small></td><td style="padding:10px"><?= e(date('M j, Y', strtotime($track['created_at']))) ?></td><td style="padding:10px"><span class="count-pill"><?= e(ucfirst($track['status'])) ?></span></td><td style="padding:10px"><?= $track['review_note'] ? e($track['review_note']) : ($track['status'] === 'pending' ? 'Waiting for RM review' : '—') ?></td></tr><?php endforeach; ?>
 </tbody></table></div>
 <?php endif; ?>
</section>
<?php render_footer(false); ?>
