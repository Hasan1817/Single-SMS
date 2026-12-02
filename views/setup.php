<?php
$csrf = Security::csrfToken();
$result = $setupResult ?? null;
$old = static fn(string $key, string $fallback = ''): string => Security::e((string)($_POST[$key] ?? $fallback));
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="<?= Security::e(app_theme()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= Security::e(APP_NAME) ?> — First-Time Setup</title>
<link rel="stylesheet" href="<?= app_url('/assets/vendor/bootstrap/bootstrap.min.css') ?>">
<link rel="stylesheet" href="<?= app_url('/assets/css/app.css') ?>">
</head>
<body class="auth-page">
  <div class="auth-card">
    <div class="brand">
      <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg></span>
      <h1><span class="brand-name">SMS <span class="accent">MONSTER</span></span></h1>
      <p>First-Time Setup</p>
    </div>

    <?php if ($result !== null && !empty($result['ok'])): ?>
      <div class="alert-ok" role="status"><span><?= Security::e($result['message']) ?></span></div>
      <?php if (!empty($result['admin_kept'])): ?>
        <div class="alert-info" role="status"><span>An existing Super Admin account was found in this database, so it was kept unchanged.</span></div>
      <?php endif; ?>
      <p style="text-align:center;margin-top:16px;">Your system is ready. Open the panel you need:</p>
      <p style="text-align:center;line-height:2;">
        <a href="<?= app_url('/' . $result['admin_path']) ?>">Super Admin Login</a><br>
        <a href="<?= app_url('/agent/login') ?>">Agent Login</a><br>
        <a href="<?= app_url('/login') ?>">User Login (Login Key)</a>
      </p>
      <p class="auth-note">Setup is now locked. Your settings were saved in the .env file.</p>
    <?php else: ?>
      <?php if ($result !== null && empty($result['ok'])): ?>
        <div class="alert-err" role="alert"><span><?= Security::e($result['message']) ?></span></div>
      <?php endif; ?>
      <div class="alert-info" role="status"><span>Set your own database name below. The database will be created automatically if it does not exist, and all tables will be imported for you.</span></div>

      <form method="POST" autocomplete="off">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">

        <div class="form-group">
          <label for="db_host">Database Host</label>
          <input type="text" id="db_host" name="db_host" value="<?= $old('db_host', '127.0.0.1') ?>" required>
        </div>
        <div class="form-group">
          <label for="db_port">Database Port</label>
          <input type="text" id="db_port" name="db_port" value="<?= $old('db_port', '3306') ?>" required>
        </div>
        <div class="form-group">
          <label for="db_name">Database Name (set your own)</label>
          <input type="text" id="db_name" name="db_name" value="<?= $old('db_name') ?>" placeholder="e.g. sms_monster" required>
        </div>
        <div class="form-group">
          <label for="db_user">Database Username</label>
          <input type="text" id="db_user" name="db_user" value="<?= $old('db_user', 'root') ?>" required>
        </div>
        <div class="form-group">
          <label for="db_pass">Database Password</label>
          <input type="password" id="db_pass" name="db_pass" placeholder="Leave empty if your local MySQL has no password">
        </div>
        <div class="form-group">
          <label for="app_env">Where will this run?</label>
          <select id="app_env" name="app_env">
            <option value="development"<?= (($_POST['app_env'] ?? '') === 'development') ? ' selected' : '' ?>>Local test (localhost)</option>
            <option value="production"<?= (($_POST['app_env'] ?? '') === 'production') ? ' selected' : '' ?>>Live server</option>
          </select>
        </div>

        <div class="form-group">
          <label for="admin_name">Super Admin Name</label>
          <input type="text" id="admin_name" name="admin_name" value="<?= $old('admin_name', 'Super Admin') ?>" required>
        </div>
        <div class="form-group">
          <label for="admin_email">Super Admin Email</label>
          <input type="email" id="admin_email" name="admin_email" value="<?= $old('admin_email') ?>" placeholder="name@domain.com" required>
        </div>
        <div class="form-group">
          <label for="admin_pass">Super Admin Password (minimum 8 characters)</label>
          <input type="password" id="admin_pass" name="admin_pass" required>
        </div>

        <button type="submit" class="btn-get">INSTALL NOW</button>
      </form>
      <p class="auth-note">This page appears only before the first setup. After setup it is locked automatically.</p>
    <?php endif; ?>
  </div>
  <script src="<?= app_url('/assets/vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
  <script src="<?= app_url('/assets/js/app.js') ?>"></script>
  <?= Security::renderSourceProtection() ?>
</body>
</html>
