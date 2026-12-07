<?php
$mode = $mode ?? 'user';
$titleMap = [
    'user'  => 'User Access',
    'agent' => 'Agent Portal',
    'admin' => 'Super Admin Core',
];
$csrf = Security::csrfToken();
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="<?= Security::e(app_theme()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= Security::e(APP_NAME) ?> — <?= $titleMap[$mode] ?></title>
<link rel="stylesheet" href="<?= app_url('/assets/vendor/bootstrap/bootstrap.min.css') ?>">
<link rel="stylesheet" href="<?= app_url('/assets/css/app.css') ?>">
</head>
<body class="auth-page">
  <div class="auth-card">
    <div class="brand">
      <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg></span>
      <h1><span class="brand-name">SMS <span class="accent">MONSTER</span></span></h1>
      <p><?= $titleMap[$mode] ?></p>
    </div>

    <?php if (!empty($error)): ?>
      <div class="alert-err" role="alert"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg><span><?= Security::e($error) ?></span></div>
    <?php endif; ?>

    <form method="POST" autocomplete="off">
      <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">

      <?php if ($mode === 'user'): ?>
        <div class="form-group">
          <label for="identifier">Username or Email</label>
          <input type="text" id="identifier" name="identifier" placeholder="Your username or email" required autofocus autocomplete="username">
        </div>
        <div class="form-group">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" placeholder="••••••••" required autocomplete="current-password">
        </div>
        <p class="auth-note" style="margin-top:-6px;">Your Agent created this account for you. Old Login Key (SM-...) still works: enter the key above and leave the password empty.</p>
      <?php else: ?>
        <div class="form-group">
          <label for="email">Email Address</label>
          <input type="email" id="email" name="email" placeholder="name@domain.com" required autofocus>
        </div>
        <div class="form-group">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" placeholder="••••••••" required>
        </div>
      <?php endif; ?>

      <button type="submit" class="btn-get">SIGN IN</button>
    </form>

    <?php if ($mode === 'user'): ?>
      <div class="switch-link">Are you an Agent? <a href="<?= app_url('/agent/login') ?>">Agent Login</a></div>
    <?php elseif ($mode === 'agent'): ?>
      <div class="switch-link">User Access? <a href="<?= app_url('/login') ?>">User Login</a></div>
    <?php endif; ?>
    <p class="auth-note">Authorized access only. All activity is logged.</p>
  </div>
  <script src="<?= app_url('/assets/vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
  <script src="<?= app_url('/assets/js/app.js') ?>"></script>
  <?= Security::renderSourceProtection() ?>
</body>
</html>
