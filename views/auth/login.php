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
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= Security::e(APP_NAME) ?> — <?= $titleMap[$mode] ?></title>
<style>
  :root {
    --bg-deep: #060d1f;
    --card-bg: #0c1833;
    --border: #1b2f57;
    --cyan: #00e5ff;
    --blue: #2563eb;
    --text: #f1f5f9;
    --muted: #94a3b8;
  }
  * { box-sizing: border-box; margin: 0; padding: 0; font-family: system-ui, -apple-system, sans-serif; }
  body {
    background: radial-gradient(circle at top, #0f234d 0%, var(--bg-deep) 65%);
    color: var(--text);
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
  }
  .auth-card {
    width: 100%;
    max-width: 400px;
    background: var(--card-bg);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 28px 22px;
    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.55);
  }
  .brand { text-align: center; margin-bottom: 24px; }
  .brand h1 {
    font-size: 24px;
    font-weight: 800;
    letter-spacing: 1px;
    background: linear-gradient(90deg, var(--cyan), #60a5fa);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }
  .brand p { color: var(--muted); font-size: 13px; margin-top: 4px; }
  .alert {
    background: rgba(239, 68, 68, 0.14);
    border: 1px solid rgba(239, 68, 68, 0.4);
    color: #fca5a5;
    padding: 10px 12px;
    border-radius: 10px;
    font-size: 13px;
    margin-bottom: 16px;
  }
  .form-group { margin-bottom: 16px; }
  label { display: block; font-size: 13px; color: var(--muted); margin-bottom: 6px; }
  input {
    width: 100%;
    padding: 12px 14px;
    border-radius: 10px;
    border: 1px solid var(--border);
    background: #071126;
    color: var(--text);
    font-size: 14px;
    outline: none;
  }
  input:focus { border-color: var(--cyan); }
  .btn-primary {
    width: 100%;
    padding: 13px;
    border: none;
    border-radius: 10px;
    background: linear-gradient(90deg, var(--cyan), var(--blue));
    color: #041024;
    font-weight: 700;
    font-size: 15px;
    cursor: pointer;
    letter-spacing: 0.5px;
  }
  .btn-primary:active { transform: scale(0.99); }
  .switch-link { text-align: center; margin-top: 18px; font-size: 13px; color: var(--muted); }
  .switch-link a { color: var(--cyan); text-decoration: none; }
</style>
</head>
<body>
  <div class="auth-card">
    <div class="brand">
      <h1>SMS MONSTER</h1>
      <p><?= $titleMap[$mode] ?></p>
    </div>

    <?php if (!empty($error)): ?>
      <div class="alert"><?= Security::e($error) ?></div>
    <?php endif; ?>

    <form method="POST" autocomplete="off">
      <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">

      <?php if ($mode === 'user'): ?>
        <div class="form-group">
          <label for="login_key">Login Key</label>
          <input type="password" id="login_key" name="login_key" placeholder="Enter your SM-XXXX key" required autofocus>
        </div>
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

      <button type="submit" class="btn-primary">SIGN IN</button>
    </form>

    <?php if ($mode === 'user'): ?>
      <div class="switch-link">Are you an Agent? <a href="/agent/login">Agent Login</a></div>
    <?php elseif ($mode === 'agent'): ?>
      <div class="switch-link">User Access? <a href="/login">Login with Key</a></div>
    <?php endif; ?>
  </div>
  <?= Security::renderSourceProtection() ?>
</body>
</html>