<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_agent') {
        $name  = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $pass  = $_POST['password'] ?? '';
        $tg    = trim($_POST['telegram_username'] ?? '');
        $wa    = trim($_POST['whatsapp_number'] ?? '');

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 6) {
            $err = 'Valid Name, Email, and Password (min 6 chars) are required.';
        } else {
            try {
                $hash = password_hash($pass, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare("INSERT INTO agents (name, email, password_hash, telegram_username, whatsapp_number, status) VALUES (?, ?, ?, ?, ?, 'active')");
                $stmt->execute([$name, $email, $hash, $tg, $wa]);
                $msg = "Agent '{$name}' created successfully.";
            } catch (Throwable $e) {
                $err = 'An agent with this email already exists.';
            }
        }
    }

    if ($action === 'toggle_status') {
        $aid = (int)($_POST['agent_id'] ?? 0);
        $newStatus = ($_POST['new_status'] ?? '') === 'blocked' ? 'blocked' : 'active';
        $pdo->prepare("UPDATE agents SET status = ? WHERE id = ?")->execute([$newStatus, $aid]);
        $msg = "Agent #{$aid} status updated to {$newStatus}.";
    }
}

$agents = $pdo->query("
    SELECT a.*,
      (SELECT COUNT(*) FROM users u WHERE u.agent_id = a.id) AS total_users,
      (SELECT COUNT(*) FROM billing_events b WHERE b.agent_id = a.id) AS total_sms,
      (SELECT COALESCE(SUM(agent_margin), 0) FROM billing_events b WHERE b.agent_id = a.id) AS agent_profit
    FROM agents a
    ORDER BY a.id DESC
")->fetchAll();

$csrf = Security::csrfToken();
renderAdminHeader('Agent Management', 'agents');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:14px;">Create New Agent</h3>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="create_agent">
    <div class="form-grid">
      <div><label>Agent Name *</label><input name="name" required></div>
      <div><label>Email *</label><input type="email" name="email" required></div>
      <div><label>Password (min 6 chars) *</label><input type="password" name="password" required></div>
      <div><label>Telegram Username</label><input name="telegram_username" placeholder="@username"></div>
      <div><label>WhatsApp Number</label><input name="whatsapp_number" placeholder="+880..."></div>
    </div>
    <button class="btn btn-primary" style="margin-top:14px;">Create Agent</button>
  </form>
</div>

<div class="card">
  <h3 style="margin-bottom:14px;">All Agents</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Users</th><th>Billable SMS</th><th>Agent Margin</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($agents as $a): ?>
        <tr>
          <td>#<?= $a['id'] ?></td>
          <td><?= Security::e($a['name']) ?></td>
          <td><?= Security::e($a['email']) ?></td>
          <td><?= (int)$a['total_users'] ?></td>
          <td><?= number_format((int)$a['total_sms']) ?></td>
          <td style="color:var(--cyan);font-weight:700;">$<?= number_format((float)$a['agent_profit'], 4) ?></td>
          <td><span class="badge <?= $a['status'] === 'active' ? 'badge-ok' : 'badge-err' ?>"><?= Security::e($a['status']) ?></span></td>
          <td>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="toggle_status">
              <input type="hidden" name="agent_id" value="<?= $a['id'] ?>">
              <input type="hidden" name="new_status" value="<?= $a['status'] === 'active' ? 'blocked' : 'active' ?>">
              <button class="btn btn-outline" type="submit"><?= $a['status'] === 'active' ? 'Block' : 'Unblock' ?></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderAdminFooter(); ?>