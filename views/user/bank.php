<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$uid = (int)$_SESSION['auth_id'];
$agentId = (int)$_SESSION['agent_id'];
$msg = ''; $err = '';

$uRow = $pdo->prepare("SELECT email FROM users WHERE id = ?");
$uRow->execute([$uid]);
$userEmail = (string)$uRow->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'send_otp') {
        $otp = (string)random_int(100000, 999999);
        $pdo->prepare("INSERT INTO email_otps (user_id, email, otp_hash, purpose, expires_at) VALUES (?, ?, ?, 'bank_update', datetime('now', '+10 minutes'))")
            ->execute([$uid, $userEmail, password_hash($otp, PASSWORD_BCRYPT)]);
        @mail($userEmail, 'SMS MONSTER Bank Verification OTP', "Your verification OTP is: {$otp} (Valid 10 minutes)");
        $msg = "Verification OTP sent to {$userEmail}.";
    }

    if ($action === 'save_bank' || $action === 'edit_bank') {
        $methodId = (int)($_POST['payment_method_id'] ?? 0);
        $otpCode  = trim($_POST['email_otp'] ?? '');
        $accId    = (int)($_POST['payment_account_id'] ?? 0);

        $oStmt = $pdo->prepare("SELECT id, otp_hash FROM email_otps WHERE user_id=? AND purpose='bank_update' AND used_at IS NULL AND expires_at > CURRENT_TIMESTAMP ORDER BY id DESC LIMIT 1");
        $oStmt->execute([$uid]);
        $otpRow = $oStmt->fetch();

        $methodRow = null;
        if ($methodId > 0) {
            $mStmt = $pdo->prepare("SELECT * FROM payment_methods WHERE id = ? AND status = 'active' LIMIT 1");
            $mStmt->execute([$methodId]);
            $methodRow = $mStmt->fetch() ?: null;
        }
        $collected = $methodRow ? PaymentFields::collect($methodRow, $_POST) : ['ok' => false, 'error' => 'Select Payment Method and enter account details.'];

        if (!$otpRow || !password_verify($otpCode, $otpRow['otp_hash'])) {
            $err = 'Invalid or expired Email OTP.';
        } elseif (!$collected['ok']) {
            $err = $collected['error'];
        } else {
            $details = $collected['summary'];
            $detailsJson = json_encode($collected['values'], JSON_UNESCAPED_UNICODE);
            $pdo->prepare("UPDATE email_otps SET used_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$otpRow['id']]);
            try {
                if ($action === 'edit_bank' && $accId > 0) {
                    $pdo->prepare("UPDATE user_payment_accounts SET payment_method_id=?, account_details=?, payment_details=?, is_verified=1 WHERE id=? AND user_id=?")
                        ->execute([$methodId, $details, $detailsJson, $accId, $uid]);
                    $msg = 'Payment account updated and verified.';
                } else {
                    $pdo->prepare("INSERT INTO user_payment_accounts (user_id, payment_method_id, account_details, payment_details, is_verified) VALUES (?, ?, ?, ?, 1)")
                        ->execute([$uid, $methodId, $details, $detailsJson]);
                    $msg = 'Payment account verified and saved.';
                }
            } catch (Throwable $e) {
                // Older database without payment_details: save summary only.
                if ($action === 'edit_bank' && $accId > 0) {
                    $pdo->prepare("UPDATE user_payment_accounts SET payment_method_id=?, account_details=?, is_verified=1 WHERE id=? AND user_id=?")
                        ->execute([$methodId, $details, $accId, $uid]);
                    $msg = 'Payment account updated and verified.';
                } else {
                    $pdo->prepare("INSERT INTO user_payment_accounts (user_id, payment_method_id, account_details, is_verified) VALUES (?, ?, ?, 1)")
                        ->execute([$uid, $methodId, $details]);
                    $msg = 'Payment account verified and saved.';
                }
            }
        }
    }

    if ($action === 'request_payout') {
        $accId = (int)($_POST['payment_account_id'] ?? 0);
        $amount = round((float)($_POST['amount'] ?? 0), 6);

        // Minimum withdrawal set by this user's Agent.
        $minUserWithdrawal = 0.0;
        try {
            $minStmt = $pdo->prepare("SELECT min_user_withdrawal FROM agents WHERE id = ? LIMIT 1");
            $minStmt->execute([$agentId]);
            $minUserWithdrawal = (float)$minStmt->fetchColumn();
        } catch (Throwable $e) {
            $minUserWithdrawal = 0.0;
        }

        try {
            Database::beginImmediate($pdo);
            $b = $pdo->prepare("SELECT available_balance FROM user_balances WHERE user_id = ?");
            $b->execute([$uid]);
            $avail = (float)$b->fetchColumn();

            if ($amount <= 0 || $amount > $avail) {
                Database::rollBackTx($pdo);
                $err = 'Insufficient available balance.';
            } elseif ($minUserWithdrawal > 0 && $amount < $minUserWithdrawal) {
                Database::rollBackTx($pdo);
                $err = 'Minimum withdrawal amount set by your Agent is $' . number_format($minUserWithdrawal, 4) . '. You cannot withdraw below this amount.';
            } else {
                $smsCount = (int)$pdo->query("SELECT COUNT(*) FROM billing_events WHERE user_id = {$uid} AND strftime('%Y-%m', billed_at) = strftime('%Y-%m', 'now')")->fetchColumn();
                $period = gmdate('F Y');
                // Snapshot the account's payment details onto the request.
                $detailsJson = null;
                try {
                    $accStmt = $pdo->prepare("SELECT payment_details FROM user_payment_accounts WHERE id = ? AND user_id = ? LIMIT 1");
                    $accStmt->execute([$accId, $uid]);
                    $detailsJson = $accStmt->fetchColumn() ?: null;
                } catch (Throwable $e) {
                    $detailsJson = null;
                }
                $pdo->prepare("UPDATE user_balances SET available_balance = available_balance - ?, pending_withdrawal = pending_withdrawal + ? WHERE user_id = ?")
                    ->execute([$amount, $amount, $uid]);
                try {
                    $pdo->prepare("INSERT INTO payment_requests (user_id, agent_id, payment_account_id, payment_details, billing_period, total_sms, amount, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')")
                        ->execute([$uid, $agentId, $accId, $detailsJson, $period, $smsCount, $amount]);
                } catch (Throwable $e) {
                    $pdo->prepare("INSERT INTO payment_requests (user_id, agent_id, payment_account_id, billing_period, total_sms, amount, status) VALUES (?, ?, ?, ?, ?, ?, 'pending')")
                        ->execute([$uid, $agentId, $accId, $period, $smsCount, $amount]);
                }
                Database::commitTx($pdo);
                $msg = 'Payment request submitted to your Agent.';
            }
        } catch (Throwable $e) {
            if (Database::inTx()) Database::rollBackTx($pdo);
            $err = 'Could not submit payment request.';
        }
    }
}

$bs = $pdo->prepare("SELECT * FROM user_balances WHERE user_id = ?"); $bs->execute([$uid]);
$bal = $bs->fetch() ?: ['available_balance'=>0,'pending_withdrawal'=>0,'total_paid'=>0];
$ms = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(user_rate),0) AS earn FROM billing_events WHERE user_id = ? AND strftime('%Y-%m', billed_at) = strftime('%Y-%m', 'now')"); $ms->execute([$uid]);
$monthStats = $ms->fetch();

// Earnings broken down by currency (CLI Ranges may pay in different currencies).
$earnByCurrency = '';
try {
    $ec = $pdo->prepare("SELECT COALESCE(currency_symbol, '$') AS sym, COALESCE(SUM(user_rate),0) AS total FROM billing_events WHERE user_id = ? GROUP BY sym ORDER BY sym ASC");
    $ec->execute([$uid]);
    $parts = [];
    foreach ($ec->fetchAll() as $row) {
        if ((float)$row['total'] != 0.0) { $parts[] = $row['sym'] . number_format((float)$row['total'], 4); }
    }
    $earnByCurrency = $parts ? implode(' · ', $parts) : '';
} catch (Throwable $e) {
    $earnByCurrency = '';
}
$methods = $pdo->query("SELECT * FROM payment_methods WHERE status='active'")->fetchAll();
$as = $pdo->prepare("SELECT upa.*, pm.name AS method_name FROM user_payment_accounts upa JOIN payment_methods pm ON pm.id=upa.payment_method_id WHERE upa.user_id=? ORDER BY upa.id DESC"); $as->execute([$uid]);
$accounts = $as->fetchAll();
$lp = $pdo->prepare("SELECT pr.amount, pr.processed_at, pr.status FROM payment_requests pr WHERE pr.user_id=? AND pr.status='approved' ORDER BY pr.processed_at DESC LIMIT 1"); $lp->execute([$uid]);
$lastPayment = $lp->fetch();
$editAcc = null;
foreach ($accounts as $a) { if ((int)$a['id'] === (int)($_GET['edit_account'] ?? 0)) { $editAcc = $a; } }
$editValues = [];
if ($editAcc && !empty($editAcc['payment_details'])) {
    $decoded = json_decode((string)$editAcc['payment_details'], true);
    if (is_array($decoded)) { $editValues = $decoded; }
}
$minUserWithdrawal = 0.0;
try {
    $minStmt = $pdo->prepare("SELECT min_user_withdrawal FROM agents WHERE id = ? LIMIT 1");
    $minStmt->execute([$agentId]);
    $minUserWithdrawal = (float)$minStmt->fetchColumn();
} catch (Throwable $e) {
    $minUserWithdrawal = 0.0;
}
$csrf = Security::csrfToken();

renderUserHeader('Bank & Earnings', 'bank');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:16px;">
  <div class="card" style="margin:0;"><small style="color:var(--muted)">Month OTP</small><div style="font-size:20px;font-weight:800;color:var(--cyan)"><?= (int)$monthStats['cnt'] ?></div></div>
  <div class="card" style="margin:0;"><small style="color:var(--muted)">Month Earnings</small><div style="font-size:20px;font-weight:800;color:var(--cyan)">$<?= number_format((float)$monthStats['earn'], 4) ?></div><?php if ($earnByCurrency !== ''): ?><small style="color:var(--muted)">All-time by currency: <?= Security::e($earnByCurrency) ?></small><?php endif; ?></div>
  <div class="card" style="margin:0;"><small style="color:var(--muted)">Available</small><div style="font-size:20px;font-weight:800;color:#34d399">$<?= number_format((float)$bal['available_balance'], 4) ?></div></div>
  <div class="card" style="margin:0;"><small style="color:var(--muted)">Pending</small><div style="font-size:20px;font-weight:800;color:#fbbf24">$<?= number_format((float)$bal['pending_withdrawal'], 4) ?></div></div>
  <div class="card" style="margin:0;"><small style="color:var(--muted)">Last Payment</small><div style="font-size:20px;font-weight:800;color:var(--cyan)"><?= $lastPayment ? '$' . number_format((float)$lastPayment['amount'], 4) : 'None' ?></div><?php if ($lastPayment): ?><small style="color:var(--muted)"><?= Security::e($lastPayment['processed_at'] ?? '') ?> UTC</small><?php endif; ?></div>
</div>
<?php if ($accounts): ?><div class="card"><h3 style="margin-bottom:10px;">My Payment Accounts</h3><?php foreach ($accounts as $a): ?><div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:8px;"><span><?= Security::e($a['method_name']) ?> — <?= Security::e($a['account_details']) ?></span><a class="btn-sm" href="?edit_account=<?= (int)$a['id'] ?>">Edit</a></div><?php endforeach; ?></div><?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:12px;"><?= $editAcc ? 'Edit Payment Account (Email OTP Required)' : 'Add Payment Account (Email OTP Required)' ?></h3>
  <form method="POST" style="margin-bottom:12px;">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="send_otp">
    <button class="btn-sm" type="submit">1. Send Verification OTP to <?= Security::e($userEmail) ?></button>
  </form>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="<?= $editAcc ? 'edit_bank' : 'save_bank' ?>">
    <?php if ($editAcc): ?><input type="hidden" name="payment_account_id" value="<?= (int)$editAcc['id'] ?>"><?php endif; ?>
    <div style="margin-bottom:10px;">
      <label>Payment Method</label>
      <select name="payment_method_id" id="bankMethodSelect" required>
        <?php foreach ($methods as $m): ?><option value="<?= $m['id'] ?>" <?= $editAcc && (int)$editAcc['payment_method_id'] === (int)$m['id'] ? 'selected' : '' ?>><?= Security::e($m['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div id="bankMethodFields"></div>
    <div style="margin-bottom:12px;"><label>Email OTP Code</label><input name="email_otp" placeholder="6-digit OTP" required></div>
    <button class="btn-get">Verify & Save Account</button>
  </form>
</div>

<?php if (!empty($accounts)): ?>
<div class="card">
  <h3 style="margin-bottom:12px;">Request Payment</h3>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="request_payout">
    <div style="margin-bottom:10px;">
      <label>Select Account</label>
      <select name="payment_account_id" required>
        <?php foreach ($accounts as $a): ?>
          <option value="<?= $a['id'] ?>"><?= Security::e($a['method_name']) ?> — <?= Security::e($a['account_details']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div style="margin-bottom:12px;"><label>Amount ($)<?= $minUserWithdrawal > 0 ? ' — minimum $' . number_format($minUserWithdrawal, 4) . ' set by your Agent' : '' ?></label><input type="number" step="0.0001" name="amount" max="<?= (float)$bal['available_balance'] ?>" <?= $minUserWithdrawal > 0 ? 'min="' . number_format($minUserWithdrawal, 4, '.', '') . '"' : '' ?> required></div>
    <button class="btn-get">Submit Payment Request</button>
  </form>
</div>
<?php endif; ?>
<script>
window.METHOD_FIELDS = <?= PaymentFields::fieldsMapJson($methods) ?>;
window.PF_VALUES = <?= json_encode($editValues, JSON_UNESCAPED_UNICODE) ?>;
</script>
<?= PaymentFields::renderJs('bankMethodSelect', 'bankMethodFields') ?>
<?php renderUserFooter(); ?>