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
    'agents' => (int)$pdo->query("SELECT COUNT(*) FROM agents")->fetchColumn(),
    'users' => (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
    'sms_today' => (int)$pdo->query("SELECT COUNT(*) FROM sms_messages WHERE DATE(received_at) = CURDATE()")->fetchColumn(),
];

$rev = $pdo->query("
    SELECT
      COALESCE(SUM(provider_rate), 0) AS provider_rev,
      COALESCE(SUM(agent_rate), 0) AS agent_alloc,
      COALESCE(SUM(user_rate), 0) AS user_earn,
      COALESCE(SUM(platform_margin), 0) AS platform_margin
    FROM billing_events
")->fetch();

renderAdminHeader('Super Admin Dashboard', 'dashboard');
?>
<div class="grid-4">
  <div class="card"><div class="stat-label">Total Providers</div><div class="stat-val"><?= $stats['providers'] ?></div></div>
  <div class="card"><div class="stat-label">Active Countries</div><div class="stat-val"><?= $stats['countries'] ?></div></div>
  <div class="card"><div class="stat-label">Active Operators</div><div class="stat-val"><?= $stats['operators'] ?></div></div>
  <div class="card"><div class="stat-label">Today's SMS</div><div class="stat-val"><?= number_format($stats['sms_today']) ?></div></div>
  <div class="card"><div class="stat-label">Available / Total Numbers</div><div class="stat-val"><?= number_format($stats['numbers_avail']) ?> / <?= number_format($stats['numbers_total']) ?></div></div>
  <div class="card"><div class="stat-label">Total Agents / Users</div><div class="stat-val"><?= $stats['agents'] ?> / <?= $stats['users'] ?></div></div>
  <div class="card"><div class="stat-label">Provider Revenue</div><div class="stat-val">$<?= number_format((float)$rev['provider_rev'], 4) ?></div></div>
  <div class="card"><div class="stat-label">Platform Gross Margin</div><div class="stat-val">$<?= number_format((float)$rev['platform_margin'], 4) ?></div></div>
</div>
<?php renderAdminFooter(); ?>