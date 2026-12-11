<?php
declare(strict_types=1);

/**
 * Minimal .env loader (no dependencies).
 * Loads KEY=VALUE pairs from the project .env file into $_ENV / getenv(),
 * without overwriting variables already set by the real environment.
 * The .env file must never be committed to Git (see .gitignore).
 */
function sms_env_load(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (str_starts_with($line, 'export ')) {
            $line = trim(substr($line, 7));
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));
        if ($key === '') {
            continue;
        }
        // Strip matching surrounding quotes
        if (strlen($val) >= 2 && (($val[0] === '"' && $val[-1] === '"') || ($val[0] === "'" && $val[-1] === "'"))) {
            $val = substr($val, 1, -1);
        }
        $existing = function_exists('getenv') ? getenv($key) : false;
        if ($existing === false && !isset($_ENV[$key])) {
            // Some panel PHP builds disable putenv(); $_ENV/$_SERVER are
            // enough for sms_env() below, so this is best-effort only.
            if (function_exists('putenv')) {
                putenv($key . '=' . $val);
            }
            $_ENV[$key] = $val;
            $_SERVER[$key] = $val;
        }
    }
}

function sms_env(string $key, ?string $default = null): ?string
{
    $v = function_exists('getenv') ? getenv($key) : false;
    if ($v === false || $v === '') {
        $v = $_ENV[$key] ?? $_SERVER[$key] ?? null;
    }
    return ($v === null || $v === '') ? $default : (string)$v;
}

sms_env_load(dirname(__DIR__) . '/.env');
