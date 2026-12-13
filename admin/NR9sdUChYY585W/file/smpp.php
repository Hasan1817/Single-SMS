<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/../../../app/Helpers/PaymentFields.php';

$pdo = Database::getConnection();
$success = '';
$error = '';

/** Find or create the internal provider row for an SMPP company. */
function smppProviderId(PDO $pdo, string $company): int
{
    $st = $pdo->prepare("SELECT id FROM providers WHERE name = ? LIMIT 1");
    $st->execute([$company]);
    $id = $st->fetchColumn();
    if ($id !== false) {
        return (int)$id;
    }
    $pdo->prepare("INSERT INTO providers (name, company_name, api_base_url, integration_type, status) VALUES (?, ?, '', 'SMPP', 'active')")
        ->execute([$company, $company]);
    return (int)$pdo->lastInsertId();
}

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
                    $success = 'SMPP server settings saved.';
                }
            } elseif ($action === 'create_account' || $action === 'edit_account') {
                $id = (int)($_POST['id'] ?? 0);
                $company = trim((string)($_POST['company_name'] ?? ''));
                $systemId = trim((string)($_POST['system_id'] ?? ''));
                $password = trim((string)($_POST['password'] ?? ''));
                if ($action === 'create_account' && $password === '') {
                    $password = substr(strtr(base64_encode(random_bytes(9)), '+/=', 'xYz'), 0, 8);
                }
                if ($company === '') {
                    $error = 'Company name is required.';
                } elseif (!preg_match('/^[A-Za-z0-9_\-]{3,16}$/', $systemId)) {
                    $error = 'System ID must be 3-16 characters: letters, numbers, underscore or dash.';
                } elseif ($password !== '' && (strlen($password) < 4 || strlen($password) > 16)) {
                    $error = 'Password must be 4-16 characters.';
                } elseif ($action === 'create_account') {
                    $providerId = smppProviderId($pdo, $company);
                    $pdo->prepare("INSERT INTO smpp_accounts (provider_id, company_name, label, system_id, password_hash, password_encrypted) VALUES (?, ?, ?, ?, ?, ?)")
                        ->execute([$providerId, $company, $company, $systemId, password_hash($password, PASSWORD_BCRYPT), Security::encrypt($password)]);
                    $success = "SMPP connection created for {$company}. System ID: {$systemId}, Password: {$password}.";
                } else {
                    $providerId = smppProviderId($pdo, $company);
                    if ($password !== '') {
                        $pdo->prepare("UPDATE smpp_accounts SET provider_id=?, company_name=?, label=?, system_id=?, password_hash=?, password_encrypted=?, updated_at=CURRENT_TIMESTAMP WHERE id=?")
                            ->execute([$providerId, $company, $company, $systemId, password_hash($password, PASSWORD_BCRYPT), Security::encrypt($password), $id]);
                    } else {
                        $pdo->prepare("UPDATE smpp_accounts SET provider_id=?, company_name=?, label=?, system_id=?, updated_at=CURRENT_TIMESTAMP WHERE id=?")
                            ->execute([$providerId, $company, $company, $systemId, $id]);
                    }
                    $success = 'SMPP connection updated.';
                }
            } elseif ($action === 'save_rates') {
                $id = (int)($_POST['id'] ?? 0);
                $rates = is_array($_POST['rates'] ?? null) ? $_POST['rates'] : [];
                foreach ($rates as $rangeId => $rate) {
                    $rangeId = (int)$rangeId;
                    $rate = trim((string)$rate);
                    if ($rangeId <= 0) {
                        continue;
                    }
                    if ($rate === '') {
                        $pdo->prepare("DELETE FROM smpp_range_rates WHERE smpp_account_id = ? AND cli_range_id = ?")
                            ->execute([$id, $rangeId]);
                    } else {
                        $pdo->prepare("INSERT INTO smpp_range_rates (smpp_account_id, cli_range_id, rate) VALUES (?, ?, ?)
                                       ON CONFLICT(smpp_account_id, cli_range_id) DO UPDATE SET rate = excluded.rate, updated_at = CURRENT_TIMESTAMP")
                            ->execute([$id, $rangeId, max(0, (float)$rate)]);
                    }
                }
                $success = 'Operator rates saved.';
            } elseif ($action === 'toggle_account') {
                $id = (int)($_POST['id'] ?? 0);
                $pdo->prepare("UPDATE smpp_accounts SET status = CASE status WHEN 'active' THEN 'disabled' ELSE 'active' END, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                    ->execute([$id]);
                $success = 'SMPP connection status updated.';
            } elseif ($action === 'delete_account') {
                $id = (int)($_POST['id'] ?? 0);
                $pdo->prepare("DELETE FROM smpp_range_rates WHERE smpp_account_id = ?")->execute([$id]);
                $pdo->prepare("DELETE FROM smpp_accounts WHERE id = ?")->execute([$id]);
                $success = 'SMPP connection deleted.';
            }
        } catch (Throwable $e) {
            $error = str_contains($e->getMessage(), 'UNIQUE')
                ? 'This System ID already exists. Choose another.'
                : 'Could not save. Please try again.';
        }
    }
}

$accounts = [];
$recentLogs = [];
$ranges = [];
$ratesByAccount = [];
try {
    $accounts = $pdo->query("
        SELECT a.*,
          (SELECT COUNT(*) FROM sms_messages s WHERE s.smpp_account_id = a.id) AS sms_count,
          (SELECT COALESCE(SUM(b.platform_margin), 0) FROM billing_events b
             JOIN sms_messages s ON s.id = b.sms_message_id
            WHERE s.smpp_account_id = a.id) AS billed_profit,
          (SELECT COALESCE(SUM(s.danger_amount), 0) FROM sms_messages s
            WHERE s.smpp_account_id = a.id AND s.is_danger = 1) AS danger_profit
        FROM smpp_accounts a
        ORDER BY a.id DESC
    ")->fetchAll();
    $recentLogs = $pdo->query("
        SELECT l.*, a.label
        FROM smpp_connection_logs l
        LEFT JOIN smpp_accounts a ON a.id = l.smpp_account_id
        ORDER BY l.id DESC LIMIT 20
    ")->fetchAll();
    $ranges = $pdo->query("
        SELECT r.id, r.name, r.prefix, r.currency_symbol, r.agent_rate, c.name AS country_name
        FROM cli_ranges r JOIN countries c ON c.id = r.country_id
        WHERE r.status = 'active' ORDER BY c.name ASC, r.name ASC
    ")->fetchAll();
    foreach ($pdo->query("SELECT smpp_account_id, cli_range_id, rate FROM smpp_range_rates")->fetchAll() as $r) {
        $ratesByAccount[(int)$r['smpp_account_id']][(int)$r['cli_range_id']] = (float)$r['rate'];
    }
} catch (Throwable $e) {
}

$smppHost = (string)(SystemSettings::get('smpp_host', '') ?? '');
$smppPort = (int)(SystemSettings::get('smpp_port', '2775') ?: 2775);
$displayHost = $smppHost !== '' ? $smppHost : (string)($_SERVER['HTTP_HOST'] ?? 'your-server-ip');
$displayHost = preg_replace('/:\d+$/', '', $displayHost);

$serverRunning = false;
$probe = @stream_socket_client("tcp://127.0.0.1:{$smppPort}", $errno, $errstr, 1);
if ($probe !== false) {
    $serverRunning = true;
    fclose($probe);
}
$csrf = Security::csrfToken();

renderAdminHeader('SMPP Connections', 'smpp');
?>
<?php if ($success): ?><div class="alert-ok"><?= Security::e($success) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert-err"><?= Security::e($error) ?></div><?php endif; ?>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
    <h3 style="font-size:16px;margin:0;">SMPP Server</h3>
    <?php if ($serverRunning): ?>
      <span class="live-dot">Running on port <?= $smppPort ?></span>
    <?php else: ?>
      <span style="color:#f87171;font-weight:700;font-size:13px;">Not running on port <?= $smppPort ?></span>
    <?php endif; ?>
  </div>
  <form method="post" style="display:grid;grid-template-columns:1fr 160px auto;gap:12px;align-items:end;">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="save_server">
    <div>
      <label>Public Host / Server IP</label>
      <input type="text" name="smpp_host" value="<?= Security::e($smppHost) ?>" placeholder="<?= Security::e($displayHost) ?>">
    </div>
    <div>
      <label>Port</label>
      <input type="number" name="smpp_port" value="<?= $smppPort ?>" min="1" max="65535">
    </div>
    <button type="submit" class="btn btn-primary">Save</button>
  </form>
</div>

<div class="card">
  <h3 style="font-size:16px;margin:0 0 12px;">New SMPP Operator Connection</h3>
  <form method="post" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;align-items:end;">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="create_account">
    <div>
      <label>Company Name *</label>
      <input type="text" name="company_name" required>
    </div>
    <div>
      <label>System ID *</label>
      <input type="text" name="system_id" maxlength="16" required>
    </div>
    <div>
      <label>Password (blank = auto)</label>
      <input type="text" name="password" maxlength="16" placeholder="Auto-generate">
    </div>
    <button type="submit" class="btn btn-primary">Create Connection</button>
  </form>
</div>

<div class="card">
  <h3 style="font-size:16px;margin:0 0 12px;">SMPP Operators</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Company</th><th>Connection Information</th><th>SMS Received</th><th>Profit</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if (!$accounts): ?>
        <tr><td colspan="6" style="color:var(--muted);font-size:13px;">No SMPP connection yet. Create one above.</td></tr>
        <?php endif; ?>
        <?php foreach ($accounts as $a): ?>
        <?php
          $plainPassword = Security::decrypt((string)$a['password_encrypted']);
          $profit = (float)($a['billed_profit'] ?? 0) + (float)($a['danger_profit'] ?? 0);
          $company = $a['company_name'] ?: $a['label'];
        ?>
        <tr>
          <td>
            <strong><?= Security::e($company) ?></strong>
            <?php if ($a['last_bind_at']): ?><br><small style="color:var(--muted);">Last connect: <?= Security::e($a['last_bind_at']) ?> UTC</small><?php endif; ?>
          </td>
          <td style="font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12.5px;white-space:nowrap;">
            Host: <?= Security::e($displayHost) ?><br>
            Port: <?= $smppPort ?><br>
            System ID: <?= Security::e($a['system_id']) ?><br>
            Password: <?= Security::e($plainPassword) ?><br>
            Bind: Receiver / Transceiver, SMPP v3.4
          </td>
          <td><?= number_format(max((int)$a['total_messages'], (int)($a['sms_count'] ?? 0))) ?></td>
          <td style="color:var(--cyan);font-weight:700;">$<?= number_format($profit, 4) ?></td>
          <td><?= $a['status'] === 'active' ? '<span style="color:#10b981;font-weight:700;">Active</span>' : '<span style="color:#f87171;font-weight:700;">Disabled</span>' ?></td>
          <td>
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
              <button type="button" class="btn btn-outline smpp-edit-btn" data-account="<?= Security::e(json_encode([
                  'id' => (int)$a['id'], 'company' => $company, 'system_id' => $a['system_id'],
              ])) ?>">Edit</button>
              <button type="button" class="btn btn-outline" onclick="toggleRates(<?= (int)$a['id'] ?>)">Rates</button>
              <form method="post" style="display:inline;">
                <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
                <input type="hidden" name="action" value="toggle_account">
                <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                <button type="submit" class="btn btn-outline"><?= $a['status'] === 'active' ? 'Disable' : 'Enable' ?></button>
              </form>
              <form method="post" style="display:inline;" onsubmit="return confirm('Delete this SMPP connection?');">
                <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
                <input type="hidden" name="action" value="delete_account">
                <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                <button type="submit" class="btn btn-danger">Delete</button>
              </form>
            </div>
          </td>
        </tr>
        <tr id="rates-<?= (int)$a['id'] ?>" style="display:none;">
          <td colspan="6">
            <form method="post">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="save_rates">
              <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
              <strong>Main rate per SMS from <?= Security::e($company) ?> (by CLI Range)</strong>
              <?php if (!$ranges): ?>
                <p style="color:var(--muted);font-size:13px;margin:8px 0 0;">No active CLI Range yet.</p>
              <?php else: ?>
              <div class="table-wrap" style="margin-top:10px;">
                <table>
                  <thead><tr><th>CLI Range</th><th>Country</th><th>Prefix</th><th>Agent Rate</th><th>Operator Main Rate / SMS</th></tr></thead>
                  <tbody>
                    <?php foreach ($ranges as $r): ?>
                    <tr>
                      <td><?= Security::e($r['name']) ?></td>
                      <td><?= Security::e($r['country_name']) ?></td>
                      <td style="font-family:monospace;"><?= Security::e($r['prefix']) ?></td>
                      <td><?= Security::e($r['currency_symbol']) ?><?= number_format((float)$r['agent_rate'], 6) ?></td>
                      <td><input type="number" step="0.000001" min="0" name="rates[<?= (int)$r['id'] ?>]"
                        value="<?= isset($ratesByAccount[(int)$a['id']][(int)$r['id']]) ? Security::e(number_format($ratesByAccount[(int)$a['id']][(int)$r['id']], 6, '.', '')) : '' ?>"
                        placeholder="0.000000" style="max-width:160px;"></td>
                    </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
              <button type="submit" class="btn btn-primary" style="margin-top:12px;">Save Rates</button>
              <?php endif; ?>
            </form>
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
      <thead><tr><th>Company</th><th>System ID</th><th>IP</th><th>Bind</th><th>SMS</th><th>Connected (UTC)</th><th>Disconnected (UTC)</th></tr></thead>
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

<div id="smppModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:999;align-items:center;justify-content:center;padding:16px;">
  <div class="card" style="max-width:440px;width:100%;margin:0;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
      <h3 style="margin:0;">Edit SMPP Connection</h3>
      <button type="button" class="btn btn-outline" onclick="document.getElementById('smppModal').style.display='none'">Close</button>
    </div>
    <form method="post">
      <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
      <input type="hidden" name="action" value="edit_account">
      <input type="hidden" name="id" id="editSmppId">
      <div class="form-grid">
        <div><label>Company Name *</label><input name="company_name" id="editSmppCompany" required></div>
        <div><label>System ID *</label><input name="system_id" id="editSmppSystemId" maxlength="16" required></div>
        <div><label>New Password (blank = keep)</label><input name="password" maxlength="16" placeholder="Keep current"></div>
      </div>
      <button class="btn btn-primary" style="margin-top:14px;">Save Changes</button>
    </form>
  </div>
</div>
<script>
function toggleRates(id) {
  var row = document.getElementById('rates-' + id);
  row.style.display = row.style.display === 'none' ? '' : 'none';
}
document.querySelectorAll('.smpp-edit-btn').forEach(function (el) {
  el.addEventListener('click', function () {
    var a = JSON.parse(el.getAttribute('data-account'));
    document.getElementById('editSmppId').value = a.id;
    document.getElementById('editSmppCompany').value = a.company;
    document.getElementById('editSmppSystemId').value = a.system_id;
    document.getElementById('smppModal').style.display = 'flex';
  });
});
document.getElementById('smppModal').addEventListener('click', function (e) {
  if (e.target === this) this.style.display = 'none';
});
</script>
<?php renderAdminFooter(); ?>
