<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_agent' || $action === 'edit_agent') {
        $name  = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $pass  = $_POST['password'] ?? '';
        $tg    = trim($_POST['telegram_username'] ?? '');
        $wa    = trim($_POST['whatsapp_number'] ?? '');
        $aid   = (int)($_POST['agent_id'] ?? 0);

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err = 'Valid Name and Email are required.';
        } elseif ($action === 'create_agent' && strlen($pass) < 6) {
            $err = 'Password (min 6 chars) is required.';
        } elseif ($action === 'edit_agent' && $pass !== '' && strlen($pass) < 6) {
            $err = 'Password must be at least 6 characters.';
        } else {
            try {
                if ($action === 'create_agent') {
                    $pdo->prepare("INSERT INTO agents (name, email, password_hash, telegram_username, whatsapp_number, status) VALUES (?, ?, ?, ?, ?, 'active')")
                        ->execute([$name, $email, password_hash($pass, PASSWORD_BCRYPT), $tg, $wa]);
                    $msg = "Agent '{$name}' created successfully.";
                } else {
                    if ($pass !== '') {
                        $pdo->prepare("UPDATE agents SET name=?, email=?, telegram_username=?, whatsapp_number=?, password_hash=?, updated_at=CURRENT_TIMESTAMP WHERE id=?")
                            ->execute([$name, $email, $tg, $wa, password_hash($pass, PASSWORD_BCRYPT), $aid]);
                    } else {
                        $pdo->prepare("UPDATE agents SET name=?, email=?, telegram_username=?, whatsapp_number=?, updated_at=CURRENT_TIMESTAMP WHERE id=?")
                            ->execute([$name, $email, $tg, $wa, $aid]);
                    }
                    $msg = "Agent '{$name}' updated.";
                }
            } catch (Throwable $e) {
                $err = 'An agent with this email already exists.';
            }
        }
    }

    if ($action === 'toggle_status') {
        $aid = (int)($_POST['agent_id'] ?? 0);
        $newStatus = ($_POST['new_status'] ?? '') === 'blocked' ? 'blocked' : 'active';
        $pdo->prepare("UPDATE agents SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$newStatus, $aid]);
        $msg = "Agent #{$aid} " . ($newStatus === 'blocked' ? 'blocked.' : 'unblocked.');
    }

    if ($action === 'delete_agent') {
        $aid = (int)($_POST['agent_id'] ?? 0);
        $refs = 0;
        foreach (['users', 'billing_events', 'agent_payment_requests'] as $t) {
            try {
                $st = $pdo->prepare("SELECT COUNT(*) FROM {$t} WHERE agent_id = ?");
                $st->execute([$aid]);
                $refs += (int)$st->fetchColumn();
            } catch (Throwable $e) {
            }
        }
        if ($refs > 0) {
            $err = 'This agent has users or payment history, so it cannot be deleted. Use Block instead.';
        } else {
            $pdo->prepare("DELETE FROM agent_range_rates WHERE agent_id = ?")->execute([$aid]);
            $pdo->prepare("DELETE FROM agent_payment_accounts WHERE agent_id = ?")->execute([$aid]);
            $pdo->prepare("DELETE FROM agents WHERE id = ?")->execute([$aid]);
            $msg = "Agent #{$aid} deleted.";
        }
    }
}

// Search + pagination: 20 per page by default, 50/100/500 selectable.
$q = trim((string)($_GET['q'] ?? ''));
$perPage = (int)($_GET['per_page'] ?? 20);
if (!in_array($perPage, [20, 50, 100, 500], true)) {
    $perPage = 20;
}
$page = max(1, (int)($_GET['page'] ?? 1));
$where = '';
$params = [];
if ($q !== '') {
    $where = "WHERE a.name LIKE ? OR a.email LIKE ? OR a.telegram_username LIKE ? OR a.whatsapp_number LIKE ? OR CAST(a.id AS TEXT) = ?";
    $like = '%' . $q . '%';
    $params = [$like, $like, $like, $like, $q];
}
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM agents a {$where}");
$countStmt->execute($params);
$totalAgents = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalAgents / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare("
    SELECT a.*,
      (SELECT COUNT(*) FROM users u WHERE u.agent_id = a.id) AS total_users,
      (SELECT COUNT(*) FROM billing_events b WHERE b.agent_id = a.id) AS total_sms,
      (SELECT COALESCE(SUM(agent_margin), 0) FROM billing_events b WHERE b.agent_id = a.id) AS agent_profit
    FROM agents a
    {$where}
    ORDER BY a.id DESC
    LIMIT {$perPage} OFFSET {$offset}
");
$stmt->execute($params);
$agents = $stmt->fetchAll();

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
  <h3 style="margin-bottom:14px;">All Agents (<?= number_format($totalAgents) ?>)</h3>
  <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px;">
    <input type="search" name="q" value="<?= Security::e($q) ?>" placeholder="Search name, email, Telegram, WhatsApp, ID" style="flex:1;min-width:220px;">
    <select name="per_page" onchange="this.form.submit()" style="width:auto;">
      <?php foreach ([20, 50, 100, 500] as $n): ?>
      <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= $n ?> / page</option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-primary">Search</button>
    <?php if ($q !== ''): ?><a class="btn btn-outline" href="?per_page=<?= $perPage ?>">Clear</a><?php endif; ?>
  </form>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Users</th><th>Billable SMS</th><th>Agent Margin</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($agents as $a): ?>
        <tr>
          <td>#<?= (int)$a['id'] ?></td>
          <td><a href="#" class="agent-profile-link" data-agent="<?= Security::e(json_encode([
              'id' => (int)$a['id'], 'name' => $a['name'], 'email' => $a['email'],
              'telegram' => $a['telegram_username'] ?? '', 'whatsapp' => $a['whatsapp_number'] ?? '',
              'status' => $a['status'], 'users' => (int)$a['total_users'],
              'sms' => (int)$a['total_sms'], 'margin' => number_format((float)$a['agent_profit'], 4),
              'created' => $a['created_at'] ?? '', 'last_login' => $a['last_login_at'] ?? '',
          ])) ?>"><?= Security::e($a['name']) ?></a></td>
          <td><?= Security::e($a['email']) ?></td>
          <td><?= number_format((int)$a['total_users']) ?></td>
          <td><?= number_format((int)$a['total_sms']) ?></td>
          <td style="color:var(--cyan);font-weight:700;">$<?= number_format((float)$a['agent_profit'], 4) ?></td>
          <td><span class="badge <?= $a['status'] === 'active' ? 'badge-ok' : 'badge-err' ?>"><?= Security::e($a['status']) ?></span></td>
          <td style="white-space:nowrap;">
            <button type="button" class="btn btn-outline agent-edit-btn" data-agent="<?= Security::e(json_encode([
              'id' => (int)$a['id'], 'name' => $a['name'], 'email' => $a['email'],
              'telegram' => $a['telegram_username'] ?? '', 'whatsapp' => $a['whatsapp_number'] ?? '',
            ])) ?>">Edit</button>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="toggle_status">
              <input type="hidden" name="agent_id" value="<?= (int)$a['id'] ?>">
              <input type="hidden" name="new_status" value="<?= $a['status'] === 'active' ? 'blocked' : 'active' ?>">
              <button class="btn btn-outline" type="submit"><?= $a['status'] === 'active' ? 'Block' : 'Unblock' ?></button>
            </form>
            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this agent?');">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="delete_agent">
              <input type="hidden" name="agent_id" value="<?= (int)$a['id'] ?>">
              <button class="btn btn-danger" type="submit">Delete</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$agents): ?><tr><td colspan="8" style="color:var(--muted);">No agents found.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($totalPages > 1): ?>
  <div style="display:flex;gap:8px;align-items:center;margin-top:14px;flex-wrap:wrap;">
    <?php if ($page > 1): ?><a class="btn btn-outline" href="?q=<?= urlencode($q) ?>&per_page=<?= $perPage ?>&page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
    <span style="color:var(--muted);font-size:13px;">Page <?= $page ?> of <?= $totalPages ?></span>
    <?php if ($page < $totalPages): ?><a class="btn btn-outline" href="?q=<?= urlencode($q) ?>&per_page=<?= $perPage ?>&page=<?= $page + 1 ?>">Next</a><?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<div id="agentModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:999;align-items:center;justify-content:center;padding:16px;">
  <div class="card" style="max-width:460px;width:100%;max-height:90vh;overflow:auto;margin:0;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
      <h3 id="agentModalTitle" style="margin:0;">Agent Profile</h3>
      <button type="button" class="btn btn-outline" onclick="closeAgentModal()">Close</button>
    </div>
    <div id="agentProfileBody"></div>
    <form method="POST" id="agentEditForm" style="display:none;">
      <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
      <input type="hidden" name="action" value="edit_agent">
      <input type="hidden" name="agent_id" id="editAgentId">
      <div class="form-grid">
        <div><label>Agent Name *</label><input name="name" id="editAgentName" required></div>
        <div><label>Email *</label><input type="email" name="email" id="editAgentEmail" required></div>
        <div><label>New Password (blank = keep)</label><input type="password" name="password" placeholder="Min 6 chars"></div>
        <div><label>Telegram Username</label><input name="telegram_username" id="editAgentTelegram" placeholder="@username"></div>
        <div><label>WhatsApp Number</label><input name="whatsapp_number" id="editAgentWhatsapp" placeholder="+880..."></div>
      </div>
      <button class="btn btn-primary" style="margin-top:14px;">Save Changes</button>
    </form>
  </div>
</div>
<script>
function escHtml(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
function openAgentModal(){var m=document.getElementById('agentModal');m.style.display='flex';}
function closeAgentModal(){document.getElementById('agentModal').style.display='none';}
document.getElementById('agentModal').addEventListener('click',function(e){if(e.target===this)closeAgentModal();});
document.querySelectorAll('.agent-profile-link').forEach(function(el){
  el.addEventListener('click',function(e){
    e.preventDefault();
    var a=JSON.parse(el.getAttribute('data-agent'));
    document.getElementById('agentModalTitle').textContent='Agent Profile';
    document.getElementById('agentEditForm').style.display='none';
    var rows=[['ID','#'+a.id],['Name',a.name],['Email',a.email],['Telegram Username',a.telegram||'-'],
      ['WhatsApp Number',a.whatsapp||'-'],['Status',a.status],['Total Users',a.users],
      ['Billable SMS',a.sms],['Agent Margin','$'+a.margin],['Created',a.created||'-'],['Last Login',a.last_login||'-']];
    document.getElementById('agentProfileBody').innerHTML='<table><tbody>'+rows.map(function(r){
      return '<tr><td style="color:var(--muted);white-space:nowrap;">'+escHtml(r[0])+'</td><td><strong>'+escHtml(r[1])+'</strong></td></tr>';
    }).join('')+'</tbody></table>';
    openAgentModal();
  });
});
document.querySelectorAll('.agent-edit-btn').forEach(function(el){
  el.addEventListener('click',function(){
    var a=JSON.parse(el.getAttribute('data-agent'));
    document.getElementById('agentModalTitle').textContent='Edit Agent';
    document.getElementById('agentProfileBody').innerHTML='';
    document.getElementById('editAgentId').value=a.id;
    document.getElementById('editAgentName').value=a.name;
    document.getElementById('editAgentEmail').value=a.email;
    document.getElementById('editAgentTelegram').value=a.telegram||'';
    document.getElementById('editAgentWhatsapp').value=a.whatsapp||'';
    document.getElementById('agentEditForm').style.display='';
    openAgentModal();
  });
});
</script>
<?php renderAdminFooter(); ?>
