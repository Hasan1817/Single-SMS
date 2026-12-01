<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';
$pdo = Database::getConnection();
$uid = (int)$_SESSION['auth_id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $pdo->prepare("UPDATE notifications SET is_read=1 WHERE recipient_role='user' AND recipient_id=?")->execute([$uid]);
}
$st = $pdo->prepare("SELECT * FROM notifications WHERE recipient_role='user' AND recipient_id=? ORDER BY id DESC LIMIT 100");
$st->execute([$uid]);
$rows = $st->fetchAll();
$csrf = Security::csrfToken();
renderUserHeader('Notifications', 'notifications');
?>
<div class="card"><h3 style="margin-bottom:12px;">Notifications</h3>
<form method="POST" style="margin-bottom:12px;"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><button class="btn-sm" type="submit">Mark all as read</button></form>
<?php if (!$rows): ?><p style="color:var(--muted);font-size:13px;">No notifications yet.</p><?php endif; ?>
<?php foreach ($rows as $n): ?>
<div style="padding:12px;border:1px solid var(--border);border-radius:10px;margin-bottom:10px;<?= (int)$n['is_read'] === 0 ? 'border-left:3px solid var(--cyan);' : '' ?>">
<strong><?= Security::e($n['title']) ?></strong>
<div style="font-size:13px;margin-top:4px;"><?= Security::e($n['message']) ?></div>
<small style="color:var(--muted);"><?= Security::e($n['created_at']) ?> UTC</small>
</div>
<?php endforeach; ?>
</div>
<?php renderUserFooter(); ?>
