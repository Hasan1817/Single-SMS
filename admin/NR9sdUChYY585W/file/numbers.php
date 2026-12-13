<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$summary = null; $err = ''; $rejectedLines = [];

if (($_GET['download'] ?? '') === 'rejected' && !empty($_SESSION['last_rejected'])) {
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="rejected_numbers.txt"');
    echo implode("\n", $_SESSION['last_rejected']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $operatorId = (int)($_POST['operator_id'] ?? 0);
    $rangeId = (int)($_POST['cli_range_id'] ?? 0);
    $file = $_FILES['txt_file'] ?? null;

    if ($operatorId <= 0 || !$file || $file['error'] !== UPLOAD_ERR_OK) {
        $err = 'Please select an operator and a valid TXT file.';
    } elseif ($rangeId <= 0) {
        $err = 'Please select the CLI Range these numbers belong to.';
    } else {
        $opStmt = $pdo->prepare("
            SELECT o.id, o.country_id, o.provider_id, c.calling_code
            FROM operators o
            JOIN countries c ON c.id = o.country_id
            WHERE o.id = ? LIMIT 1
        ");
        $opStmt->execute([$operatorId]);
        $op = $opStmt->fetch();

        $range = null;
        try {
            $rgStmt = $pdo->prepare("SELECT id, country_id, prefix FROM cli_ranges WHERE id = ? AND status = 'active' LIMIT 1");
            $rgStmt->execute([$rangeId]);
            $range = $rgStmt->fetch() ?: null;
        } catch (Throwable $e) {
            $range = null;
        }

        if (!$op) {
            $err = 'Invalid operator selected.';
        } elseif (!$range) {
            $err = 'Invalid CLI Range selected.';
        } elseif ((int)$range['country_id'] !== (int)$op['country_id']) {
            $err = 'The CLI Range country does not match the operator country.';
        } else {
            $lines = file($file['tmp_name'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $total = count($lines);
            $imported = 0; $dup = 0; $invalid = 0;
            $codeClean = ltrim($op['calling_code'], '+');

            try {
                $pdo->prepare("INSERT INTO number_upload_batches (admin_id, country_id, operator_id, cli_range_id, file_name, total_lines) VALUES (?, ?, ?, ?, ?, ?)")
                    ->execute([$_SESSION['auth_id'], $op['country_id'], $op['id'], $rangeId, basename($file['name']), $total]);
            } catch (Throwable $e) {
                $pdo->prepare("INSERT INTO number_upload_batches (admin_id, country_id, operator_id, file_name, total_lines) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$_SESSION['auth_id'], $op['country_id'], $op['id'], basename($file['name']), $total]);
            }
            $batchId = (int)$pdo->lastInsertId();

            try {
                $insertStmt = $pdo->prepare("
                    INSERT OR IGNORE INTO numbers (provider_id, country_id, operator_id, batch_id, cli_range_id, phone_number, local_number, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'available')
                ");
                $hasRangeCol = true;
            } catch (Throwable $e) {
                $insertStmt = $pdo->prepare("
                    INSERT OR IGNORE INTO numbers (provider_id, country_id, operator_id, batch_id, phone_number, local_number, status)
                    VALUES (?, ?, ?, ?, ?, ?, 'available')
                ");
                $hasRangeCol = false;
            }

            foreach ($lines as $line) {
                $raw = preg_replace('/[^0-9+]/', '', trim($line));
                if (strlen($raw) < 7) { $invalid++; $rejectedLines[] = trim($line); continue; }
                $intl = str_starts_with($raw, '+') ? $raw : '+' . $raw;
                $digits = ltrim($intl, '+');
                // Numbers must belong to the selected CLI Range prefix.
                if (!str_starts_with($digits, (string)$range['prefix'])) { $invalid++; $rejectedLines[] = trim($line); continue; }
                $local = str_starts_with($digits, $codeClean) ? substr($digits, strlen($codeClean)) : $digits;

                if ($hasRangeCol) {
                    $insertStmt->execute([$op['provider_id'], $op['country_id'], $op['id'], $batchId, $rangeId, $intl, $local]);
                } else {
                    $insertStmt->execute([$op['provider_id'], $op['country_id'], $op['id'], $batchId, $intl, $local]);
                }
                if ($insertStmt->rowCount() > 0) { $imported++; } else { $dup++; $rejectedLines[] = trim($line); }
            }

            $pdo->prepare("UPDATE number_upload_batches SET imported_count=?, duplicate_count=?, invalid_count=? WHERE id=?")
                ->execute([$imported, $dup, $invalid, $batchId]);

            $_SESSION['last_rejected'] = $rejectedLines;
            $summary = ['total' => $total, 'imported' => $imported, 'dup' => $dup, 'invalid' => $invalid, 'rejected' => count($rejectedLines)];
        }
    }
}

$countries = $pdo->query("SELECT id, name, calling_code FROM countries WHERE status='active' ORDER BY name ASC")->fetchAll();
$operators = $pdo->query("
    SELECT o.id, o.name, o.country_id, c.name AS country_name
    FROM operators o JOIN countries c ON c.id = o.country_id
    WHERE o.status='active' ORDER BY c.name ASC, o.name ASC
")->fetchAll();

$ranges = [];
$rangeInventory = [];
try {
    $ranges = $pdo->query("
        SELECT r.id, r.name, r.prefix, r.currency_symbol, r.agent_rate, r.country_id, c.name AS country_name
        FROM cli_ranges r JOIN countries c ON c.id = r.country_id
        WHERE r.status = 'active' ORDER BY c.name ASC, r.name ASC
    ")->fetchAll();
    $rangeInventory = $pdo->query("
        SELECT r.name AS range_name, r.prefix, c.name AS country_name,
          SUM(n.status = 'available') AS avail,
          SUM(n.status = 'allocated') AS alloc,
          SUM(n.status = 'used') AS used
        FROM cli_ranges r
        JOIN countries c ON c.id = r.country_id
        LEFT JOIN numbers n ON n.cli_range_id = r.id
        GROUP BY r.id, r.name, r.prefix, c.name
        ORDER BY c.name ASC, r.name ASC
    ")->fetchAll();
} catch (Throwable $e) {
    $ranges = [];
    $rangeInventory = [];
}

$csrf = Security::csrfToken();
renderAdminHeader('Bulk Number TXT Upload', 'numbers');
?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>
<?php if ($summary): ?>
  <div class="alert-ok">
    <strong>Upload Complete:</strong>
    Total Lines: <?= $summary['total'] ?> |
    Imported: <?= $summary['imported'] ?> |
    Duplicates: <?= $summary['dup'] ?> |
    Invalid: <?= $summary['invalid'] ?>
    <?php if (!empty($summary['rejected'])): ?> | <a href="?download=rejected">Download rejected lines (<?= (int)$summary['rejected'] ?>)</a><?php endif; ?>
  </div>
<?php endif; ?>
<?php $inv = $pdo->query("SELECT status, COUNT(*) AS c FROM numbers GROUP BY status")->fetchAll(); ?>
<div class="card"><h3 style="margin-bottom:10px;">Number Inventory</h3><p><?php foreach ($inv as $r): ?><?= Security::e($r['status']) ?>: <?= number_format((int)$r['c']) ?> &nbsp; <?php endforeach; ?></p>
<?php if ($rangeInventory): ?>
<div class="table-wrap" style="margin-top:12px;">
  <table>
    <thead><tr><th>CLI Range</th><th>Country</th><th>Prefix</th><th>Available</th><th>Allocated</th><th>Used (finished)</th></tr></thead>
    <tbody>
      <?php foreach ($rangeInventory as $ri): ?>
      <tr>
        <td><strong><?= Security::e($ri['range_name']) ?></strong></td>
        <td><?= Security::e($ri['country_name']) ?></td>
        <td><?= Security::e($ri['prefix']) ?></td>
        <td><?= number_format((int)$ri['avail']) ?></td>
        <td><?= number_format((int)$ri['alloc']) ?></td>
        <td><?= number_format((int)$ri['used']) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
</div>

<div class="card">
  <h3 style="margin-bottom:14px;">Upload Numbers (.txt — one number per line)</h3>
  <form method="POST" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <div class="form-grid">
      <div>
        <label>Country *</label>
        <input type="search" placeholder="Search country" oninput="filterSelectOptions(this,'uploadCountrySelect')" style="margin-bottom:6px;">
        <select id="uploadCountrySelect" required onchange="filterUploadByCountry()">
          <option value="">Choose Country</option>
          <?php foreach ($countries as $c): ?>
            <option value="<?= (int)$c['id'] ?>"><?= Security::e($c['name']) ?> (+<?= Security::e($c['calling_code']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label>Operator *</label>
        <input type="search" placeholder="Search operator" oninput="filterSelectOptions(this,'uploadOperatorSelect')" style="margin-bottom:6px;">
        <select name="operator_id" id="uploadOperatorSelect" required>
          <option value="">Choose Country first</option>
          <?php foreach ($operators as $o): ?>
            <option value="<?= (int)$o['id'] ?>" data-country="<?= (int)$o['country_id'] ?>" hidden><?= Security::e($o['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label>CLI Range *</label>
        <input type="search" placeholder="Search CLI Range" oninput="filterSelectOptions(this,'uploadRangeSelect')" style="margin-bottom:6px;">
        <select name="cli_range_id" id="uploadRangeSelect" required>
          <option value="">Choose Country first</option>
          <?php foreach ($ranges as $rg): ?>
            <option value="<?= (int)$rg['id'] ?>" data-country="<?= (int)$rg['country_id'] ?>" hidden><?= Security::e($rg['name']) ?> (<?= Security::e($rg['prefix']) ?>, <?= Security::e($rg['currency_symbol']) ?><?= number_format((float)$rg['agent_rate'], 4) ?>/SMS)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label>TXT File *</label>
        <input type="file" name="txt_file" accept=".txt" required>
      </div>
    </div>
    <button class="btn btn-primary" style="margin-top:14px;">Upload & Import Numbers</button>
  </form>
</div>
<script>
function filterSelectOptions(input, selectId) {
  var q = input.value.toLowerCase();
  var sel = document.getElementById(selectId);
  Array.from(sel.options).forEach(function (o) {
    if (o.value === '') return;
    var countryOk = !o.hasAttribute('data-country') || o.getAttribute('data-country') === document.getElementById('uploadCountrySelect').value;
    o.hidden = !countryOk || (q !== '' && !o.textContent.toLowerCase().includes(q));
  });
}
// Only the selected country's operators and CLI Ranges are shown.
function filterUploadByCountry() {
  var countryId = document.getElementById('uploadCountrySelect').value;
  ['uploadOperatorSelect', 'uploadRangeSelect'].forEach(function (id) {
    var sel = document.getElementById(id);
    sel.value = '';
    Array.from(sel.options).forEach(function (o) {
      if (o.value === '') {
        o.textContent = countryId === '' ? 'Choose Country first' : 'Choose';
        return;
      }
      o.hidden = o.getAttribute('data-country') !== countryId;
    });
  });
}
</script>
<?php renderAdminFooter(); ?>