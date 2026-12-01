<?php
declare(strict_types=1);

$pdo = Database::getConnection();
$uid = (int)$_SESSION['auth_id'];
$invNo = trim($_GET['id'] ?? '');

$st = $pdo->prepare("
    SELECT i.*, u.name AS user_name, u.email AS user_email, a.name AS agent_name,
           pm.name AS method_name, upa.account_details, pt.transaction_reference, pr.status AS pay_status
    FROM invoices i
    JOIN users u ON u.id = i.user_id
    JOIN agents a ON a.id = i.agent_id
    JOIN payment_requests pr ON pr.id = i.payment_request_id
    JOIN user_payment_accounts upa ON upa.id = pr.payment_account_id
    JOIN payment_methods pm ON pm.id = upa.payment_method_id
    LEFT JOIN payment_transactions pt ON pt.payment_request_id = pr.id
    WHERE i.invoice_number = ? AND i.user_id = ?
    LIMIT 1
");
$st->execute([$invNo, $uid]);
$inv = $st->fetch();
if (!$inv) { http_response_code(404); exit('Invoice not found.'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title><?= Security::e($inv['invoice_number']) ?> — SMS MONSTER</title>
<style>
  body { font-family: system-ui, sans-serif; background: #f8fafc; color: #0f172a; padding: 30px; }
  .inv-box { max-width: 720px; margin: 0 auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 12px; padding: 32px; }
  .top { display: flex; justify-content: space-between; border-bottom: 2px solid #0f172a; padding-bottom: 16px; margin-bottom: 24px; }
  table { width: 100%; border-collapse: collapse; margin-top: 20px; }
  th, td { padding: 12px; border-bottom: 1px solid #e2e8f0; text-align: left; }
  @media print { .no-print { display: none; } body { background: #fff; padding: 0; } .inv-box { border: none; } }
</style>
</head>
<body>
  <div class="inv-box">
    <div class="top">
      <div><h1 style="margin:0;color:#0284c7;">SMS MONSTER</h1><small>IPRN & Traffic Management Platform</small></div>
      <div style="text-align:right;"><strong>INVOICE</strong><br><?= Security::e($inv['invoice_number']) ?><br><small><?= Security::e($inv['created_at']) ?> UTC</small></div>
    </div>
    <p><strong>Billed To:</strong> <?= Security::e($inv['user_name']) ?> (<?= Security::e($inv['user_email']) ?>)<br>
       <strong>Agent:</strong> <?= Security::e($inv['agent_name']) ?><br>
       <strong>Payment Method:</strong> <?= Security::e($inv['method_name']) ?> — <?= Security::e($inv['account_details']) ?><br>
       <strong>Transaction Ref:</strong> <?= Security::e($inv['transaction_reference'] ?? 'N/A') ?><br>
       <strong>Status:</strong> <?= strtoupper(Security::e($inv['pay_status'])) ?></p>
    <table>
      <thead><tr><th>Billing Period</th><th>Billable SMS</th><th>Total Amount</th></tr></thead>
      <tbody>
        <tr>
          <td><?= Security::e($inv['billing_period']) ?></td>
          <td><?= number_format((int)$inv['total_billable_sms']) ?></td>
          <td><strong>$<?= number_format((float)$inv['total_amount'], 4) ?></strong></td>
        </tr>
      </tbody>
    </table>
    <div class="no-print" style="margin-top:24px;text-align:right;">
      <button onclick="window.print()" style="padding:10px 18px;background:#0284c7;color:#fff;border:none;border-radius:8px;cursor:pointer;">Download / Print PDF</button>
    </div>
  </div>
</body>
</html>