<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/../../../app/Helpers/PaymentFields.php';

$pdo = Database::getConnection();
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCsrf($_POST['_csrf'] ?? null)) {
        $error = 'Security token mismatch. Reload and try again.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'save_server') {
                $host = trim((string)($_POST['smpp_host'] ?? ''));
                $port = (int)($_POST['smpp_port'] ?? 2775);
                if ($port < 1 || $port > 65535) {
                    $error = 'Port must be between 1 and 65535.';
                } else {
                    SystemSettings::set('smpp_host', $host);
                    SystemSettings::set('smpp_port', (string)$port);
                    $success = 'SMPP server settings saved. Restart the SMPP server program if you changed the port.';
                }
            } elseif ($action === 'create_account') {
                $providerId = (int)($_POST['provider_id'] ?? 0);
                $label = trim((string)($_POST['label'] ?? ''));
                $systemId = trim((string)($_POST['system_id'] ?? ''));
                $password = trim((string)($_POST['password'] ?? ''));
                $allowedIp = trim((string)($_POST['allowed_ip'] ?? ''));
                if ($password === '') {
                    // SMPP passwords are traditionally max 8 characters.
                    $password = substr(strtr(base64_encode(random_bytes(9)), '+/=', 'xYz'), 0, 8);
                }
                if ($providerId <= 0 || $label === '') {
                    $error = 'Select the provider/company and write a name for this connection.';
                } elseif (!preg_match('/^[A-Za-z0-9_\-]{3,16}$/', $systemId)) {
                    $error = 'System ID (username) must be 3-16 characters: letters, numbers, underscore or dash.';
                } elseif (strlen($password) < 4 || strlen($password) > 16) {
                    $error = 'Password must be 4-16 characters (many company systems accept max 8).';
                } else {
                    $pdo->prepare("INSERT INTO smpp_accounts (provider_id, label, system_id, password_hash, password_encrypted, allowed_ip) VALUES (?, ?, ?, ?, ?, ?)")
                        ->execute([$providerId, $label, $systemId, password_hash($password, PASSWORD_BCRYPT), Security::encrypt($password), $allowedIp !== '' ? $allowedIp : null]);
                    $success = "SMPP connection created. Give the company this information — System ID: {$systemId}, Password: {$password}.";
                }
            } elseif ($action === 'toggle_account') {
                $id = (int)($_POST['id'] ?? 0);
                $pdo->prepare("UPDATE smpp_accounts SET status = CASE status WHEN 'active' THEN 'disabled' ELSE 'active' END, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                    ->execute([$id]);
                $success = 'SMPP connection status updated.';
            } elseif ($action === 'reset_password') {
                $id = (int)($_POST['id'] ?? 0);
                $password = substr(strtr(base64_encode(random_bytes(9)), '+/=', 'xYz'), 0, 8);
                $pdo->prepare("UPDATE smpp_accounts SET password_hash = ?, password_encrypted = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                    ->execute([password_hash($password, PASSWORD_BCRYPT), Security::encrypt($password), $id]);
                $success = "New password generated: {$password}. Give it to the company; the old password no longer works.";
            } elseif ($action === 'delete_account') {
                $id = (int)($_POST['id'] ?? 0);
                $pdo->prepare("DELETE FROM smpp_accounts WHERE id = ?")->execute([$id]);
                $success = 'SMPP connection deleted. The company can no longer connect with it.';
            }
        } catch (Throwable $e) {
            $error = str_contains($e->getMessage(), 'UNIQUE')
                ? 'This System ID already exists. Choose another username.'
                : 'Could not save. Make sure the provider exists and try again.';
        }
    }
}

$providers = $pdo->query("SELECT id, name FROM providers ORDER BY name ASC")->fetchAll();
$accounts = [];
$recentLogs = [];
try {
    $accounts = $pdo->query("
        SELECT a.*, p.name AS provider_name
        FROM smpp_accounts a
        JOIN providers p ON p.id = a.provider_id
        ORDER BY a.id DESC
    ")->fetchAll();
    $recentLogs = $pdo->query("
        SELECT l.*, a.label
        FROM smpp_connection_logs l
        LEFT JOIN smpp_accounts a ON a.id = l.smpp_account_id
        ORDER BY l.id DESC LIMIT 20
    ")->fetchAll();
} catch (Throwable $e) {
    // Older database without the SMPP tables yet.
}

$smppHost = (string)(SystemSettings::get('smpp_host', '') ?? '');
$smppPort = (int)(SystemSettings::get('smpp_port', '2775') ?: 2775);
$displayHost = $smppHost !== '' ? $smppHost : (string)($_SERVER['HTTP_HOST'] ?? 'your-server-ip');
$displayHost = preg_replace('/:\d+$/', '', $displayHost);

// Is the SMPP server program running on this machine right now?
$serverRunning = false;
$probe = @stream_socket_client("tcp://127.0.0.1:{$smppPort}", $errno, $errstr, 1);
if ($probe !== false) {
    $serverRunning = true;
    fclose($probe);
}

renderAdminHeader('SMPP Connections', 'smpp');
?>
<?php if ($success): ?><div class="alert success"><?= Security::e($success) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
    <h3 style="font-size:16px;margin:0;">SMPP Server</h3>
    <?php if ($serverRunning): ?>
      <span class="live-dot">Running on port <?= $smppPort ?></span>
    <?php else: ?>
      <span style="color:#f87171;font-weight:700;font-size:13px;">Not running on port <?= $smppPort ?></span>
    <?php endif; ?>
  </div>
  <p style="color:var(--muted);font-size:13px;margin-bottom:14px;">
    This is the connection point other companies connect to. Create a System ID (username) + password below,
    give the connection information to the company, and they connect their system to yours.
    After that, every SMS that arrives on the allocated numbers in their system comes into this system
    automatically — user account, billing, Danger and Live Terminal all work by themselves.
    The SMPP server program (<code>php smpp/smpp_server.php</code>) must stay running on the server;
    on shared hosting it usually cannot run, a VPS is needed.
  </p>
  <form method="post" style="display:grid;grid-template-columns:1fr 160px auto;gap:12px;align-items:end;">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
    <input type="hidden" name="action" value="save_server">
    <div>
      <label>Public Host / Server IP (given to the company)</label>
      <input type="text" name="smpp_host" value="<?= Security::e($smppHost) ?>" placeholder="<?= Security::e($displayHost) ?>">
    </div>
    <div>
      <label>Port</label>
      <input type="number" name="smpp_port" value="<?= $smppPort ?>" min="1" max="65535">
    </div>
    <button type="submit" class="btn-primary">Save</button>
  </form>
</div>

<div class="card">
  <h3 style="font-size:16px;margin:0 0 12px;">Create SMPP Connection (Username + Password for a Company)</h3>
  <form method="post" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;align-items:end;">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
    <input type="hidden" name="action" value="create_account">
    <div>
      <label>Provider / Company</label>
      <select name="provider_id" required>
        <option value="">Select provider</option>
        <?php foreach ($providers as $p): ?>
        <option value="<?= (int)$p['id'] ?>"><?= Security::e($p['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label>Connection Name</label>
      <input type="text" name="label" placeholder="e.g. Company A main link" required>
    </div>
    <div>
      <label>System ID (Username)</label>
      <input type="text" name="system_id" placeholder="e.g. companya01" maxlength="16" required>
    </div>
    <div>
      <label>Password (blank = auto-generate)</label>
      <input type="text" name="password" placeholder="Auto-generate" maxlength="16">
    </div>
    <div>
      <label>Allowed IP (optional, comma separated)</label>
      <input type="text" name="allowed_ip" placeholder="Company server IP">
    </div>
    <button type="submit" class="btn-primary">Create Connection</button>
  </form>
  <?php if (!$providers): ?>
  <p style="color:var(--muted);font-size:13px;margin-top:10px;">First add the company under Providers &amp; API, then create its SMPP connection here.</p>
  <?php endif; ?>
</div>

<div class="card">
  <h3 style="font-size:16px;margin:0 0 12px;">SMPP Connections</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Connection</th><th>Information to Give the Company</th><th>Status</th><th>Last Connect / SMS</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if (!$accounts): ?>
        <tr><td colspan="5" style="color:var(--muted);font-size:13px;">No SMPP connection yet. Create one above.</td></tr>
        <?php endif; ?>
        <?php foreach ($accounts as $a): ?>
        <?php $plainPassword = Security::decrypt((string)$a['password_encrypted']); ?>
        <tr>
          <td>
            <strong><?= Security::e($a['label']) ?></strong><br>
            <small style="color:var(--muted);"><?= Security::e($a['provider_name']) ?></small>
            <?php if (!empty($a['allowed_ip'])): ?><br><small style="color:var(--muted);">Allowed IP: <?= Security::e($a['allowed_ip']) ?></small><?php endif; ?>
          </td>
          <td style="font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12.5px;white-space:nowrap;">
            Host: <?= Security::e($displayHost) ?><br>
            Port: <?= $smppPort ?><br>
            System ID: <?= Security::e($a['system_id']) ?><br>
            Password: <?= Security::e($plainPassword) ?><br>
            Bind: Receiver / Transceiver, SMPP v3.4
          </td>
          <td><?= $a['status'] === 'active' ? '<span style="color:#10b981;font-weight:700;">Active</span>' : '<span style="color:#f87171;font-weight:700;">Disabled</span>' ?></td>
          <td style="color:var(--muted);font-size:13px;">
            <?= $a['last_bind_at'] ? Security::e($a['last_bind_at']) . ' UTC' : 'Never connected' ?><br>
            <?= number_format((int)$a['total_messages']) ?> SMS received
          </td>
          <td>
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
              <form method="post" style="display:inline;">
                <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
                <input type="hidden" name="action" value="toggle_account">
                <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                <button type="submit" class="btn-sm"><?= $a['status'] === 'active' ? 'Disable' : 'Enable' ?></button>
              </form>
              <form method="post" style="display:inline;" onsubmit="return confirm('Generate a new password? The company must update their system with it.');">
                <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                <button type="submit" class="btn-sm">New Password</button>
              </form>
              <form method="post" style="display:inline;" onsubmit="return confirm('Delete this SMPP connection?');">
                <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
                <input type="hidden" name="action" value="delete_account">
                <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                <button type="submit" class="btn-sm btn-danger">Delete</button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <h3 style="font-size:16px;margin:0 0 12px;">Recent Connections</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Connection</th><th>System ID</th><th>IP</th><th>Bind</th><th>SMS</th><th>Connected (UTC)</th><th>Disconnected (UTC)</th></tr></thead>
      <tbody>
        <?php if (!$recentLogs): ?>
        <tr><td colspan="7" style="color:var(--muted);font-size:13px;">No company has connected yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($recentLogs as $l): ?>
        <tr>
          <td><?= Security::e($l['label'] ?: '—') ?></td>
          <td><?= Security::e($l['system_id'] ?: '—') ?></td>
          <td><?= Security::e($l['ip_address']) ?></td>
          <td><?= Security::e($l['bind_type'] ?: '—') ?></td>
          <td><?= number_format((int)$l['messages_received']) ?></td>
          <td style="color:var(--muted);"><?= Security::e($l['connected_at']) ?></td>
          <td style="color:var(--muted);"><?= $l['disconnected_at'] ? Security::e($l['disconnected_at']) : '<span style="color:#10b981;font-weight:700;">Connected now</span>' ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderAdminFooter(); ?>
