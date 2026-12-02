<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';
$pdo = Database::getConnection();
$agentId = (int)$_SESSION['auth_id'];
$msg = ''; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $name = trim($_POST['name'] ?? '');
    if ($name === '') { $err = 'Name is required.'; }
    else {
        $minUserWithdrawal = max(0.0, (float)($_POST['min_user_withdrawal'] ?? 0));
        try {
            $pdo->prepare("UPDATE agents SET name=?, telegram_username=?, whatsapp_number=?, min_user_withdrawal=? WHERE id=?")
                ->execute([$name, trim($_POST['telegram_username'] ?? ''), trim($_POST['whatsapp_number'] ?? ''), $minUserWithdrawal, $agentId]);
        } catch (Throwable $e) {
            $pdo->prepare("UPDATE agents SET name=?, telegram_username=?, whatsapp_number=? WHERE id=?")
                ->execute([$name, trim($_POST['telegram_username'] ?? ''), trim($_POST['whatsapp_number'] ?? ''), $agentId]);
        }
        $_SESSION['auth_name'] = $name;
        $msg = 'Profile updated.';
    }
}
$st = $pdo->prepare("SELECT * FROM agents WHERE id=?");
$st->execute([$agentId]);
$a = $st->fetch();
$csrf = Security::csrfToken();
renderAgentHeader('Agent Profile', 'profile');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>
<div class="card"><h3 style="margin-bottom:14px;">My Profile</h3>
<form method="POST"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
<div class="form-grid">
<div><label>Name *</label><input name="name" value="<?= Security::e($a['name']) ?>" required></div>
<div><label>Email (fixed)</label><input value="<?= Security::e($a['email']) ?>" disabled></div>
<div><label>Telegram Username</label><input name="telegram_username" value="<?= Security::e($a['telegram_username'] ?? '') ?>"></div>
<div><label>WhatsApp Number</label><input name="whatsapp_number" value="<?= Security::e($a['whatsapp_number'] ?? '') ?>"></div>
<div><label>Minimum User Withdrawal ($)</label><input type="number" step="0.000001" min="0" name="min_user_withdrawal" value="<?= Security::e(number_format((float)($a['min_user_withdrawal'] ?? 0), 4, '.', '')) ?>"><small style="color:var(--muted);">Your users cannot withdraw below this amount. Set 0 for no minimum.</small></div>
</div><button class="btn btn-primary" style="margin-top:14px;">Save Profile</button></form></div>
<?php renderAgentFooter(); ?>
