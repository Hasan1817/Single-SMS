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

// Static asset URL with a version stamp, so browsers/mobile cache the
// file for a long time but pick up a new copy immediately after an update.
function asset_url(string $path): string
{
    $file = dirname(__DIR__) . '/' . ltrim($path, '/');
    $version = is_file($file) ? (string)filemtime($file) : '1';
    return app_url($path) . '?v=' . $version;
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

// Site branding set by the Super Admin (Admin -> Settings -> Logo & Icon).
// Stored in system_settings; files live in uploads/branding/.
function site_setting(string $key): string
{
    static $cache = [];
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $value = '';
    try {
        if (class_exists('Database')) {
            $stmt = Database::getConnection()->prepare(
                "SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1"
            );
            $stmt->execute([$key]);
            $value = (string)($stmt->fetchColumn() ?: '');
        }
    } catch (Throwable $e) {
        $value = '';
    }
    return $cache[$key] = $value;
}

function site_logo_url(): ?string
{
    $file = site_setting('site_logo');
    return $file !== '' ? app_url('/uploads/branding/' . $file) : null;
}

function site_favicon_url(): ?string
{
    $file = site_setting('site_favicon');
    return $file !== '' ? app_url('/uploads/branding/' . $file) : null;
}

// Logo image when the Admin set one, otherwise the default brand mark.
function brand_mark_html(string $fallbackSvg): string
{
    $logo = site_logo_url();
    if ($logo !== null) {
        return '<img class="brand-logo" src="' . htmlspecialchars($logo, ENT_QUOTES, 'UTF-8') . '" alt="">';
    }
    return '<span class="brand-mark" aria-hidden="true">' . $fallbackSvg . '</span>';
}

function favicon_link_html(): string
{
    $icon = site_favicon_url();
    return $icon !== null
        ? '<link rel="icon" href="' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '">'
        : '';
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

// Website name/title set by the Super Admin (Admin -> Settings).
// Empty = the default APP_NAME.
function site_name(): string
{
    $name = trim(site_setting('site_name'));
    return $name !== '' ? $name : APP_NAME;
}

// Brand name shown next to the logo: the Admin's site name when set,
// otherwise the default styled SMS MONSTER wordmark.
function brand_name_html(): string
{
    $name = trim(site_setting('site_name'));
    if ($name !== '') {
        return '<span class="brand-name">' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</span>';
    }
    return '<span class="brand-name">SMS <span class="accent">MONSTER</span></span>';
}
