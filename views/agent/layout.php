<?php
declare(strict_types=1);

function renderAgentHeader(string $pageTitle, string $active): void
{
    $name = Security::e($_SESSION['auth_name'] ?? 'Agent');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= Security::e($pageTitle) ?> — <?= Security::e(APP_NAME) ?></title>
<style>
  :root {
    --bg: #060d1f; --card: #0c1833; --sidebar: #081229; --border: #1b2f57;
    --cyan: #00e5ff; --blue: #2563eb; --text: #f1f5f9; --muted: #94a3b8;
    --ok: #10b981; --err: #ef4444; --warn: #f59e0b;
  }
  * { box-sizing: border-box; margin: 0; padding: 0; font-family: system-ui, -apple-system, sans-serif; }
  body { background: var(--bg); color: var(--text); display: flex; min-height: 100vh; }
  .sidebar {
    width: 235px; background: var(--sidebar); border-right: 1px solid var(--border);
    padding: 20px 14px; position: fixed; top: 0; bottom: 0; left: 0; z-index: 50;
    transition: transform .25s ease;
  }
  .brand {
    font-size: 20px; font-weight: 800; letter-spacing: 1px; padding: 4px 10px 18px;
    border-bottom: 1px solid var(--border); margin-bottom: 14px;
    background: linear-gradient(90deg, var(--cyan), #60a5fa);
    -webkit-background-clip: text; -webkit-text-fill-color: transparent;
  }
  .nav a {
    display: block; padding: 11px 14px; color: var(--muted); text-decoration: none;
    border-radius: 10px; margin-bottom: 6px; font-size: 14px; font-weight: 500;
  }
  .nav a:hover, .nav a.active { background: rgba(0,229,255,0.12); color: var(--cyan); }
  .main { margin-left: 235px; flex: 1; display: flex; flex-direction: column; min-width: 0; }
  .topbar {
    height: 58px; background: var(--sidebar); border-bottom: 1px solid var(--border);
    padding: 0 18px; display: flex; align-items: center; justify-content: space-between;
    position: sticky; top: 0; z-index: 40;
  }
  .menu-btn { display: none; background: none; border: 1px solid var(--border); color: var(--text); padding: 6px 10px; border-radius: 8px; cursor: pointer; }
  .content { padding: 20px; max-width: 1280px; width: 100%; margin: 0 auto; }
  .grid-4 { display: grid; grid-template-columns: repeat(auto-fit, minmax(195px, 1fr)); gap: 14px; margin-bottom: 20px; }
  .card { background: var(--card); border: 1px solid var(--border); border-radius: 14px; padding: 18px; margin-bottom: 18px; }
  .stat-label { font-size: 11px; color: var(--muted); text-transform: uppercase; letter-spacing: .5px; }
  .stat-val { font-size: 22px; font-weight: 700; color: var(--cyan); margin-top: 6px; }
  .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px; }
  label { display: block; font-size: 12px; color: var(--muted); margin-bottom: 5px; }
  input, select { width: 100%; padding: 10px 12px; border-radius: 9px; border: 1px solid var(--border); background: #071126; color: var(--text); font-size: 14px; }
  .btn { padding: 9px 15px; border: none; border-radius: 9px; font-weight: 600; font-size: 13px; cursor: pointer; text-decoration: none; display: inline-block; }
  .btn-primary { background: linear-gradient(90deg, var(--cyan), var(--blue)); color: #041024; }
  .btn-outline { background: transparent; border: 1px solid var(--border); color: var(--text); }
  .btn-danger { background: rgba(239,68,68,0.18); border: 1px solid rgba(239,68,68,0.4); color: #fca5a5; }
  .table-wrap { overflow-x: auto; }
  table { width: 100%; border-collapse: collapse; font-size: 13px; }
  th, td { padding: 10px 11px; border-bottom: 1px solid var(--border); text-align: left; }
  th { color: var(--muted); font-weight: 600; }
  .badge { padding: 3px 9px; border-radius: 20px; font-size: 11px; font-weight: 600; }
  .b-ok { background: rgba(16,185,129,0.16); color: #34d399; }
  .b-warn { background: rgba(245,158,11,0.16); color: #fbbf24; }
  .b-err { background: rgba(239,68,68,0.16); color: #f87171; }
  .alert-ok { background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.4); color: #6ee7b7; padding: 11px 14px; border-radius: 10px; margin-bottom: 14px; font-size: 13px; }
  .alert-err { background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.4); color: #fca5a5; padding: 11px 14px; border-radius: 10px; margin-bottom: 14px; font-size: 13px; }
  @media (max-width: 860px) {
    .sidebar { transform: translateX(-100%); }
    .sidebar.open { transform: translateX(0); }
    .main { margin-left: 0; }
    .menu-btn { display: inline-block; }
  }
</style>
</head>
<body>
  <aside class="sidebar" id="agSidebar">
    <div class="brand">SMS MONSTER</div>
    <nav class="nav">
      <a href="/agent/dashboard" class="<?= $active === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
      <a href="/agent/users" class="<?= $active === 'users' ? 'active' : '' ?>">Users & OTP Rates</a>
      <a href="/agent/payments" class="<?= $active === 'payments' ? 'active' : '' ?>">Payment Management</a>
      <a href="/agent/terminal" class="<?= $active === 'terminal' ? 'active' : '' ?>">Global Terminal</a>
      <a href="/logout" style="color:#f87171;margin-top:18px;">Logout</a>
    </nav>
  </aside>
  <div class="main">
    <header class="topbar">
      <div style="display:flex;align-items:center;gap:12px;">
        <button class="menu-btn" onclick="document.getElementById('agSidebar').classList.toggle('open')">☰</button>
        <strong><?= Security::e($pageTitle) ?></strong>
      </div>
      <div style="font-size:13px;color:var(--muted);">Agent: <?= $name ?></div>
    </header>
    <main class="content">
<?php
}

function renderAgentFooter(): void
{
    echo '</main></div>' . Security::renderSourceProtection() . '</body></html>';
}