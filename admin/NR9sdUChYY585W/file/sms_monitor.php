<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$statusFilter = $_GET['status'] ?? 'all';
$search = trim($_GET['q'] ?? '');

$sql = "
    SELECT s.*, c.name AS country_name, o.name AS operator_name, u.name AS user_name
    FROM sms_messages s
    LEFT JOIN countries c ON c.id = s.country_id
    LEFT JOIN operators o ON o.id = s.operator_id
    LEFT JOIN users u ON u.id = s.user_id
    WHERE 1=1
";
$params = [];
if (in_array($statusFilter, ['matched', 'quarantined', 'unmatched'], true)) {
    $sql .= " AND s.attribution_status = ?";
    $params[] = $statusFilter;
}
if ($search !== '') {
    $sql .= " AND (s.phone_number LIKE ? OR s.sender_id LIKE ? OR s.extracted_otp LIKE ?)";
    $like = "%{$search}%";
    array_push($params, $like, $like, $like);
}
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$countSql = str_replace('SELECT s.*, c.name AS country_name, o.name AS operator_name, u.name AS user_name', 'SELECT COUNT(*)', $sql);
$cs = $pdo->prepare($countSql);
$cs->execute($params);
$totalRows = (int)$cs->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$sql .= " ORDER BY s.received_at DESC LIMIT " . $perPage . " OFFSET " . (($page - 1) * $perPage);

$st = $pdo->prepare($sql);
$st->execute($params);
$messages = $st->fetchAll();

renderAdminHeader('SMS Monitoring & Global Logs', 'sms_monitor');
?>
<div class="card">
  <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px;">
    <select name="status" style="width:180px;">
      <option value="all" <?= $statusFilter==='all'?'selected':'' ?>>All Status</option>
      <option value="matched" <?= $statusFilter==='matched'?'selected':'' ?>>Matched</option>
      <option value="quarantined" <?= $statusFilter==='quarantined'?'selected':'' ?>>Quarantined (Late SMS)</option>
      <option value="unmatched" <?= $statusFilter==='unmatched'?'selected':'' ?>>Unmatched</option>
    </select>
    <input name="q" value="<?= Security::e($search) ?>" placeholder="Search number, sender or OTP..." style="flex:1;min-width:200px;">
    <button class="btn btn-primary">Filter</button>
  </form>

  <div class="table-wrap">
    <table>
      <thead><tr><th>Time (UTC)</th><th>Number</th><th>Country / Operator</th><th>User</th><th>Sender</th><th>OTP</th><th>Status</th><th>Billed</th></tr></thead>
      <tbody>
        <?php foreach ($messages as $m): ?>
        <tr>
          <td style="color:var(--muted);"><?= Security::e($m['received_at']) ?></td>
          <td style="font-family:monospace;"><?= Security::e($m['phone_number']) ?></td>
          <td><?= Security::e(($m['country_name'] ?? '-') . ' / ' . ($m['operator_name'] ?? '-')) ?></td>
          <td><?= Security::e($m['user_name'] ?? '—') ?></td>
          <td><?= Security::e($m['sender_id'] ?? '-') ?></td>
          <td style="color:var(--cyan);font-weight:700;"><?= Security::e($m['extracted_otp'] ?? '-') ?></td>
          <td><span class="badge <?= $m['attribution_status']==='matched'?'badge-ok':'badge-err' ?>"><?= Security::e($m['attribution_status']) ?></span></td>
          <td><?= (int)$m['is_billed'] === 1 ? 'Yes' : 'No' ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap;align-items:center;">
    <span style="color:var(--muted);font-size:13px;">Page <?= $page ?> of <?= $totalPages ?> (<?= number_format($totalRows) ?> rows)</span>
    <?php if ($page > 1): ?><a class="btn btn-outline" href="?status=<?= urlencode($statusFilter) ?>&q=<?= urlencode($search) ?>&page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
    <?php if ($page < $totalPages): ?><a class="btn btn-outline" href="?status=<?= urlencode($statusFilter) ?>&q=<?= urlencode($search) ?>&page=<?= $page + 1 ?>">Next</a><?php endif; ?>
  </div>
</div>
<?php renderAdminFooter(); ?>