<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$advertiser = require_role('advertiser');
$routes = $pdo->query("SELECT id, route_name FROM routes WHERE status = 'active' ORDER BY route_name")->fetchAll();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $routeId = filter_var($_POST['route_id'] ?? null, FILTER_VALIDATE_INT);
    $routeQuery = $pdo->prepare("SELECT id FROM routes WHERE id = ? AND status = 'active'");
    $routeQuery->execute([$routeId]);
    $validRouteId = $routeQuery->fetchColumn();
    if (!$validRouteId) {
        $error = 'Choose an active route.';
    } elseif ($action === 'retarget') {
        $adId = filter_var($_POST['ad_id'] ?? null, FILTER_VALIDATE_INT);
        $owned = $pdo->prepare("SELECT id FROM ads WHERE id = ? AND advertiser_id = ? AND ad_type = 'campaign'");
        $owned->execute([$adId, $advertiser['id']]);
        if (!$owned->fetchColumn()) {
            $error = 'Campaign not found.';
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('DELETE FROM ad_route_targets WHERE ad_id = ?')->execute([$adId]);
                $pdo->prepare('INSERT INTO ad_route_targets (ad_id, route_id) VALUES (?, ?)')->execute([$adId, $validRouteId]);
                $pdo->commit();
                flash('success', 'Campaign route targeting updated.');
                redirect('/advertiser/campaigns.php');
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('Campaign route targeting failed: ' . $exception->getMessage());
                $error = 'Campaign targeting could not be updated.';
            }
        }
    } elseif ($action === 'create') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $duration = filter_var($_POST['duration'] ?? null, FILTER_VALIDATE_INT);
        $file = $_FILES['audio_file'] ?? null;
        if (mb_strlen($title) < 3 || mb_strlen($title) > 180 || !$duration || $duration > 300) {
            $error = 'Enter a title and a duration between 1 and 300 seconds.';
        } elseif (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 20 * 1024 * 1024) {
            $error = 'Choose an audio file no larger than 20 MB.';
        } else {
            $mimeTypes = [
                'audio/mpeg' => 'mp3',
                'audio/mp4' => 'm4a',
                'audio/wav' => 'wav',
                'audio/x-wav' => 'wav',
                'audio/ogg' => 'ogg',
                'audio/webm' => 'webm',
                'audio/aac' => 'aac',
            ];
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            if (!isset($mimeTypes[$mime])) {
                $error = 'Use an MP3, M4A, WAV, OGG, WebM, or AAC audio file.';
            } else {
                $uploadDir = __DIR__ . '/../uploads/ads';
                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0750, true) && !is_dir($uploadDir)) {
                    throw new RuntimeException('Unable to create the campaign upload directory.');
                }
                $filename = bin2hex(random_bytes(20)) . '.' . $mimeTypes[$mime];
                $absolutePath = $uploadDir . DIRECTORY_SEPARATOR . $filename;
                if (!move_uploaded_file($file['tmp_name'], $absolutePath)) {
                    throw new RuntimeException('Unable to store campaign audio.');
                }
                try {
                    $pdo->beginTransaction();
                    $payout = (float) setting($pdo, 'payout_per_paid_ad', '0');
                    $insert = $pdo->prepare("INSERT INTO ads (advertiser_id, title, ad_type, audio_file_path, duration, payout_rate, status) VALUES (?, ?, 'campaign', ?, ?, ?, 'active')");
                    $insert->execute([$advertiser['id'], $title, 'uploads/ads/' . $filename, $duration, $payout]);
                    $adId = (int) $pdo->lastInsertId();
                    $pdo->prepare('INSERT INTO ad_route_targets (ad_id, route_id) VALUES (?, ?)')->execute([$adId, $validRouteId]);
                    $pdo->commit();
                    flash('success', 'Route-targeted campaign created and made available for ad rotation.');
                    redirect('/advertiser/campaigns.php');
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    if (is_file($absolutePath)) unlink($absolutePath);
                    error_log('Campaign creation failed: ' . $exception->getMessage());
                    $error = 'Campaign could not be saved.';
                }
            }
        }
    } else {
        $error = 'Unsupported campaign action.';
    }
}

$campaignQuery = $pdo->prepare("
    SELECT a.id, a.title, a.duration, a.status, a.impressions_count,
        GROUP_CONCAT(r.route_name ORDER BY r.route_name SEPARATOR ', ') AS route_names
    FROM ads a
    LEFT JOIN ad_route_targets art ON art.ad_id = a.id
    LEFT JOIN routes r ON r.id = art.route_id
    WHERE a.advertiser_id = ? AND a.ad_type = 'campaign'
    GROUP BY a.id ORDER BY a.created_at DESC
");
$campaignQuery->execute([$advertiser['id']]);
$campaigns = $campaignQuery->fetchAll();
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="<?= e(csrf_token()) ?>"><title>Campaigns · EchoLoop</title><link rel="stylesheet" href="<?= e(asset_url('assets/css/app.css')) ?>"></head>
<body><main class="auth-wrap" style="max-width:1120px"><section class="panel" style="padding:26px;margin-bottom:18px"><div class="eyebrow">ADVERTISER WORKSPACE</div><h1>Route-targeted <span>campaigns</span></h1><p class="muted">Campaigns can only be delivered to partners whose selected GPS route matches your target.</p><p><a class="text-link" href="<?= e(app_url('logout.php')) ?>">Sign out</a></p></section>
<?php if ($notice = pull_flash()): ?><div class="flash <?= e($notice['type']) ?>" role="status"><?= e($notice['message']) ?></div><?php endif; ?>
<?php if ($error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if (!$routes): ?><div class="flash error" role="status">No active routes are available. Ask an administrator to add an approved route before creating or targeting campaigns.</div><?php else: ?>
<section class="panel" style="padding:24px;margin-bottom:18px"><div class="eyebrow">NEW CAMPAIGN</div><h2>Create a paid campaign</h2><form method="post" enctype="multipart/form-data" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="create">
    <label>Campaign title<input name="title" maxlength="180" required></label>
    <label>Target route<select name="route_id" required><?php foreach ($routes as $route): ?><option value="<?= (int) $route['id'] ?>"><?= e($route['route_name']) ?></option><?php endforeach; ?></select></label>
    <label>Audio duration (seconds)<input type="number" name="duration" min="1" max="300" required></label>
    <label>Audio file <span class="field-hint">MP3, M4A, WAV, OGG, WebM or AAC · up to 20 MB</span><input type="file" name="audio_file" accept="audio/*" required></label>
    <div class="span-two"><button class="button button-primary" type="submit">Create route-targeted campaign</button></div>
</form></section><?php endif; ?>
<section class="panel" style="padding:24px"><div class="section-head"><div><div class="eyebrow">YOUR CAMPAIGNS</div><h2>Campaign routing</h2></div><span class="count-pill"><?= count($campaigns) ?> campaigns</span></div>
<div class="table-scroll"><table class="data-table"><thead><tr><th>Campaign</th><th>Status</th><th>Impressions</th><th>Target route</th><th>Update</th></tr></thead><tbody>
<?php if (!$campaigns): ?><tr><td class="table-empty" colspan="5">No paid campaigns have been created yet.</td></tr><?php endif; ?>
<?php foreach ($campaigns as $campaign): ?><tr><td><strong><?= e($campaign['title']) ?></strong></td><td><span class="status-badge <?= e($campaign['status']) ?>"><?= e(ucfirst($campaign['status'])) ?></span></td><td><?= number_format((int) $campaign['impressions_count']) ?></td><td><?= e($campaign['route_names'] ?: 'Not targeted') ?></td><td><?php if ($routes): ?><form method="post" style="display:flex;gap:6px;align-items:center"><?= csrf_field() ?><input type="hidden" name="action" value="retarget"><input type="hidden" name="ad_id" value="<?= (int) $campaign['id'] ?>"><select name="route_id" aria-label="Target route for <?= e($campaign['title']) ?>"><?php foreach ($routes as $route): ?><option value="<?= (int) $route['id'] ?>"><?= e($route['route_name']) ?></option><?php endforeach; ?></select><button class="button button-outline" type="submit">Save</button></form><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div></section></main></body></html>
