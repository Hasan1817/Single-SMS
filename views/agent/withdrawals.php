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
    $pdo->query("SELECT 1 FROM agent_payment_accounts LIMIT 1");
} catch (Throwable $e) {
    $tableReady = false;
    $err = 'Withdrawals are not available yet. Please ask the Super Admin to re-import database/database.sql once.';
}

$methods = [];
$methodsById = [];
if ($tableReady) {
    $methods = $pdo->query("SELECT * FROM payment_methods WHERE status = 'active' ORDER BY name ASC")->fetchAll();
    foreach ($methods as $m) { $methodsById[(int)$m['id']] = $m; }
}

$minWithdrawal = (float)SystemSettings::get('min_agent_withdrawal', '0');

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
        $action = $_POST['action'] ?? 'request_withdrawal';

        if ($action === 'save_account') {
            $methodId = (int)($_POST['payment_method_id'] ?? 0);
            $method = $methodsById[$methodId] ?? null;
            if (!$method) {
                $err = 'Please select a payment method.';
            } else {
                $collected = PaymentFields::collect($method, $_POST);
                if (!$collected['ok']) {
                    $err = $collected['error'];
                } else {
                    $pdo->prepare("INSERT INTO agent_payment_accounts (agent_id, payment_method_id, account_details, payment_details) VALUES (?, ?, ?, ?)")
                        ->execute([$agentId, $methodId, $collected['summary'], json_encode($collected['values'], JSON_UNESCAPED_UNICODE)]);
                    $msg = 'Payment account saved. You can now use it for withdrawals.';
                }
            }
        } elseif ($action === 'delete_account') {
            $accId = (int)($_POST['account_id'] ?? 0);
            $pdo->prepare("DELETE FROM agent_payment_accounts WHERE id = ? AND agent_id = ?")->execute([$accId, $agentId]);
            $msg = 'Saved payment account deleted.';
        } else {
            // Withdrawal request: saved account OR freshly entered details.
            $symbol  = trim($_POST['currency_symbol'] ?? '$');
            $amount  = (float)($_POST['amount'] ?? 0);
            $available = $balances[$symbol]['available'] ?? 0.0;

            $methodName = '';
            $summary = '';
            $detailsJson = null;
            $savedAccId = (int)($_POST['saved_account_id'] ?? 0);
            if ($savedAccId > 0) {
                $sa = $pdo->prepare("SELECT apa.*, pm.name AS method_name FROM agent_payment_accounts apa JOIN payment_methods pm ON pm.id = apa.payment_method_id WHERE apa.id = ? AND apa.agent_id = ?");
                $sa->execute([$savedAccId, $agentId]);
                $acc = $sa->fetch();
                if ($acc) {
                    $methodName = $acc['method_name'];
                    $summary = $acc['account_details'];
                    $detailsJson = $acc['payment_details'];
                }
            } else {
                $methodId = (int)($_POST['payment_method_id'] ?? 0);
                $method = $methodsById[$methodId] ?? null;
                if ($method) {
                    $collected = PaymentFields::collect($method, $_POST);
                    if ($collected['ok']) {
                        $methodName = $method['name'];
                        $summary = $collected['summary'];
                        $detailsJson = json_encode($collected['values'], JSON_UNESCAPED_UNICODE);
                    } else {
                        $err = $collected['error'];
                    }
                }
            }

            if ($err === '') {
                if ($amount <= 0) {
                    $err = 'Enter a valid withdrawal amount.';
                } elseif ($minWithdrawal > 0 && $amount < $minWithdrawal) {
                    $err = 'Minimum withdrawal amount is ' . number_format($minWithdrawal, 4) . '. You cannot withdraw below this amount.';
                } elseif ($methodName === '' || $summary === '') {
                    $err = 'Select a saved payment account or enter your payment details.';
                } elseif ($amount > $available) {
                    $err = "Amount is higher than your available balance ({$symbol}" . number_format($available, 4) . ') in this currency.';
                } else {
                    $pdo->prepare("INSERT INTO agent_payment_requests (agent_id, amount, currency_symbol, payment_method, account_details, payment_details) VALUES (?, ?, ?, ?, ?, ?)")
                        ->execute([$agentId, $amount, $symbol, $methodName, $summary, $detailsJson]);
                    $msg = 'Withdrawal request submitted. The Super Admin will review it.';
                    $balances[$symbol]['pending'] += $amount;
                    $balances[$symbol]['available'] = round($balances[$symbol]['available'] - $amount, 6);
                }
            }
        }
    }
}

$savedAccounts = [];
$requests = [];
if ($tableReady) {
    $sa = $pdo->prepare("SELECT apa.*, pm.name AS method_name FROM agent_payment_accounts apa JOIN payment_methods pm ON pm.id = apa.payment_method_id WHERE apa.agent_id = ? ORDER BY apa.id DESC");
    $sa->execute([$agentId]);
    $savedAccounts = $sa->fetchAll();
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

<?php if ($minWithdrawal > 0): ?>
<div class="card" style="padding:12px 16px;"><span style="color:var(--muted);font-size:13px;">Minimum withdrawal amount set by Admin: <strong style="color:var(--text);"><?= number_format($minWithdrawal, 4) ?></strong> — you cannot withdraw below this amount.</span></div>
<?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:14px;">My Payment Accounts</h3>
  <?php if ($savedAccounts): ?>
  <div class="table-wrap" style="margin-bottom:14px;">
    <table>
      <thead><tr><th>Method</th><th>Details</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($savedAccounts as $acc): ?>
        <tr>
          <td><strong><?= Security::e($acc['method_name']) ?></strong></td>
          <td><?= Security::e($acc['account_details']) ?></td>
          <td>
            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this saved payment account?');">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="delete_account">
              <input type="hidden" name="account_id" value="<?= (int)$acc['id'] ?>">
              <button class="btn btn-danger" style="padding:5px 9px;">Delete</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
  <h4 style="margin-bottom:10px;">Add Payment Account</h4>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="save_account">
    <div style="margin-bottom:10px;">
      <label>Payment Method *</label>
      <select name="payment_method_id" id="saveMethodSelect" required>
        <option value="">Select method</option>
        <?php foreach ($methods as $m): ?><option value="<?= (int)$m['id'] ?>"><?= Security::e($m['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div id="saveMethodFields"></div>
    <button class="btn btn-primary">Save Payment Account</button>
  </form>
</div>

<div class="card">
  <h3 style="margin-bottom:14px;">Request Withdrawal</h3>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="request_withdrawal">
    <div class="form-grid">
      <div><label>Currency *</label>
        <select name="currency_symbol" required>
          <?php foreach ($balances as $sym => $b): ?>
          <?php if ($b['available'] > 0): ?><option value="<?= Security::e($sym) ?>"><?= Security::e($sym) ?> — available <?= number_format($b['available'], 4) ?></option><?php endif; ?>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label>Amount *<?= $minWithdrawal > 0 ? ' (min ' . number_format($minWithdrawal, 4) . ')' : '' ?></label><input name="amount" type="number" step="0.000001" min="0" required placeholder="e.g. 50"></div>
    </div>
    <div style="margin-bottom:10px;margin-top:10px;">
      <label>Pay To</label>
      <select name="saved_account_id" id="savedAccountSelect">
        <option value="0">Enter new payment details below</option>
        <?php foreach ($savedAccounts as $acc): ?>
        <option value="<?= (int)$acc['id'] ?>"><?= Security::e($acc['method_name']) ?> — <?= Security::e($acc['account_details']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div id="newDetailsBox">
      <div style="margin-bottom:10px;">
        <label>Payment Method</label>
        <select name="payment_method_id" id="wdMethodSelect">
          <option value="">Select method</option>
          <?php foreach ($methods as $m): ?><option value="<?= (int)$m['id'] ?>"><?= Security::e($m['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div id="wdMethodFields"></div>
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

<script>
window.METHOD_FIELDS = <?= PaymentFields::fieldsMapJson($methods) ?>;
var savedSel = document.getElementById('savedAccountSelect');
var newBox = document.getElementById('newDetailsBox');
function toggleNewBox() { newBox.style.display = (savedSel && savedSel.value !== '0') ? 'none' : ''; }
if (savedSel) { savedSel.addEventListener('change', toggleNewBox); toggleNewBox(); }
</script>
<?= PaymentFields::renderJs('saveMethodSelect', 'saveMethodFields') ?>
<?= PaymentFields::renderJs('wdMethodSelect', 'wdMethodFields') ?>
<?php endif; ?>
<?php renderAgentFooter(); ?>
