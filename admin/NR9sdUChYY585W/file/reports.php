<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/../../../app/Services/ReconciliationService.php';

$pdo = Database::getConnection();

$exportSql = "SELECT b.billed_at, p.name AS provider, o.name AS operator, a.name AS agent, u.name AS user, b.provider_rate, b.agent_rate, b.user_rate, b.platform_margin, b.agent_margin FROM billing_events b JOIN providers p ON p.id=b.provider_id JOIN operators o ON o.id=b.operator_id JOIN agents a ON a.id=b.agent_id JOIN users u ON u.id=b.user_id ORDER BY b.id DESC";
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sms_monster_financial_report_' . gmdate('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Provider', 'Operator', 'Agent', 'User', 'Provider Rate', 'Agent Rate', 'User Rate', 'Platform Margin', 'Agent Margin']);
    $rows = $pdo->query($exportSql);
    while ($r = $rows->fetch(PDO::FETCH_NUM)) { fputcsv($out, $r); }
    fclose($out); exit;
}
if (($_GET['export'] ?? '') === 'xls') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="sms_monster_financial_report_' . gmdate('Y-m-d') . '.xls"');
    echo "<table border=\"1\"><tr><th>Date</th><th>Provider</th><th>Operator</th><th>Agent</th><th>User</th><th>Provider Rate</th><th>Agent Rate</th><th>User Rate</th><th>Platform Margin</th><th>Agent Margin</th></tr>";
    $rows = $pdo->query($exportSql);
    while ($r = $rows->fetch(PDO::FETCH_ASSOC)) {
        echo '<tr>';
        foreach ($r as $v) { echo '<td>' . Security::e((string)$v) . '</td>'; }
        echo '</tr>';
    }
    echo '</table>'; exit;
}

$totals = $pdo->query("SELECT COUNT(*) AS sms_cnt, COALESCE(SUM(provider_rate),0) AS p_rev, COALESCE(SUM(agent_rate),0) AS a_alloc, COALESCE(SUM(user_rate),0) AS u_earn, COALESCE(SUM(platform_margin),0) AS p_margin FROM billing_events")->fetch();
$byOperator = $pdo->query("SELECT c.name AS country, o.name AS operator, COUNT(*) AS sms_cnt, SUM(b.provider_rate) AS p_rev, SUM(b.platform_margin) AS p_margin FROM billing_events b JOIN operators o ON o.id=b.operator_id JOIN countries c ON c.id=o.country_id GROUP BY b.operator_id ORDER BY p_rev DESC")->fetchAll();
$byProvider = $pdo->query("SELECT p.name AS provider, COUNT(*) AS sms_cnt, SUM(b.provider_rate) AS p_rev, SUM(b.platform_margin) AS p_margin FROM billing_events b JOIN providers p ON p.id=b.provider_id GROUP BY b.provider_id ORDER BY p_rev DESC")->fetchAll();
$byCountry = $pdo->query("SELECT c.name AS country, COUNT(*) AS sms_cnt, SUM(b.provider_rate) AS p_rev, SUM(b.platform_margin) AS p_margin FROM billing_events b JOIN operators o ON o.id=b.operator_id JOIN countries c ON c.id=o.country_id GROUP BY c.id ORDER BY p_rev DESC")->fetchAll();
$byAgent = $pdo->query("SELECT a.name AS agent, COUNT(*) AS sms_cnt, SUM(b.agent_rate) AS a_alloc, SUM(b.user_rate) AS u_earn, SUM(b.agent_margin) AS a_margin FROM billing_events b JOIN agents a ON a.id=b.agent_id GROUP BY b.agent_id ORDER BY a_alloc DESC")->fetchAll();
$monthly = $pdo->query("SELECT DATE_FORMAT(billed_at,'%Y-%m') AS month, COUNT(*) AS sms_cnt, SUM(provider_rate) AS p_rev, SUM(user_rate) AS u_earn, SUM(platform_margin) AS p_margin FROM billing_events GROUP BY month ORDER BY month DESC LIMIT 12")->fetchAll();
try { $recon = ReconciliationService::summary(); } catch (Throwable $e) { $recon = ['pending' => 0, 'provider_cdr' => 0, 'internal_sms' => 0, 'provider_only' => 0, 'internal_only' => 0, 'quarantined' => 0]; }

renderAdminHeader('Financial Reports', 'reports');
?>
<div style="display:flex;justify-content:flex-end;gap:8px;margin-bottom:14px;flex-wrap:wrap;">
  <a href="?export=csv" class="btn btn-primary">Download CSV</a>
  <a href="?export=xls" class="btn btn-primary">Download Excel</a>
</div>
<div class="grid-4">
  <div class="card"><div class="stat-label">Total Billable SMS</div><div class="stat-val"><?= number_format((int)$totals['sms_cnt']) ?></div></div>
  <div class="card"><div class="stat-label">Provider Revenue</div><div class="stat-val">$<?= number_format((float)$totals['p_rev'], 4) ?></div></div>
  <div class="card"><div class="stat-label">Agent Allocation</div><div class="stat-val">$<?= number_format((float)$totals['a_alloc'], 4) ?></div></div>
  <div class="card"><div class="stat-label">User Earnings</div><div class="stat-val">$<?= number_format((float)$totals['u_earn'], 4) ?></div></div>
  <div class="card"><div class="stat-label">Platform Gross Margin</div><div class="stat-val">$<?= number_format((float)$totals['p_margin'], 4) ?></div></div>
  <div class="card"><div class="stat-label">Pending Reconciliation</div><div class="stat-val"><?= number_format((int)$recon['pending']) ?></div></div>
</div>
<div class="card"><h3 style="margin-bottom:12px;">Reconciliation Summary</h3><p>Provider CDR: <?= number_format((int)$recon['provider_cdr']) ?> | Internal SMS: <?= number_format((int)$recon['internal_sms']) ?> | Provider-only: <?= number_format((int)$recon['provider_only']) ?> | Internal-only: <?= number_format((int)$recon['internal_only']) ?> | Quarantined: <?= number_format((int)$recon['quarantined']) ?></p></div>
<?php
function sms_report_table(string $title, array $heads, array $rows, array $keys, array $moneyKeys = []): void {
    echo '<div class="card"><h3 style="margin-bottom:12px;">' . Security::e($title) . '</h3><div class="table-wrap"><table><thead><tr>';
    foreach ($heads as $h) { echo '<th>' . Security::e($h) . '</th>'; }
    echo '</tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr>';
        foreach ($keys as $k) {
            $v = $r[$k] ?? '';
            echo '<td>' . (in_array($k, $moneyKeys, true) ? '$' . number_format((float)$v, 4) : Security::e((string)$v)) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div></div>';
}
sms_report_table('Provider-wise Revenue', ['Provider', 'SMS', 'Provider Revenue', 'Platform Margin'], $byProvider, ['provider', 'sms_cnt', 'p_rev', 'p_margin'], ['p_rev', 'p_margin']);
sms_report_table('Country-wise Revenue', ['Country', 'SMS', 'Provider Revenue', 'Platform Margin'], $byCountry, ['country', 'sms_cnt', 'p_rev', 'p_margin'], ['p_rev', 'p_margin']);
sms_report_table('Country & Operator Revenue', ['Country', 'Operator', 'SMS', 'Provider Revenue', 'Platform Margin'], $byOperator, ['country', 'operator', 'sms_cnt', 'p_rev', 'p_margin'], ['p_rev', 'p_margin']);
sms_report_table('Agent Performance', ['Agent', 'SMS', 'Agent Allocation', 'User Earnings', 'Agent Margin'], $byAgent, ['agent', 'sms_cnt', 'a_alloc', 'u_earn', 'a_margin'], ['a_alloc', 'u_earn', 'a_margin']);
sms_report_table('Monthly Reports', ['Month', 'SMS', 'Provider Revenue', 'User Earnings', 'Platform Margin'], $monthly, ['month', 'sms_cnt', 'p_rev', 'u_earn', 'p_margin'], ['p_rev', 'u_earn', 'p_margin']);
renderAdminFooter();
