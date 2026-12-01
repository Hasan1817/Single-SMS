<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

/**
 * Default provider API settings (PRD Part 14).
 * Per-provider credentials are stored encrypted in the database
 * (provider_credentials) and managed from the Super Admin panel.
 * The values below are only fallbacks for a first provider; the API key
 * must come from the environment and is never sent to the frontend.
 */
return [
    'default_base_url' => sms_env('PROVIDER_API_BASE_URL', ''),
    'default_api_key'  => sms_env('PROVIDER_API_KEY', ''),
    'timeout'          => (int)sms_env('PROVIDER_API_TIMEOUT', '10'),
    'max_retries'      => (int)sms_env('PROVIDER_API_MAX_RETRIES', '2'),
];
