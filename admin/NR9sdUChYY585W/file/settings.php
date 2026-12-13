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
    if ($action === 'save_site_name') {
        SystemSettings::set('site_name', trim((string)($_POST['site_name'] ?? '')));
        $msg = 'Website name updated.';
    } elseif ($action === 'change_password') {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $username = strtolower(trim((string)($_POST['username'] ?? '')));
        $newPass = $_POST['new_password'] ?? '';
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err = 'Valid Name and Email are required.';
        } elseif ($username !== '' && !preg_match('/^[a-z0-9_.\-]{3,32}$/', $username)) {
            $err = 'Username must be 3-32 characters: letters, numbers, dot, underscore or dash.';
        } elseif ($newPass !== '' && strlen($newPass) < 8) {
            $err = 'New password must be at least 8 characters.';
        } else {
            try {
                if ($newPass !== '') {
                    $pdo->prepare("UPDATE admins SET name=?, email=?, username=?, password_hash=?, updated_at=CURRENT_TIMESTAMP WHERE id=?")
                        ->execute([$name, $email, $username !== '' ? $username : null, password_hash($newPass, PASSWORD_BCRYPT), $adminId]);
                } else {
                    $pdo->prepare("UPDATE admins SET name=?, email=?, username=?, updated_at=CURRENT_TIMESTAMP WHERE id=?")
                        ->execute([$name, $email, $username !== '' ? $username : null, $adminId]);
                }
                $pdo->prepare("INSERT INTO audit_logs (actor_role, actor_id, action, ip_address) VALUES ('admin', ?, 'admin_account_updated', ?)")
                    ->execute([$adminId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
                $msg = 'Admin account updated. Log in with the new username/email' . ($newPass !== '' ? ' and password' : '') . ' next time.';
            } catch (Throwable $e) {
                $err = 'That email or username is already used by another admin.';
            }
        }
    } elseif ($action === 'upload_logo' || $action === 'upload_favicon') {
        $kind = $action === 'upload_logo' ? 'logo' : 'favicon';
        $key = $kind === 'logo' ? 'site_logo' : 'site_favicon';
        $name = saveBrandingImage($_FILES[$kind] ?? [], $kind, $brandingDir);
        if ($name === null) {
            $err = !is_dir($brandingDir) || !is_writable($brandingDir)
                ? 'Upload folder is not writable on the server (uploads/branding). Fix its permission, then try again.'
                : 'Image not accepted. Use PNG, JPG, WEBP or GIF' . ($kind === 'favicon' ? ' or ICO' : '') . ', maximum 2 MB.';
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

$adminRow = $pdo->prepare("SELECT name, email, username FROM admins WHERE id = ? LIMIT 1");
$adminRow->execute([$adminId]);
$adminRow = $adminRow->fetch() ?: ['name' => '', 'email' => '', 'username' => ''];
$logoUrl = site_logo_url();
$faviconUrl = site_favicon_url();
$logs = $pdo->query("SELECT * FROM audit_logs ORDER BY id DESC LIMIT 60")->fetchAll();
$csrf = Security::csrfToken();
renderAdminHeader('System Settings & Audit Logs', 'settings');
?>
<?php if ($msg): ?><div class="alert-ok"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><?= Security::e($err) ?></div><?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:12px;">Website Name / Title</h3>
  <form method="POST" style="display:flex;gap:10px;flex-wrap:wrap;">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="save_site_name">
    <input type="text" name="site_name" value="<?= Security::e(site_setting('site_name')) ?>" placeholder="SMS MONSTER" style="flex:1;min-width:240px;">
    <button class="btn btn-primary">Save Name</button>
  </form>
</div>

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
  <h3 style="margin-bottom:12px;">Admin Account (Username / Password)</h3>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="change_password">
    <div class="form-grid">
      <div><label>Name *</label><input name="name" value="<?= Security::e($adminRow['name']) ?>" required></div>
      <div><label>Email *</label><input type="email" name="email" value="<?= Security::e($adminRow['email']) ?>" required></div>
      <div><label>Username (login)</label><input name="username" value="<?= Security::e($adminRow['username'] ?? '') ?>" placeholder="e.g. admin"></div>
      <div><label>New Password (blank = keep)</label><input type="password" name="new_password" placeholder="Min 8 chars"></div>
    </div>
    <button class="btn btn-primary" style="margin-top:14px;">Save Account</button>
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
