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
