<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/../../../app/Helpers/PaymentFields.php';

$pdo = Database::getConnection();
$adminId = (int)$_SESSION['auth_id'];
$msg = ''; $err = '';
$brandingDir = __DIR__ . '/../../../uploads/branding';

/** Save an uploaded logo/icon image; returns the stored file name or null. */
function saveBrandingImage(array $file, string $kind, string $dir): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
        return null;
    }
    if ((int)($file['size'] ?? 0) > 2 * 1024 * 1024) {
        return null;
    }
    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowed = $kind === 'favicon'
        ? ['png', 'jpg', 'jpeg', 'webp', 'gif', 'ico']
        : ['png', 'jpg', 'jpeg', 'webp', 'gif'];
    if (!in_array($ext, $allowed, true)) {
        return null;
    }
    if ($ext === 'ico') {
        $head = (string)file_get_contents($file['tmp_name'], false, null, 0, 4);
        if ($head !== "\x00\x00\x01\x00" && $head !== "\x00\x00\x02\x00") {
            return null;
        }
    } elseif (@getimagesize($file['tmp_name']) === false) {
        return null;
    }
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $name = $kind . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        return null;
    }
    return $name;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCsrf($_POST['_csrf'] ?? '')) {
    $action = (string)($_POST['action'] ?? 'change_password');
    if ($action === 'change_password') {
        $newPass = $_POST['new_password'] ?? '';
        if (strlen($newPass) < 8) {
            $err = 'New password must be at least 8 characters.';
        } else {
            $pdo->prepare("UPDATE admins SET password_hash = ? WHERE id = ?")
                ->execute([password_hash($newPass, PASSWORD_BCRYPT), $adminId]);
            $pdo->prepare("INSERT INTO audit_logs (actor_role, actor_id, action, ip_address) VALUES ('admin', ?, 'admin_password_changed', ?)")
                ->execute([$adminId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
            $msg = 'Super Admin password updated successfully.';
        }
    } elseif ($action === 'upload_logo' || $action === 'upload_favicon') {
        $kind = $action === 'upload_logo' ? 'logo' : 'favicon';
        $key = $kind === 'logo' ? 'site_logo' : 'site_favicon';
        $name = saveBrandingImage($_FILES[$kind] ?? [], $kind, $brandingDir);
        if ($name === null) {
            $err = 'Image not accepted. Use PNG, JPG, WEBP or GIF' . ($kind === 'favicon' ? ' or ICO' : '') . ', maximum 2 MB.';
        } else {
            $old = SystemSettings::get($key, '');
            SystemSettings::set($key, $name);
            if ($old !== '' && $old !== $name && is_file($brandingDir . '/' . $old)) {
                @unlink($brandingDir . '/' . $old);
            }
            $msg = ($kind === 'logo' ? 'Logo' : 'Icon') . ' updated.';
        }
    } elseif ($action === 'remove_logo' || $action === 'remove_favicon') {
        $kind = $action === 'remove_logo' ? 'logo' : 'favicon';
        $key = $kind === 'logo' ? 'site_logo' : 'site_favicon';
        $old = SystemSettings::get($key, '');
        SystemSettings::set($key, '');
        if ($old !== '' && is_file($brandingDir . '/' . $old)) {
            @unlink($brandingDir . '/' . $old);
        }
        $msg = ($kind === 'logo' ? 'Logo' : 'Icon') . ' removed.';
    }
}

$logoUrl = site_logo_url();
$faviconUrl = site_favicon_url();
$logs = $pdo->query("SELECT * FROM audit_logs ORDER BY id DESC LIMIT 60")->fetchAll();
$csrf = Security::csrfToken();
renderAdminHeader('System Settings & Audit Logs', 'settings');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:12px;">Logo &amp; Icon</h3>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;">
    <div>
      <label>Site Logo</label>
      <?php if ($logoUrl): ?><div style="margin:8px 0;"><img src="<?= Security::e($logoUrl) ?>" alt="" style="height:48px;max-width:220px;object-fit:contain;"></div><?php endif; ?>
      <form method="POST" enctype="multipart/form-data" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
        <input type="hidden" name="action" value="upload_logo">
        <input type="file" name="logo" accept=".png,.jpg,.jpeg,.webp,.gif" required>
        <button class="btn btn-primary">Upload Logo</button>
      </form>
      <?php if ($logoUrl): ?>
      <form method="POST" style="margin-top:8px;">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
        <input type="hidden" name="action" value="remove_logo">
        <button class="btn-sm btn-danger">Remove Logo</button>
      </form>
      <?php endif; ?>
    </div>
    <div>
      <label>Site Icon (Favicon)</label>
      <?php if ($faviconUrl): ?><div style="margin:8px 0;"><img src="<?= Security::e($faviconUrl) ?>" alt="" style="height:32px;width:32px;object-fit:contain;"></div><?php endif; ?>
      <form method="POST" enctype="multipart/form-data" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
        <input type="hidden" name="action" value="upload_favicon">
        <input type="file" name="favicon" accept=".png,.jpg,.jpeg,.webp,.gif,.ico" required>
        <button class="btn btn-primary">Upload Icon</button>
      </form>
      <?php if ($faviconUrl): ?>
      <form method="POST" style="margin-top:8px;">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
        <input type="hidden" name="action" value="remove_favicon">
        <button class="btn-sm btn-danger">Remove Icon</button>
      </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="card">
  <h3 style="margin-bottom:12px;">Change Super Admin Password</h3>
  <form method="POST" style="display:flex;gap:10px;flex-wrap:wrap;">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="change_password">
    <input type="password" name="new_password" placeholder="New strong password (min 8 chars)" style="flex:1;min-width:240px;" required>
    <button class="btn btn-primary">Update Password</button>
  </form>
</div>

<div class="card">
  <h3 style="margin-bottom:12px;">Recent Audit Logs</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Time (UTC)</th><th>Role</th><th>Actor ID</th><th>Action</th><th>IP Address</th></tr></thead>
      <tbody>
        <?php foreach ($logs as $l): ?>
        <tr>
          <td style="color:var(--muted);"><?= Security::e($l['created_at']) ?></td>
          <td><?= Security::e($l['actor_role']) ?></td>
          <td>#<?= (int)$l['actor_id'] ?></td>
          <td style="color:var(--cyan);"><?= Security::e($l['action']) ?></td>
          <td><?= Security::e($l['ip_address']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderAdminFooter(); ?>
