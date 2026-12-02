<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

define('APP_NAME', sms_env('APP_NAME', 'SMS MONSTER'));
define('APP_ENV', sms_env('APP_ENV', 'development'));

// 32-byte encryption key (API keys and login keys). Set APP_ENC_KEY in .env.
// The fallback below is a local-development placeholder only — never use it live.
define('APP_ENC_KEY', sms_env('APP_ENC_KEY', 'local-dev-only-change-me-32chars!'));

// Secret admin route prefix. Set ADMIN_SECRET_PATH in .env (e.g. admin/<random>).
define('ADMIN_SECRET_PATH', trim((string)sms_env('ADMIN_SECRET_PATH', 'admin/local-admin'), '/'));

// Base path of this install: '' at a domain root, '/SMS1' (example) when the
// project folder sits in a subfolder of the web root, as on a localhost
// setup like http://127.0.0.1/SMS1/. Computed from the front controller's
// URL so the same code works in both places. Empty in CLI (cron) context.
$smsScriptDir = (PHP_SAPI === 'cli')
    ? '/'
    : str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
define('APP_BASE_PATH', ($smsScriptDir === '/' || $smsScriptDir === '.' || $smsScriptDir === '') ? '' : rtrim($smsScriptDir, '/'));
unset($smsScriptDir);

// Build a web URL for a site path, prefixing the install base path when the
// project runs in a subfolder. app_url('/dashboard') -> '/dashboard' at a
// domain root, '/SMS1/dashboard' in a subfolder install.
function app_url(string $path): string
{
    return APP_BASE_PATH . '/' . ltrim($path, '/');
}

// Current background theme: 'light' (white, the default) or 'dark' (the
// original navy palette). Resolution order: the logged-in account's saved
// preference (loaded into the session at login), then the sms_theme cookie
// set by the dashboard theme button, then the white default.
function app_theme(): string
{
    $theme = $_SESSION['theme'] ?? ($_COOKIE['sms_theme'] ?? 'light');
    return ($theme === 'dark') ? 'dark' : 'light';
}

ini_set('session.cookie_httponly', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_samesite', 'Strict');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    ini_set('session.cookie_secure', '1');
}

date_default_timezone_set('UTC');

if (APP_ENV === 'production') {
    error_reporting(0);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
}
