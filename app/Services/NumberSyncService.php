<?php
declare(strict_types=1);

class NumberSyncService
{
    public static function syncProvider(int $providerId): array
    {
        $result = ['fetched' => 0, 'imported' => 0, 'skipped' => 0];
        $api = ProviderApiService::fromProviderId($providerId);
        if (!$api) {
            self::log("provider={$providerId} no api");
            return $result;
        }
        $pdo = Database::getConnection();
        $operators = $pdo->prepare("SELECT id, country_id FROM operators WHERE provider_id = ? AND status = 'active'");
        $operators->execute([$providerId]);
        $ops = $operators->fetchAll();
        if (count($ops) !== 1) {
            self::log("provider={$providerId} operator mapping ambiguous count=" . count($ops));
            return $result;
        }
        $op = $ops[0];
        $country = $pdo->prepare("SELECT calling_code FROM countries WHERE id = ?");
        $country->execute([$op['country_id']]);
        $codeClean = ltrim((string)$country->fetchColumn(), '+');

        $page = 1;
        do {
            $res = $api->getAssignedNumbers($page, 500);
            if (!$res['ok'] || empty($res['data'])) {
                break;
            }
            $list = $res['data']['numbers'] ?? $res['data']['data'] ?? $res['data']['items'] ?? (is_array($res['data']) ? $res['data'] : []);
            if (!is_array($list) || $list === []) {
                break;
            }
            $stmt = $pdo->prepare("INSERT OR IGNORE INTO numbers (provider_id, country_id, operator_id, phone_number, local_number, status) VALUES (?, ?, ?, ?, ?, 'available')");
            foreach ($list as $item) {
                $raw = is_array($item) ? (string)($item['number'] ?? $item['phone_number'] ?? $item['msisdn'] ?? '') : (string)$item;
                $raw = preg_replace('/[^0-9+]/', '', trim($raw));
                if (strlen($raw) < 7) {
                    $result['skipped']++;
                    continue;
                }
                $result['fetched']++;
                $intl = str_starts_with($raw, '+') ? $raw : '+' . $raw;
                $digits = ltrim($intl, '+');
                $local = ($codeClean !== '' && str_starts_with($digits, $codeClean)) ? substr($digits, strlen($codeClean)) : $digits;
                $stmt->execute([$providerId, $op['country_id'], $op['id'], $intl, $local]);
                if ($stmt->rowCount() > 0) {
                    $result['imported']++;
                } else {
                    $result['skipped']++;
                }
            }
            $page++;
        } while ($page <= 20 && count($list) >= 500);
        self::log("provider={$providerId} fetched={$result['fetched']} imported={$result['imported']} skipped={$result['skipped']}");
        return $result;
    }

    public static function syncAll(): array
    {
        $pdo = Database::getConnection();
        $total = ['fetched' => 0, 'imported' => 0, 'skipped' => 0];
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
        @file_put_contents($dir . '/number_sync.log', '[' . gmdate('Y-m-d H:i:s') . '] ' . $line . "\n", FILE_APPEND);
    }
}
