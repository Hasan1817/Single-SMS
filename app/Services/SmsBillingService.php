<?php
declare(strict_types=1);

class SmsBillingService
{
    public static function billSms(int $smsMessageId): bool
    {
        $pdo = Database::getConnection();

        try {
            $pdo->beginTransaction();

            // SMS এবং সংশ্লিষ্ট রেট লোড করা
            $stmt = $pdo->prepare("
                SELECT s.id, s.provider_id, s.operator_id, s.number_id, s.user_id, s.agent_id, s.is_billed,
                       o.provider_rate, o.agent_rate, u.otp_rate AS user_rate
                FROM sms_messages s
                JOIN operators o ON o.id = s.operator_id
                JOIN users u ON u.id = s.user_id
                WHERE s.id = ? AND s.attribution_status = 'matched'
                LIMIT 1
                FOR UPDATE
            ");
            $stmt->execute([$smsMessageId]);
            $row = $stmt->fetch();

            if (!$row || (int)$row['is_billed'] === 1) {
                $pdo->rollBack();
                return false;
            }

            $providerRate   = round((float)$row['provider_rate'], 6);
            $agentRate      = round((float)$row['agent_rate'], 6);
            $userRate       = min(round((float)$row['user_rate'], 6), $agentRate);
            $platformMargin = round($providerRate - $agentRate, 6);
            $agentMargin    = round($agentRate - $userRate, 6);

            // ১. Billing Event (Unique প্রতি SMS)
            $bStmt = $pdo->prepare("
                INSERT INTO billing_events
                  (sms_message_id, provider_id, operator_id, number_id, user_id, agent_id,
                   provider_rate, agent_rate, user_rate, platform_margin, agent_margin)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $bStmt->execute([
                $row['id'], $row['provider_id'], $row['operator_id'], $row['number_id'],
                $row['user_id'], $row['agent_id'],
                $providerRate, $agentRate, $userRate, $platformMargin, $agentMargin
            ]);
            $billingId = (int)$pdo->lastInsertId();

            // ২. Immutable Financial Ledger (Platform, Agent, User)
            $ledgerStmt = $pdo->prepare("
                INSERT INTO financial_ledger (account_type, account_id, entry_type, amount, reference_type, reference_id, description)
                VALUES (?, ?, 'credit', ?, 'sms_billing', ?, ?)
            ");
            $ledgerStmt->execute(['platform', 0, $platformMargin, $billingId, "Platform margin for SMS #{$row['id']}"]);
            $ledgerStmt->execute(['agent', $row['agent_id'], $agentMargin, $billingId, "Agent margin for SMS #{$row['id']}"]);
            $ledgerStmt->execute(['user', $row['user_id'], $userRate, $billingId, "OTP earning for SMS #{$row['id']}"]);

            // ৩. User Balance আপডেট
            $pdo->prepare("
                INSERT INTO user_balances (user_id, total_earned, available_balance)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE
                  total_earned = total_earned + VALUES(total_earned),
                  available_balance = available_balance + VALUES(available_balance)
            ")->execute([$row['user_id'], $userRate, $userRate]);

            // ৪. SMS-কে Billed মার্ক করা
            $pdo->prepare("UPDATE sms_messages SET is_billed = 1 WHERE id = ?")->execute([$row['id']]);

            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return false;
        }
    }
}