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
if (($_GET['format'] ?? '') === 'pdf') {
    $pdf = InvoicePdfService::generate($inv);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $inv['invoice_number'] . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= Security::e($inv['invoice_number']) ?> — SMS MONSTER</title>
<style>
  * { box-sizing: border-box; }
  body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; background: #eef2f7; color: #0f172a; padding: 28px 14px; margin: 0; }
  .inv-box { max-width: 760px; margin: 0 auto; background: #fff; border: 1px solid #d7e0ec; border-radius: 14px; padding: 36px 38px; box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08); }
  .top { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; border-bottom: 3px solid #0b3b66; padding-bottom: 18px; margin-bottom: 26px; }
  .brand h1 { margin: 0; font-size: 26px; font-weight: 800; letter-spacing: 0.04em; color: #0b3b66; }
  .brand h1 span { color: #0284c7; }
  .brand small { color: #64748b; font-size: 12.5px; }
  .inv-meta { text-align: right; }
  .inv-meta .inv-word { font-size: 20px; font-weight: 800; letter-spacing: 0.12em; color: #0f172a; }
  .inv-meta .inv-no { font-size: 14px; font-weight: 600; color: #0284c7; margin-top: 2px; }
  .inv-meta small { color: #64748b; }
  .status-pill { display: inline-block; margin-top: 8px; padding: 3px 12px; border-radius: 999px; font-size: 11.5px; font-weight: 700; letter-spacing: 0.06em; background: #dcfce7; color: #166534; border: 1px solid #86efac; }
  .detail-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(240px, 100%), 1fr)); gap: 14px 28px; margin-bottom: 8px; }
  .detail-grid .k { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #64748b; margin-bottom: 3px; }
  .detail-grid .v { font-size: 14.5px; color: #0f172a; word-break: break-word; }
  table { width: 100%; border-collapse: collapse; margin-top: 22px; font-size: 14px; }
  thead th { background: #0b3b66; color: #fff; padding: 11px 14px; text-align: left; font-size: 12px; text-transform: uppercase; letter-spacing: 0.05em; }
  thead th:last-child, tbody td:last-child { text-align: right; }
  tbody td { padding: 13px 14px; border-bottom: 1px solid #e2e8f0; }
  tbody tr:last-child td { border-bottom: 2px solid #0b3b66; }
  .total { font-size: 17px; font-weight: 800; color: #0b3b66; }
  .inv-foot { margin-top: 26px; padding-top: 16px; border-top: 1px solid #e2e8f0; font-size: 12px; color: #64748b; display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
  .actions { margin-top: 24px; text-align: right; display: flex; gap: 10px; justify-content: flex-end; flex-wrap: wrap; }
  .btn-pdf, .btn-print { display: inline-flex; align-items: center; gap: 7px; min-height: 42px; padding: 10px 18px; border-radius: 9px; font-size: 14px; font-weight: 650; text-decoration: none; cursor: pointer; border: 1px solid transparent; }
  .btn-pdf { background: #0284c7; color: #fff; }
  .btn-pdf:hover { background: #0369a1; }
  .btn-print { background: #0f172a; color: #fff; }
  .btn-print:hover { background: #1e293b; }
  @media (max-width: 575.98px) { .inv-box { padding: 24px 18px; } .inv-meta { text-align: left; } }
  @media print { .no-print { display: none !important; } body { background: #fff; padding: 0; } .inv-box { border: none; box-shadow: none; border-radius: 0; max-width: none; } }
</style>
</head>
<body>
  <div class="inv-box">
    <div class="top">
      <div class="brand"><h1>SMS <span>MONSTER</span></h1><small>IPRN &amp; Traffic Management Platform</small></div>
      <div class="inv-meta">
        <div class="inv-word">INVOICE</div>
        <div class="inv-no"><?= Security::e($inv['invoice_number']) ?></div>
        <small>Issued <?= Security::e($inv['created_at']) ?> UTC</small><br>
        <span class="status-pill"><?= strtoupper(Security::e($inv['pay_status'])) ?></span>
      </div>
    </div>
    <div class="detail-grid">
      <div><div class="k">Billed To</div><div class="v"><?= Security::e($inv['user_name']) ?> (<?= Security::e($inv['user_email']) ?>)</div></div>
      <div><div class="k">Agent</div><div class="v"><?= Security::e($inv['agent_name']) ?></div></div>
      <div><div class="k">Payment Method</div><div class="v"><?= Security::e($inv['method_name']) ?> — <?= Security::e($inv['account_details']) ?></div></div>
      <div><div class="k">Transaction Reference</div><div class="v"><?= Security::e($inv['transaction_reference'] ?? 'N/A') ?></div></div>
    </div>
    <table>
      <thead><tr><th>Billing Period</th><th>Billable SMS</th><th>Total Amount</th></tr></thead>
      <tbody>
        <tr>
          <td><?= Security::e($inv['billing_period']) ?></td>
          <td><?= number_format((int)$inv['total_billable_sms']) ?></td>
          <td class="total">$<?= number_format((float)$inv['total_amount'], 4) ?></td>
        </tr>
      </tbody>
    </table>
    <div class="inv-foot"><span>SMS MONSTER — IPRN &amp; Traffic Management Platform</span><span>Invoice <?= Security::e($inv['invoice_number']) ?></span></div>
    <div class="actions no-print">
      <a class="btn-pdf" href="?id=<?= urlencode($inv['invoice_number']) ?>&format=pdf"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>Download PDF</a>
      <button class="btn-print" onclick="window.print()"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>Print</button>
    </div>
  </div>
</body>
</html>