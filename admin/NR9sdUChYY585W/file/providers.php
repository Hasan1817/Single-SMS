<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $action = $_POST['action'] ?? '';
    if ($action === 'add_provider' || $action === 'edit_provider') {
        $pid = (int)($_POST['provider_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $url = rtrim(trim($_POST['api_base_url'] ?? ''), '/');
        $key = trim($_POST['api_key'] ?? '');
        $secret = trim($_POST['password_secret'] ?? '');
        $type = ($_POST['integration_type'] ?? 'REST_API') === 'SMPP' ? 'SMPP' : 'REST_API';
        if ($name === '' || $url === '' || ($action === 'add_provider' && $key === '')) {
            $err = 'Provider Name, API URL' . ($action === 'add_provider' ? ' and API Key are' : ' is') . ' required.';
        } else {
            try {
                Database::beginImmediate($pdo);
                if ($action === 'add_provider') {
                    $pdo->prepare("INSERT INTO providers (name, company_name, website, contact_email, api_base_url, integration_type, status) VALUES (?, ?, ?, ?, ?, ?, 'active')")
                        ->execute([$name, trim($_POST['company_name'] ?? ''), trim($_POST['website'] ?? ''), trim($_POST['contact_email'] ?? ''), $url, $type]);
                    $pid = (int)$pdo->lastInsertId();
                    $pdo->prepare("INSERT INTO provider_credentials (provider_id, api_key_encrypted, username, system_id, password_encrypted) VALUES (?, ?, ?, ?, ?)")
                        ->execute([$pid, Security::encrypt($key), trim($_POST['username'] ?? '') ?: null, trim($_POST['system_id'] ?? '') ?: null, $secret !== '' ? Security::encrypt($secret) : null]);
                    $msg = 'Provider added with encrypted credentials.';
                } else {
                    $pdo->prepare("UPDATE providers SET name=?, company_name=?, website=?, contact_email=?, api_base_url=?, integration_type=? WHERE id=?")
                        ->execute([$name, trim($_POST['company_name'] ?? ''), trim($_POST['website'] ?? ''), trim($_POST['contact_email'] ?? ''), $url, $type, $pid]);
                    $cred = $pdo->prepare("SELECT id FROM provider_credentials WHERE provider_id=?");
                    $cred->execute([$pid]);
                    if ($cred->fetch()) {
                        $sql = "UPDATE provider_credentials SET username=?, system_id=?";
                        $params = [trim($_POST['username'] ?? '') ?: null, trim($_POST['system_id'] ?? '') ?: null];
                        if ($key !== '') { $sql .= ", api_key_encrypted=?"; $params[] = Security::encrypt($key); }
                        if ($secret !== '') { $sql .= ", password_encrypted=?"; $params[] = Security::encrypt($secret); }
                        $sql .= " WHERE provider_id=?";
                        $params[] = $pid;
                        $pdo->prepare($sql)->execute($params);
                    } else {
                        $pdo->prepare("INSERT INTO provider_credentials (provider_id, api_key_encrypted, username, system_id, password_encrypted) VALUES (?, ?, ?, ?, ?)")
                            ->execute([$pid, $key !== '' ? Security::encrypt($key) : null, trim($_POST['username'] ?? '') ?: null, trim($_POST['system_id'] ?? '') ?: null, $secret !== '' ? Security::encrypt($secret) : null]);
                    }
                    $msg = "Provider #{$pid} updated.";
                }
                Database::commitTx($pdo);
            } catch (Throwable $e) {
                if (Database::inTx()) { Database::rollBackTx($pdo); }
                $err = 'Failed to save provider.';
            }
        }
    }
    if ($action === 'toggle_status') {
        $pid = (int)($_POST['provider_id'] ?? 0);
        $st = ($_POST['new_status'] ?? '') === 'disabled' ? 'disabled' : 'active';
        $pdo->prepare("UPDATE providers SET status=? WHERE id=?")->execute([$st, $pid]);
        $msg = "Provider #{$pid} is now {$st}.";
    }
    if ($action === 'test_connection') {
        $pid = (int)($_POST['provider_id'] ?? 0);
        $svc = ProviderApiService::fromProviderId($pid);
        if ($svc) {
            $res = $svc->testConnection();
            $pdo->prepare("UPDATE providers SET connection_status=? WHERE id=?")->execute([$res['connected'] ? 'connected' : 'error', $pid]);
            if ($res['connected']) { $msg = "Provider #{$pid}: Connected successfully (HTTP {$res['http_code']})."; }
            else { $err = "Provider #{$pid}: {$res['message']} (HTTP {$res['http_code']})."; }
        } else {
            $err = "Provider #{$pid} not found or inactive.";
        }
    }
}

$providers = $pdo->query("SELECT p.*, pc.username, pc.system_id, (SELECT COUNT(*) FROM numbers n WHERE n.provider_id=p.id) AS total_numbers, (SELECT COUNT(*) FROM sms_messages s WHERE s.provider_id=p.id) AS total_sms, (SELECT COALESCE(SUM(provider_rate),0) FROM billing_events b WHERE b.provider_id=p.id) AS revenue FROM providers p LEFT JOIN provider_credentials pc ON pc.provider_id=p.id ORDER BY p.id DESC")->fetchAll();
$editId = (int)($_GET['edit'] ?? 0);
$viewId = (int)($_GET['view'] ?? 0);
$editRow = null; $viewRow = null;
foreach ($providers as $p) {
    if ((int)$p['id'] === $editId) { $editRow = $p; }
    if ((int)$p['id'] === $viewId) { $viewRow = $p; }
}
$csrf = Security::csrfToken();
renderAdminHeader('Provider Management', 'providers');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>
<?php if ($viewRow): ?>
<div class="card"><h3 style="margin-bottom:10px;">Provider Details #<?= (int)$viewRow['id'] ?></h3>
<p><strong>Name:</strong> <?= Security::e($viewRow['name']) ?> | <strong>Company:</strong> <?= Security::e($viewRow['company_name'] ?? '-') ?> | <strong>Website:</strong> <?= Security::e($viewRow['website'] ?? '-') ?> | <strong>Contact:</strong> <?= Security::e($viewRow['contact_email'] ?? '-') ?></p>
<p><strong>Type:</strong> <?= Security::e($viewRow['integration_type']) ?> | <strong>API URL:</strong> <?= Security::e($viewRow['api_base_url']) ?> | <strong>Username/System ID:</strong> <?= Security::e(($viewRow['username'] ?? '-') . ' / ' . ($viewRow['system_id'] ?? '-')) ?></p>
<p><strong>Statistics:</strong> Numbers <?= number_format((int)$viewRow['total_numbers']) ?>, SMS <?= number_format((int)$viewRow['total_sms']) ?>, Revenue $<?= number_format((float)$viewRow['revenue'], 4) ?>, Connection <?= Security::e($viewRow['connection_status']) ?>, Status <?= Security::e($viewRow['status']) ?></p>
</div>
<?php endif; ?>
<div class="card">
  <h3 style="margin-bottom:14px;"><?= $editRow ? 'Edit Provider #' . (int)$editRow['id'] : 'Add New Provider' ?></h3>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="<?= $editRow ? 'edit_provider' : 'add_provider' ?>">
    <?php if ($editRow): ?><input type="hidden" name="provider_id" value="<?= (int)$editRow['id'] ?>"><?php endif; ?>
    <div class="form-grid">
      <div><label>Provider Name *</label><input name="name" value="<?= Security::e($editRow['name'] ?? '') ?>" placeholder="e.g. Primary SMS Provider" required></div>
      <div><label>Company Name</label><input name="company_name" value="<?= Security::e($editRow['company_name'] ?? '') ?>"></div>
      <div><label>Official Website</label><input name="website" value="<?= Security::e($editRow['website'] ?? '') ?>" placeholder="https://example.com"></div>
      <div><label>Contact Email</label><input type="email" name="contact_email" value="<?= Security::e($editRow['contact_email'] ?? '') ?>"></div>
      <div><label>Integration Type</label><select name="integration_type"><option value="REST_API" <?= ($editRow['integration_type'] ?? '') === 'REST_API' ? 'selected' : '' ?>>REST API</option><option value="SMPP" <?= ($editRow['integration_type'] ?? '') === 'SMPP' ? 'selected' : '' ?>>SMPP</option></select></div>
      <div><label>API Base URL *</label><input name="api_base_url" value="<?= Security::e($editRow['api_base_url'] ?? '') ?>" placeholder="https://provider.example/api" required></div>
      <div><label>API Key (Stored Encrypted)<?= $editRow ? ' — blank keeps current' : ' *' ?></label><input type="password" name="api_key" placeholder="API Key / Token value" <?= $editRow ? '' : 'required' ?>></div>
      <div><label>Username</label><input name="username" value="<?= Security::e($editRow['username'] ?? '') ?>"></div>
      <div><label>System ID</label><input name="system_id" value="<?= Security::e($editRow['system_id'] ?? '') ?>"></div>
      <div><label>Password / Secret (Encrypted)</label><input type="password" name="password_secret" placeholder="Leave blank to keep current"></div>
    </div>
    <button type="submit" class="btn btn-primary" style="margin-top:14px;"><?= $editRow ? 'Update Provider' : 'Save Provider' ?></button>
    <?php if ($editRow): ?><a class="btn btn-outline" href="?">Cancel</a><?php endif; ?>
  </form>
</div>
<div class="card">
  <h3 style="margin-bottom:14px;">Configured Providers</h3>
  <div class="table-wrap"><table>
    <thead><tr><th>ID</th><th>Name</th><th>Type</th><th>API URL</th><th>Numbers</th><th>SMS</th><th>Revenue</th><th>Connection</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($providers as $p): ?>
      <tr><td>#<?= $p['id'] ?></td><td><?= Security::e($p['name']) ?></td><td><?= Security::e($p['integration_type']) ?></td><td><?= Security::e($p['api_base_url']) ?></td>
      <td><?= number_format((int)$p['total_numbers']) ?></td><td><?= number_format((int)$p['total_sms']) ?></td><td>$<?= number_format((float)$p['revenue'], 4) ?></td>
      <td><span class="badge <?= $p['connection_status'] === 'connected' ? 'badge-ok' : 'badge-err' ?>"><?= Security::e($p['connection_status']) ?></span></td><td><?= Security::e($p['status']) ?></td>
      <td style="white-space:nowrap;">
        <a class="btn btn-outline" href="?view=<?= $p['id'] ?>">View</a>
        <a class="btn btn-outline" href="?edit=<?= $p['id'] ?>">Edit</a>
        <form method="POST" style="display:inline;"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="action" value="test_connection"><input type="hidden" name="provider_id" value="<?= $p['id'] ?>"><button class="btn btn-outline" type="submit">Test API</button></form>
        <form method="POST" style="display:inline;"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="action" value="toggle_status"><input type="hidden" name="provider_id" value="<?= $p['id'] ?>"><input type="hidden" name="new_status" value="<?= $p['status'] === 'active' ? 'disabled' : 'active' ?>"><button class="btn btn-outline" type="submit"><?= $p['status'] === 'active' ? 'Disable' : 'Enable' ?></button></form>
      </td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div>
<?php renderAdminFooter(); ?>
