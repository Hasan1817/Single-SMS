<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$msg = ''; $err = '';
$adminId = (int)($_SESSION['auth_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $action = $_POST['action'] ?? '';
    if ($action === 'add_country' || $action === 'edit_country') {
        try {
            if ($action === 'add_country') {
                $pdo->prepare("INSERT INTO countries (name, iso_code, calling_code, national_format, status) VALUES (?, ?, ?, ?, 'active')")
                    ->execute([trim($_POST['name']), strtoupper(trim($_POST['iso_code'])), trim($_POST['calling_code']), trim($_POST['national_format'] ?? '') ?: null]);
                $msg = 'Country added successfully.';
            } else {
                $pdo->prepare("UPDATE countries SET name=?, iso_code=?, calling_code=?, national_format=? WHERE id=?")
                    ->execute([trim($_POST['name']), strtoupper(trim($_POST['iso_code'])), trim($_POST['calling_code']), trim($_POST['national_format'] ?? '') ?: null, (int)$_POST['country_id']]);
                $msg = 'Country updated.';
            }
        } catch (Throwable $e) { $err = 'Country already exists or invalid input.'; }
    }
    if ($action === 'toggle_country') {
        $st = ($_POST['new_status'] ?? '') === 'disabled' ? 'disabled' : 'active';
        $pdo->prepare("UPDATE countries SET status=? WHERE id=?")->execute([$st, (int)$_POST['country_id']]);
        $msg = "Country status updated to {$st}.";
    }
    if ($action === 'add_operator' || $action === 'edit_operator') {
        $pRate = (float)$_POST['provider_rate']; $aRate = (float)$_POST['agent_rate'];
        if ($aRate > $pRate) { $err = 'Agent Rate cannot exceed Provider Rate.'; }
        else {
            try {
                if ($action === 'add_operator') {
                    $pdo->prepare("INSERT INTO operators (country_id, provider_id, name, provider_rate, agent_rate, status) VALUES (?, ?, ?, ?, ?, 'active')")
                        ->execute([(int)$_POST['country_id'], (int)$_POST['provider_id'], trim($_POST['name']), $pRate, $aRate]);
                    $oid = (int)$pdo->lastInsertId();
                    $pdo->prepare("INSERT INTO rate_versions (entity_type, entity_id, provider_rate, agent_rate, changed_by_role, changed_by_id) VALUES ('operator', ?, ?, ?, 'admin', ?)")
                        ->execute([$oid, $pRate, $aRate, $adminId]);
                    $msg = 'Operator created successfully.';
                } else {
                    $oid = (int)$_POST['operator_id'];
                    $pdo->prepare("UPDATE operators SET country_id=?, provider_id=?, name=?, provider_rate=?, agent_rate=? WHERE id=?")
                        ->execute([(int)$_POST['country_id'], (int)$_POST['provider_id'], trim($_POST['name']), $pRate, $aRate, $oid]);
                    $pdo->prepare("INSERT INTO rate_versions (entity_type, entity_id, provider_rate, agent_rate, changed_by_role, changed_by_id) VALUES ('operator', ?, ?, ?, 'admin', ?)")
                        ->execute([$oid, $pRate, $aRate, $adminId]);
                    $msg = 'Operator updated (rate history saved).';
                }
            } catch (Throwable $e) { $err = 'Duplicate operator for this country & provider.'; }
        }
    }
    if ($action === 'toggle_operator') {
        $st = ($_POST['new_status'] ?? '') === 'disabled' ? 'disabled' : 'active';
        $pdo->prepare("UPDATE operators SET status=? WHERE id=?")->execute([$st, (int)$_POST['operator_id']]);
        $msg = "Operator status updated to {$st}.";
    }
}

$countries = $pdo->query("SELECT c.*, (SELECT COUNT(*) FROM operators o WHERE o.country_id=c.id) AS op_count FROM countries c ORDER BY c.name ASC")->fetchAll();
$providers = $pdo->query("SELECT id, name FROM providers WHERE status='active' ORDER BY name ASC")->fetchAll();
$opSearch = trim((string)($_GET['q'] ?? ''));
$opWhere = '';
$opParams = [];
if ($opSearch !== '') {
    $opWhere = "WHERE o.name LIKE ? OR c.name LIKE ? OR c.iso_code LIKE ? OR c.calling_code LIKE ? OR p.name LIKE ? OR o.status LIKE ? OR CAST(o.id AS TEXT) = ?";
    $like = '%' . $opSearch . '%';
    $opParams = [$like, $like, $like, $like, $like, $like, $opSearch];
}
$opStmt = $pdo->prepare("SELECT o.*, c.name AS country_name, p.name AS provider_name, (SELECT COUNT(*) FROM numbers n WHERE n.operator_id=o.id) AS total_numbers, (SELECT COUNT(*) FROM sms_messages s WHERE s.operator_id=o.id) AS total_sms FROM operators o JOIN countries c ON c.id=o.country_id JOIN providers p ON p.id=o.provider_id {$opWhere} ORDER BY c.name ASC, o.name ASC");
$opStmt->execute($opParams);
$operators = $opStmt->fetchAll();
$editCountry = null; $editOp = null;
foreach ($countries as $c) { if ((int)$c['id'] === (int)($_GET['edit_country'] ?? 0)) { $editCountry = $c; } }
foreach ($operators as $o) { if ((int)$o['id'] === (int)($_GET['edit_operator'] ?? 0)) { $editOp = $o; } }
$viewNumbersOp = (int)($_GET['numbers'] ?? 0);
$viewReportOp = (int)($_GET['report'] ?? 0);
$csrf = Security::csrfToken();
renderAdminHeader('Countries & Operators', 'operators');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>
<?php if ($viewNumbersOp > 0): $nums = $pdo->prepare("SELECT phone_number, local_number, status FROM numbers WHERE operator_id=? ORDER BY id DESC LIMIT 100"); $nums->execute([$viewNumbersOp]); ?>
<div class="card"><h3 style="margin-bottom:10px;">Numbers for Operator #<?= $viewNumbersOp ?> (latest 100)</h3><div class="table-wrap"><table><thead><tr><th>Phone</th><th>Local</th><th>Status</th></tr></thead><tbody>
<?php foreach ($nums->fetchAll() as $n): ?><tr><td><?= Security::e($n['phone_number']) ?></td><td><?= Security::e($n['local_number']) ?></td><td><?= Security::e($n['status']) ?></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php if ($viewReportOp > 0): $rep = $pdo->prepare("SELECT COUNT(*) AS c, COALESCE(SUM(provider_rate),0) AS pr, COALESCE(SUM(platform_margin),0) AS pm, COALESCE(SUM(agent_margin),0) AS am, COALESCE(SUM(user_rate),0) AS ur FROM billing_events WHERE operator_id=?"); $rep->execute([$viewReportOp]); $rep = $rep->fetch(); ?>
<div class="card"><h3 style="margin-bottom:10px;">Report for Operator #<?= $viewReportOp ?></h3><p>Billable SMS: <?= number_format((int)$rep['c']) ?> | Provider Revenue: $<?= number_format((float)$rep['pr'], 4) ?> | Platform Margin: $<?= number_format((float)$rep['pm'], 4) ?> | Agent Margin: $<?= number_format((float)$rep['am'], 4) ?> | User Earnings: $<?= number_format((float)$rep['ur'], 4) ?></p></div>
<?php endif; ?>
<div class="card"><h3 style="margin-bottom:14px;"><?= $editCountry ? 'Edit Country' : 'Add Country' ?></h3>
<form method="POST"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="action" value="<?= $editCountry ? 'edit_country' : 'add_country' ?>">
<?php if ($editCountry): ?><input type="hidden" name="country_id" value="<?= (int)$editCountry['id'] ?>"><?php endif; ?>
<div class="form-grid">
<div><label>Country Name *</label><input name="name" value="<?= Security::e($editCountry['name'] ?? '') ?>" required></div>
<div><label>ISO Code *</label><input name="iso_code" value="<?= Security::e($editCountry['iso_code'] ?? '') ?>" maxlength="5" required></div>
<div><label>Calling Code *</label><input name="calling_code" value="<?= Security::e($editCountry['calling_code'] ?? '') ?>" required></div>
<div><label>National Number Format</label><input name="national_format" value="<?= Security::e($editCountry['national_format'] ?? '') ?>" placeholder="e.g. 0XXXXXXXXX"></div>
</div><button class="btn btn-primary" style="margin-top:14px;"><?= $editCountry ? 'Update Country' : 'Add Country' ?></button></form></div>
<div class="card"><h3 style="margin-bottom:14px;">Countries</h3><div class="table-wrap"><table><thead><tr><th>Name</th><th>ISO</th><th>Code</th><th>Format</th><th>Operators</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($countries as $c): ?><tr><td><?= Security::e($c['name']) ?></td><td><?= Security::e($c['iso_code']) ?></td><td><?= Security::e($c['calling_code']) ?></td><td><?= Security::e($c['national_format'] ?? '-') ?></td><td><?= (int)$c['op_count'] ?></td><td><?= Security::e($c['status']) ?></td>
<td style="white-space:nowrap;"><a class="btn btn-outline" href="?edit_country=<?= $c['id'] ?>">Edit</a>
<form method="POST" style="display:inline;"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="action" value="toggle_country"><input type="hidden" name="country_id" value="<?= $c['id'] ?>"><input type="hidden" name="new_status" value="<?= $c['status'] === 'active' ? 'disabled' : 'active' ?>"><button class="btn btn-outline"><?= $c['status'] === 'active' ? 'Disable' : 'Enable' ?></button></form></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<div class="card"><h3 style="margin-bottom:14px;"><?= $editOp ? 'Edit Operator' : 'Add Operator & Rates' ?></h3>
<form method="POST"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="action" value="<?= $editOp ? 'edit_operator' : 'add_operator' ?>">
<?php if ($editOp): ?><input type="hidden" name="operator_id" value="<?= (int)$editOp['id'] ?>"><?php endif; ?>
<div class="form-grid">
<div><label>Country *</label><select name="country_id" required><option value="">Select Country</option><?php foreach ($countries as $c): ?><option value="<?= $c['id'] ?>" <?= $editOp && (int)$editOp['country_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= Security::e($c['name']) ?> (<?= Security::e($c['calling_code']) ?>)</option><?php endforeach; ?></select></div>
<div><label>Provider *</label><select name="provider_id" required><option value="">Select Provider</option><?php foreach ($providers as $p): ?><option value="<?= $p['id'] ?>" <?= $editOp && (int)$editOp['provider_id'] === (int)$p['id'] ? 'selected' : '' ?>><?= Security::e($p['name']) ?></option><?php endforeach; ?></select></div>
<div><label>Operator Name *</label><input name="name" value="<?= Security::e($editOp['name'] ?? '') ?>" required></div>
<div><label>Provider Rate ($) *</label><input type="number" step="0.0001" name="provider_rate" value="<?= $editOp ? number_format((float)$editOp['provider_rate'], 4, '.', '') : '' ?>" required></div>
<div><label>Agent Rate ($) *</label><input type="number" step="0.0001" name="agent_rate" value="<?= $editOp ? number_format((float)$editOp['agent_rate'], 4, '.', '') : '' ?>" required></div>
</div><button class="btn btn-primary" style="margin-top:14px;">Save Operator</button></form></div>
<div class="card"><h3 style="margin-bottom:14px;">Operator List</h3>
<form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px;">
  <input type="search" name="q" value="<?= Security::e($_GET['q'] ?? '') ?>" placeholder="Search operator, country, provider, status, ID" style="flex:1;min-width:220px;">
  <button class="btn btn-primary">Search</button>
  <?php if (!empty($_GET['q'])): ?><a class="btn btn-outline" href="?">Clear</a><?php endif; ?>
</form>
<div class="table-wrap"><table>
<thead><tr><th>Country</th><th>Operator</th><th>Provider</th><th>Provider Rate</th><th>Agent Rate</th><th>Platform Margin</th><th>Numbers</th><th>SMS</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($operators as $o): $margin = (float)$o['provider_rate'] - (float)$o['agent_rate']; ?>
<tr><td><?= Security::e($o['country_name']) ?></td><td><?= Security::e($o['name']) ?></td><td><?= Security::e($o['provider_name']) ?></td>
<td>$<?= number_format((float)$o['provider_rate'], 4) ?></td><td>$<?= number_format((float)$o['agent_rate'], 4) ?></td><td style="color:var(--cyan);font-weight:700;">$<?= number_format($margin, 4) ?></td>
<td><?= number_format((int)$o['total_numbers']) ?></td><td><?= number_format((int)$o['total_sms']) ?></td><td><?= Security::e($o['status']) ?></td>
<td style="white-space:nowrap;"><a class="btn btn-outline" href="?edit_operator=<?= $o['id'] ?>">Edit</a> <a class="btn btn-outline" href="?numbers=<?= $o['id'] ?>">Numbers</a> <a class="btn btn-outline" href="?report=<?= $o['id'] ?>">Report</a>
<form method="POST" style="display:inline;"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="action" value="toggle_operator"><input type="hidden" name="operator_id" value="<?= $o['id'] ?>"><input type="hidden" name="new_status" value="<?= $o['status'] === 'active' ? 'disabled' : 'active' ?>"><button class="btn btn-outline"><?= $o['status'] === 'active' ? 'Disable' : 'Enable' ?></button></form></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<?php renderAdminFooter(); ?>
