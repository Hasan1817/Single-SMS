<?php
declare(strict_types=1);

function renderUserHeader(string $pageTitle, string $active): void
{
    $pdo = Database::getConnection();
    $uid = (int)($_SESSION['auth_id'] ?? 0);
    $unread = 0;
    if ($uid > 0 && ($_SESSION['auth_role'] ?? '') === 'user') {
        $s = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE recipient_role='user' AND recipient_id=? AND is_read=0");
        $s->execute([$uid]);
        $unread = (int)$s->fetchColumn();
    }
    $ic = [
        'menu'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>',
        'bell'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>',
        'user'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
        'grid'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>',
        'term'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="4 17 10 11 4 5"/><line x1="12" y1="19" x2="20" y2="19"/></svg>',
        'card'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>',
        'list'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>',
        'out'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>',
        'chat'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>',
    ];
    $nav = [
        ['dashboard',     '/dashboard',     'Dashboard',       'grid'],
        ['terminal',      '/terminal',      'Global Terminal', 'term'],
        ['profile',       '/profile',       'Profile',         'user'],
        ['bank',          '/bank',          'Bank / Payment',  'card'],
        ['transactions',  '/transactions',  'Transactions',    'list'],
        ['notifications', '/notifications', 'Notifications',   'bell'],
    ];
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= Security::e($pageTitle) ?> — <?= Security::e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= app_url('/assets/vendor/bootstrap/bootstrap.min.css') ?>">
<link rel="stylesheet" href="<?= app_url('/assets/css/app.css') ?>">
</head>
<body class="user-app">
  <header class="header">
    <div class="h-left">
      <button class="burger" onclick="toggleDrawer()" aria-label="Open menu"><?= $ic['menu'] ?></button>
      <a href="<?= app_url('/dashboard') ?>" class="brand"><span class="brand-mark" aria-hidden="true"><?= $ic['chat'] ?></span><span class="brand-name">SMS <span class="accent">MONSTER</span></span></a>
    </div>
    <div class="h-right">
      <a href="<?= app_url('/notifications') ?>" class="icon-btn" aria-label="Notifications"><?= $ic['bell'] ?><?php if($unread>0): ?><span class="notif-dot"><?= $unread ?></span><?php endif; ?></a>
      <a href="<?= app_url('/profile') ?>" class="icon-btn"><?= $ic['user'] ?><span class="icon-label">Profile</span></a>
    </div>
  </header>

  <div class="drawer-backdrop" id="drawerBg" onclick="toggleDrawer()"></div>
  <nav class="drawer" id="userDrawer" aria-label="Main menu">
    <div class="drawer-brand"><span class="brand-mark" aria-hidden="true"><?= $ic['chat'] ?></span><span class="brand-name">SMS <span class="accent">MONSTER</span></span></div>
    <?php foreach ($nav as [$key, $href, $label, $icon]): ?>
    <a href="<?= app_url($href) ?>" class="<?= $active === $key ? 'active' : '' ?>"><?= $ic[$icon] ?><?= $label ?></a>
    <?php endforeach; ?>
    <a href="<?= app_url('/logout') ?>" class="nav-logout"><?= $ic['out'] ?>Logout</a>
  </nav>

  <div class="toast" id="toastMsg" role="status" aria-live="polite">Copied!</div>
  <main class="user-container">
<?php
}

function renderUserFooter(): void
{
?>
  </main>
  <script src="<?= app_url('/assets/vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
  <script src="<?= app_url('/assets/js/app.js') ?>"></script>
  <?= Security::renderSourceProtection() ?>
</body>
</html>
<?php
}
