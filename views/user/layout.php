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
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= Security::e($pageTitle) ?> — <?= Security::e(APP_NAME) ?></title>
<style>
  :root {
    --bg: #060d1f; --card: #0c1833; --card-alt: #091329; --border: #1b2f57;
    --cyan: #00e5ff; --blue: #2563eb; --text: #f1f5f9; --muted: #94a3b8;
    --ok: #10b981; --err: #ef4444; --warn: #f59e0b;
  }
  * { box-sizing: border-box; margin: 0; padding: 0; font-family: system-ui, -apple-system, sans-serif; }
  body { background: var(--bg); color: var(--text); min-height: 100vh; padding-bottom: 40px; }
  .header {
    position: sticky; top: 0; z-index: 50; height: 58px;
    background: rgba(8, 18, 41, 0.96); backdrop-filter: blur(8px);
    border-bottom: 1px solid var(--border); padding: 0 14px;
    display: flex; align-items: center; justify-content: space-between;
  }
  .h-left { display: flex; align-items: center; gap: 10px; }
  .burger { background: none; border: 1px solid var(--border); color: var(--cyan); font-size: 18px; padding: 5px 10px; border-radius: 8px; cursor: pointer; }
  .brand {
    font-size: 18px; font-weight: 800; letter-spacing: .8px;
    background: linear-gradient(90deg, var(--cyan), #60a5fa);
    -webkit-background-clip: text; -webkit-text-fill-color: transparent;
    text-decoration: none;
  }
  .h-right { display: flex; align-items: center; gap: 10px; }
  .icon-btn {
    position: relative; color: var(--text); text-decoration: none; font-size: 13px;
    background: var(--card); border: 1px solid var(--border); padding: 6px 10px; border-radius: 8px;
  }
  .notif-dot {
    position: absolute; top: -5px; right: -5px; background: var(--err); color: #fff;
    font-size: 10px; font-weight: 700; padding: 1px 5px; border-radius: 10px;
  }
  .drawer-backdrop {
    display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 60;
  }
  .drawer-backdrop.open { display: block; }
  .drawer {
    position: fixed; top: 0; bottom: 0; left: 0; width: 250px; background: #081229;
    border-right: 1px solid var(--border); z-index: 70; padding: 20px 14px;
    transform: translateX(-100%); transition: transform .25s ease;
  }
  .drawer.open { transform: translateX(0); }
  .drawer a {
    display: block; padding: 12px 14px; color: var(--muted); text-decoration: none;
    border-radius: 10px; margin-bottom: 6px; font-size: 14px; font-weight: 500;
  }
  .drawer a.active, .drawer a:hover { background: rgba(0,229,255,0.12); color: var(--cyan); }
  .container { max-width: 960px; margin: 0 auto; padding: 16px 14px; }
  .card { background: var(--card); border: 1px solid var(--border); border-radius: 14px; padding: 16px; margin-bottom: 16px; }
  label { display: block; font-size: 12px; color: var(--muted); margin-bottom: 6px; }
  input, select {
    width: 100%; padding: 11px 12px; border-radius: 10px; border: 1px solid var(--border);
    background: #071126; color: var(--text); font-size: 14px; outline: none;
  }
  input:focus, select:focus { border-color: var(--cyan); }
  .btn-get {
    width: 100%; padding: 13px; border: none; border-radius: 11px; font-weight: 800;
    font-size: 15px; letter-spacing: 1px; cursor: pointer;
    background: linear-gradient(90deg, var(--cyan), var(--blue)); color: #041024;
  }
  .btn-get:disabled { opacity: 0.6; cursor: not-allowed; }
  .btn-sm { padding: 6px 11px; border-radius: 8px; border: 1px solid var(--border); background: #071126; color: var(--cyan); font-size: 12px; cursor: pointer; text-decoration: none; }
  .alert-ok { background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.4); color: #6ee7b7; padding: 11px; border-radius: 10px; margin-bottom: 14px; font-size: 13px; }
  .alert-err { background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.4); color: #fca5a5; padding: 11px; border-radius: 10px; margin-bottom: 14px; font-size: 13px; }
  .table-wrap { overflow-x: auto; }
  table { width: 100%; border-collapse: collapse; font-size: 13px; }
  th, td { padding: 10px; border-bottom: 1px solid var(--border); text-align: left; }
  th { color: var(--muted); }
  .toast {
    position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%);
    background: var(--cyan); color: #041024; padding: 9px 18px; border-radius: 20px;
    font-weight: 700; font-size: 13px; display: none; z-index: 100;
  }
</style>
</head>
<body>
  <header class="header">
    <div class="h-left">
      <button class="burger" onclick="toggleDrawer()">☰</button>
      <a href="/dashboard" class="brand">SMS MONSTER</a>
    </div>
    <div class="h-right">
      <a href="/transactions" class="icon-btn">🔔<?php if($unread>0): ?><span class="notif-dot"><?= $unread ?></span><?php endif; ?></a>
      <a href="/profile" class="icon-btn">Profile</a>
    </div>
  </header>

  <div class="drawer-backdrop" id="drawerBg" onclick="toggleDrawer()"></div>
  <nav class="drawer" id="userDrawer">
    <div style="font-size:18px;font-weight:800;color:var(--cyan);margin-bottom:18px;padding-left:10px;">SMS MONSTER</div>
    <a href="/dashboard" class="<?= $active==='dashboard'?'active':'' ?>">Dashboard</a>
    <a href="/terminal" class="<?= $active==='terminal'?'active':'' ?>">Global Terminal</a>
    <a href="/profile" class="<?= $active==='profile'?'active':'' ?>">Profile</a>
    <a href="/bank" class="<?= $active==='bank'?'active':'' ?>">Bank / Payment</a>
    <a href="/transactions" class="<?= $active==='transactions'?'active':'' ?>">Transactions</a>
    <a href="/logout" style="color:#f87171;margin-top:18px;">Logout</a>
  </nav>

  <div class="toast" id="toastMsg">Copied!</div>
  <main class="container">
<?php
}

function renderUserFooter(): void
{
?>
  </main>
  <script>
    function toggleDrawer(){
      document.getElementById('userDrawer').classList.toggle('open');
      document.getElementById('drawerBg').classList.toggle('open');
    }
    function showToast(txt){
      const t = document.getElementById('toastMsg');
      t.textContent = txt; t.style.display = 'block';
      setTimeout(() => t.style.display = 'none', 1800);
    }
    function copyText(val, label){
      navigator.clipboard.writeText(val).then(() => showToast(label + ' copied!'));
    }
  </script>
  <?= Security::renderSourceProtection() ?>
</body>
</html>
<?php
}