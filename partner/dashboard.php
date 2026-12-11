<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('audio_partner');
$query = $pdo->prepare("SELECT id, title, artist, file_path, cover_image, duration, plays_count FROM tracks WHERE partner_id = ? AND status = 'active' ORDER BY id ASC");
$query->execute([$user['id']]);
$tracks = $query->fetchAll();
$earningsQuery = $pdo->prepare("SELECT COALESCE(SUM(t.amount), 0) FROM transactions t JOIN wallets w ON w.id = t.wallet_id WHERE w.user_id = ? AND t.type = 'ad_earning' AND t.created_at >= CURDATE()");
$earningsQuery->execute([$user['id']]);
$todayEarned = (float) $earningsQuery->fetchColumn();
$slotsQuery = $pdo->prepare('SELECT COUNT(*) FROM playback_logs WHERE partner_id = ? AND played_at >= CURDATE()');
$slotsQuery->execute([$user['id']]);
$adSlotsToday = (int) $slotsQuery->fetchColumn();
$interval = max(1, (int) setting($pdo, 'ad_interval_seconds', '120'));
render_header('Home', 'home');
?>
<section class="welcome-row">
    <div><div class="eyebrow">PARTNER OVERVIEW</div><h1>Good sound, <span>good business.</span></h1><p class="muted">Your spaces are sounding great. Here’s what’s happening today.</p></div>
    <div class="date-chip"><span class="date-icon">◷</span><span><strong><?= date('l, M j') ?></strong><small>Local time</small></span></div>
</section>
<section class="metrics-grid">
    <article class="metric-card"><div class="metric-heading"><span>Today's ad earnings</span><span class="metric-icon orange">＄</span></div><div class="metric-value"><?= money($todayEarned) ?></div><div class="metric-foot"><span class="metric-positive">↗</span> Paid campaign ads credited today</div><div class="sparkline"><i style="height:34%"></i><i style="height:46%"></i><i style="height:39%"></i><i style="height:60%"></i><i style="height:53%"></i><i style="height:72%"></i><i style="height:66%"></i><i style="height:94%"></i></div></article>
    <article class="metric-card"><div class="metric-heading"><span>Ad slots completed</span><span class="metric-icon violet">♫</span></div><div class="metric-value"><?= number_format($adSlotsToday) ?></div><div class="metric-foot"><span class="metric-positive">●</span> Your completed ad impressions today</div><div class="metric-mini-bar"><i style="width:72%"></i></div></article>
    <article class="metric-card cadence-card"><div class="metric-heading"><span>Ad cadence rule</span><span class="metric-icon green">◷</span></div><div class="metric-value cadence-value">Every <?= $interval ?> sec</div><div class="metric-foot"><span class="metric-positive">●</span> Then the next track starts automatically</div><div class="cadence-wave">〰 〰 〰 〰 〰</div></article>
</section>
<section class="content-grid">
    <div class="panel music-panel">
        <div class="section-head"><div><div class="eyebrow">YOUR LIBRARY</div><h2>Available music</h2></div><span class="count-pill"><?= count($tracks) ?> tracks</span></div>
        <div class="library-tools"><label class="search-box"><span>⌕</span><input id="track-search" type="search" placeholder="Search music" aria-label="Search music"></label><label class="select-wrap"><select id="track-filter" aria-label="Filter tracks"><option value="all">All tracks</option><option value="playing">Now playing</option></select></label></div>
        <?php if (!$tracks): ?>
            <div class="empty-state"><div>♫</div><strong>No music in your library yet</strong><p>Active tracks you own will appear here when they’re ready to stream.</p></div>
        <?php else: ?>
            <div class="track-list" id="track-list">
                <?php foreach ($tracks as $index => $track): ?>
                    <article class="track-row" data-track data-title="<?= e(strtolower($track['title'] . ' ' . $track['artist'])) ?>" data-index="<?= (int) $index ?>">
                        <div class="track-art art-<?= $index % 4 ?>"><?= $index % 2 === 0 ? '♫' : '◌' ?></div>
                        <div class="track-details"><strong><?= e($track['title']) ?></strong><span><?= e($track['artist']) ?></span></div>
                        <span class="track-duration"><?= gmdate('i:s', (int) $track['duration']) ?></span>
                        <span class="track-plays"><?= number_format((int) $track['plays_count']) ?> plays</span>
                        <button class="track-play" type="button" data-play-track="<?= (int) $index ?>" aria-label="Play <?= e($track['title']) ?>">▶</button>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <aside class="panel side-info">
        <div class="section-head"><div><div class="eyebrow">OUTPUT</div><h2>Your speaker</h2></div><span class="status-dot"></span></div>
        <div class="speaker-card"><div class="speaker-visual"><span>◉</span><i></i><i></i><i></i></div><div><strong id="speaker-name">Audio device status</strong><span id="speaker-location">Use your browser’s audio output</span></div></div>
        <button class="button button-outline full-button" type="button" id="speaker-connect">Connect Bluetooth speaker <span>↗</span></button>
        <div class="info-divider"></div>
        <div class="rule-heading"><span class="metric-icon orange">↻</span><div><strong>How ad breaks work</strong><span>Simple, predictable, fair.</span></div></div>
        <ul class="rule-list"><li><span>01</span>Ads are triggered by active play time</li><li><span>02</span>After the ad, the next track starts</li><li><span>03</span>Every 3rd ad is a Uniks platform promo</li></ul>
        <a class="text-link" href="<?= e(app_url('partner/wallet.php')) ?>">View your earnings <span>→</span></a>
    </aside>
</section>
<script>window.ECHO_TRACKS = <?= json_encode(array_map(static function (array $track): array {
    return ['id' => (int) $track['id'], 'title' => $track['title'], 'artist' => $track['artist'], 'src' => $track['file_path'], 'duration' => (int) $track['duration']];
}, $tracks), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>; window.ECHO_SETTINGS = {adInterval: <?= $interval ?>};</script>
<?php render_footer(true); ?>
