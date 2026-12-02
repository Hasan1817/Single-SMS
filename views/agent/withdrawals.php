<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$agentId = (int)$_SESSION['auth_id'];
$msg = '';
$err = '';

$tableReady = true;
try {
    $pdo->query("SELECT 1 FROM agent_payment_requests LIMIT 1");
} catch (Throwable $e) {
    $tableReady = false;
    $err = 'Withdrawals are not available yet. Please ask the Super Admin to re-import database/database.sql once.';
}

// Balance per currency: earned (agent margin from billing) minus approved
// withdrawals minus pending requests.
$balances = [];
if ($tableReady) {
    try {
        $earned = $pdo->prepare("SELECT COALESCE(currency_symbol, '$') AS sym, COALESCE(SUM(agent_margin), 0) AS total FROM billing_events WHERE agent_id = ? GROUP BY sym");
        $earned->execute([$agentId]);
        foreach ($earned->fetchAll() as $row) {
            $balances[$row['sym']] = ['earned' => (float)$row['total'], 'approved' => 0.0, 'pending' => 0.0];
        }
    } catch (Throwable $e) {
        // Older billing_events without the currency column: single $ balance.
        $st = $pdo->prepare("SELECT COALESCE(SUM(agent_margin), 0) FROM billing_events WHERE agent_id = ?");
        $st->execute([$agentId]);
        $balances['$'] = ['earned' => (float)$st->fetchColumn(), 'approved' => 0.0, 'pending' => 0.0];
    }
    $wd = $pdo->prepare("SELECT currency_symbol AS sym, status, COALESCE(SUM(amount), 0) AS total FROM agent_payment_requests WHERE agent_id = ? AND status IN ('approved', 'pending') GROUP BY sym, status");
    $wd->execute([$agentId]);
    foreach ($wd->fetchAll() as $row) {
        $sym = $row['sym'];
        if (!isset($balances[$sym])) { $balances[$sym] = ['earned' => 0.0, 'approved' => 0.0, 'pending' => 0.0]; }
        $balances[$sym][$row['status']] = (float)$row['total'];
    }
    foreach ($balances as $sym => $b) {
        $balances[$sym]['available'] = round($b['earned'] - $b['approved'] - $b['pending'], 6);
    }
}

if ($tableReady && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCsrf($_POST['_csrf'] ?? '')) {
        $err = 'Invalid security token.';
    } else {
        $symbol  = trim($_POST['currency_symbol'] ?? '$');
        $amount  = (float)($_POST['amount'] ?? 0);
        $method  = trim($_POST['payment_method'] ?? '');
        $details = trim($_POST['account_details'] ?? '');
        $available = $balances[$symbol]['available'] ?? 0.0;

        if ($amount <= 0) {
            $err = 'Enter a valid withdrawal amount.';
        } elseif ($method === '' || $details === '') {
            $err = 'Payment method and account details are required.';
        } elseif ($amount > $available) {
            $err = "Amount is higher than your available balance ({$symbol}" . number_format($available, 4) . ') in this currency.';
        } else {
            $pdo->prepare("INSERT INTO agent_payment_requests (agent_id, amount, currency_symbol, payment_method, account_details) VALUES (?, ?, ?, ?, ?)")
                ->execute([$agentId, $amount, $symbol, $method, $details]);
            $msg = 'Withdrawal request submitted. The Super Admin will review it.';
            // Refresh balances after the new pending request.
            $balances[$symbol]['pending'] += $amount;
            $balances[$symbol]['available'] = round($balances[$symbol]['available'] - $amount, 6);
        }
    }
}

$methods = [];
$requests = [];
if ($tableReady) {
    $methods = $pdo->query("SELECT name FROM payment_methods WHERE status = 'active' ORDER BY name ASC")->fetchAll();
    $st = $pdo->prepare("SELECT * FROM agent_payment_requests WHERE agent_id = ? ORDER BY id DESC LIMIT 100");
    $st->execute([$agentId]);
    $requests = $st->fetchAll();
}

$csrf = Security::csrfToken();
renderAgentHeader('My Withdrawals', 'withdrawals');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>

<?php if ($tableReady): ?>
<div class="grid-4">
  <?php foreach ($balances as $sym => $b): ?>
  <div class="card">
    <div class="stat-label">Available Balance (<?= Security::e($sym) ?>)</div>
    <div class="stat-val"><?= Security::e($sym) ?><?= number_format($b['available'], 4) ?></div>
    <div style="color:var(--muted);font-size:12px;margin-top:6px;">Earned <?= Security::e($sym) ?><?= number_format($b['earned'], 4) ?> · Paid <?= Security::e($sym) ?><?= number_format($b['approved'], 4) ?> · Pending <?= Security::e($sym) ?><?= number_format($b['pending'], 4) ?></div>
  </div>
  <?php endforeach; ?>
  <?php if (!$balances): ?>
  <div class="card"><div class="stat-label">Available Balance</div><div class="stat-val">$0.0000</div><div style="color:var(--muted);font-size:12px;margin-top:6px;">No earnings yet.</div></div>
  <?php endif; ?>
</div>

<div class="card">
  <h3 style="margin-bottom:14px;">Request Withdrawal</h3>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <div class="form-grid">
      <div><label>Currency *</label>
        <select name="currency_symbol" required>
          <?php foreach ($balances as $sym => $b): ?>
          <?php if ($b['available'] > 0): ?><option value="<?= Security::e($sym) ?>"><?= Security::e($sym) ?> — available <?= number_format($b['available'], 4) ?></option><?php endif; ?>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label>Amount *</label><input name="amount" type="number" step="0.000001" min="0" required placeholder="e.g. 50"></div>
      <div><label>Payment Method *</label>
        <select name="payment_method" required>
          <option value="">Select method</option>
          <?php foreach ($methods as $m): ?><option value="<?= Security::e($m['name']) ?>"><?= Security::e($m['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label>Account Details *</label><input name="account_details" required placeholder="Wallet / account number"></div>
    </div>
    <button class="btn btn-primary" style="margin-top:14px;">Submit Request</button>
  </form>
</div>

<div class="card">
  <h3 style="margin-bottom:14px;">My Withdrawal History</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Date</th><th>Amount</th><th>Method / Account</th><th>Status</th><th>Note</th></tr></thead>
      <tbody>
        <?php foreach ($requests as $r): ?>
        <tr>
          <td>#<?= (int)$r['id'] ?></td>
          <td style="color:var(--muted);"><?= Security::e($r['created_at']) ?></td>
          <td style="color:var(--cyan);font-weight:700;"><?= Security::e($r['currency_symbol']) ?><?= number_format((float)$r['amount'], 4) ?></td>
          <td><?= Security::e($r['payment_method']) ?><br><span style="color:var(--muted);font-size:12px;"><?= Security::e($r['account_details']) ?></span></td>
          <td><span class="badge <?= $r['status'] === 'approved' ? 'badge-ok' : ($r['status'] === 'rejected' ? 'badge-err' : 'badge-warn') ?>"><?= Security::e($r['status']) ?></span></td>
          <td style="color:var(--muted);font-size:12.5px;">
            <?php if ($r['status'] === 'approved'): ?>Ref: <?= Security::e($r['transaction_reference'] ?? '') ?><?php endif; ?>
            <?php if ($r['status'] === 'rejected'): ?><?= Security::e($r['rejection_reason'] ?? '') ?><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$requests): ?><tr><td colspan="6" style="color:var(--muted);">No withdrawal requests yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
<?php renderAgentFooter(); ?>
