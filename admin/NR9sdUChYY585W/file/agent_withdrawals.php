<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$msg = '';
$err = '';

$tableReady = true;
try {
    $pdo->query("SELECT 1 FROM agent_payment_requests LIMIT 1");
} catch (Throwable $e) {
    $tableReady = false;
    $err = 'Agent withdrawals are not available yet.';
}

if ($tableReady && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCsrf($_POST['_csrf'] ?? '')) {
        $err = 'Invalid security token.';
    } else {
        $action = $_POST['action'] ?? '';
        $reqId  = (int)($_POST['request_id'] ?? 0);
        $st = $pdo->prepare("SELECT * FROM agent_payment_requests WHERE id = ? AND status = 'pending' LIMIT 1");
        $st->execute([$reqId]);
        $req = $st->fetch();

        if (!$req) {
            $err = 'Withdrawal request not found or already processed.';
        } elseif ($action === 'approve') {
            $txRef = trim($_POST['transaction_reference'] ?? '');
            if ($txRef === '') {
                $err = 'Please enter the transaction reference for the approved withdrawal.';
            } else {
                try {
                    Database::beginImmediate($pdo);
                    $pdo->prepare("UPDATE agent_payment_requests SET status = 'approved', transaction_reference = ?, processed_at = CURRENT_TIMESTAMP WHERE id = ?")
                        ->execute([$txRef, $reqId]);
                    $pdo->prepare("INSERT INTO financial_ledger (account_type, account_id, entry_type, amount, reference_type, reference_id, description) VALUES ('agent', ?, 'debit', ?, 'agent_withdrawal', ?, ?)")
                        ->execute([(int)$req['agent_id'], (float)$req['amount'], $reqId, "Agent withdrawal #{$reqId} paid. Ref: {$txRef}"]);
                    $pdo->prepare("INSERT INTO notifications (recipient_role, recipient_id, title, message) VALUES ('agent', ?, 'Withdrawal Approved', ?)")
                        ->execute([(int)$req['agent_id'], "Your withdrawal of {$req['currency_symbol']}" . number_format((float)$req['amount'], 4) . " has been approved. Ref: {$txRef}"]);
                    Database::commitTx($pdo);
                    $msg = "Withdrawal #{$reqId} approved.";
                } catch (Throwable $e) {
                    if (Database::inTx()) { Database::rollBackTx($pdo); }
                    $err = 'Could not approve the withdrawal. Please try again.';
                }
            }
        } elseif ($action === 'reject') {
            $reason = trim($_POST['rejection_reason'] ?? '');
            if ($reason === '') {
                $err = 'Please enter a rejection reason.';
            } else {
                try {
                    Database::beginImmediate($pdo);
                    $pdo->prepare("UPDATE agent_payment_requests SET status = 'rejected', rejection_reason = ?, processed_at = CURRENT_TIMESTAMP WHERE id = ?")
                        ->execute([$reason, $reqId]);
                    $pdo->prepare("INSERT INTO notifications (recipient_role, recipient_id, title, message) VALUES ('agent', ?, 'Withdrawal Rejected', ?)")
                        ->execute([(int)$req['agent_id'], "Your withdrawal request was rejected. Reason: {$reason}"]);
                    Database::commitTx($pdo);
                    $msg = "Withdrawal #{$reqId} rejected.";
                } catch (Throwable $e) {
                    if (Database::inTx()) { Database::rollBackTx($pdo); }
                    $err = 'Could not reject the withdrawal. Please try again.';
                }
            }
        }
    }
}

$requests = [];
$totalsByStatus = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
if ($tableReady) {
    $requests = $pdo->query("
        SELECT r.*, a.name AS agent_name, a.email AS agent_email,
          (SELECT COALESCE(SUM(agent_margin), 0) FROM billing_events b WHERE b.agent_id = r.agent_id) AS agent_total_margin
        FROM agent_payment_requests r
        JOIN agents a ON a.id = r.agent_id
        ORDER BY (r.status = 'pending') DESC, r.id DESC
        LIMIT 200
    ")->fetchAll();
    foreach ($pdo->query("SELECT status, COUNT(*) AS c FROM agent_payment_requests GROUP BY status")->fetchAll() as $row) {
        $totalsByStatus[$row['status']] = (int)$row['c'];
    }
}

$csrf = Security::csrfToken();
renderAdminHeader('Agent Withdrawals', 'agent-withdrawals');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>

<?php if ($tableReady): ?>
<div class="grid-4">
  <div class="card"><div class="stat-label">Pending Requests</div><div class="stat-val"><?= $totalsByStatus['pending'] ?></div></div>
  <div class="card"><div class="stat-label">Approved</div><div class="stat-val"><?= $totalsByStatus['approved'] ?></div></div>
  <div class="card"><div class="stat-label">Rejected</div><div class="stat-val"><?= $totalsByStatus['rejected'] ?></div></div>
</div>

<div class="card">
  <h3 style="margin-bottom:14px;">Agent Withdrawal Requests</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Agent</th><th>Amount</th><th>Method / Account</th><th>Agent Total Margin</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($requests as $r): ?>
        <tr>
          <td>#<?= (int)$r['id'] ?></td>
          <td><?= Security::e($r['agent_name']) ?><br><span style="color:var(--muted);font-size:12px;"><?= Security::e($r['agent_email']) ?></span></td>
          <td style="color:var(--cyan);font-weight:700;"><?= Security::e($r['currency_symbol']) ?><?= number_format((float)$r['amount'], 4) ?></td>
          <td><?= Security::e($r['payment_method']) ?><br><span style="color:var(--muted);font-size:12px;"><?= Security::e($r['account_details']) ?></span></td>
          <td><?= number_format((float)$r['agent_total_margin'], 4) ?></td>
          <td>
            <span class="badge <?= $r['status'] === 'approved' ? 'badge-ok' : ($r['status'] === 'rejected' ? 'badge-err' : 'badge-warn') ?>"><?= Security::e($r['status']) ?></span>
            <?php if ($r['status'] === 'approved' && $r['transaction_reference']): ?><br><span style="color:var(--muted);font-size:12px;">Ref: <?= Security::e($r['transaction_reference']) ?></span><?php endif; ?>
            <?php if ($r['status'] === 'rejected' && $r['rejection_reason']): ?><br><span style="color:var(--muted);font-size:12px;"><?= Security::e($r['rejection_reason']) ?></span><?php endif; ?>
          </td>
          <td>
            <?php if ($r['status'] === 'pending'): ?>
            <form method="POST" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
              <input name="transaction_reference" placeholder="Transaction ref" style="width:150px;">
              <button class="btn btn-primary" name="action" value="approve" type="submit">Approve</button>
            </form>
            <form method="POST" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-top:6px;">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
              <input name="rejection_reason" placeholder="Rejection reason" style="width:150px;">
              <button class="btn btn-outline" name="action" value="reject" type="submit">Reject</button>
            </form>
            <?php else: ?>
            <span style="color:var(--muted);font-size:12.5px;"><?= Security::e($r['processed_at'] ?? '') ?></span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$requests): ?><tr><td colspan="7" style="color:var(--muted);">No agent withdrawal requests yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
<?php renderAdminFooter(); ?>
