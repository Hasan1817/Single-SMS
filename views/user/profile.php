<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$uid = (int)$_SESSION['auth_id'];
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    if (($_POST['action'] ?? '') === 'change_password') {
        $cur = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $cfm = (string)($_POST['confirm_password'] ?? '');
        try {
            $row = $pdo->prepare("SELECT password_hash FROM users WHERE id = ? LIMIT 1");
            $row->execute([$uid]);
            $hash = $row->fetchColumn();
        } catch (Throwable $e) {
            $msg = 'Password change is not available yet. Please ask the Super Admin to re-import database/database.sql once.';
            $hash = null;
        }
        if (!empty($msg)) {
            // fall through to display
        } elseif ($hash && !password_verify($cur, $hash)) {
            $msg = 'Current password is wrong.';
        } elseif (strlen($new) < 8) {
            $msg = 'New password must be at least 8 characters.';
        } elseif ($new !== $cfm) {
            $msg = 'New password and confirmation do not match.';
        } else {
            $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([password_hash($new, PASSWORD_BCRYPT), $uid]);
            $msg = 'Password changed successfully.';
        }
    } elseif (($_POST['action'] ?? '') === 'request_key_reset') {
        $chk = $pdo->prepare("SELECT id FROM key_reset_requests WHERE user_id=? AND status='pending' LIMIT 1");
        $chk->execute([$uid]);
        if (!$chk->fetch()) {
            $pdo->prepare("INSERT INTO key_reset_requests (user_id, status) VALUES (?, 'pending')")->execute([$uid]);
        }
        $msg = 'Login Key reset request sent to your Agent.';
    } else {
        $pdo->prepare("UPDATE users SET name = ?, telegram_username = ?, whatsapp_number = ? WHERE id = ?")
            ->execute([trim($_POST['name']), trim($_POST['telegram_username']), trim($_POST['whatsapp_number']), $uid]);
        $_SESSION['auth_name'] = trim($_POST['name']);
        $msg = 'Profile updated successfully.';
    }
}
$resetPending = false;
try {
    $rp = $pdo->prepare("SELECT id FROM key_reset_requests WHERE user_id=? AND status='pending' LIMIT 1");
    $rp->execute([$uid]);
    $resetPending = (bool)$rp->fetch();
} catch (Throwable $e) {}

$st = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
$st->execute([$uid]);
$u = $st->fetch();
$plainKey = Security::decrypt($u['login_key_encrypted']);
$csrf = Security::csrfToken();

renderUserHeader('My Profile', 'profile');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:14px;">Account Information</h3>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <div style="margin-bottom:12px;"><label>Name</label><input name="name" value="<?= Security::e($u['name']) ?>" required></div>
    <div style="margin-bottom:12px;"><label>Username (you log in with this)</label><input value="<?= Security::e($u['username'] ?? 'Not set — ask your Agent') ?>" disabled></div>
    <div style="margin-bottom:12px;"><label>Email (Super Admin Only)</label><input value="<?= Security::e($u['email']) ?>" disabled></div>
    <div style="margin-bottom:12px;"><label>Telegram Username</label><input name="telegram_username" value="<?= Security::e($u['telegram_username']) ?>"></div>
    <div style="margin-bottom:16px;"><label>WhatsApp Number</label><input name="whatsapp_number" value="<?= Security::e($u['whatsapp_number']) ?>"></div>
    <button class="btn-get">Save Profile</button>
  </form>
</div>

<div class="card">
  <h3 style="margin-bottom:14px;">Change Password</h3>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="change_password">
    <?php if (!empty($u['password_hash'])): ?>
    <div style="margin-bottom:12px;"><label>Current Password</label><input type="password" name="current_password" required autocomplete="current-password"></div>
    <?php endif; ?>
    <div style="margin-bottom:12px;"><label>New Password</label><input type="password" name="new_password" required autocomplete="new-password"></div>
    <div style="margin-bottom:16px;"><label>Confirm New Password</label><input type="password" name="confirm_password" required autocomplete="new-password"></div>
    <button class="btn-get">Change Password</button>
  </form>
</div>

<div class="card">
  <h3 style="margin-bottom:10px;">Login Key (old system — still works)</h3>
  <div style="display:flex;gap:8px;align-items:center;">
    <input type="password" id="myKeyField" value="<?= Security::e($plainKey) ?>" readonly>
    <button class="btn-sm" type="button" onclick="const f=document.getElementById('myKeyField');f.type=f.type==='password'?'text':'password';">Show</button>
    <button class="btn-sm" type="button" onclick="copyText('<?= Security::e($plainKey) ?>','Login Key')">Copy</button>
  </div>
  <form method="POST" style="margin-top:14px;">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="request_key_reset">
    <button class="btn-get" type="submit" <?= $resetPending ? 'disabled' : '' ?>><?= $resetPending ? 'Reset Request Pending' : 'Request Login Key Reset' ?></button>
  </form>
</div>
<?php renderUserFooter(); ?>