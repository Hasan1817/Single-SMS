<?php
declare(strict_types=1);

class ReconciliationService
{
    public static function summary(?string $from = null, ?string $to = null): array
    {
        $pdo = Database::getConnection();
        $where = '';
        $params = [];
        if ($from) {
            $where .= ' AND received_at >= ?';
            $params[] = $from;
        }
        if ($to) {
            $where .= ' AND received_at <= ?';
            $params[] = $to;
        }
        $q = function (string $sql, array $p = []) use ($pdo): int {
            $s = $pdo->prepare($sql);
            $s->execute($p);
            return (int)$s->fetchColumn();
        };
        $cdr = $q("SELECT COUNT(*) FROM provider_cdr WHERE 1=1{$where}", $params);
        $smsWhere = str_replace('received_at', 's.received_at', $where);
        $sms = $q("SELECT COUNT(*) FROM sms_messages s WHERE 1=1{$smsWhere}", $params);
        $billed = $q("SELECT COUNT(*) FROM billing_events b JOIN sms_messages s ON s.id = b.sms_message_id WHERE 1=1{$smsWhere}", $params);
        $quarantined = $q("SELECT COUNT(*) FROM sms_messages s WHERE s.attribution_status = 'quarantined'{$smsWhere}", $params);
        $matchedCdr = $q("SELECT COUNT(*) FROM provider_cdr c JOIN sms_messages s ON s.phone_number = c.phone_number AND s.received_at = c.received_at WHERE 1=1" . str_replace('received_at', 'c.received_at', $where), $params);
        return [
            'provider_cdr' => $cdr,
            'internal_sms' => $sms,
            'billed' => $billed,
            'quarantined' => $quarantined,
            'matched_cdr' => $matchedCdr,
            'provider_only' => max(0, $cdr - $matchedCdr),
            'internal_only' => max(0, $sms - $matchedCdr),
            'pending' => max(0, $cdr - $matchedCdr) + $quarantined,
        ];
    }

    public static function run(): array
    {
        $s = self::summary();
        $dir = __DIR__ . '/../../storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/reconciliation.log', '[' . gmdate('Y-m-d H:i:s') . '] ' . json_encode($s) . "\n", FILE_APPEND);
        return $s;
    }
}
