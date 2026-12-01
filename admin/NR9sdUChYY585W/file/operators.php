<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_country') {
        try {
            $stmt = $pdo->prepare("INSERT INTO countries (name, iso_code, calling_code, status) VALUES (?, ?, ?, 'active')");
            $stmt->execute([
                trim($_POST['name']),
                strtoupper(trim($_POST['iso_code'])),
                trim($_POST['calling_code'])
            ]);
            $msg = 'Country added successfully.';
        } catch (Throwable $e) {
            $err = 'Country already exists or invalid input.';
        }
    }

    if ($action === 'add_operator') {
        $pRate = (float)$_POST['provider_rate'];
        $aRate = (float)$_POST['agent_rate'];
        if ($aRate > $pRate) {
            $err = 'Agent Rate cannot exceed Provider Rate.';
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO operators (country_id, provider_id, name, provider_rate, agent_rate, status) VALUES (?, ?, ?, ?, ?, 'active')");
                $stmt->execute([(int)$_POST['country_id'], (int)$_POST['provider_id'], trim($_POST['name']), $pRate, $aRate]);
                $msg = 'Operator created successfully.';
            } catch (Throwable $e) {
                $err = 'Duplicate operator for this country & provider.';
            }
        }
    }
}

$countries = $pdo->query("SELECT * FROM countries ORDER BY name ASC")->fetchAll();
$providers = $pdo->query("SELECT id, name FROM providers WHERE status='active' ORDER BY name ASC")->fetchAll();
$operators = $pdo->query("
    SELECT o.*, c.name AS country_name, p.name AS provider_name
    FROM operators o
    JOIN countries c ON c.id = o.country_id
    JOIN providers p ON p.id = o.provider_id
    ORDER BY c.name ASC, o.name ASC
")->fetchAll();

$csrf = Security::csrfToken();
renderAdminHeader('Countries & Operators', 'operators');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:14px;">Add Country</h3>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="add_country">
    <div class="form-grid">
      <div><label>Country Name *</label><input name="name" placeholder="e.g. Togo" required></div>
      <div><label>ISO Code *</label><input name="iso_code" placeholder="TG" maxlength="5" required></div>
      <div><label>Calling Code *</label><input name="calling_code" placeholder="+228" required></div>
    </div>
    <button class="btn btn-primary" style="margin-top:14px;">Add Country</button>
  </form>
</div>

<div class="card">
  <h3 style="margin-bottom:14px;">Add Operator & Rates</h3>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="add_operator">
    <div class="form-grid">
      <div>
        <label>Country *</label>
        <select name="country_id" required>
          <option value="">Select Country</option>
          <?php foreach ($countries as $c): ?>
            <option value="<?= $c['id'] ?>"><?= Security::e($c['name']) ?> (<?= Security::e($c['calling_code']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label>Provider *</label>
        <select name="provider_id" required>
          <option value="">Select Provider</option>
          <?php foreach ($providers as $p): ?>
            <option value="<?= $p['id'] ?>"><?= Security::e($p['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label>Operator Name *</label><input name="name" placeholder="e.g. TogoCell" required></div>
      <div><label>Provider Rate ($) *</label><input type="number" step="0.0001" name="provider_rate" placeholder="0.0150" required></div>
      <div><label>Agent Rate ($) *</label><input type="number" step="0.0001" name="agent_rate" placeholder="0.0100" required></div>
    </div>
    <button class="btn btn-primary" style="margin-top:14px;">Save Operator</button>
  </form>
</div>

<div class="card">
  <h3 style="margin-bottom:14px;">Operator List</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Country</th><th>Operator</th><th>Provider</th><th>Provider Rate</th><th>Agent Rate</th><th>Platform Margin</th></tr></thead>
      <tbody>
        <?php foreach ($operators as $o):
          $margin = (float)$o['provider_rate'] - (float)$o['agent_rate'];
        ?>
        <tr>
          <td><?= Security::e($o['country_name']) ?></td>
          <td><?= Security::e($o['name']) ?></td>
          <td><?= Security::e($o['provider_name']) ?></td>
          <td>$<?= number_format((float)$o['provider_rate'], 4) ?></td>
          <td>$<?= number_format((float)$o['agent_rate'], 4) ?></td>
          <td style="color:var(--cyan);font-weight:700;">$<?= number_format($margin, 4) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderAdminFooter(); ?>