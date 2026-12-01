<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/Services/ReconciliationService.php';

sms_cron_run('reconciliation', function (): void {
    $s = ReconciliationService::run();
    sms_cron_log('reconciliation', 'pending=' . $s['pending'] . ' provider_only=' . $s['provider_only'] . ' internal_only=' . $s['internal_only'] . ' billed=' . $s['billed']);
});
