<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $action = $_POST['action'] ?? '';
    $uid = (int)($_POST['user_id'] ?? 0);

    if ($action === 'update_email') {
        $newEmail = strtolower(trim($_POST['email'] ?? ''));
        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $err = 'Invalid email address.';
        } else {
            try {
                $pdo->prepare("UPDATE users SET email = ? WHERE id = ?")->execute([$newEmail, $uid]);
                $msg = "User #{$uid} email updated to {$newEmail}.";
            } catch (Throwable $e) {
                $err = 'This email is already used by another user.';
            }
        }
    }

    if ($action === 'toggle_status') {
        $st = ($_POST['new_status'] ?? '') === 'blocked' ? 'blocked' : 'active';
        $pdo->prepare("UPDATE users SET status = ? WHERE id = ?")->execute([$st, $uid]);
        $msg = "User #{$uid} status changed to {$st}.";
    }
}

$users = $pdo->query("
    SELECT u.*, a.name AS agent_name, COALESCE(b.available_balance, 0) AS balance,
      (SELECT COUNT(*) FROM billing_events be WHERE be.user_id = u.id) AS total_sms
    FROM users u
    JOIN agents a ON a.id = u.agent_id
    LEFT JOIN user_balances b ON b.user_id = u.id
    ORDER BY u.id DESC
    LIMIT 200
")->fetchAll();

$pendingResets = 0;
try { $pendingResets = (int)$pdo->query("SELECT COUNT(*) FROM key_reset_requests WHERE status='pending'")->fetchColumn(); } catch (Throwable $e) {}
$csrf = Security::csrfToken();
renderAdminHeader('User Management', 'users');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>

<?php if ($pendingResets > 0): ?><div class="alert-ok">Pending Login Key reset requests: <?= $pendingResets ?> (handled by each user's Agent from Agent &gt; Users).</div><?php endif; ?>
<div class="card">
  <h3 style="margin-bottom:14px;">All Platform Users</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Name</th><th>Agent</th><th>Email (Admin Editable)</th><th>Rate</th><th>SMS</th><th>Balance</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($users as $u): ?>
        <tr>
          <td>#<?= $u['id'] ?></td>
          <td><?= Security::e($u['name']) ?></td>
          <td><?= Security::e($u['agent_name']) ?></td>
          <td>
            <form method="POST" style="display:flex;gap:6px;">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="update_email">
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <input type="email" name="email" value="<?= Security::e($u['email']) ?>" style="width:180px;padding:6px;" required>
              <button class="btn btn-outline" style="padding:6px 10px;">Save</button>
            </form>
          </td>
          <td>$<?= number_format((float)$u['otp_rate'], 4) ?></td>
          <td><?= number_format((int)$u['total_sms']) ?></td>
          <td style="color:var(--cyan);font-weight:700;">$<?= number_format((float)$u['balance'], 4) ?></td>
          <td><span class="badge <?= $u['status']==='active'?'badge-ok':'badge-err' ?>"><?= Security::e($u['status']) ?></span></td>
          <td>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="toggle_status">
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <input type="hidden" name="new_status" value="<?= $u['status']==='active'?'blocked':'active' ?>">
              <button class="btn btn-outline" style="padding:6px 10px;"><?= $u['status']==='active'?'Block':'Unblock' ?></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderAdminFooter(); ?>