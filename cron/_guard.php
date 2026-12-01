<?php
declare(strict_types=1);
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}
function sms_cron_log(string $name, string $line): void
{
    $dir = __DIR__ . '/../storage/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $msg = '[' . gmdate('Y-m-d H:i:s') . '] ' . $line;
    @file_put_contents($dir . '/' . $name . '.log', $msg . "\n", FILE_APPEND);
    echo $msg . "\n";
}
function sms_cron_run(string $name, callable $fn): void
{
    $attempts = 0;
    while (true) {
        try {
            $fn();
            return;
        } catch (Throwable $e) {
            $attempts++;
            sms_cron_log($name, 'attempt ' . $attempts . ' failed');
            if ($attempts >= 2) {
                sms_cron_log($name, 'FAILED after retry');
                exit(1);
            }
            sleep(2);
        }
    }
}
