<?php
declare(strict_types=1);

function renderAdminHeader(string $pageTitle, string $activeMenu): void
{
    $base = '/' . ADMIN_SECRET_PATH;
    $name = Security::e($_SESSION['auth_name'] ?? 'Super Admin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= Security::e($pageTitle) ?> — <?= Security::e(APP_NAME) ?></title>
<style>
  :root {
    --bg: #060d1f;
    --card: #0c1833;
    --sidebar: #081229;
    --border: #1b2f57;
    --cyan: #00e5ff;
    --blue: #2563eb;
    --text: #f1f5f9;
    --muted: #94a3b8;
    --success: #10b981;
    --danger: #ef4444;
  }
  * { box-sizing: border-box; margin: 0; padding: 0; font-family: system-ui, -apple-system, sans-serif; }
  body { background: var(--bg); color: var(--text); display: flex; min-height: 100vh; }

  .sidebar {
    width: 240px;
    background: var(--sidebar);
    border-right: 1px solid var(--border);
    padding: 20px 14px;
    display: flex;
    flex-direction: column;
    position: fixed;
    top: 0; bottom: 0; left: 0;
    z-index: 50;
    transition: transform 0.25s ease;
  }
  .brand {
    font-size: 20px;
    font-weight: 800;
    letter-spacing: 1px;
    background: linear-gradient(90deg, var(--cyan), #60a5fa);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    padding: 4px 10px 20px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 16px;
  }
  .nav a {
    display: block;
    padding: 11px 14px;
    color: var(--muted);
    text-decoration: none;
    border-radius: 10px;
    margin-bottom: 6px;
    font-size: 14px;
    font-weight: 500;
  }
  .nav a:hover, .nav a.active {
    background: rgba(0, 229, 255, 0.12);
    color: var(--cyan);
  }
  .main {
    margin-left: 240px;
    flex: 1;
    display: flex;
    flex-direction: column;
    min-width: 0;
  }
  .topbar {
    height: 60px;
    background: var(--sidebar);
    border-bottom: 1px solid var(--border);
    padding: 0 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    position: sticky;
    top: 0;
    z-index: 40;
  }
  .menu-btn {
    display: none;
    background: none;
    border: 1px solid var(--border);
    color: var(--text);
    padding: 6px 10px;
    border-radius: 8px;
    cursor: pointer;
  }
  .content { padding: 22px; max-width: 1320px; width: 100%; margin: 0 auto; }
  .grid-4 { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-bottom: 22px; }
  .card {
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 18px;
    margin-bottom: 20px;
  }
  .stat-label { font-size: 12px; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; }
  .stat-val { font-size: 24px; font-weight: 700; color: var(--cyan); margin-top: 6px; }
  .btn {
    padding: 10px 16px;
    border: none;
    border-radius: 9px;
    font-weight: 600;
    font-size: 13px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
  }
  .btn-primary { background: linear-gradient(90deg, var(--cyan), var(--blue)); color: #041024; }
  .btn-outline { background: transparent; border: 1px solid var(--border); color: var(--text); }
  .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; }
  label { display: block; font-size: 12px; color: var(--muted); margin-bottom: 6px; }
  input, select {
    width: 100%;
    padding: 10px 12px;
    border-radius: 9px;
    border: 1px solid var(--border);
    background: #071126;
    color: var(--text);
    font-size: 14px;
  }
  .table-wrap { overflow-x: auto; }
  table { width: 100%; border-collapse: collapse; font-size: 13px; }
  th, td { padding: 11px 12px; border-bottom: 1px solid var(--border); text-align: left; }
  th { color: var(--muted); font-weight: 600; }
  .badge { padding: 3px 9px; border-radius: 20px; font-size: 11px; font-weight: 600; }
  .badge-ok { background: rgba(16,185,129,0.16); color: #34d399; }
  .badge-err { background: rgba(239,68,68,0.16); color: #f87171; }
  .alert-ok { background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.4); color: #6ee7b7; padding: 12px; border-radius: 10px; margin-bottom: 16px; font-size: 13px; }
  .alert-err { background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.4); color: #fca5a5; padding: 12px; border-radius: 10px; margin-bottom: 16px; font-size: 13px; }

  @media (max-width: 860px) {
    .sidebar { transform: translateX(-100%); }
    .sidebar.open { transform: translateX(0); }
    .main { margin-left: 0; }
    .menu-btn { display: inline-block; }
  }
</style>
</head>
<body>
  <aside class="sidebar" id="adminSidebar">
    <div class="brand">SMS MONSTER</div>
<nav class="nav">
      <a href="<?= $base ?>/dashboard" class="<?= $activeMenu === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
      <a href="<?= $base ?>/agents" class="<?= $activeMenu === 'agents' ? 'active' : '' ?>">Agents</a>
      <a href="<?= $base ?>/users" class="<?= $activeMenu === 'users' ? 'active' : '' ?>">Users</a>
      <a href="<?= $base ?>/providers" class="<?= $activeMenu === 'providers' ? 'active' : '' ?>">Providers & API</a>
      <a href="<?= $base ?>/operators" class="<?= $activeMenu === 'operators' ? 'active' : '' ?>">Countries & Operators</a>
      <a href="<?= $base ?>/numbers" class="<?= $activeMenu === 'numbers' ? 'active' : '' ?>">Number TXT Upload</a>
      <a href="<?= $base ?>/sms-monitor" class="<?= $activeMenu === 'sms_monitor' ? 'active' : '' ?>">SMS Monitoring</a>
      <a href="<?= $base ?>/reports" class="<?= $activeMenu === 'reports' ? 'active' : '' ?>">Financial Reports</a>
      <a href="<?= $base ?>/payments-config" class="<?= $activeMenu === 'payments_config' ? 'active' : '' ?>">Payment Config</a>
      <a href="<?= $base ?>/settings" class="<?= $activeMenu === 'settings' ? 'active' : '' ?>">Settings & Audit Logs</a>
      <a href="/logout" style="color:#f87171;margin-top:20px;">Logout</a>
    </nav>
  </aside>

  <div class="main">
    <header class="topbar">
      <div style="display:flex;align-items:center;gap:12px;">
        <button class="menu-btn" onclick="document.getElementById('adminSidebar').classList.toggle('open')">☰</button>
        <strong><?= Security::e($pageTitle) ?></strong>
      </div>
      <div style="font-size:13px;color:var(--muted);"><?= $name ?></div>
    </header>
    <main class="content">
<?php
}

function renderAdminFooter(): void
{
?>
    </main>
  </div>
  <?= Security::renderSourceProtection() ?>
</body>
</html>
<?php
}