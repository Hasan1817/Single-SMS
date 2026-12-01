<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';
$pdo = Database::getConnection();
$agentId = (int)$_SESSION['auth_id'];
$msg = ''; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $cur = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $st = $pdo->prepare("SELECT password_hash FROM agents WHERE id=?");
    $st->execute([$agentId]);
    $hash = (string)$st->fetchColumn();
    if (!password_verify($cur, $hash)) { $err = 'Current password is incorrect.'; }
    elseif (strlen($new) < 8) { $err = 'New password must be at least 8 characters.'; }
    else {
        $pdo->prepare("UPDATE agents SET password_hash=? WHERE id=?")->execute([password_hash($new, PASSWORD_BCRYPT), $agentId]);
        try { $pdo->prepare("INSERT INTO audit_logs (actor_role, actor_id, action, ip_address) VALUES ('agent', ?, 'agent_password_changed', ?)")->execute([$agentId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']); } catch (Throwable $e) {}
        $msg = 'Password updated successfully.';
    }
}
$csrf = Security::csrfToken();
renderAgentHeader('Agent Security', 'security');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>
<div class="card"><h3 style="margin-bottom:14px;">Change Password</h3>
<form method="POST"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
<div class="form-grid">
<div><label>Current Password *</label><input type="password" name="current_password" required></div>
<div><label>New Password (min 8) *</label><input type="password" name="new_password" required></div>
</div><button class="btn btn-primary" style="margin-top:14px;">Update Password</button></form></div>
<?php renderAgentFooter(); ?>
