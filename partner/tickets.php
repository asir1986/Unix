<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('audio_partner');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $subject = trim((string) ($_POST['subject'] ?? ''));
    $category = trim((string) ($_POST['category'] ?? ''));
    $priority = (string) ($_POST['priority'] ?? 'normal');
    $message = trim((string) ($_POST['message'] ?? ''));
    if (mb_strlen($subject) < 3 || mb_strlen($subject) > 180 || mb_strlen($message) < 10 || mb_strlen($message) > 10000 || !in_array($priority, ['low','normal','high','urgent'], true)) {
        $error = 'Please provide a subject, valid priority, and a description of at least 10 characters.';
    } else {
        $attachmentPath = null;
        if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['attachment'];
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
            if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) {
                $error = 'Attachments must be no larger than 5 MB.';
            } else {
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
                if (!isset($allowed[$mime])) {
                    $error = 'Attach a JPG, PNG, or PDF file.';
                } else {
                    $uploadDir = __DIR__ . '/../uploads/tickets';
                    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0750, true) && !is_dir($uploadDir)) {
                        throw new RuntimeException('Unable to create ticket upload directory.');
                    }
                    $filename = bin2hex(random_bytes(20)) . '.' . $allowed[$mime];
                    if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename)) {
                        throw new RuntimeException('Unable to store ticket attachment.');
                    }
                    $attachmentPath = 'uploads/tickets/' . $filename;
                }
            }
        }
        if (!$error) {
            $insert = $pdo->prepare('INSERT INTO tickets (user_id, subject, category, priority, message, attachment_path) VALUES (?, ?, ?, ?, ?, ?)');
            $insert->execute([$user['id'], $subject, $category ?: 'General', $priority, $message, $attachmentPath]);
            flash('success', 'Your support ticket has been submitted.');
            redirect('/partner/tickets.php');
        }
    }
}
$ticketsQuery = $pdo->prepare('SELECT id, subject, category, priority, status, created_at FROM tickets WHERE user_id = ? ORDER BY created_at DESC');
$ticketsQuery->execute([$user['id']]);
$tickets = $ticketsQuery->fetchAll();
render_header('Tickets', 'tickets');
?>
<section class="welcome-row page-title-row"><div><div class="eyebrow">WE’RE HERE FOR YOU</div><h1>Support &amp; <span>tickets.</span></h1><p class="muted">Tell us what’s going on and our partner team will get back to you.</p></div></section>
<?php if ($error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif; ?>
<div class="ticket-layout">
    <section class="panel ticket-form-panel"><div class="eyebrow">NEW REQUEST</div><h2>Raise a ticket</h2><p class="muted">Share a few details so we can help as quickly as possible.</p>
        <form method="post" enctype="multipart/form-data" class="form-stack"><?= csrf_field() ?>
            <label>Subject<input type="text" name="subject" maxlength="180" required placeholder="A short summary of the issue"></label>
            <div class="form-grid">
                <label>Category<select name="category"><option>Playback</option><option>Bluetooth</option><option>Wallet &amp; payouts</option><option>Account</option><option>Other</option></select></label>
                <label>Priority<select name="priority"><option value="normal">Normal</option><option value="low">Low</option><option value="high">High</option><option value="urgent">Urgent</option></select></label>
            </div>
            <label>Description<textarea name="message" rows="5" maxlength="10000" required placeholder="Describe what happened and what you expected..."></textarea></label>
            <label>Attachment <span class="field-hint">Optional · JPG, PNG or PDF up to 5 MB</span><input type="file" name="attachment" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"></label>
            <button class="button button-primary" type="submit">Submit ticket <span>→</span></button>
        </form>
    </section>
    <section class="panel ticket-history"><div class="section-head"><div><div class="eyebrow">YOUR REQUESTS</div><h2>Ticket history</h2></div><span class="count-pill"><?= count($tickets) ?> total</span></div>
        <?php if (!$tickets): ?><div class="empty-state"><div>✉</div><strong>Nothing to see here yet</strong><p>Tickets you raise will appear in this list.</p></div><?php endif; ?>
        <div class="ticket-list"><?php foreach ($tickets as $ticket): ?>
            <article class="ticket-row"><div class="ticket-icon">✉</div><div class="ticket-info"><strong><?= e($ticket['subject']) ?></strong><span><?= e($ticket['category']) ?> · <?= e(date('M j, Y', strtotime($ticket['created_at']))) ?></span></div><span class="status-badge <?= e($ticket['status']) ?>"><?= e(ucwords(str_replace('_', ' ', $ticket['status']))) ?></span></article>
        <?php endforeach; ?></div>
    </section>
</div>
<?php render_footer(); ?>
