<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$msg = ''; $err = '';

$hasNewCols = true;
try {
    $pdo->query("SELECT method_type, fields FROM payment_methods LIMIT 1");
} catch (Throwable $e) {
    $hasNewCols = false;
    $err = 'Payment method features are not available yet. Please re-import database/database.sql once.';
}

if ($hasNewCols && $_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_method') {
        $mid  = (int)($_POST['method_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $type = $_POST['method_type'] ?? 'other';
        if (!in_array($type, ['mobile_wallet', 'crypto', 'bank', 'other'], true)) { $type = 'other'; }

        // Custom field boxes built by the Admin (label/type/options/required).
        $rawFields = [];
        $labels = $_POST['field_label'] ?? [];
        if (is_array($labels)) {
            foreach ($labels as $i => $label) {
                $label = trim((string)$label);
                if ($label === '') { continue; }
                $rawFields[] = [
                    'label' => $label,
                    'type' => (($_POST['field_type'][$i] ?? 'text') === 'select') ? 'select' : 'text',
                    'options' => trim((string)($_POST['field_options'][$i] ?? '')),
                    'required' => !empty($_POST['field_required'][$i]) ? 1 : 0,
                ];
            }
        }
        $fields = PaymentFields::normalize($rawFields);
        $fieldsJson = $fields ? json_encode($fields, JSON_UNESCAPED_UNICODE) : null;

        if ($name === '') {
            $err = 'Payment method name is required.';
        } else {
            try {
                if ($mid > 0) {
                    $pdo->prepare("UPDATE payment_methods SET name = ?, method_type = ?, fields = ? WHERE id = ?")
                        ->execute([$name, $type, $fieldsJson, $mid]);
                    $msg = "Payment method '{$name}' updated.";
                } else {
                    $pdo->prepare("INSERT INTO payment_methods (name, method_type, fields, status) VALUES (?, ?, ?, 'active')")
                        ->execute([$name, $type, $fieldsJson]);
                    $msg = "Payment method '{$name}' added.";
                }
            } catch (Throwable $e) {
                $err = 'Payment method name already exists.';
            }
        }
    }

    if ($action === 'toggle_method') {
        $mid = (int)($_POST['method_id'] ?? 0);
        $st  = ($_POST['new_status'] ?? '') === 'disabled' ? 'disabled' : 'active';
        $pdo->prepare("UPDATE payment_methods SET status = ? WHERE id = ?")->execute([$st, $mid]);
        $msg = "Payment method #{$mid} updated to {$st}.";
    }

    if ($action === 'save_min_agent_withdrawal') {
        $min = max(0.0, (float)($_POST['min_agent_withdrawal'] ?? 0));
        SystemSettings::set('min_agent_withdrawal', (string)$min);
        $msg = 'Minimum Agent withdrawal set to ' . number_format($min, 4) . '. Agents cannot withdraw below this amount.';
    }
}

$methods = $pdo->query("SELECT * FROM payment_methods ORDER BY id ASC")->fetchAll();
$editMethod = null;
foreach ($methods as $m) {
    if ((int)$m['id'] === (int)($_GET['edit'] ?? 0)) { $editMethod = $m; }
}
$editFields = $editMethod ? PaymentFields::forMethod($editMethod) : [];
$minAgentWithdrawal = (float)SystemSettings::get('min_agent_withdrawal', '0');
$csrf = Security::csrfToken();
renderAdminHeader('Payment Configuration', 'payments_config');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:12px;">Minimum Agent Withdrawal</h3>
  <p style="color:var(--muted);font-size:13px;margin-bottom:10px;">Agents cannot withdraw below this amount. Set 0 for no minimum.</p>
  <form method="POST" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="save_min_agent_withdrawal">
    <div><label>Minimum Amount</label><input type="number" step="0.000001" min="0" name="min_agent_withdrawal" value="<?= Security::e(number_format($minAgentWithdrawal, 4, '.', '')) ?>" style="min-width:180px;"></div>
    <button class="btn btn-primary">Save Minimum</button>
  </form>
</div>

<div class="card">
  <h3 style="margin-bottom:12px;"><?= $editMethod ? 'Edit Payment Method' : 'Add Payment Method' ?></h3>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="save_method">
    <input type="hidden" name="method_id" value="<?= (int)($editMethod['id'] ?? 0) ?>">
    <div class="form-grid">
      <div><label>Method Name *</label><input name="name" value="<?= Security::e($editMethod['name'] ?? '') ?>" placeholder="e.g. Mobile Wallet / USDT / Bank" required></div>
      <div><label>Method Type *</label>
        <select name="method_type">
          <?php foreach (['mobile_wallet' => 'Mobile Wallet (bKash, Nagad, ...)', 'crypto' => 'Crypto Currency (wallet address)', 'bank' => 'Bank Transfer', 'other' => 'Other'] as $tv => $tl): ?>
          <option value="<?= $tv ?>" <?= ($editMethod['method_type'] ?? 'other') === $tv ? 'selected' : '' ?>><?= Security::e($tl) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <h4 style="margin:16px 0 8px;">Custom Fields (boxes the Agent/User must fill)</h4>
    <p style="color:var(--muted);font-size:12.5px;margin-bottom:10px;">Leave empty to use the standard fields for the selected type. Add your own boxes here if you want different fields.</p>
    <div id="fieldRows"></div>
    <button type="button" class="btn btn-outline" id="addFieldBtn" style="margin-top:6px;">+ Add Field Box</button>
    <br>
    <button class="btn btn-primary" style="margin-top:14px;"><?= $editMethod ? 'Save Method' : 'Add Method' ?></button>
    <?php if ($editMethod): ?><a class="btn btn-outline" style="margin-top:14px;" href="?">Cancel Edit</a><?php endif; ?>
  </form>
</div>

<div class="card">
  <h3 style="margin-bottom:12px;">Configured Payment Methods</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Method Name</th><th>Type</th><th>Fields</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($methods as $m): $mf = PaymentFields::forMethod($m); ?>
        <tr>
          <td>#<?= $m['id'] ?></td>
          <td><?= Security::e($m['name']) ?></td>
          <td><span class="badge badge-warn"><?= Security::e(str_replace('_', ' ', $m['method_type'] ?? 'other')) ?></span></td>
          <td style="color:var(--muted);font-size:12.5px;"><?= Security::e(implode(', ', array_column($mf, 'label'))) ?><?= !empty($m['fields']) ? ' (custom)' : '' ?></td>
          <td><span class="badge <?= $m['status']==='active'?'badge-ok':'badge-err' ?>"><?= Security::e($m['status']) ?></span></td>
          <td style="white-space:nowrap;">
            <a class="btn btn-outline" style="padding:5px 9px;" href="?edit=<?= (int)$m['id'] ?>">Edit</a>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="toggle_method">
              <input type="hidden" name="method_id" value="<?= $m['id'] ?>">
              <input type="hidden" name="new_status" value="<?= $m['status']==='active'?'disabled':'active' ?>">
              <button class="btn btn-outline" style="padding:5px 9px;"><?= $m['status']==='active'?'Disable':'Enable' ?></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
var existingFields = <?= json_encode($editFields, JSON_UNESCAPED_UNICODE) ?>;
var rowIdx = 0;
function addFieldRow(f) {
  f = f || {};
  var i = rowIdx++;
  var div = document.createElement('div');
  div.className = 'form-grid';
  div.style.marginBottom = '8px';
  div.innerHTML =
    '<div><label>Field Label</label><input name="field_label[' + i + ']" value="' + (f.label || '') + '" placeholder="e.g. Mobile Number"></div>' +
    '<div><label>Field Type</label><select name="field_type[' + i + ']"><option value="text"' + (f.type !== 'select' ? ' selected' : '') + '>Text Box</option><option value="select"' + (f.type === 'select' ? ' selected' : '') + '>Select (dropdown)</option></select></div>' +
    '<div><label>Options (comma separated, for Select)</label><input name="field_options[' + i + ']" value="' + ((f.options || []).join(', ')) + '" placeholder="bKash, Nagad, Rocket"></div>' +
    '<div style="display:flex;gap:8px;align-items:flex-end;"><label style="display:flex;gap:6px;align-items:center;"><input type="checkbox" name="field_required[' + i + ']" value="1"' + (f.required ? ' checked' : '') + ' style="width:auto;"> Required</label>' +
    '<button type="button" class="btn btn-danger" style="padding:6px 10px;" onclick="this.closest(\'.form-grid\').remove()">Remove</button></div>';
  document.getElementById('fieldRows').appendChild(div);
}
document.getElementById('addFieldBtn').addEventListener('click', function () { addFieldRow(); });
existingFields.forEach(addFieldRow);
</script>
<?php renderAdminFooter(); ?>
