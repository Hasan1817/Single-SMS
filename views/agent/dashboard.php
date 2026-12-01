<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$agentId = (int)$_SESSION['auth_id'];

$q = function(string $sql, array $params = []) use ($pdo) {
    $s = $pdo->prepare($sql);
    $s->execute($params);
    return $s->fetchColumn();
};

$totalUsers    = (int)$q("SELECT COUNT(*) FROM users WHERE agent_id = ?", [$agentId]);
$activeUsers   = (int)$q("SELECT COUNT(*) FROM users WHERE agent_id = ? AND status = 'active'", [$agentId]);
$todaySms      = (int)$q("SELECT COUNT(*) FROM billing_events WHERE agent_id = ? AND DATE(billed_at) = CURDATE()", [$agentId]);
$monthlySms    = (int)$q("SELECT COUNT(*) FROM billing_events WHERE agent_id = ? AND YEAR(billed_at)=YEAR(CURDATE()) AND MONTH(billed_at)=MONTH(CURDATE())", [$agentId]);
$agentEarnings = (float)$q("SELECT COALESCE(SUM(agent_margin), 0) FROM billing_events WHERE agent_id = ?", [$agentId]);
$userEarnings  = (float)$q("SELECT COALESCE(SUM(user_rate), 0) FROM billing_events WHERE agent_id = ?", [$agentId]);
$pendingPay    = (int)$q("SELECT COUNT(*) FROM payment_requests WHERE agent_id = ? AND status = 'pending'", [$agentId]);
$approvedPay   = (float)$q("SELECT COALESCE(SUM(amount), 0) FROM payment_requests WHERE agent_id = ? AND status = 'approved'", [$agentId]);

renderAgentHeader('Agent Dashboard', 'dashboard');
?>
<div class="grid-4">
  <div class="card"><div class="stat-label">Total / Active Users</div><div class="stat-val"><?= $totalUsers ?> / <?= $activeUsers ?></div></div>
  <div class="card"><div class="stat-label">Today's Billable SMS</div><div class="stat-val"><?= number_format($todaySms) ?></div></div>
  <div class="card"><div class="stat-label">Monthly SMS</div><div class="stat-val"><?= number_format($monthlySms) ?></div></div>
  <div class="card"><div class="stat-label">Agent Commission</div><div class="stat-val">$<?= number_format($agentEarnings, 4) ?></div></div>
  <div class="card"><div class="stat-label">Total User Earnings</div><div class="stat-val">$<?= number_format($userEarnings, 4) ?></div></div>
  <div class="card"><div class="stat-label">Pending Payments</div><div class="stat-val"><?= $pendingPay ?></div></div>
  <div class="card"><div class="stat-label">Total Paid to Users</div><div class="stat-val">$<?= number_format($approvedPay, 4) ?></div></div>
</div>
<?php renderAgentFooter(); ?>