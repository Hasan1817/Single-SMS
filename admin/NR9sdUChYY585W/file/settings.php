<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$adminId = (int)$_SESSION['auth_id'];
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $newPass = $_POST['new_password'] ?? '';
    if (strlen($newPass) < 8) {
        $err = 'New password must be at least 8 characters.';
    } else {
        $pdo->prepare("UPDATE admins SET password_hash = ? WHERE id = ?")
            ->execute([password_hash($newPass, PASSWORD_BCRYPT), $adminId]);
        $pdo->prepare("INSERT INTO audit_logs (actor_role, actor_id, action, ip_address) VALUES ('admin', ?, 'admin_password_changed', ?)")
            ->execute([$adminId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
        $msg = 'Super Admin password updated successfully.';
    }
}

$logs = $pdo->query("SELECT * FROM audit_logs ORDER BY id DESC LIMIT 60")->fetchAll();
$csrf = Security::csrfToken();
renderAdminHeader('System Settings & Audit Logs', 'settings');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:12px;">Change Super Admin Password</h3>
  <form method="POST" style="display:flex;gap:10px;flex-wrap:wrap;">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="password" name="new_password" placeholder="New strong password (min 8 chars)" style="flex:1;min-width:240px;" required>
    <button class="btn btn-primary">Update Password</button>
  </form>
</div>

<div class="card">
  <h3 style="margin-bottom:12px;">Recent Audit Logs</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Time (UTC)</th><th>Role</th><th>Actor ID</th><th>Action</th><th>IP Address</th></tr></thead>
      <tbody>
        <?php foreach ($logs as $l): ?>
        <tr>
          <td style="color:var(--muted);"><?= Security::e($l['created_at']) ?></td>
          <td><?= Security::e($l['actor_role']) ?></td>
          <td>#<?= (int)$l['actor_id'] ?></td>
          <td style="color:var(--cyan);"><?= Security::e($l['action']) ?></td>
          <td><?= Security::e($l['ip_address']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderAdminFooter(); ?>