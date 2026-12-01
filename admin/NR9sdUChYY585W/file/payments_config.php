<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $action = $_POST['action'] ?? '';
    if ($action === 'add_method') {
        $name = trim($_POST['name'] ?? '');
        if ($name !== '') {
            try {
                $pdo->prepare("INSERT INTO payment_methods (name, status) VALUES (?, 'active')")->execute([$name]);
                $msg = "Payment method '{$name}' added.";
            } catch (Throwable $e) {
                $err = 'Payment method already exists.';
            }
        }
    }
    if ($action === 'toggle_method') {
        $mid = (int)($_POST['method_id'] ?? 0);
        $st  = ($_POST['new_status'] ?? '') === 'disabled' ? 'disabled' : 'active';
        $pdo->prepare("UPDATE payment_methods SET status = ? WHERE id = ?")->execute([$st, $mid]);
        $msg = "Payment method #{$mid} updated to {$st}.";
    }
}

$methods = $pdo->query("SELECT * FROM payment_methods ORDER BY id ASC")->fetchAll();
$csrf = Security::csrfToken();
renderAdminHeader('Payment Configuration', 'payments_config');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:12px;">Add Payment Method</h3>
  <form method="POST" style="display:flex;gap:10px;flex-wrap:wrap;">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="add_method">
    <input name="name" placeholder="e.g. USDT Polygon POS / Payeer" style="flex:1;min-width:220px;" required>
    <button class="btn btn-primary">Add Method</button>
  </form>
</div>

<div class="card">
  <h3 style="margin-bottom:12px;">Configured Payment Methods</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Method Name</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($methods as $m): ?>
        <tr>
          <td>#<?= $m['id'] ?></td>
          <td><?= Security::e($m['name']) ?></td>
          <td><span class="badge <?= $m['status']==='active'?'badge-ok':'badge-err' ?>"><?= Security::e($m['status']) ?></span></td>
          <td>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="toggle_method">
              <input type="hidden" name="method_id" value="<?= $m['id'] ?>">
              <input type="hidden" name="new_status" value="<?= $m['status']==='active'?'disabled':'active' ?>">
              <button class="btn btn-outline"><?= $m['status']==='active'?'Disable':'Enable' ?></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderAdminFooter(); ?>