<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/Helpers/Security.php';
require_once __DIR__ . '/../app/Services/ProviderApiService.php';
require_once __DIR__ . '/../app/Services/CdrSyncService.php';

sms_cron_run('cdr_sync', function (): void {
    $r = CdrSyncService::syncAll();
    sms_cron_log('cdr_sync', "fetched={$r['fetched']} stored={$r['stored']} skipped={$r['skipped']}");
});
