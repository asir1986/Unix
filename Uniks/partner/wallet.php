<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('audio_partner');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_FLOAT);
    try {
        if ($amount === false || $amount <= 0) {
            throw new DomainException('Enter a valid withdrawal amount.');
        }
        $pdo->beginTransaction();
        $walletQuery = $pdo->prepare('SELECT id, available_balance FROM wallets WHERE user_id = ? FOR UPDATE');
        $walletQuery->execute([$user['id']]);
        $wallet = $walletQuery->fetch();
        if (!$wallet || $amount > (float) $wallet['available_balance']) {
            throw new DomainException('The requested amount exceeds your available balance.');
        }
        $pdo->prepare('UPDATE wallets SET available_balance = available_balance - ?, pending_payout = pending_payout + ? WHERE id = ?')
            ->execute([$amount, $amount, $wallet['id']]);
        $pdo->prepare("INSERT INTO transactions (wallet_id, amount, type, description, status) VALUES (?, ?, 'withdrawal', ?, 'pending')")
            ->execute([$wallet['id'], $amount, 'Withdrawal request ' . date('Y-m-d H:i')]);
        $pdo->commit();
        flash('success', 'Withdrawal request submitted. It will appear as pending until processed.');
        redirect('/partner/wallet.php');
    } catch (DomainException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('error', $exception->getMessage());
        redirect('/partner/wallet.php');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Withdrawal request failed: ' . $exception->getMessage());
        flash('error', 'We could not submit your request. Please try again.');
        redirect('/partner/wallet.php');
    }
}

$walletQuery = $pdo->prepare('SELECT id, total_earned, available_balance, pending_payout FROM wallets WHERE user_id = ?');
$walletQuery->execute([$user['id']]);
$wallet = $walletQuery->fetch() ?: ['id' => 0, 'total_earned' => 0, 'available_balance' => 0, 'pending_payout' => 0];
$transactionsQuery = $pdo->prepare("
    SELECT amount, type, description, status, created_at
    FROM transactions
    WHERE wallet_id = ?
    UNION ALL
    SELECT 0.00 AS amount, 'platform_promo' AS type, CONCAT('Uniks Default Ad: ', a.title) AS description,
        'completed' AS status, pl.played_at AS created_at
    FROM playback_logs pl
    JOIN ads a ON a.id = pl.ad_id
    WHERE pl.partner_id = ? AND pl.ad_type = 'default_uniks'
    ORDER BY created_at DESC
    LIMIT 50
");
$transactionsQuery->execute([$wallet['id'], $user['id']]);
$transactions = $transactionsQuery->fetchAll();
$campaignsQuery = $pdo->prepare("SELECT COUNT(*) FROM playback_logs WHERE partner_id = ? AND ad_type = 'campaign'");
$campaignsQuery->execute([$user['id']]);
$campaignCount = (int) $campaignsQuery->fetchColumn();
render_header('Wallet', 'wallet');
?>
<section class="welcome-row page-title-row"><div><div class="eyebrow">YOUR REVENUE</div><h1>Wallet &amp; <span>earnings.</span></h1><p class="muted">A clear view of your paid campaign ad revenue and payouts.</p></div></section>
<section class="wallet-summary">
    <article class="balance-card"><div class="metric-heading"><span>Available balance</span><span class="metric-icon white">＄</span></div><div class="balance-number"><?= money((float) $wallet['available_balance']) ?></div><div class="balance-foot">Ready for your next payout</div><form method="post" class="withdraw-row"><?= csrf_field() ?><label class="sr-only" for="withdraw-amount">Withdrawal amount</label><input id="withdraw-amount" type="number" name="amount" min="0.01" max="<?= e((string) $wallet['available_balance']) ?>" step="0.01" placeholder="Amount" required><button class="button button-light" type="submit">Request payout →</button></form></article>
    <article class="metric-card wallet-stat"><div class="metric-heading"><span>Total earnings</span><span class="metric-icon orange">↗</span></div><div class="metric-value"><?= money((float) $wallet['total_earned']) ?></div><div class="metric-foot">Lifetime paid ad earnings</div></article>
    <article class="metric-card wallet-stat"><div class="metric-heading"><span>Pending payout</span><span class="metric-icon violet">◷</span></div><div class="metric-value"><?= money((float) $wallet['pending_payout']) ?></div><div class="metric-foot">Awaiting payout processing</div></article>
</section>
<section class="panel ledger-panel">
    <div class="section-head"><div><div class="eyebrow">TRANSACTION HISTORY</div><h2>Earnings ledger</h2></div><span class="count-pill"><?= $campaignCount ?> paid ad<?= $campaignCount === 1 ? '' : 's' ?> credited</span></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Activity</th><th>Date</th><th>Type</th><th>Status</th><th class="align-right">Amount</th></tr></thead><tbody>
    <?php if (!$transactions): ?><tr><td class="table-empty" colspan="5">No transactions yet. Paid campaign ad earnings will show here.</td></tr><?php endif; ?>
    <?php foreach ($transactions as $transaction): ?>
        <?php $isAd = $transaction['type'] === 'ad_earning'; $isPromo = $transaction['type'] === 'platform_promo'; ?>
        <tr><td><span class="ledger-icon <?= $isAd ? 'ledger-earning' : 'ledger-payout' ?>"><?= $isAd ? '♫' : ($isPromo ? '◈' : '↗') ?></span><strong><?= e($transaction['description']) ?></strong></td><td><?= e(date('M j, Y', strtotime($transaction['created_at']))) ?></td><td><span class="type-badge"><?= $isAd ? 'Paid campaign ad' : ($isPromo ? 'Uniks platform promo' : 'Withdrawal') ?></span></td><td><span class="status-badge <?= e($transaction['status']) ?>"><?= e(ucfirst($transaction['status'])) ?></span></td><td class="align-right amount <?= $isAd ? 'positive' : '' ?>"><?= $isAd ? '+' : ($isPromo ? '' : '−') ?><?= money((float) $transaction['amount']) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <div class="ledger-note"><span>ⓘ</span> Uniks Default Ads are platform promotions and do not generate partner credits.</div>
</section>
<?php render_footer(); ?>
