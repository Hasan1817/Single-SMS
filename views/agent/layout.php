<?php
declare(strict_types=1);

function renderAgentHeader(string $pageTitle, string $active): void
{
    $name = Security::e($_SESSION['auth_name'] ?? 'Agent');
    $ic = [
        'menu'   => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>',
        'grid'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>',
        'users'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'wallet' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h4v-4Z"/></svg>',
        'term'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="4 17 10 11 4 5"/><line x1="12" y1="19" x2="20" y2="19"/></svg>',
        'user'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
        'shield' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
        'out'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>',
        'chat'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>',
        'sun'    => '<svg class="theme-icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>',
        'moon'   => '<svg class="theme-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>',
        'list'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>',
    ];
    $nav = [
        ['dashboard', '/agent/dashboard', 'Dashboard',             'grid'],
        ['terminal',  '/agent/terminal',  'Live Terminal',         'term'],
        ['users',     '/agent/users',     'Users & OTP Rates',     'users'],
        ['payments',  '/agent/payments',  'Payment Management',    'wallet'],
        ['cli-ranges', '/agent/cli-ranges', 'CLI Range Rates',      'list'],
        ['withdrawals', '/agent/withdrawals', 'My Withdrawals',    'wallet'],
        ['profile',   '/agent/profile',   'Profile',               'user'],
        ['security',  '/agent/security',  'Security',              'shield'],
    ];
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="<?= Security::e(app_theme()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="<?= Security::e(Security::csrfToken()) ?>">
<title><?= Security::e($pageTitle) ?> — <?= Security::e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= app_url('/assets/vendor/bootstrap/bootstrap.min.css') ?>">
<link rel="stylesheet" href="<?= app_url('/assets/css/app.css') ?>">
<script>window.APP_BASE_PATH = <?= json_encode(APP_BASE_PATH) ?>;</script>
</head>
<body class="panel-app">
  <div class="sidebar-backdrop" id="sidebarBg" onclick="closeSidebar()"></div>
  <aside class="sidebar" id="agSidebar">
    <div class="brand"><span class="brand-mark" aria-hidden="true"><?= $ic['chat'] ?></span><span class="brand-name">SMS <span class="accent">MONSTER</span></span></div>
    <nav class="nav" aria-label="Agent menu">
      <?php foreach ($nav as [$key, $href, $label, $icon]): ?>
      <a href="<?= app_url($href) ?>" class="<?= $active === $key ? 'active' : '' ?>"><?= $ic[$icon] ?><?= $label ?></a>
      <?php endforeach; ?>
      <a href="<?= app_url('/logout') ?>" class="nav-logout"><?= $ic['out'] ?>Logout</a>
    </nav>
  </aside>
  <div class="main">
    <header class="topbar">
      <div style="display:flex;align-items:center;gap:12px;min-width:0;">
        <button class="menu-btn" onclick="toggleSidebar('agSidebar')" aria-label="Open menu"><?= $ic['menu'] ?></button>
        <span class="page-title"><?= Security::e($pageTitle) ?></span>
      </div>
      <div style="display:flex;align-items:center;gap:10px;">
        <button type="button" class="icon-btn theme-toggle" onclick="toggleTheme()" aria-label="Change background color" title="Change background color"><?= $ic['sun'] ?><?= $ic['moon'] ?><span class="theme-label"><?= app_theme() === 'dark' ? 'Dark' : 'White' ?></span></button>
        <div class="user-chip"><span class="avatar" aria-hidden="true"><?= $ic['user'] ?></span><span class="user-name">Agent: <?= $name ?></span></div>
      </div>
    </header>
    <main class="content">
<?php
}

function renderAgentFooter(): void
{
    echo '</main></div>'
        . '<script src="' . app_url('/assets/vendor/bootstrap/bootstrap.bundle.min.js') . '"></script>'
        . '<script src="' . app_url('/assets/js/app.js') . '"></script>'
        . Security::renderSourceProtection() . '</body></html>';
}
