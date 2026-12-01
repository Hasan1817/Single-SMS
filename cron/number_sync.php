<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/Helpers/Security.php';
require_once __DIR__ . '/../app/Services/ProviderApiService.php';
require_once __DIR__ . '/../app/Services/NumberSyncService.php';

sms_cron_run('number_sync', function (): void {
    $r = NumberSyncService::syncAll();
    sms_cron_log('number_sync', "fetched={$r['fetched']} imported={$r['imported']} skipped={$r['skipped']}");
});
