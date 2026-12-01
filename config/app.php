<?php
declare(strict_types=1);

define('APP_NAME', 'SMS MONSTER');
define('APP_ENV', 'development');

// ৩২-বাইট এনক্রিপশন কী (API Key ও Login Key এনক্রিপ্ট করার জন্য)
define('APP_ENC_KEY', 'S9m#K2pL8vQ4xR7wZ1nB6cF3jH5tY0dG');

// আপনার নির্ধারিত সিক্রেট অ্যাডমিন পাথ
define('ADMIN_SECRET_PATH', 'admin/NR9sdUChYY585W');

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
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
}