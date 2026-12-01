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
    $file = $_FILES['txt_file'] ?? null;

    if ($operatorId <= 0 || !$file || $file['error'] !== UPLOAD_ERR_OK) {
        $err = 'Please select an operator and a valid TXT file.';
    } else {
        $opStmt = $pdo->prepare("
            SELECT o.id, o.country_id, o.provider_id, c.calling_code
            FROM operators o
            JOIN countries c ON c.id = o.country_id
            WHERE o.id = ? LIMIT 1
        ");
        $opStmt->execute([$operatorId]);
        $op = $opStmt->fetch();

        if (!$op) {
            $err = 'Invalid operator selected.';
        } else {
            $lines = file($file['tmp_name'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $total = count($lines);
            $imported = 0; $dup = 0; $invalid = 0;
            $codeClean = ltrim($op['calling_code'], '+');

            $pdo->prepare("INSERT INTO number_upload_batches (admin_id, country_id, operator_id, file_name, total_lines) VALUES (?, ?, ?, ?, ?)")
                ->execute([$_SESSION['auth_id'], $op['country_id'], $op['id'], basename($file['name']), $total]);
            $batchId = (int)$pdo->lastInsertId();

            $insertStmt = $pdo->prepare("
                INSERT IGNORE INTO numbers (provider_id, country_id, operator_id, batch_id, phone_number, local_number, status)
                VALUES (?, ?, ?, ?, ?, ?, 'available')
            ");

            foreach ($lines as $line) {
                $raw = preg_replace('/[^0-9+]/', '', trim($line));
                if (strlen($raw) < 7) { $invalid++; $rejectedLines[] = trim($line); continue; }
                $intl = str_starts_with($raw, '+') ? $raw : '+' . $raw;
                $digits = ltrim($intl, '+');
                $local = str_starts_with($digits, $codeClean) ? substr($digits, strlen($codeClean)) : $digits;

                $insertStmt->execute([$op['provider_id'], $op['country_id'], $op['id'], $batchId, $intl, $local]);
                if ($insertStmt->rowCount() > 0) { $imported++; } else { $dup++; $rejectedLines[] = trim($line); }
            }

            $pdo->prepare("UPDATE number_upload_batches SET imported_count=?, duplicate_count=?, invalid_count=? WHERE id=?")
                ->execute([$imported, $dup, $invalid, $batchId]);

            $_SESSION['last_rejected'] = $rejectedLines;
            $summary = ['total' => $total, 'imported' => $imported, 'dup' => $dup, 'invalid' => $invalid, 'rejected' => count($rejectedLines)];
        }
    }
}

$operators = $pdo->query("
    SELECT o.id, o.name, c.name AS country_name
    FROM operators o JOIN countries c ON c.id = o.country_id
    WHERE o.status='active' ORDER BY c.name ASC, o.name ASC
")->fetchAll();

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
<div class="card"><h3 style="margin-bottom:10px;">Number Inventory</h3><p><?php foreach ($inv as $r): ?><?= Security::e($r['status']) ?>: <?= number_format((int)$r['c']) ?> &nbsp; <?php endforeach; ?></p></div>

<div class="card">
  <h3 style="margin-bottom:14px;">Upload Numbers (.txt — one number per line)</h3>
  <form method="POST" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <div class="form-grid">
      <div>
        <label>Select Country / Operator *</label>
        <select name="operator_id" required>
          <option value="">Choose Operator</option>
          <?php foreach ($operators as $o): ?>
            <option value="<?= $o['id'] ?>"><?= Security::e($o['country_name']) ?> — <?= Security::e($o['name']) ?></option>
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
<?php renderAdminFooter(); ?>