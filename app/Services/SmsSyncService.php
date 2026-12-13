<?php
declare(strict_types=1);

class SmsSyncService
{
    /**
     * নির্দিষ্ট নম্বরের জন্য Provider API থেকে SMS সিঙ্ক করা
     */
    public static function syncForNumber(int $providerId, string $phoneNumber): int
    {
        $api = ProviderApiService::fromProviderId($providerId);
        if (!$api) return 0;

        $res = $api->getAllOtp($phoneNumber, 30);
        if (!$res['ok'] || empty($res['data'])) {
            return 0;
        }

        // Provider response কাঠামো অনুযায়ী মেসেজ লিস্ট বের করা
        $messages = $res['data']['messages'] ?? $res['data']['data'] ?? (isset($res['data']['message']) ? [$res['data']] : []);
        if (!is_array($messages)) return 0;

        $savedCount = 0;
        foreach ($messages as $m) {
            if (empty($m['message']) && empty($m['body'])) continue;
            $body = (string)($m['message'] ?? $m['body']);
            $sender = (string)($m['from'] ?? $m['sender'] ?? 'SMS');
            $receivedRaw = (string)($m['received_at'] ?? $m['created_at'] ?? gmdate('Y-m-d H:i:s'));
            $receivedTs = gmdate('Y-m-d H:i:s', strtotime($receivedRaw) ?: time());
            $extId = isset($m['id']) ? (string)$m['id'] : null;

            if (self::ingestMessage($providerId, $phoneNumber, $sender, $body, $receivedTs, $extId)) {
                $savedCount++;
            }
        }
        return $savedCount;
    }

    /**
     * ইনকামিং SMS ডাটাবেজে সেভ, OTP এক্সট্র্যাক্ট, Attribution ও Billing
     */
    public static function ingestMessage(
        int $providerId,
        string $phoneNumber,
        string $senderId,
        string $body,
        string $receivedAtUtc,
        ?string $providerMsgId = null,
        ?int $smppAccountId = null
    ): bool {
        $pdo = Database::getConnection();
        $cleanNum = str_starts_with($phoneNumber, '+') ? $phoneNumber : '+' . ltrim($phoneNumber, '+');

        // Duplicate Prevention Hash
        $hash = hash('sha256', "{$providerId}|{$cleanNum}|{$senderId}|{$body}|{$receivedAtUtc}");

        $check = $pdo->prepare("SELECT id FROM sms_messages WHERE message_hash = ? LIMIT 1");
        $check->execute([$hash]);
        if ($check->fetch()) {
            return false; // ডুপ্লিকেট SMS
        }

        // নম্বরটি ইনভেন্টরিতে খোঁজা
        $nStmt = $pdo->prepare("SELECT id, country_id, operator_id FROM numbers WHERE phone_number = ? LIMIT 1");
        $nStmt->execute([$cleanNum]);
        $num = $nStmt->fetch();

        $allocation = null;
        $status = 'unmatched';

        if ($num) {
            // received_at অনুযায়ী সঠিক Allocation Period খোঁজা (Late SMS Handling)
            $aStmt = $pdo->prepare("
                SELECT id, user_id, agent_id
                FROM number_allocations
                WHERE number_id = ?
                  AND allocated_at <= ?
                  AND COALESCE(released_at, expires_at) >= ?
                ORDER BY allocated_at DESC
                LIMIT 1
            ");
            $aStmt->execute([$num['id'], $receivedAtUtc, $receivedAtUtc]);
            $allocation = $aStmt->fetch();
            $status = $allocation ? 'matched' : 'quarantined';
        }

        $otp = self::extractOtp($body);

        $ins = $pdo->prepare("
            INSERT INTO sms_messages
              (provider_id, provider_message_id, message_hash, number_id, allocation_id, user_id, agent_id,
               country_id, operator_id, phone_number, sender_id, message_body, extracted_otp, received_at, attribution_status, smpp_account_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute([
            $providerId,
            $providerMsgId,
            $hash,
            $num['id'] ?? null,
            $allocation['id'] ?? null,
            $allocation['user_id'] ?? null,
            $allocation['agent_id'] ?? null,
            $num['country_id'] ?? null,
            $num['operator_id'] ?? null,
            $cleanNum,
            $senderId,
            $body,
            $otp,
            $receivedAtUtc,
            $status,
            $smppAccountId
        ]);

        $smsId = (int)$pdo->lastInsertId();

        // Matched হলে সাথে সাথে Billing ট্রিগার করা।
        // User সংগ্রহ করেনি এমন নম্বরে (বা অজানা নম্বরে) SMS এলে সেটা
        // Danger SMS — শুধু Admin Danger সেকশনে দেখাবে, ব্যালেন্স শুধু Admin-এর।
        if ($status === 'matched') {
            SmsBillingService::billSms($smsId);
        } else {
            SmsBillingService::billDangerSms($smsId);
        }

        return true;
    }

    /**
     * SMS Body থেকে ৪–৮ ডিজিটের OTP কোড বের করা
     */
    public static function extractOtp(string $body): ?string
    {
        if (preg_match('/\b(\d{4,8})\b/', $body, $m)) {
            return $m[1];
        }
        return null;
    }
}