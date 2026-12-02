<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$uid = (int)$_SESSION['auth_id'];

$st = $pdo->prepare("
    SELECT pr.*, pm.name AS method_name, upa.account_details, i.invoice_number, pt.created_at AS paid_at
    FROM payment_requests pr
    JOIN user_payment_accounts upa ON upa.id = pr.payment_account_id
    JOIN payment_methods pm ON pm.id = upa.payment_method_id
    LEFT JOIN invoices i ON i.payment_request_id = pr.id
    LEFT JOIN payment_transactions pt ON pt.payment_request_id = pr.id
    WHERE pr.user_id = ?
    ORDER BY pr.id DESC
");
$st->execute([$uid]);
$rows = $st->fetchAll();

renderUserHeader('Transaction History', 'transactions');
?>
<div class="card">
  <h3 style="margin-bottom:12px;">Payment Transactions</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Invoice</th><th>Period</th><th>SMS</th><th>Amount</th><th>Method</th><th>Payment Account</th><th>Payment Date</th><th>Status</th><th>Download</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= Security::e($r['invoice_number'] ?: 'Pending') ?></td>
          <td><?= Security::e($r['billing_period']) ?></td>
          <td><?= (int)$r['total_sms'] ?></td>
          <td style="color:var(--cyan);font-weight:700;">$<?= number_format((float)$r['amount'], 4) ?></td>
          <td><?= Security::e($r['method_name']) ?></td>
          <td><?= Security::e($r['account_details']) ?></td>
          <td><?= Security::e($r['paid_at'] ?? $r['processed_at'] ?? '-') ?></td>
          <td>
            <?= strtoupper(Security::e($r['status'])) ?>
            <?php if ($r['status']==='rejected' && $r['rejection_reason']): ?>
              <br><small style="color:#f87171"><?= Security::e($r['rejection_reason']) ?></small>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($r['invoice_number']): ?>
              <a class="btn-sm" href="<?= app_url('/invoice') ?>?id=<?= urlencode($r['invoice_number']) ?>" target="_blank">Invoice</a>
              <a class="btn-sm" href="<?= app_url('/invoice') ?>?id=<?= urlencode($r['invoice_number']) ?>&format=pdf">PDF</a>
            <?php else: ?>—<?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderUserFooter(); ?>