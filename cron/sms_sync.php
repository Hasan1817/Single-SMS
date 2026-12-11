<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/Helpers/Security.php';
require_once __DIR__ . '/../app/Services/ProviderApiService.php';
require_once __DIR__ . '/../app/Services/SmsBillingService.php';
require_once __DIR__ . '/../app/Services/SmsSyncService.php';

sms_cron_run('sms_sync', function (): void {
    $pdo = Database::getConnection();
    $activeNums = $pdo->query("SELECT DISTINCT n.provider_id, n.phone_number FROM number_allocations a JOIN numbers n ON n.id = a.number_id WHERE a.status = 'active' AND a.expires_at > CURRENT_TIMESTAMP")->fetchAll();
    $totalNew = 0;
    foreach ($activeNums as $row) {
        $totalNew += SmsSyncService::syncForNumber((int)$row['provider_id'], $row['phone_number']);
    }
    sms_cron_log('sms_sync', "Synced new SMS: {$totalNew}");
});
