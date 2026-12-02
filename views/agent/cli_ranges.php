<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$pdo = Database::getConnection();
$agentId = (int)$_SESSION['auth_id'];
$msg = '';
$err = '';

$tableReady = true;
try {
    $pdo->query("SELECT 1 FROM cli_ranges LIMIT 1");
} catch (Throwable $e) {
    $tableReady = false;
    $err = 'CLI Ranges are not available yet. Please ask the Super Admin to re-import database/database.sql once.';
}

if ($tableReady && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCsrf($_POST['_csrf'] ?? '')) {
        $err = 'Invalid security token.';
    } else {
        $rates = $_POST['user_rate'] ?? [];
        if (!is_array($rates)) { $rates = []; }
        $saved = 0;
        $failed = [];
        $rangeStmt = $pdo->prepare("SELECT id, name, agent_rate FROM cli_ranges WHERE id = ? AND status = 'active' LIMIT 1");
        $upsert = $pdo->prepare("
            INSERT INTO agent_range_rates (agent_id, cli_range_id, user_rate)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE user_rate = VALUES(user_rate)
        ");
        foreach ($rates as $rangeId => $rateRaw) {
            $rangeId = (int)$rangeId;
            if ($rangeId <= 0 || $rateRaw === '' || $rateRaw === null) { continue; }
            $rate = (float)$rateRaw;
            $rangeStmt->execute([$rangeId]);
            $range = $rangeStmt->fetch();
            if (!$range) { continue; }
            if ($rate < 0 || $rate > (float)$range['agent_rate']) {
                $failed[] = $range['name'];
                continue;
            }
            $upsert->execute([$agentId, $rangeId, $rate]);
            $saved++;
        }
        if ($failed) {
            $err = 'User rate cannot be higher than your Agent rate for: ' . implode(', ', $failed) . '. Those were not saved.';
        }
        if ($saved > 0) {
            $msg = "Saved user rates for {$saved} CLI Range(s). Your users will earn these rates for SMS in those ranges.";
        }
        if ($saved === 0 && !$failed) {
            $err = 'Enter a user rate for at least one range, then save.';
        }
    }
}

$ranges = [];
if ($tableReady) {
    $st = $pdo->prepare("
        SELECT r.id, r.name, r.prefix, r.currency_symbol, r.agent_rate,
               c.name AS country_name,
               arr.user_rate AS my_user_rate
        FROM cli_ranges r
        JOIN countries c ON c.id = r.country_id
        LEFT JOIN agent_range_rates arr ON arr.cli_range_id = r.id AND arr.agent_id = ?
        WHERE r.status = 'active'
        ORDER BY c.name ASC, r.name ASC
    ");
    $st->execute([$agentId]);
    $ranges = $st->fetchAll();
}

$csrf = Security::csrfToken();
renderAgentHeader('CLI Range Rates', 'cli-ranges');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>

<?php if ($tableReady): ?>
<div class="card">
  <h3 style="margin-bottom:6px;">Set User Rate per CLI Range</h3>
  <p style="color:var(--muted);font-size:13px;margin-bottom:14px;">For each CLI Range, set how much your users earn for every billable SMS received on a number in that range. The amount is in the range's currency and cannot be higher than your Agent rate. If you leave a range unset, your users earn their normal OTP rate instead.</p>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <div class="table-wrap">
      <table>
        <thead><tr><th>Range</th><th>Country</th><th>Prefix</th><th>You Earn / SMS</th><th>User Earns / SMS</th><th>Your Margin / SMS</th></tr></thead>
        <tbody>
          <?php foreach ($ranges as $r): ?>
          <?php $myUserRate = $r['my_user_rate'] !== null ? (float)$r['my_user_rate'] : null; ?>
          <tr>
            <td><?= Security::e($r['name']) ?></td>
            <td><?= Security::e($r['country_name']) ?></td>
            <td style="font-family:monospace;"><?= Security::e($r['prefix']) ?></td>
            <td style="color:var(--cyan);font-weight:700;"><?= Security::e($r['currency_symbol']) ?><?= number_format((float)$r['agent_rate'], 6) ?></td>
            <td>
              <div style="display:flex;align-items:center;gap:6px;">
                <span><?= Security::e($r['currency_symbol']) ?></span>
                <input name="user_rate[<?= (int)$r['id'] ?>]" type="number" step="0.000001" min="0" max="<?= Security::e((string)$r['agent_rate']) ?>" style="width:130px;" value="<?= $myUserRate !== null ? Security::e(number_format($myUserRate, 6, '.', '')) : '' ?>" placeholder="Not set">
              </div>
            </td>
            <td><?= $myUserRate !== null ? Security::e($r['currency_symbol']) . number_format((float)$r['agent_rate'] - $myUserRate, 6) : '<span style="color:var(--muted);">—</span>' ?></td>
          </tr>
          <?php endforeach; ?>
          <?php if (!$ranges): ?><tr><td colspan="6" style="color:var(--muted);">No active CLI Ranges yet. The Super Admin creates ranges first.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php if ($ranges): ?><button class="btn btn-primary" style="margin-top:14px;">Save User Rates</button><?php endif; ?>
  </form>
</div>
<?php endif; ?>
<?php renderAgentFooter(); ?>
