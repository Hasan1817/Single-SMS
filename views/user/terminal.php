<?php
declare(strict_types=1);

$isAgent = (($_SESSION['auth_role'] ?? '') === 'agent');
if ($isAgent) {
    require_once __DIR__ . '/../agent/layout.php';
    renderAgentHeader('Global Terminal', 'terminal');
} else {
    require_once __DIR__ . '/layout.php';
    renderUserHeader('Global Terminal', 'terminal');
}

$pdo = Database::getConnection();
$countryFilter = (int)($_GET['country'] ?? 0);
$operatorFilter = (int)($_GET['operator'] ?? 0);
$search = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;

$sql = "
    SELECT s.phone_number, s.sender_id, s.received_at, c.name AS country_name, o.name AS operator_name
    FROM sms_messages s
    LEFT JOIN countries c ON c.id = s.country_id
    LEFT JOIN operators o ON o.id = s.operator_id
    WHERE 1=1
";
$params = [];
if ($countryFilter > 0) {
    $sql .= " AND s.country_id = ?";
    $params[] = $countryFilter;
}
if ($operatorFilter > 0) {
    $sql .= " AND s.operator_id = ?";
    $params[] = $operatorFilter;
}
if ($search !== '') {
    $sql .= " AND (s.sender_id LIKE ? OR o.name LIKE ? OR c.name LIKE ?)";
    $like = "%{$search}%";
    array_push($params, $like, $like, $like);
}
$countSql = str_replace('SELECT s.phone_number, s.sender_id, s.received_at, c.name AS country_name, o.name AS operator_name', 'SELECT COUNT(*)', $sql);
$cs = $pdo->prepare($countSql);
$cs->execute($params);
$totalRows = (int)$cs->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$sql .= " ORDER BY s.received_at DESC LIMIT " . $perPage . " OFFSET " . (($page - 1) * $perPage);

$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();
$countries = $pdo->query("SELECT id, name FROM countries WHERE status='active' ORDER BY name ASC")->fetchAll();
$operatorsList = $pdo->query("SELECT o.id, o.name, c.name AS country_name FROM operators o JOIN countries c ON c.id=o.country_id WHERE o.status='active' ORDER BY c.name ASC, o.name ASC")->fetchAll();

function maskNumber(string $num): string {
    $len = strlen($num);
    if ($len <= 6) return str_repeat('*', $len);
    return substr($num, 0, 5) . str_repeat('*', $len - 8) . substr($num, -3);
}
?>
<div class="card">
  <form method="GET" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;margin-bottom:14px;">
    <select name="country">
      <option value="0">All Countries</option>
      <?php foreach ($countries as $c): ?>
        <option value="<?= $c['id'] ?>" <?= $countryFilter===(int)$c['id']?'selected':'' ?>><?= Security::e($c['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="operator">
      <option value="0">All Operators</option>
      <?php foreach ($operatorsList as $o): ?>
        <option value="<?= $o['id'] ?>" <?= $operatorFilter===(int)$o['id']?'selected':'' ?>><?= Security::e($o['country_name']) ?> — <?= Security::e($o['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <input name="q" value="<?= Security::e($search) ?>" placeholder="Search operator / service...">
    <button class="btn-sm" style="padding:10px 16px;">Filter</button>
  </form>

  <div class="table-wrap">
    <table>
      <thead><tr><th>Country</th><th>Operator</th><th>Masked Number</th><th>SMS Activity</th><th>Received (UTC)</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= Security::e($r['country_name'] ?? 'N/A') ?></td>
          <td><?= Security::e($r['operator_name'] ?? 'N/A') ?></td>
          <td style="color:var(--cyan);font-family:monospace;"><?= Security::e(maskNumber($r['phone_number'])) ?></td>
          <td>OTP Received (<?= Security::e($r['sender_id'] ?: 'Service') ?>)</td>
          <td style="color:var(--muted);"><?= Security::e($r['received_at']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap;align-items:center;">
    <span style="color:var(--muted);font-size:13px;">Page <?= $page ?> of <?= $totalPages ?> (<?= number_format($totalRows) ?> rows)</span>
    <?php $qs = http_build_query(['country' => $countryFilter, 'operator' => $operatorFilter, 'q' => $search]); ?>
    <?php if ($page > 1): ?><a class="btn-sm" href="?<?= $qs ?>&page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
    <?php if ($page < $totalPages): ?><a class="btn-sm" href="?<?= $qs ?>&page=<?= $page + 1 ?>">Next</a><?php endif; ?>
  </div>
</div>
<script>setTimeout(function(){ if (!document.hidden) { location.reload(); } }, 30000);</script>
<?php $isAgent ? renderAgentFooter() : renderUserFooter(); ?>