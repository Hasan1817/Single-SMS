<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

sms_cron_run('invoice_generation', function (): void {
    $pdo = Database::getConnection();
    $rows = $pdo->query("SELECT pr.* FROM payment_requests pr LEFT JOIN invoices i ON i.payment_request_id = pr.id WHERE pr.status = 'approved' AND i.id IS NULL")->fetchAll();
    $made = 0;
    foreach ($rows as $pr) {
        $invNo = 'INV-' . gmdate('Ymd') . '-' . str_pad((string)$pr['id'], 5, '0', STR_PAD_LEFT);
        try {
            $pdo->prepare("INSERT INTO invoices (invoice_number, payment_request_id, user_id, agent_id, billing_period, total_billable_sms, total_amount) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$invNo, $pr['id'], $pr['user_id'], $pr['agent_id'], $pr['billing_period'], $pr['total_sms'], $pr['amount']]);
            $made++;
        } catch (Throwable $e) {
            // already exists — idempotent
        }
    }
    sms_cron_log('invoice_generation', "Invoices created: {$made}");
});
