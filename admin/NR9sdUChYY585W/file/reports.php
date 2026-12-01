<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();

// CSV Export হ্যান্ডলার
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sms_monster_financial_report_' . gmdate('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Provider', 'Operator', 'Agent', 'User', 'Provider Rate', 'Agent Rate', 'User Rate', 'Platform Margin', 'Agent Margin']);
    $rows = $pdo->query("
        SELECT b.billed_at, p.name AS provider, o.name AS operator, a.name AS agent, u.name AS user,
               b.provider_rate, b.agent_rate, b.user_rate, b.platform_margin, b.agent_margin
        FROM billing_events b
        JOIN providers p ON p.id = b.provider_id
        JOIN operators o ON o.id = b.operator_id
        JOIN agents a ON a.id = b.agent_id
        JOIN users u ON u.id = b.user_id
        ORDER BY b.id DESC
    ");
    while ($r = $rows->fetch(PDO::FETCH_NUM)) {
        fputcsv($out, $r);
    }
    fclose($out);
    exit;
}

$totals = $pdo->query("
    SELECT COUNT(*) AS sms_cnt,
      COALESCE(SUM(provider_rate),0) AS p_rev,
      COALESCE(SUM(agent_rate),0) AS a_alloc,
      COALESCE(SUM(user_rate),0) AS u_earn,
      COALESCE(SUM(platform_margin),0) AS p_margin
    FROM billing_events
")->fetch();

$byOperator = $pdo->query("
    SELECT c.name AS country, o.name AS operator, COUNT(*) AS sms_cnt,
      SUM(b.provider_rate) AS p_rev, SUM(b.platform_margin) AS p_margin
    FROM billing_events b
    JOIN operators o ON o.id = b.operator_id
    JOIN countries c ON c.id = o.country_id
    GROUP BY b.operator_id
    ORDER BY p_rev DESC
")->fetchAll();

$byAgent = $pdo->query("
    SELECT a.name AS agent, COUNT(*) AS sms_cnt,
      SUM(b.agent_rate) AS a_alloc, SUM(b.user_rate) AS u_earn, SUM(b.agent_margin) AS a_margin
    FROM billing_events b
    JOIN agents a ON a.id = b.agent_id
    GROUP BY b.agent_id
    ORDER BY a_alloc DESC
")->fetchAll();

renderAdminHeader('Financial Reports', 'reports');
?>
<div style="display:flex;justify-content:flex-end;margin-bottom:14px;">
  <a href="?export=csv" class="btn btn-primary">Download Full CSV Report</a>
</div>

<div class="grid-4">
  <div class="card"><div class="stat-label">Total Billable SMS</div><div class="stat-val"><?= number_format((int)$totals['sms_cnt']) ?></div></div>
  <div class="card"><div class="stat-label">Provider Revenue</div><div class="stat-val">$<?= number_format((float)$totals['p_rev'], 4) ?></div></div>
  <div class="card"><div class="stat-label">Agent Allocation</div><div class="stat-val">$<?= number_format((float)$totals['a_alloc'], 4) ?></div></div>
  <div class="card"><div class="stat-label">Platform Gross Margin</div><div class="stat-val">$<?= number_format((float)$totals['p_margin'], 4) ?></div></div>
</div>

<div class="card">
  <h3 style="margin-bottom:12px;">Country & Operator Revenue</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Country</th><th>Operator</th><th>Billable SMS</th><th>Provider Revenue</th><th>Platform Margin</th></tr></thead>
      <tbody>
        <?php foreach ($byOperator as $r): ?>
        <tr>
          <td><?= Security::e($r['country']) ?></td>
          <td><?= Security::e($r['operator']) ?></td>
          <td><?= number_format((int)$r['sms_cnt']) ?></td>
          <td>$<?= number_format((float)$r['p_rev'], 4) ?></td>
          <td style="color:var(--cyan);font-weight:700;">$<?= number_format((float)$r['p_margin'], 4) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <h3 style="margin-bottom:12px;">Agent Performance</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Agent</th><th>Billable SMS</th><th>Agent Allocation</th><th>User Earnings</th><th>Agent Margin</th></tr></thead>
      <tbody>
        <?php foreach ($byAgent as $r): ?>
        <tr>
          <td><?= Security::e($r['agent']) ?></td>
          <td><?= number_format((int)$r['sms_cnt']) ?></td>
          <td>$<?= number_format((float)$r['a_alloc'], 4) ?></td>
          <td>$<?= number_format((float)$r['u_earn'], 4) ?></td>
          <td style="color:var(--cyan);font-weight:700;">$<?= number_format((float)$r['a_margin'], 4) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderAdminFooter(); ?>