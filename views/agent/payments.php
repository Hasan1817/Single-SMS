<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$agentId = (int)$_SESSION['auth_id'];
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $action = $_POST['action'] ?? '';
    $reqId  = (int)($_POST['request_id'] ?? 0);

    if ($action === 'approve') {
        $txRef = trim($_POST['tx_reference'] ?? '');
        if ($txRef === '') {
            $err = 'Transaction Reference is required to approve payment.';
        } else {
            try {
                Database::beginImmediate($pdo);
                $st = $pdo->prepare("SELECT * FROM payment_requests WHERE id = ? AND agent_id = ? AND status = 'pending'");
                $st->execute([$reqId, $agentId]);
                $pr = $st->fetch();

                if (!$pr) {
                    Database::rollBackTx($pdo);
                    $err = 'Request not found or already processed.';
                } else {
                    $pdo->prepare("UPDATE payment_requests SET status = 'approved', processed_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$reqId]);
                    $pdo->prepare("INSERT INTO payment_transactions (payment_request_id, agent_id, user_id, amount, transaction_reference) VALUES (?, ?, ?, ?, ?)")
                        ->execute([$reqId, $agentId, $pr['user_id'], $pr['amount'], $txRef]);

                    // Balance Update
                    $pdo->prepare("UPDATE user_balances SET pending_withdrawal = GREATEST(0, pending_withdrawal - ?), total_paid = total_paid + ? WHERE user_id = ?")
                        ->execute([$pr['amount'], $pr['amount'], $pr['user_id']]);

                    // Financial Ledger Debit
                    $pdo->prepare("INSERT INTO financial_ledger (account_type, account_id, entry_type, amount, reference_type, reference_id, description) VALUES ('user', ?, 'debit', ?, 'payment_payout', ?, ?)")
                        ->execute([$pr['user_id'], $pr['amount'], $reqId, "Payout approved Ref: {$txRef}"]);

                    // Invoice Generation
                    $invNo = 'INV-' . gmdate('Ymd') . '-' . str_pad((string)$reqId, 5, '0', STR_PAD_LEFT);
                    $pdo->prepare("INSERT INTO invoices (invoice_number, payment_request_id, user_id, agent_id, billing_period, total_billable_sms, total_amount) VALUES (?, ?, ?, ?, ?, ?, ?)")
                        ->execute([$invNo, $reqId, $pr['user_id'], $agentId, $pr['billing_period'], $pr['total_sms'], $pr['amount']]);

                    // User Notification
                    $pdo->prepare("INSERT INTO notifications (recipient_role, recipient_id, title, message) VALUES ('user', ?, 'Payment Approved', ?)")
                        ->execute([$pr['user_id'], "Your payment of $" . number_format((float)$pr['amount'], 4) . " has been approved. Ref: {$txRef}"]);

                    Database::commitTx($pdo);
                    $msg = "Payment #{$reqId} approved and Invoice {$invNo} generated.";
                }
            } catch (Throwable $e) {
                if (Database::inTx()) Database::rollBackTx($pdo);
                $err = 'Approval failed. Please try again.';
            }
        }
    }

    if ($action === 'reject') {
        $reason = trim($_POST['reason'] ?? 'Rejected by Agent');
        try {
            Database::beginImmediate($pdo);
            $st = $pdo->prepare("SELECT * FROM payment_requests WHERE id = ? AND agent_id = ? AND status = 'pending'");
            $st->execute([$reqId, $agentId]);
            $pr = $st->fetch();

            if ($pr) {
                $pdo->prepare("UPDATE payment_requests SET status = 'rejected', rejection_reason = ?, processed_at = CURRENT_TIMESTAMP WHERE id = ?")
                    ->execute([$reason, $reqId]);
                $pdo->prepare("UPDATE user_balances SET pending_withdrawal = GREATEST(0, pending_withdrawal - ?), available_balance = available_balance + ? WHERE user_id = ?")
                    ->execute([$pr['amount'], $pr['amount'], $pr['user_id']]);
                $pdo->prepare("INSERT INTO notifications (recipient_role, recipient_id, title, message) VALUES ('user', ?, 'Payment Rejected', ?)")
                    ->execute([$pr['user_id'], "Your payment request was rejected. Reason: {$reason}"]);
                Database::commitTx($pdo);
                $msg = "Payment #{$reqId} rejected and refunded to user's available balance.";
            } else {
                Database::rollBackTx($pdo);
            }
        } catch (Throwable $e) {
            if (Database::inTx()) Database::rollBackTx($pdo);
            $err = 'Rejection failed.';
        }
    }
}

try {
    $pStmt = $pdo->prepare("
        SELECT pr.*, u.name AS user_name, pm.name AS method_name, pm.method_type, pm.fields AS method_fields, upa.account_details, pt.transaction_reference
        FROM payment_requests pr
        JOIN users u ON u.id = pr.user_id
        JOIN user_payment_accounts upa ON upa.id = pr.payment_account_id
        JOIN payment_methods pm ON pm.id = upa.payment_method_id
        LEFT JOIN payment_transactions pt ON pt.payment_request_id = pr.id
        WHERE pr.agent_id = ?
        ORDER BY pr.id DESC
    ");
    $pStmt->execute([$agentId]);
    $requests = $pStmt->fetchAll();
} catch (Throwable $e) {
    $pStmt = $pdo->prepare("
        SELECT pr.*, u.name AS user_name, pm.name AS method_name, NULL AS method_type, NULL AS method_fields, upa.account_details, pt.transaction_reference
        FROM payment_requests pr
        JOIN users u ON u.id = pr.user_id
        JOIN user_payment_accounts upa ON upa.id = pr.payment_account_id
        JOIN payment_methods pm ON pm.id = upa.payment_method_id
        LEFT JOIN payment_transactions pt ON pt.payment_request_id = pr.id
        WHERE pr.agent_id = ?
        ORDER BY pr.id DESC
    ");
    $pStmt->execute([$agentId]);
    $requests = $pStmt->fetchAll();
}

$totalPaid = 0.0; $totalPending = 0.0;
foreach ($requests as $r) {
    if ($r['status'] === 'approved') { $totalPaid += (float)$r['amount']; }
    if ($r['status'] === 'pending') { $totalPending += (float)$r['amount']; }
}
$csrf = Security::csrfToken();
renderAgentHeader('Agent Payment Management', 'payments');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>

<div class="grid-4">
  <div class="card"><div class="stat-label">Total Paid</div><div class="stat-val">$<?= number_format($totalPaid, 4) ?></div></div>
  <div class="card"><div class="stat-label">Pending Amount</div><div class="stat-val">$<?= number_format($totalPending, 4) ?></div></div>
</div>
<div class="card">
  <h3 style="margin-bottom:14px;">User Payment Requests</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>User</th><th>Period</th><th>Amount</th><th>Method & Account</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($requests as $r): ?>
        <tr>
          <td>#<?= $r['id'] ?></td>
          <td><?= Security::e($r['user_name']) ?></td>
          <td><?= Security::e($r['billing_period']) ?></td>
          <td style="color:var(--cyan);font-weight:700;">$<?= number_format((float)$r['amount'], 4) ?></td>
          <td><strong><?= Security::e($r['method_name']) ?></strong><br><small><?= Security::e(!empty($r['payment_details']) ? (PaymentFields::summaryFromJson(['method_type' => $r['method_type'] ?? 'other', 'fields' => $r['method_fields'] ?? null], $r['payment_details']) ?: $r['account_details']) : $r['account_details']) ?></small></td>
          <td>
            <span class="badge <?= $r['status']==='approved'?'b-ok':($r['status']==='pending'?'b-warn':'b-err') ?>">
              <?= strtoupper(Security::e($r['status'])) ?>
            </span>
          </td>
          <td>
            <?php if ($r['status'] === 'pending'): ?>
              <form method="POST" style="display:flex;gap:6px;margin-bottom:6px;">
                <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
                <input type="hidden" name="action" value="approve">
                <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
                <input name="tx_reference" placeholder="TxID / Reference" required style="width:140px;padding:6px;">
                <button class="btn btn-primary" style="padding:6px 10px;">Approve</button>
              </form>
              <form method="POST" style="display:flex;gap:6px;">
                <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
                <input name="reason" placeholder="Reject reason" required style="width:140px;padding:6px;">
                <button class="btn btn-danger" style="padding:6px 10px;">Reject</button>
              </form>
            <?php else: ?>
              <small style="color:var(--muted)"><?= Security::e($r['transaction_reference'] ?: $r['rejection_reason']) ?></small>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderAgentFooter(); ?>