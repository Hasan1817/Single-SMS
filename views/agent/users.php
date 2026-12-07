<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$agentId = (int)$_SESSION['auth_id'];
$msg = ''; $err = '';

// সিস্টেমের সর্বোচ্চ Agent Rate বের করা (User Rate যেন Agent Rate-এর বেশি না হয়)
$maxAgentRate = (float)$pdo->query("SELECT COALESCE(MAX(agent_rate), 0.010000) FROM operators WHERE status = 'active'")->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $name  = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $username = trim($_POST['username'] ?? '');
        $pass  = (string)($_POST['password'] ?? '');
        $tg    = trim($_POST['telegram_username'] ?? '');
        $wa    = trim($_POST['whatsapp_number'] ?? '');
        $rate  = (float)($_POST['otp_rate'] ?? 0);

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err = 'Valid Name and Email are required.';
        } elseif (!preg_match('/^[A-Za-z0-9_.\-]{3,32}$/', $username)) {
            $err = 'Username is required (3–32 characters: letters, numbers, _ . -).';
        } elseif (strlen($pass) < 8) {
            $err = 'Password is required (at least 8 characters). Give it to the user — they will log in with this username and password.';
        } elseif ($rate < 0 || $rate > $maxAgentRate) {
            $err = "User OTP Rate cannot exceed maximum Agent Rate ($" . number_format($maxAgentRate, 4) . ").";
        } else {
            try {
                $plainKey = Security::generateLoginKey();
                $keyHash  = password_hash($plainKey, PASSWORD_BCRYPT);
                $keyEnc   = Security::encrypt($plainKey);

                $pdo->beginTransaction();
                $stmt = $pdo->prepare("
                    INSERT INTO users (agent_id, name, email, username, password_hash, telegram_username, whatsapp_number, login_key_hash, login_key_encrypted, login_key_fingerprint, otp_rate, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')
                ");
                $stmt->execute([$agentId, $name, $email, $username, password_hash($pass, PASSWORD_BCRYPT), $tg, $wa, $keyHash, $keyEnc, Security::loginKeyFingerprint($plainKey), $rate]);
                $uid = (int)$pdo->lastInsertId();

                $pdo->prepare("INSERT INTO user_balances (user_id) VALUES (?)")->execute([$uid]);
                $pdo->prepare("INSERT INTO rate_versions (entity_type, entity_id, user_rate, changed_by_role, changed_by_id) VALUES ('user', ?, ?, 'agent', ?)")
                    ->execute([$uid, $rate, $agentId]);
                $pdo->commit();

                $msg = "User '{$name}' created! Username: {$username} — Password: {$pass} (share these with the user; they log in with them).";
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $err = 'Username or Email already exists, or failed to create user.';
            }
        }
    }

    if ($action === 'update_rate') {
        $uid  = (int)($_POST['user_id'] ?? 0);
        $rate = (float)($_POST['otp_rate'] ?? 0);
        if ($rate < 0 || $rate > $maxAgentRate) {
            $err = "Rate must be between $0.0000 and $" . number_format($maxAgentRate, 4);
        } else {
            $upd = $pdo->prepare("UPDATE users SET otp_rate = ? WHERE id = ? AND agent_id = ?");
            $upd->execute([$rate, $uid, $agentId]);
            if ($upd->rowCount() > 0) {
                $pdo->prepare("INSERT INTO rate_versions (entity_type, entity_id, user_rate, changed_by_role, changed_by_id) VALUES ('user', ?, ?, 'agent', ?)")
                    ->execute([$uid, $rate, $agentId]);
                $msg = "Updated OTP rate for User #{$uid} to $" . number_format($rate, 4);
            }
        }
    }

    if ($action === 'reset_key' || $action === 'approve_reset_request') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $newKey = Security::generateLoginKey();
        $upd = $pdo->prepare("UPDATE users SET login_key_hash = ?, login_key_encrypted = ?, login_key_fingerprint = ? WHERE id = ? AND agent_id = ?");
        $upd->execute([password_hash($newKey, PASSWORD_BCRYPT), Security::encrypt($newKey), Security::loginKeyFingerprint($newKey), $uid, $agentId]);
        if ($upd->rowCount() > 0) {
            if ($action === 'approve_reset_request') {
                try { $pdo->prepare("UPDATE key_reset_requests SET status='completed', processed_by_agent_id=?, processed_at=NOW() WHERE user_id=? AND status='pending'")->execute([$agentId, $uid]); } catch (Throwable $e) {}
                try { $pdo->prepare("INSERT INTO notifications (recipient_role, recipient_id, title, message) VALUES ('user', ?, 'Login Key Reset', 'Your Login Key was reset by your Agent. Please collect the new key from your Agent.')")->execute([$uid]); } catch (Throwable $e) {}
            }
            $msg = "New Login Key for User #{$uid}: {$newKey}";
        }
    }

    if ($action === 'edit_user') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $username = trim($_POST['username'] ?? '');
        $newPass = (string)($_POST['new_password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err = 'Valid Name and Email are required.';
        } elseif (!preg_match('/^[A-Za-z0-9_.\-]{3,32}$/', $username)) {
            $err = 'Username is required (3–32 characters: letters, numbers, _ . -).';
        } elseif ($newPass !== '' && strlen($newPass) < 8) {
            $err = 'New password must be at least 8 characters (leave empty to keep the current password).';
        } else {
            try {
                if ($newPass !== '') {
                    $pdo->prepare("UPDATE users SET name=?, email=?, username=?, password_hash=?, telegram_username=?, whatsapp_number=? WHERE id=? AND agent_id=?")
                        ->execute([$name, $email, $username, password_hash($newPass, PASSWORD_BCRYPT), trim($_POST['telegram_username'] ?? ''), trim($_POST['whatsapp_number'] ?? ''), $uid, $agentId]);
                    $msg = "User #{$uid} updated. New password: {$newPass} — share it with the user.";
                } else {
                    $pdo->prepare("UPDATE users SET name=?, email=?, username=?, telegram_username=?, whatsapp_number=? WHERE id=? AND agent_id=?")
                        ->execute([$name, $email, $username, trim($_POST['telegram_username'] ?? ''), trim($_POST['whatsapp_number'] ?? ''), $uid, $agentId]);
                    $msg = "User #{$uid} updated.";
                }
            } catch (Throwable $e) { $err = 'Username or Email already exists.'; }
        }
    }

    if ($action === 'toggle_status') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $st  = ($_POST['new_status'] ?? '') === 'blocked' ? 'blocked' : 'active';
        $pdo->prepare("UPDATE users SET status = ? WHERE id = ? AND agent_id = ?")->execute([$st, $uid, $agentId]);
        $msg = "User #{$uid} status changed to {$st}.";
    }

    if ($action === 'delete_user') {
        $uid = (int)($_POST['user_id'] ?? 0);
        // Soft delete: the account can no longer log in and disappears from
        // the Agent's lists, while billing history stays intact.
        try {
            $del = $pdo->prepare("UPDATE users SET status = 'deleted' WHERE id = ? AND agent_id = ?");
            $del->execute([$uid, $agentId]);
            if ($del->rowCount() > 0) {
                $msg = "User #{$uid} deleted. The account can no longer log in.";
            }
        } catch (Throwable $e) {
            $err = 'Delete is not available yet. Please ask the Super Admin to re-import database/database.sql once.';
        }
    }
}

$uStmt = $pdo->prepare("
    SELECT u.*, COALESCE(b.available_balance, 0) AS balance,
      (SELECT COUNT(*) FROM billing_events be WHERE be.user_id = u.id) AS total_sms
    FROM users u
    LEFT JOIN user_balances b ON b.user_id = u.id
    WHERE u.agent_id = ? AND u.status != 'deleted'
    ORDER BY u.id DESC
");
$uStmt->execute([$agentId]);
$users = $uStmt->fetchAll();

$resetReqs = [];
try {
    $rr = $pdo->prepare("SELECT k.*, u.name AS user_name FROM key_reset_requests k JOIN users u ON u.id=k.user_id WHERE u.agent_id=? AND k.status='pending' ORDER BY k.id DESC");
    $rr->execute([$agentId]);
    $resetReqs = $rr->fetchAll();
} catch (Throwable $e) {}
$viewUser = null; $editUser = null; $historyRows = [];
foreach ($users as $u) {
    if ((int)$u['id'] === (int)($_GET['view'] ?? 0)) { $viewUser = $u; }
    if ((int)$u['id'] === (int)($_GET['edit'] ?? 0)) { $editUser = $u; }
}
if ((int)($_GET['history'] ?? 0) > 0) {
    $hs = $pdo->prepare("SELECT pr.*, pm.name AS method_name FROM payment_requests pr JOIN user_payment_accounts upa ON upa.id=pr.payment_account_id JOIN payment_methods pm ON pm.id=upa.payment_method_id WHERE pr.user_id=? AND pr.agent_id=? ORDER BY pr.id DESC");
    $hs->execute([(int)$_GET['history'], $agentId]);
    $historyRows = $hs->fetchAll();
}
$csrf = Security::csrfToken();
renderAgentHeader('User Management & Rates', 'users');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>
<?php if ($resetReqs): ?><div class="card"><h3 style="margin-bottom:10px;">Pending Login Key Reset Requests</h3>
<?php foreach ($resetReqs as $rq): ?><form method="POST" style="display:flex;gap:8px;align-items:center;margin-bottom:8px;flex-wrap:wrap;"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="action" value="approve_reset_request"><input type="hidden" name="user_id" value="<?= (int)$rq['user_id'] ?>"><span><?= Security::e($rq['user_name']) ?> (#<?= (int)$rq['user_id'] ?>) requested <?= Security::e($rq['requested_at']) ?></span><button class="btn btn-primary">Approve & Generate New Key</button></form><?php endforeach; ?></div><?php endif; ?>
<?php if ($viewUser): ?><div class="card"><h3 style="margin-bottom:10px;">User #<?= (int)$viewUser['id'] ?></h3><p><strong><?= Security::e($viewUser['name']) ?></strong> — <?= Security::e($viewUser['email']) ?><br>Telegram: <?= Security::e($viewUser['telegram_username'] ?? '-') ?> | WhatsApp: <?= Security::e($viewUser['whatsapp_number'] ?? '-') ?><br>Rate: $<?= number_format((float)$viewUser['otp_rate'], 4) ?> | SMS: <?= number_format((int)$viewUser['total_sms']) ?> | Balance: $<?= number_format((float)$viewUser['balance'], 4) ?> | Status: <?= Security::e($viewUser['status']) ?> | Registered: <?= Security::e($viewUser['created_at'] ?? '-') ?></p></div><?php endif; ?>
<?php if ($editUser): ?><div class="card"><h3 style="margin-bottom:12px;">Edit User #<?= (int)$editUser['id'] ?></h3><form method="POST"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="action" value="edit_user"><input type="hidden" name="user_id" value="<?= (int)$editUser['id'] ?>"><div class="form-grid"><div><label>Name *</label><input name="name" value="<?= Security::e($editUser['name']) ?>" required></div><div><label>Email *</label><input type="email" name="email" value="<?= Security::e($editUser['email']) ?>" required></div><div><label>Username *</label><input name="username" value="<?= Security::e($editUser['username'] ?? '') ?>" required></div><div><label>New Password (leave empty to keep current)</label><input type="text" name="new_password" placeholder="At least 8 characters" autocomplete="off"></div><div><label>Telegram</label><input name="telegram_username" value="<?= Security::e($editUser['telegram_username'] ?? '') ?>"></div><div><label>WhatsApp</label><input name="whatsapp_number" value="<?= Security::e($editUser['whatsapp_number'] ?? '') ?>"></div></div><button class="btn btn-primary" style="margin-top:12px;">Save User</button></form></div><?php endif; ?>
<?php if ($historyRows): ?><div class="card"><h3 style="margin-bottom:10px;">Payment History</h3><div class="table-wrap"><table><thead><tr><th>ID</th><th>Period</th><th>Amount</th><th>Method</th><th>Status</th></tr></thead><tbody><?php foreach ($historyRows as $hr): ?><tr><td>#<?= (int)$hr['id'] ?></td><td><?= Security::e($hr['billing_period']) ?></td><td>$<?= number_format((float)$hr['amount'], 4) ?></td><td><?= Security::e($hr['method_name']) ?></td><td><?= Security::e(strtoupper($hr['status'])) ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:14px;">Create New User</h3>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="create_user">
    <div class="form-grid">
      <div><label>Name *</label><input name="name" required></div>
      <div><label>Email *</label><input type="email" name="email" required></div>
      <div><label>Username *</label><input name="username" placeholder="e.g. rahman_01" required></div>
      <div><label>Password *</label><input type="text" name="password" placeholder="At least 8 characters" required autocomplete="off"></div>
      <div><label>Telegram Username</label><input name="telegram_username" placeholder="@user"></div>
      <div><label>WhatsApp Number</label><input name="whatsapp_number" placeholder="+880..."></div>
      <div><label>OTP Rate (Max $<?= number_format($maxAgentRate, 4) ?>) *</label><input type="number" step="0.0001" name="otp_rate" placeholder="0.0070" required></div>
    </div>
    <p style="color:var(--muted);font-size:13px;margin-top:10px;">The user logs in with this <strong>Username (or Email) + Password</strong>. Share them with the user after creating the account.</p>
    <button class="btn btn-primary" style="margin-top:14px;">Create User</button>
  </form>
</div>

<div class="card">
  <h3 style="margin-bottom:14px;">My Users</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>User</th><th>Username</th><th>Login Key</th><th>OTP Rate</th><th>SMS</th><th>Balance</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($users as $u):
          $plainKey = Security::decrypt($u['login_key_encrypted']);
        ?>
        <tr>
          <td>#<?= $u['id'] ?></td>
          <td><strong><?= Security::e($u['name']) ?></strong><br><small style="color:var(--muted)"><?= Security::e($u['email']) ?></small></td>
          <td><?= Security::e($u['username'] ?? '-') ?></td>
          <td><code style="color:var(--cyan);font-size:12px;"><?= Security::e($plainKey) ?></code></td>
          <td>
            <form method="POST" style="display:flex;gap:6px;align-items:center;">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="update_rate">
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <input type="number" step="0.0001" name="otp_rate" value="<?= number_format((float)$u['otp_rate'], 4, '.', '') ?>" style="width:88px;padding:6px;">
              <button class="btn btn-outline" style="padding:6px 10px;">Set</button>
            </form>
          </td>
          <td><?= number_format((int)$u['total_sms']) ?></td>
          <td style="color:var(--cyan);font-weight:700;">$<?= number_format((float)$u['balance'], 4) ?></td>
          <td><span class="badge <?= $u['status'] === 'active' ? 'b-ok' : 'b-err' ?>"><?= Security::e($u['status']) ?></span></td>
          <td style="white-space:nowrap;">
            <a class="btn btn-outline" style="padding:5px 9px;" href="?view=<?= $u['id'] ?>">View</a>
            <a class="btn btn-outline" style="padding:5px 9px;" href="?edit=<?= $u['id'] ?>">Edit</a>
            <a class="btn btn-outline" style="padding:5px 9px;" href="?history=<?= $u['id'] ?>">Payments</a>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="reset_key">
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <button class="btn btn-outline" style="padding:5px 9px;">Reset Key</button>
            </form>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="toggle_status">
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <input type="hidden" name="new_status" value="<?= $u['status'] === 'active' ? 'blocked' : 'active' ?>">
              <button class="btn btn-danger" style="padding:5px 9px;"><?= $u['status'] === 'active' ? 'Block' : 'Unblock' ?></button>
            </form>
            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this user account? The user will no longer be able to log in.');">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="delete_user">
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <button class="btn btn-danger" style="padding:5px 9px;">Delete</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderAgentFooter(); ?>