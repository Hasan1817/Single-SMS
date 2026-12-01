<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_provider') {
        $name = trim($_POST['name'] ?? '');
        $url  = rtrim(trim($_POST['api_base_url'] ?? ''), '/');
        $key  = trim($_POST['api_key'] ?? '');

        if ($name && $url && $key) {
            try {
                $pdo = Database::getConnection();
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("INSERT INTO providers (name, company_name, api_base_url, integration_type, status) VALUES (?, ?, ?, 'REST_API', 'active')");
                $stmt->execute([$name, trim($_POST['company_name'] ?? ''), $url]);
                $pid = (int)$pdo->lastInsertId();

                $encKey = Security::encrypt($key);
                $pdo->prepare("INSERT INTO provider_credentials (provider_id, api_key_encrypted) VALUES (?, ?)")->execute([$pid, $encKey]);
                $pdo->commit();
                $msg = 'Provider added with encrypted API key.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $err = 'Failed to add provider.';
            }
        } else {
            $err = 'Provider Name, API URL, and API Key are required.';
        }
    }

    if ($action === 'test_connection') {
        $pid = (int)($_POST['provider_id'] ?? 0);
        $svc = ProviderApiService::fromProviderId($pid);
        if ($svc) {
            $res = $svc->testConnection();
            $pdo = Database::getConnection();
            $status = $res['connected'] ? 'connected' : 'error';
            $pdo->prepare("UPDATE providers SET connection_status = ? WHERE id = ?")->execute([$status, $pid]);
            if ($res['connected']) {
                $msg = "Provider #{$pid}: Connected successfully (HTTP {$res['http_code']}).";
            } else {
                $err = "Provider #{$pid}: {$res['message']} (HTTP {$res['http_code']}).";
            }
        } else {
            $err = "Provider #{$pid} not found or inactive.";
        }
    }
}

$pdo = Database::getConnection();
$providers = $pdo->query("SELECT * FROM providers ORDER BY id DESC")->fetchAll();
$csrf = Security::csrfToken();

renderAdminHeader('Provider Management', 'providers');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:14px;">Add New Provider</h3>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="add_provider">
    <div class="form-grid">
      <div><label>Provider Name *</label><input name="name" placeholder="e.g. Primary SMS Provider" required></div>
      <div><label>Company Name</label><input name="company_name" placeholder="Company Ltd."></div>
      <div><label>API Base URL *</label><input name="api_base_url" value="https://164.68.97.241/api" required></div>
      <div><label>API Key (Stored Encrypted) *</label><input type="password" name="api_key" placeholder="API Key / Token value" required></div>
    </div>
    <button type="submit" class="btn btn-primary" style="margin-top:14px;">Save Provider</button>
  </form>
</div>

<div class="card">
  <h3 style="margin-bottom:14px;">Configured Providers</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Name</th><th>API URL</th><th>Connection</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($providers as $p): ?>
        <tr>
          <td>#<?= $p['id'] ?></td>
          <td><?= Security::e($p['name']) ?></td>
          <td><?= Security::e($p['api_base_url']) ?></td>
          <td><span class="badge <?= $p['connection_status'] === 'connected' ? 'badge-ok' : 'badge-err' ?>"><?= Security::e($p['connection_status']) ?></span></td>
          <td><?= Security::e($p['status']) ?></td>
          <td>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="test_connection">
              <input type="hidden" name="provider_id" value="<?= $p['id'] ?>">
              <button class="btn btn-outline" type="submit">Test API</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderAdminFooter(); ?>