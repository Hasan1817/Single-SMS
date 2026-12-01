<?php
declare(strict_types=1);

class ProviderApiService
{
    private string $baseUrl;
    private string $apiKey;
    private bool $isAgentApi;
    private int $timeout = 6;
    private int $maxRetries = 2;

    public function __construct(string $baseUrl, string $apiKey)
    {
        $this->baseUrl    = rtrim($baseUrl, '/');
        $this->apiKey     = $apiKey;
        $this->isAgentApi = str_contains($this->baseUrl, 'agent-api');
    }

    public static function fromProviderId(int $providerId): ?self
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT p.api_base_url, pc.api_key_encrypted
            FROM providers p
            JOIN provider_credentials pc ON pc.provider_id = p.id
            WHERE p.id = ? AND p.status = 'active'
            LIMIT 1
        ");
        $stmt->execute([$providerId]);
        $row = $stmt->fetch();

        if (!$row) {
            return null;
        }

        $decryptedKey = Security::decrypt($row['api_key_encrypted']);
        return new self($row['api_base_url'], $decryptedKey);
    }

    public function getLatestOtp(string $number, ?string $since = null): array
    {
        $params = ['number' => ltrim($number, '+')];
        if ($since !== null) {
            $params['since'] = $since;
        }

        if ($this->isAgentApi) {
            $params['page']  = 1;
            $params['limit'] = 10;
            return $this->request('GET', '/otp', $params);
        }

        $params['number'] = $number;
        return $this->request('GET', '/sms/otp', $params);
    }

    public function getAllOtp(string $number, int $limit = 50): array
    {
        if ($this->isAgentApi) {
            return $this->request('GET', '/otp', [
                'number' => ltrim($number, '+'),
                'page'   => 1,
                'limit'  => min(max($limit, 1), 5000),
            ]);
        }

        $limit = min(max($limit, 1), 200);
        return $this->request('GET', '/sms/otp/all', [
            'number' => $number,
            'limit'  => $limit,
        ]);
    }

    public function getAssignedNumbers(int $page = 1, int $limit = 100): array
    {
        if ($this->isAgentApi) {
            return $this->request('GET', '/numbers', [
                'page'   => $page,
                'limit'  => min(max($limit, 1), 5000),
                'status' => 'assigned',
            ]);
        }

        return $this->request('GET', '/sms/numbers');
    }

    public function getCdr(array $filters = []): array
    {
        if ($this->isAgentApi) {
            return $this->request('GET', '/otp', array_merge(['page' => 1, 'limit' => 100], $filters));
        }

        $defaults = ['type' => 'received', 'per_page' => 100];
        return $this->request('GET', '/sms/cdr', array_merge($defaults, $filters));
    }

    public function getCdrStats(): array
    {
        if ($this->isAgentApi) {
            return $this->request('GET', '/stats');
        }

        return $this->request('GET', '/sms/cdr/stats');
    }

    public function getBalance(): array
    {
        return $this->request('GET', '/balance');
    }

    public function getCliRanges(): array
    {
        return $this->request('GET', '/cli-ranges');
    }

    public function testConnection(): array
    {
        $res = $this->getCdrStats();
        return [
            'connected' => $res['ok'],
            'http_code' => $res['http_code'],
            'message'   => $res['ok'] ? 'Connected successfully' : ($res['error'] ?? 'Connection failed'),
        ];
    }

    private function request(string $method, string $endpoint, array $query = [], ?array $body = null): array
    {
        $url = $this->baseUrl . $endpoint;
        if (!empty($query)) {
            $url .= '?' . http_build_query($query);
        }

        $authHeader = $this->isAgentApi
            ? 'x-api-key: ' . $this->apiKey
            : 'X-API-Token: ' . $this->apiKey;

        $headers = [
            'Accept: application/json',
            $authHeader,
        ];

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        $attempt = 0;
        $lastError = '';
        $httpCode = 0;

        while ($attempt <= $this->maxRetries) {
            $attempt++;
            $ch = curl_init();

            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);

            if (strtoupper($method) === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                if ($body !== null) {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
                }
            }

            $response = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr  = curl_error($ch);
            curl_close($ch);

            if ($response !== false && $httpCode >= 200 && $httpCode < 300) {
                $decoded = json_decode($response, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    return [
                        'ok'        => true,
                        'http_code' => $httpCode,
                        'data'      => $decoded,
                    ];
                }
                $lastError = 'Invalid JSON response from provider';
            } else {
                $lastError = $curlErr ?: "HTTP Error {$httpCode}";
            }

            if ($attempt <= $this->maxRetries) {
                // Exponential backoff between retries (0.2s, 0.4s, ...)
                usleep(200000 * (1 << ($attempt - 1)));
            }
        }

        $this->logError($endpoint, $httpCode, $lastError);

        return [
            'ok'        => false,
            'http_code' => $httpCode,
            'error'     => $lastError,
            'data'      => null,
        ];
    }

    private function logError(string $endpoint, int $code, string $message): void
    {
        $logDir = __DIR__ . '/../../storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $line = sprintf("[%s] API ERROR %s (HTTP %d): %s\n", gmdate('Y-m-d H:i:s'), $endpoint, $code, $message);
        @file_put_contents($logDir . '/provider_api.log', $line, FILE_APPEND);
    }
}