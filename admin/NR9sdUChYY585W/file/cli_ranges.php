<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$msg = '';
$err = '';

// Currency symbols the Super Admin can pick for a range (plus a custom one).
$currencyOptions = ['$', '€', '£', '¥', '₹', '৳', '₽', '₺', '₩', 'A$', 'C$', 'R$'];

$tableReady = true;
try {
    $pdo->query("SELECT 1 FROM cli_ranges LIMIT 1");
} catch (Throwable $e) {
    $tableReady = false;
    $err = 'CLI Ranges are not available yet.';
}

if ($tableReady && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCsrf($_POST['_csrf'] ?? '')) {
        $err = 'Invalid security token.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'save_range') {
            $id       = (int)($_POST['range_id'] ?? 0);
            $name     = trim($_POST['name'] ?? '');
            $countryId = (int)($_POST['country_id'] ?? 0);
            $prefix   = preg_replace('/\D+/', '', (string)($_POST['prefix'] ?? ''));
            $symbol   = trim($_POST['currency_symbol'] ?? '$');
            if ($symbol === 'custom') {
                $symbol = trim($_POST['currency_custom'] ?? '');
            }
            $agentRate = (float)($_POST['agent_rate'] ?? 0);
            $status    = (($_POST['status'] ?? 'active') === 'disabled') ? 'disabled' : 'active';

            if ($name === '' || $countryId <= 0) {
                $err = 'Range name and country are required.';
            } elseif (strlen($prefix) < 2 || strlen($prefix) > 15) {
                $err = 'CLI prefix must be 2 to 15 digits (for example 88017).';
            } elseif ($symbol === '' || mb_strlen($symbol) > 10) {
                $err = 'Please select or enter a currency symbol.';
            } elseif ($agentRate < 0) {
                $err = 'Agent price rate cannot be negative.';
            } else {
                try {
                    if ($id > 0) {
                        $pdo->prepare("UPDATE cli_ranges SET name = ?, country_id = ?, prefix = ?, currency_symbol = ?, agent_rate = ?, status = ? WHERE id = ?")
                            ->execute([$name, $countryId, $prefix, $symbol, $agentRate, $status, $id]);
                        $msg = "CLI Range \"{$name}\" updated.";
                    } else {
                        $pdo->prepare("INSERT INTO cli_ranges (name, country_id, prefix, currency_symbol, agent_rate, status) VALUES (?, ?, ?, ?, ?, ?)")
                            ->execute([$name, $countryId, $prefix, $symbol, $agentRate, $status]);
                        $msg = "CLI Range \"{$name}\" created.";
                    }
                } catch (Throwable $e) {
                    $err = 'Could not save the CLI Range. Please check the values and try again.';
                }
            }
        } elseif ($action === 'delete_range') {
            $id = (int)($_POST['range_id'] ?? 0);
            $refs = 0;
            foreach (['numbers', 'billing_events', 'agent_range_rates'] as $t) {
                try {
                    $st = $pdo->prepare("SELECT COUNT(*) FROM {$t} WHERE cli_range_id = ?");
                    $st->execute([$id]);
                    $refs += (int)$st->fetchColumn();
                } catch (Throwable $e) {
                }
            }
            if ($refs > 0) {
                $err = 'This CLI Range has numbers or billing history, so it cannot be deleted. Use Disable instead.';
            } else {
                $pdo->prepare("DELETE FROM cli_ranges WHERE id = ?")->execute([$id]);
                $msg = "CLI Range #{$id} deleted.";
            }
        } elseif ($action === 'toggle_status') {
            $id = (int)($_POST['range_id'] ?? 0);
            $newStatus = (($_POST['new_status'] ?? '') === 'disabled') ? 'disabled' : 'active';
            if ($id > 0) {
                $pdo->prepare("UPDATE cli_ranges SET status = ? WHERE id = ?")->execute([$newStatus, $id]);
                $msg = "CLI Range #{$id} status updated to {$newStatus}.";
            }
        }
    }
}

$countries = [];
$ranges = [];
$editRange = null;
if ($tableReady) {
    $countries = $pdo->query("SELECT id, name, calling_code FROM countries WHERE status = 'active' ORDER BY name ASC")->fetchAll();
    $rangeSearch = trim((string)($_GET['q'] ?? ''));
    $rangeWhere = '';
    $rangeParams = [];
    if ($rangeSearch !== '') {
        $rangeWhere = "WHERE r.name LIKE ? OR c.name LIKE ? OR r.prefix LIKE ? OR CAST(r.id AS TEXT) = ?";
        $like = '%' . $rangeSearch . '%';
        $rangeParams = [$like, $like, $like, $rangeSearch];
    }
    $rangeStmt = $pdo->prepare("
        SELECT r.*, c.name AS country_name,
          (SELECT COUNT(*) FROM numbers n WHERE REPLACE(REPLACE(n.phone_number, '+', ''), ' ', '') LIKE r.prefix || '%') AS numbers_count,
          (SELECT COUNT(*) FROM billing_events b WHERE b.cli_range_id = r.id) AS billed_sms
        FROM cli_ranges r
        JOIN countries c ON c.id = r.country_id
        {$rangeWhere}
        ORDER BY r.id DESC
    ");
    $rangeStmt->execute($rangeParams);
    $ranges = $rangeStmt->fetchAll();
    $editId = (int)($_GET['edit'] ?? 0);
    if ($editId > 0) {
        $st = $pdo->prepare("SELECT * FROM cli_ranges WHERE id = ? LIMIT 1");
        $st->execute([$editId]);
        $editRange = $st->fetch() ?: null;
    }
}

$csrf = Security::csrfToken();
renderAdminHeader('CLI Ranges', 'cli-ranges');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>

<?php if ($tableReady): ?>
<div class="card">
  <h3 style="margin-bottom:6px;"><?= $editRange ? 'Edit CLI Range' : 'Create CLI Range' ?></h3>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="save_range">
    <input type="hidden" name="range_id" value="<?= (int)($editRange['id'] ?? 0) ?>">
    <div class="form-grid">
      <div><label>Range Name (custom) *</label><input name="name" required value="<?= Security::e($editRange['name'] ?? '') ?>" placeholder="e.g. BD Premium Range"></div>
      <div><label>Country *</label>
        <input type="search" placeholder="Search country" oninput="filterSelectOptions(this,'rangeCountrySelect')" style="margin-bottom:6px;">
        <select name="country_id" id="rangeCountrySelect" required>
          <option value="">Select country</option>
          <?php foreach ($countries as $c): ?>
          <option value="<?= (int)$c['id'] ?>" <?= (int)($editRange['country_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= Security::e($c['name']) ?> (+<?= Security::e($c['calling_code']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label>CLI Prefix (digits) *</label><input name="prefix" required inputmode="numeric" value="<?= Security::e($editRange['prefix'] ?? '') ?>" placeholder="e.g. 88017"></div>
      <div><label>Currency Symbol *</label>
        <select name="currency_symbol" id="currencySelect">
          <?php $curSymbol = $editRange['currency_symbol'] ?? '$'; $isCustom = !in_array($curSymbol, $currencyOptions, true); ?>
          <?php foreach ($currencyOptions as $sym): ?>
          <option value="<?= Security::e($sym) ?>" <?= $curSymbol === $sym ? 'selected' : '' ?>><?= Security::e($sym) ?></option>
          <?php endforeach; ?>
          <option value="custom" <?= $isCustom ? 'selected' : '' ?>>Custom symbol…</option>
        </select>
      </div>
      <div id="currencyCustomWrap" style="<?= $isCustom ? '' : 'display:none;' ?>"><label>Custom Symbol</label><input name="currency_custom" maxlength="10" value="<?= $isCustom ? Security::e($curSymbol) : '' ?>" placeholder="e.g. ﷼"></div>
      <div><label>Agent Price Rate (per SMS) *</label><input name="agent_rate" type="number" step="0.000001" min="0" required value="<?= Security::e((string)($editRange['agent_rate'] ?? '')) ?>" placeholder="e.g. 0.050000"></div>
      <div><label>Status</label>
        <select name="status">
          <option value="active" <?= ($editRange['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option>
          <option value="disabled" <?= ($editRange['status'] ?? '') === 'disabled' ? 'selected' : '' ?>>Disabled</option>
        </select>
      </div>
    </div>
    <button class="btn btn-primary" style="margin-top:14px;"><?= $editRange ? 'Update Range' : 'Create Range' ?></button>
    <?php if ($editRange): ?><a class="btn btn-outline" style="margin-top:14px;" href="?">Cancel edit</a><?php endif; ?>
  </form>
</div>

<div class="card">
  <h3 style="margin-bottom:14px;">All CLI Ranges</h3>
  <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px;">
    <input type="search" name="q" value="<?= Security::e($_GET['q'] ?? '') ?>" placeholder="Search range name, country, prefix, ID" style="flex:1;min-width:220px;">
    <button class="btn btn-primary">Search</button>
    <?php if (!empty($_GET['q'])): ?><a class="btn btn-outline" href="?">Clear</a><?php endif; ?>
  </form>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Range Name</th><th>Country</th><th>Prefix</th><th>Agent Rate / SMS</th><th>Numbers</th><th>Billed SMS</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($ranges as $r): ?>
        <tr>
          <td>#<?= (int)$r['id'] ?></td>
          <td><?= Security::e($r['name']) ?></td>
          <td><?= Security::e($r['country_name']) ?></td>
          <td style="font-family:monospace;"><?= Security::e($r['prefix']) ?></td>
          <td style="color:var(--cyan);font-weight:700;"><?= Security::e($r['currency_symbol']) ?><?= number_format((float)$r['agent_rate'], 6) ?></td>
          <td><?= number_format((int)$r['numbers_count']) ?></td>
          <td><?= number_format((int)$r['billed_sms']) ?></td>
          <td><span class="badge <?= $r['status'] === 'active' ? 'badge-ok' : 'badge-err' ?>"><?= Security::e($r['status']) ?></span></td>
          <td style="white-space:nowrap;">
            <a class="btn btn-outline" href="?edit=<?= (int)$r['id'] ?>">Edit</a>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="toggle_status">
              <input type="hidden" name="range_id" value="<?= (int)$r['id'] ?>">
              <input type="hidden" name="new_status" value="<?= $r['status'] === 'active' ? 'disabled' : 'active' ?>">
              <button class="btn btn-outline" type="submit"><?= $r['status'] === 'active' ? 'Disable' : 'Enable' ?></button>
            </form>
            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this CLI Range?');">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="action" value="delete_range">
              <input type="hidden" name="range_id" value="<?= (int)$r['id'] ?>">
              <button class="btn btn-danger" type="submit">Delete</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$ranges): ?><tr><td colspan="9" style="color:var(--muted);">No CLI Ranges yet. Create the first one above.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<script>
function filterSelectOptions(input, selectId) {
  var q = input.value.toLowerCase();
  var sel = document.getElementById(selectId);
  Array.from(sel.options).forEach(function (o) {
    o.hidden = q !== '' && o.value !== '' && !o.textContent.toLowerCase().includes(q);
  });
}
document.getElementById('currencySelect').addEventListener('change', function () {
  document.getElementById('currencyCustomWrap').style.display = this.value === 'custom' ? '' : 'none';
});
</script>
<?php endif; ?>
<?php renderAdminFooter(); ?>
