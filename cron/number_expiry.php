<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/Services/NumberAllocationService.php';

sms_cron_run('number_expiry', function (): void {
    $released = NumberAllocationService::releaseExpiredAllocations();
    sms_cron_log('number_expiry', "Released expired allocations: {$released}");
});
