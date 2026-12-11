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

$totalUsers    = (int)$q("SELECT COUNT(*) FROM users WHERE agent_id = ? AND status != 'deleted'", [$agentId]);
$activeUsers   = (int)$q("SELECT COUNT(*) FROM users WHERE agent_id = ? AND status = 'active'", [$agentId]);
$todaySms      = (int)$q("SELECT COUNT(*) FROM billing_events WHERE agent_id = ? AND DATE(billed_at) = date('now')", [$agentId]);
$monthlySms    = (int)$q("SELECT COUNT(*) FROM billing_events WHERE agent_id = ? AND strftime('%Y-%m', billed_at) = strftime('%Y-%m', 'now')", [$agentId]);
// Earnings grouped by currency (CLI Ranges can pay in different currencies).
$moneyByCurrency = function (string $column) use ($pdo, $agentId): string {
    try {
        $st = $pdo->prepare("SELECT COALESCE(currency_symbol, '$') AS sym, COALESCE(SUM({$column}), 0) AS total FROM billing_events WHERE agent_id = ? GROUP BY sym ORDER BY sym ASC");
        $st->execute([$agentId]);
        $parts = [];
        foreach ($st->fetchAll() as $row) {
            if ((float)$row['total'] != 0.0) {
                $parts[] = $row['sym'] . number_format((float)$row['total'], 4);
            }
        }
        return $parts ? implode(' · ', $parts) : '$0.0000';
    } catch (Throwable $e) {
        $st = $pdo->prepare("SELECT COALESCE(SUM({$column}), 0) FROM billing_events WHERE agent_id = ?");
        $st->execute([$agentId]);
        return '$' . number_format((float)$st->fetchColumn(), 4);
    }
};
$agentEarnings = $moneyByCurrency('agent_margin');
$userEarnings  = $moneyByCurrency('user_rate');
$pendingPay    = (int)$q("SELECT COUNT(*) FROM payment_requests WHERE agent_id = ? AND status = 'pending'", [$agentId]);
$approvedPay   = (float)$q("SELECT COALESCE(SUM(amount), 0) FROM payment_requests WHERE agent_id = ? AND status = 'approved'", [$agentId]);
$inactiveUsers = $totalUsers - $activeUsers;
$approvedCount = (int)$q("SELECT COUNT(*) FROM payment_requests WHERE agent_id = ? AND status = 'approved'", [$agentId]);
$rejectedCount = (int)$q("SELECT COUNT(*) FROM payment_requests WHERE agent_id = ? AND status = 'rejected'", [$agentId]);
$pendingResets = 0;
try { $pendingResets = (int)$q("SELECT COUNT(*) FROM key_reset_requests k JOIN users u ON u.id=k.user_id WHERE u.agent_id = ? AND k.status='pending'", [$agentId]); } catch (Throwable $e) {}

renderAgentHeader('Agent Dashboard', 'dashboard');
?>
<div class="grid-4">
  <div class="card"><div class="stat-label">Total / Active Users</div><div class="stat-val"><?= $totalUsers ?> / <?= $activeUsers ?></div></div>
  <div class="card"><div class="stat-label">Inactive Users</div><div class="stat-val"><?= $inactiveUsers ?></div></div>
  <div class="card"><div class="stat-label">Approved / Rejected Payments</div><div class="stat-val"><?= $approvedCount ?> / <?= $rejectedCount ?></div></div>
  <div class="card"><div class="stat-label">Pending Key Reset Requests</div><div class="stat-val"><?= $pendingResets ?></div></div>
  <div class="card"><div class="stat-label">Today's Billable SMS</div><div class="stat-val"><?= number_format($todaySms) ?></div></div>
  <div class="card"><div class="stat-label">Monthly SMS</div><div class="stat-val"><?= number_format($monthlySms) ?></div></div>
  <div class="card"><div class="stat-label">Agent Commission</div><div class="stat-val"><?= Security::e($agentEarnings) ?></div></div>
  <div class="card"><div class="stat-label">Total User Earnings</div><div class="stat-val"><?= Security::e($userEarnings) ?></div></div>
  <div class="card"><div class="stat-label">Pending Payments</div><div class="stat-val"><?= $pendingPay ?></div></div>
  <div class="card"><div class="stat-label">Total Paid to Users</div><div class="stat-val">$<?= number_format($approvedPay, 4) ?></div></div>
</div>
<?php require __DIR__ . '/../partials/live_terminal.php'; ?>
<?php renderAgentFooter(); ?>