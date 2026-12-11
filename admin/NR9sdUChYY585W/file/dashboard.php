<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();

$stats = [
    'providers' => (int)$pdo->query("SELECT COUNT(*) FROM providers")->fetchColumn(),
    'countries' => (int)$pdo->query("SELECT COUNT(*) FROM countries WHERE status='active'")->fetchColumn(),
    'operators' => (int)$pdo->query("SELECT COUNT(*) FROM operators WHERE status='active'")->fetchColumn(),
    'numbers_total' => (int)$pdo->query("SELECT COUNT(*) FROM numbers")->fetchColumn(),
    'numbers_avail' => (int)$pdo->query("SELECT COUNT(*) FROM numbers WHERE status='available'")->fetchColumn(),
    'numbers_alloc' => (int)$pdo->query("SELECT COUNT(*) FROM numbers WHERE status='allocated'")->fetchColumn(),
    'agents' => (int)$pdo->query("SELECT COUNT(*) FROM agents")->fetchColumn(),
    'cli_ranges' => 0,
    'agent_withdraw_pending' => 0,
    'sms_today' => (int)$pdo->query("SELECT COUNT(*) FROM sms_messages WHERE DATE(received_at) = date('now')")->fetchColumn(),
    'sms_month' => (int)$pdo->query("SELECT COUNT(*) FROM sms_messages WHERE strftime('%Y-%m', received_at) = strftime('%Y-%m', 'now')")->fetchColumn(),
    'sms_total' => (int)$pdo->query("SELECT COUNT(*) FROM sms_messages")->fetchColumn(),
];

$rev = $pdo->query("SELECT COALESCE(SUM(provider_rate),0) AS provider_rev, COALESCE(SUM(agent_rate),0) AS agent_alloc, COALESCE(SUM(platform_margin),0) AS platform_margin FROM billing_events")->fetch();

// User information (total users, user earnings) lives in the Agent account
// only — the Super Admin sees agents, CLI ranges and agent withdrawals.
try {
    $stats['cli_ranges'] = (int)$pdo->query("SELECT COUNT(*) FROM cli_ranges WHERE status='active'")->fetchColumn();
    $stats['agent_withdraw_pending'] = (int)$pdo->query("SELECT COUNT(*) FROM agent_payment_requests WHERE status='pending'")->fetchColumn();
} catch (Throwable $e) {
    // Older database without the new tables yet.
}

// Danger SMS: received on numbers no user had collected. Their balance
// belongs to the Admin/platform only (see the Danger SMS section).
$dangerCount = 0;
$dangerBalance = '$0.0000';
try {
    $dangerCount = (int)$pdo->query("SELECT COUNT(*) FROM sms_messages WHERE is_danger = 1")->fetchColumn();
    $parts = [];
    foreach ($pdo->query("SELECT COALESCE(danger_currency, '$') AS sym, COALESCE(SUM(danger_amount), 0) AS total FROM sms_messages WHERE is_danger = 1 GROUP BY sym ORDER BY sym ASC")->fetchAll() as $row) {
        if ((float)$row['total'] != 0.0) {
            $parts[] = $row['sym'] . number_format((float)$row['total'], 4);
        }
    }
    if ($parts) $dangerBalance = implode(' · ', $parts);
} catch (Throwable $e) {
    // Older database without the Danger columns yet.
}

function sms_bar_chart(string $title, array $rows, string $labelKey, string $valueKey, bool $money = false): void
{
    $max = 0.0;
    foreach ($rows as $r) { $max = max($max, (float)$r[$valueKey]); }
    echo '<div class="card"><h3 style="margin-bottom:12px;">' . Security::e($title) . '</h3>';
    if (!$rows) { echo '<p style="color:var(--muted);font-size:13px;">No data yet.</p></div>'; return; }
    $w = 640; $barH = 22; $gap = 8; $h = count($rows) * ($barH + $gap) + 10;
    echo '<div class="table-wrap"><svg viewBox="0 0 ' . $w . ' ' . $h . '" width="100%" height="' . $h . '" role="img" aria-label="' . Security::e($title) . '">';
    $y = 5;
    foreach ($rows as $r) {
        $v = (float)$r[$valueKey];
        $bw = $max > 0 ? max(2, (int)(($v / $max) * 320)) : 2;
        $label = Security::e((string)$r[$labelKey]);
        $val = $money ? '$' . number_format($v, 4) : number_format($v);
        echo '<text x="0" y="' . ($y + 15) . '" fill="#94a3b8" font-size="12">' . $label . '</text>';
        echo '<rect x="190" y="' . $y . '" width="' . $bw . '" height="' . $barH . '" rx="4" fill="#00e5ff"></rect>';
        echo '<text x="' . (196 + $bw) . '" y="' . ($y + 15) . '" fill="#f1f5f9" font-size="12">' . $val . '</text>';
        $y += $barH + $gap;
    }
    echo '</svg></div></div>';
}

$daily = $pdo->query("SELECT DATE(received_at) AS d, COUNT(*) AS c FROM sms_messages WHERE received_at >= date('now', '-13 days') GROUP BY DATE(received_at) ORDER BY d ASC")->fetchAll();
$byCountry = $pdo->query("SELECT c.name AS label, COUNT(*) AS c FROM sms_messages s JOIN countries c ON c.id=s.country_id GROUP BY s.country_id ORDER BY c DESC LIMIT 10")->fetchAll();
$byOperator = $pdo->query("SELECT o.name AS label, COUNT(*) AS c FROM sms_messages s JOIN operators o ON o.id=s.operator_id GROUP BY s.operator_id ORDER BY c DESC LIMIT 10")->fetchAll();
$byProvider = $pdo->query("SELECT p.name AS label, COUNT(*) AS c FROM sms_messages s JOIN providers p ON p.id=s.provider_id GROUP BY s.provider_id ORDER BY c DESC LIMIT 10")->fetchAll();
$monthly = $pdo->query("SELECT strftime('%Y-%m', billed_at) AS label, SUM(provider_rate) AS c FROM billing_events WHERE billed_at >= date('now', '-5 months') GROUP BY label ORDER BY label ASC")->fetchAll();
$agentPerf = $pdo->query("SELECT a.name AS label, SUM(b.agent_margin) AS c FROM billing_events b JOIN agents a ON a.id=b.agent_id GROUP BY b.agent_id ORDER BY c DESC LIMIT 10")->fetchAll();

renderAdminHeader('Super Admin Dashboard', 'dashboard');
?>
<div class="grid-4">
  <div class="card"><div class="stat-label">Total Providers</div><div class="stat-val"><?= $stats['providers'] ?></div></div>
  <div class="card"><div class="stat-label">Active Countries</div><div class="stat-val"><?= $stats['countries'] ?></div></div>
  <div class="card"><div class="stat-label">Active Operators</div><div class="stat-val"><?= $stats['operators'] ?></div></div>
  <div class="card"><div class="stat-label">Today's SMS</div><div class="stat-val"><?= number_format($stats['sms_today']) ?></div></div>
  <div class="card"><div class="stat-label">Monthly / Total SMS</div><div class="stat-val"><?= number_format($stats['sms_month']) ?> / <?= number_format($stats['sms_total']) ?></div></div>
  <div class="card"><div class="stat-label">Available / Allocated / Total Numbers</div><div class="stat-val"><?= number_format($stats['numbers_avail']) ?> / <?= number_format($stats['numbers_alloc']) ?> / <?= number_format($stats['numbers_total']) ?></div></div>
  <div class="card"><div class="stat-label">Total Agents</div><div class="stat-val"><?= $stats['agents'] ?></div></div>
  <div class="card"><div class="stat-label">Active CLI Ranges</div><div class="stat-val"><?= $stats['cli_ranges'] ?></div></div>
  <div class="card"><div class="stat-label">Pending Agent Withdrawals</div><div class="stat-val"><?= $stats['agent_withdraw_pending'] ?></div></div>
  <div class="card"><div class="stat-label">Provider Revenue</div><div class="stat-val">$<?= number_format((float)$rev['provider_rev'], 4) ?></div></div>
  <div class="card"><div class="stat-label">Agent Allocation</div><div class="stat-val">$<?= number_format((float)$rev['agent_alloc'], 4) ?></div></div>
  <div class="card"><div class="stat-label">Platform Gross Margin</div><div class="stat-val">$<?= number_format((float)$rev['platform_margin'], 4) ?></div></div>
  <div class="card"><div class="stat-label">Danger SMS (Admin only)</div><div class="stat-val"><?= number_format($dangerCount) ?></div></div>
  <div class="card"><div class="stat-label">Danger Balance (Admin)</div><div class="stat-val"><?= Security::e($dangerBalance) ?></div></div>
</div>
<?php require __DIR__ . '/../../../views/partials/live_terminal.php'; ?>
<?php
sms_bar_chart('Daily SMS (last 14 days)', $daily, 'd', 'c');
sms_bar_chart('Country-wise SMS', $byCountry, 'label', 'c');
sms_bar_chart('Operator-wise SMS', $byOperator, 'label', 'c');
sms_bar_chart('Provider-wise SMS', $byProvider, 'label', 'c');
sms_bar_chart('Monthly Revenue', $monthly, 'label', 'c', true);
sms_bar_chart('Agent Performance (margin)', $agentPerf, 'label', 'c', true);
renderAdminFooter();
