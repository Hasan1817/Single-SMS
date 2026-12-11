<?php
declare(strict_types=1);

class CdrSyncService
{
    public static function syncProvider(int $providerId, array $filters = []): array
    {
        $result = ['fetched' => 0, 'stored' => 0, 'skipped' => 0];
        $api = ProviderApiService::fromProviderId($providerId);
        if (!$api) {
            return $result;
        }
        $res = $api->getCdr($filters);
        if (!$res['ok'] || empty($res['data'])) {
            self::log("provider={$providerId} cdr fetch failed");
            return $result;
        }
        $list = $res['data']['records'] ?? $res['data']['data'] ?? $res['data']['cdr'] ?? $res['data']['messages'] ?? (is_array($res['data']) ? $res['data'] : []);
        if (!is_array($list)) {
            return $result;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("INSERT OR IGNORE INTO provider_cdr (provider_id, provider_record_id, phone_number, sender_id, message_body, received_at, cdr_status, raw_payload) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($list as $r) {
            if (!is_array($r)) {
                $result['skipped']++;
                continue;
            }
            $result['fetched']++;
            $recId = isset($r['id']) ? (string)$r['id'] : (isset($r['record_id']) ? (string)$r['record_id'] : hash('sha256', json_encode($r)));
            $phone = (string)($r['number'] ?? $r['phone_number'] ?? $r['destination'] ?? '');
            if ($phone !== '' && !str_starts_with($phone, '+')) {
                $phone = '+' . ltrim($phone, '+');
            }
            $receivedRaw = (string)($r['received_at'] ?? $r['created_at'] ?? $r['timestamp'] ?? '');
            $received = $receivedRaw !== '' ? gmdate('Y-m-d H:i:s', strtotime($receivedRaw) ?: time()) : null;
            $stmt->execute([
                $providerId,
                $recId,
                $phone !== '' ? $phone : null,
                (string)($r['from'] ?? $r['sender'] ?? $r['sender_id'] ?? '') ?: null,
                (string)($r['message'] ?? $r['body'] ?? '') ?: null,
                $received,
                (string)($r['status'] ?? $r['type'] ?? '') ?: null,
                json_encode($r),
            ]);
            if ($stmt->rowCount() > 0) {
                $result['stored']++;
            } else {
                $result['skipped']++;
            }
        }
        self::log("provider={$providerId} fetched={$result['fetched']} stored={$result['stored']} skipped={$result['skipped']}");
        return $result;
    }

    public static function syncAll(): array
    {
        $pdo = Database::getConnection();
        $total = ['fetched' => 0, 'stored' => 0, 'skipped' => 0];
        foreach ($pdo->query("SELECT id FROM providers WHERE status = 'active'")->fetchAll() as $p) {
            $r = self::syncProvider((int)$p['id']);
            foreach ($total as $k => $v) {
                $total[$k] += $r[$k];
            }
        }
        return $total;
    }

    private static function log(string $line): void
    {
        $dir = __DIR__ . '/../../storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/cdr_sync.log', '[' . gmdate('Y-m-d H:i:s') . '] ' . $line . "\n", FILE_APPEND);
    }
}
