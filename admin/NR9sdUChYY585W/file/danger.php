<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

$total = 0;
$rows = [];
$balanceParts = [];
try {
    $total = (int)$pdo->query("SELECT COUNT(*) FROM sms_messages WHERE is_danger = 1")->fetchColumn();
    foreach ($pdo->query("SELECT COALESCE(danger_currency, '$') AS sym, COALESCE(SUM(danger_amount), 0) AS total FROM sms_messages WHERE is_danger = 1 GROUP BY sym ORDER BY sym ASC")->fetchAll() as $row) {
        if ((float)$row['total'] != 0.0) {
            $balanceParts[] = $row['sym'] . number_format((float)$row['total'], 4);
        }
    }
    $st = $pdo->prepare("
        SELECT s.id, s.phone_number, s.sender_id, s.extracted_otp, s.message_body,
               s.received_at, s.number_id, s.danger_amount, s.danger_currency,
               c.name AS country_name, r.name AS range_name, o.name AS operator_name,
               n.status AS number_status
        FROM sms_messages s
        LEFT JOIN countries c ON c.id = s.country_id
        LEFT JOIN operators o ON o.id = s.operator_id
        LEFT JOIN numbers n ON n.id = s.number_id
        LEFT JOIN cli_ranges r ON r.id = n.cli_range_id
        WHERE s.is_danger = 1
        ORDER BY s.id DESC
        LIMIT {$perPage} OFFSET {$offset}
    ");
    $st->execute();
    $rows = $st->fetchAll();
} catch (Throwable $e) {
    // Older database without the Danger columns yet.
}
$totalPages = max(1, (int)ceil($total / $perPage));
$dangerBalance = $balanceParts ? implode(' · ', $balanceParts) : '$0.0000';

renderAdminHeader('Danger SMS', 'danger');
?>
<div class="grid-4">
  <div class="card"><div class="stat-label">Danger SMS Total</div><div class="stat-val"><?= number_format($total) ?></div></div>
  <div class="card"><div class="stat-label">Danger Balance (Admin only)</div><div class="stat-val"><?= Security::e($dangerBalance) ?></div></div>
</div>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
    <h3 style="font-size:16px;margin:0;">Danger SMS</h3>
    <span class="live-dot">Admin only</span>
  </div>
  <p style="color:var(--muted);font-size:13px;margin-bottom:14px;">
    SMS received on numbers no user had collected (still in Admin stock, or the reservation had already ended),
    plus SMS on unknown numbers. These never go to a User or Agent account — when the number is ours,
    the full provider rate is credited to the Admin balance only.
  </p>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Platform</th><th>Number</th><th>OTP</th><th>Country / CLI Range</th><th>Admin Amount</th><th>Received (UTC)</th></tr></thead>
      <tbody>
        <?php if (!$rows): ?>
        <tr><td colspan="6" style="color:var(--muted);font-size:13px;">No Danger SMS yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td><strong><?= Security::e($r['sender_id'] ?: 'SMS') ?></strong></td>
          <td>
            <?= Security::e($r['phone_number']) ?>
            <?php if ($r['number_id'] === null): ?>
              <br><small style="color:#f87171;">Unknown number</small>
            <?php elseif (!empty($r['number_status'])): ?>
              <br><small style="color:var(--muted);">Number status: <?= Security::e($r['number_status']) ?></small>
            <?php endif; ?>
          </td>
          <td><?= $r['extracted_otp'] ? '<strong style="color:#10b981;">' . Security::e($r['extracted_otp']) . '</strong>' : '<span style="color:var(--muted);">------</span>' ?></td>
          <td><?= Security::e($r['country_name'] ?: '—') ?><br><small style="color:var(--cyan);"><?= Security::e($r['range_name'] ?: ($r['operator_name'] ?: '')) ?></small></td>
          <td><?= ($r['danger_amount'] !== null && (float)$r['danger_amount'] > 0)
                ? Security::e(($r['danger_currency'] ?: '$') . number_format((float)$r['danger_amount'], 4))
                : '<span style="color:var(--muted);">—</span>' ?></td>
          <td style="color:var(--muted);"><?= Security::e($r['received_at']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap;align-items:center;">
    <span style="color:var(--muted);font-size:13px;">Page <?= $page ?> of <?= $totalPages ?> (<?= number_format($total) ?> Danger SMS)</span>
    <?php if ($page > 1): ?><a class="btn-sm" href="?page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
    <?php if ($page < $totalPages): ?><a class="btn-sm" href="?page=<?= $page + 1 ?>">Next</a><?php endif; ?>
  </div>
</div>
<?php renderAdminFooter(); ?>
