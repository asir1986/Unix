<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('audio_partner');
$query = $pdo->prepare("SELECT id, title, artist, file_path, cover_image, duration, plays_count FROM tracks WHERE (partner_id = ? OR partner_id IS NULL) AND status = 'active' ORDER BY id ASC");
$query->execute([$user['id']]);
$tracks = $query->fetchAll();
$earningsQuery = $pdo->prepare("SELECT COALESCE(SUM(t.amount), 0) FROM transactions t JOIN wallets w ON w.id = t.wallet_id WHERE w.user_id = ? AND t.type = 'ad_earning' AND t.created_at >= CURDATE()");
$earningsQuery->execute([$user['id']]);
$todayEarned = (float) $earningsQuery->fetchColumn();
$slotsQuery = $pdo->prepare('SELECT COUNT(*) FROM playback_logs WHERE partner_id = ? AND played_at >= CURDATE()');
$slotsQuery->execute([$user['id']]);
$adSlotsToday = (int) $slotsQuery->fetchColumn();
$interval = max(1, (int) setting($pdo, 'ad_interval_seconds', '120'));
$deviceQuery = $pdo->prepare('SELECT audio_output_device_id, device_name, assigned_at FROM partner_devices WHERE partner_id = ? LIMIT 1');
$deviceQuery->execute([$user['id']]);
$assignedDevice = $deviceQuery->fetch() ?: null;
$routes = $pdo->query("SELECT id, route_name FROM routes WHERE status = 'active' ORDER BY route_name")->fetchAll();
$selectedRouteQuery = $pdo->prepare('SELECT r.id, r.route_name FROM partner_routes pr JOIN routes r ON r.id = pr.route_id WHERE pr.partner_id = ? AND r.status = \'active\'');
$selectedRouteQuery->execute([$user['id']]);
$selectedRoute = $selectedRouteQuery->fetch() ?: null;
render_header('Home', 'home');
?>
<section class="welcome-row">
    <div><div class="eyebrow">YOUR HOME</div><h1>Welcome to your <span>music player.</span></h1><p class="muted">Follow the two quick setup steps, then choose a song and press play.</p></div>
    <div class="date-chip"><span class="date-icon">◷</span><span><strong><?= date('l, M j') ?></strong><small>Local time</small></span></div>
</section>
<section class="metrics-grid">
    <article class="metric-card"><div class="metric-heading"><span>Money earned today</span><span class="metric-icon orange">＄</span></div><div class="metric-value"><?= money($todayEarned) ?></div><div class="metric-foot">Earnings from today's ads</div><div class="sparkline"><i style="height:34%"></i><i style="height:46%"></i><i style="height:39%"></i><i style="height:60%"></i><i style="height:53%"></i><i style="height:72%"></i><i style="height:66%"></i><i style="height:94%"></i></div></article>
    <article class="metric-card"><div class="metric-heading"><span>Ads played today</span><span class="metric-icon violet">♫</span></div><div class="metric-value"><?= number_format($adSlotsToday) ?></div><div class="metric-foot">Ads played in your space</div><div class="metric-mini-bar"><i style="width:72%"></i></div></article>
    <article class="metric-card cadence-card"><div class="metric-heading"><span>Music schedule</span><span class="metric-icon green">◷</span></div><div class="metric-value cadence-value">Every <?= $interval ?> seconds</div><div class="metric-foot">A short ad plays, then music continues</div><div class="cadence-wave">〰 〰 〰 〰 〰</div></article>
</section>
<section class="panel setup-panel">
    <div class="section-head"><div><div class="eyebrow">QUICK SETUP</div><h2>Get your music ready</h2><p class="muted">Do these two steps once. Then press play on any song.</p></div><span class="count-pill">2 easy steps</span></div>
    <div class="setup-grid">
        <article class="setup-card">
            <div class="setup-card-heading"><span class="setup-step">1</span><div><strong>Choose where music plays</strong><small>Use a connected speaker or this device.</small></div></div>
            <div class="speaker-card"><div class="speaker-visual"><span>◉</span><i></i><i></i><i></i></div><div><strong id="speaker-name"><?= e($assignedDevice ? ($assignedDevice['device_name'] ?: 'Your saved speaker') : 'Speaker setup needed') ?></strong><span id="speaker-location"><?= $assignedDevice ? 'Checking your saved speaker…' : 'We will use your device’s normal speaker if needed.' ?></span></div></div>
            <button class="button button-primary full-button" type="button" id="speaker-connect"><?= $assignedDevice ? 'Check my speaker' : 'Set up my speaker' ?></button>
            <button class="button button-outline full-button setup-secondary-action" type="button" id="speaker-default" hidden>Use this device’s speaker</button>
            <p class="setup-hint">If your speaker is not listed, connect it in your phone or computer’s sound settings first.</p>
        </article>
        <article class="setup-card">
            <div class="setup-card-heading"><span class="setup-step">2</span><div><strong>Choose your work route</strong><small>We check now, every 5 minutes, and before ads.</small></div></div>
            <form id="route-form" class="setup-route-form">
                <label for="route-select">Your route</label>
                <select id="route-select" <?= !$routes ? 'disabled' : '' ?>>
                    <?php if (!$routes): ?><option value="">No routes are ready yet</option><?php endif; ?>
                    <?php foreach ($routes as $route): ?><option value="<?= (int) $route['id'] ?>" <?= $selectedRoute && (int) $selectedRoute['id'] === (int) $route['id'] ? 'selected' : '' ?>><?= e($route['route_name']) ?></option><?php endforeach; ?>
                </select>
                <button class="button button-outline full-button" type="submit" <?= !$routes ? 'disabled' : '' ?>>Save my route</button>
            </form>
            <p id="route-status" class="setup-hint" role="status"><?= $selectedRoute ? 'Next, tap “Check my location” and allow access.' : 'Choose a route first. If none are listed, please contact your manager.' ?></p>
            <button class="button button-primary full-button" type="button" id="gps-start" <?= !$selectedRoute ? 'disabled' : '' ?>>Check my location</button>
        </article>
    </div>
    <p class="setup-ready-note">When both steps are ready, choose a song below and tap its play button.</p>
</section>
<section class="panel music-panel partner-library-panel">
    <div class="section-head"><div><div class="eyebrow">YOUR MUSIC</div><h2>Pick a song to play</h2><p class="muted">Tap the play button beside any song.</p></div><span class="count-pill"><?= count($tracks) ?> songs</span></div>
    <div class="library-tools"><label class="search-box"><span>⌕</span><input id="track-search" type="search" placeholder="Find a song" aria-label="Find a song"></label><label class="select-wrap"><select id="track-filter" aria-label="Filter songs"><option value="all">All songs</option><option value="playing">Playing now</option></select></label></div>
    <?php if (!$tracks): ?>
        <div class="empty-state"><div>♫</div><strong>No songs yet</strong><p>Your approved songs will appear here. Ask your manager if you expected to see music.</p></div>
    <?php else: ?>
        <div class="track-list" id="track-list">
            <?php foreach ($tracks as $index => $track): ?>
                <article class="track-row" data-track data-title="<?= e(strtolower($track['title'] . ' ' . $track['artist'])) ?>" data-index="<?= (int) $index ?>">
                    <div class="track-art art-<?= $index % 4 ?>"><?= $index % 2 === 0 ? '♫' : '◌' ?></div>
                    <div class="track-details"><strong><?= e($track['title']) ?></strong><span><?= e($track['artist']) ?></span></div>
                    <span class="track-duration"><?= (int)$track['duration'] > 0 ? gmdate('i:s', (int)$track['duration']) : '—' ?></span>
                    <span class="track-plays"><?= number_format((int) $track['plays_count']) ?> plays</span>
                    <button class="track-play" type="button" data-play-track="<?= (int) $index ?>" aria-label="Play <?= e($track['title']) ?>">▶</button>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<script>window.ECHO_DEVICE = <?= json_encode(['id' => $assignedDevice['audio_output_device_id'] ?? null, 'name' => $assignedDevice['device_name'] ?? null, 'defaultId' => 'default:' . (int) $user['id']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>; window.ECHO_ROUTE = <?= json_encode(['id' => $selectedRoute ? (int) $selectedRoute['id'] : null, 'name' => $selectedRoute['route_name'] ?? null], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>; window.ECHO_GATE = {deviceReady:false, routeReady:false}; window.ECHO_TRACKS = <?= json_encode(array_map(static function (array $track): array {
    return ['id' => (int) $track['id'], 'title' => $track['title'], 'artist' => $track['artist'], 'src' => app_url('api/stream_track.php?id=' . (int) $track['id']), 'duration' => (int) $track['duration']];
}, $tracks), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>; window.ECHO_SETTINGS = {adInterval: <?= $interval ?>};</script>
<?php render_footer(true); ?>
