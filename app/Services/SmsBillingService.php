<?php
declare(strict_types=1);

class SmsBillingService
{
    public static function billSms(int $smsMessageId): bool
    {
        $pdo = Database::getConnection();

        try {
            Database::beginImmediate($pdo);

            // CLI Range columns are part of the schema; the check keeps
            // billing working even on a very old database file.
            $hasRangeCols = Database::columnExists($pdo, 'billing_events', 'cli_range_id');
            $numberRangeSelect = $hasRangeCols ? ", n.cli_range_id AS number_range_id" : ", NULL AS number_range_id";

            // SMS এবং সংশ্লিষ্ট রেট লোড করা
            $stmt = $pdo->prepare("
                SELECT s.id, s.provider_id, s.operator_id, s.number_id, s.user_id, s.agent_id, s.is_billed, s.smpp_account_id,
                       o.provider_rate, o.agent_rate, u.otp_rate AS user_rate,
                       n.phone_number, n.country_id AS number_country_id{$numberRangeSelect}
                FROM sms_messages s
                JOIN operators o ON o.id = s.operator_id
                JOIN users u ON u.id = s.user_id
                JOIN numbers n ON n.id = s.number_id
                WHERE s.id = ? AND s.attribution_status = 'matched'
                LIMIT 1
            ");
            $stmt->execute([$smsMessageId]);
            $row = $stmt->fetch();

            if (!$row || (int)$row['is_billed'] === 1) {
                Database::rollBackTx($pdo);
                return false;
            }

            $providerRate   = round((float)$row['provider_rate'], 6);
            $agentRate      = round((float)$row['agent_rate'], 6);
            $userRate       = round((float)$row['user_rate'], 6);
            $cliRangeId     = null;
            $currencySymbol = null;

            // CLI Range pricing: when the number falls inside an active CLI
            // Range, the Agent is paid the range's agent_rate and the User
            // is paid the rate that Agent set for this range
            // (agent_range_rates). The range the Admin assigned to the
            // number (numbers.cli_range_id) wins; otherwise the longest
            // prefix match applies. Without a matching range (or on an
            // older database without the tables) the operator/user rates
            // above apply unchanged.
            if ($hasRangeCols) {
                try {
                    $range = null;
                    if (!empty($row['number_range_id'])) {
                        $rStmt = $pdo->prepare("
                            SELECT id, agent_rate, currency_symbol
                            FROM cli_ranges
                            WHERE id = ? AND status = 'active'
                            LIMIT 1
                        ");
                        $rStmt->execute([(int)$row['number_range_id']]);
                        $range = $rStmt->fetch() ?: null;
                    }
                    if (!$range) {
                        $digits = preg_replace('/\D+/', '', (string)$row['phone_number']);
                        $rStmt = $pdo->prepare("
                            SELECT id, agent_rate, currency_symbol
                            FROM cli_ranges
                            WHERE status = 'active' AND ? LIKE prefix || '%'
                            ORDER BY (country_id = ?) DESC, LENGTH(prefix) DESC
                            LIMIT 1
                        ");
                        $rStmt->execute([$digits, (int)$row['number_country_id']]);
                        $range = $rStmt->fetch() ?: null;
                    }
                    if ($range) {
                        $cliRangeId     = (int)$range['id'];
                        $currencySymbol = (string)$range['currency_symbol'];
                        $agentRate      = round((float)$range['agent_rate'], 6);
                        $uStmt = $pdo->prepare(
                            "SELECT user_rate FROM agent_range_rates WHERE agent_id = ? AND cli_range_id = ? LIMIT 1"
                        );
                        $uStmt->execute([(int)$row['agent_id'], $cliRangeId]);
                        $rangeUserRate = $uStmt->fetchColumn();
                        if ($rangeUserRate !== false) {
                            $userRate = round((float)$rangeUserRate, 6);
                        }
                    }
                } catch (Throwable $e) {
                    $cliRangeId = null;
                    $currencySymbol = null;
                }
            }

            // Main rate from the SMPP operator: when the Admin set a
            // per-SMS rate for this operator + CLI Range (SMPP page),
            // that is what the operator pays us for this SMS.
            if (!empty($row['smpp_account_id']) && $cliRangeId !== null) {
                try {
                    $opStmt = $pdo->prepare(
                        "SELECT rate FROM smpp_range_rates WHERE smpp_account_id = ? AND cli_range_id = ? LIMIT 1"
                    );
                    $opStmt->execute([(int)$row['smpp_account_id'], $cliRangeId]);
                    $opRate = $opStmt->fetchColumn();
                    if ($opRate !== false) {
                        $providerRate = round((float)$opRate, 6);
                    }
                } catch (Throwable $e) {
                }
            }

            $userRate       = min($userRate, $agentRate);
            $platformMargin = round($providerRate - $agentRate, 6);
            $agentMargin    = round($agentRate - $userRate, 6);

            // ১. Billing Event (Unique প্রতি SMS)
            if ($hasRangeCols) {
                $bStmt = $pdo->prepare("
                    INSERT INTO billing_events
                      (sms_message_id, provider_id, operator_id, number_id, user_id, agent_id,
                       provider_rate, agent_rate, user_rate, platform_margin, agent_margin,
                       cli_range_id, currency_symbol)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $bStmt->execute([
                    $row['id'], $row['provider_id'], $row['operator_id'], $row['number_id'],
                    $row['user_id'], $row['agent_id'],
                    $providerRate, $agentRate, $userRate, $platformMargin, $agentMargin,
                    $cliRangeId, $currencySymbol
                ]);
            } else {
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
            }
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
                ON CONFLICT(user_id) DO UPDATE SET
                  total_earned = total_earned + excluded.total_earned,
                  available_balance = available_balance + excluded.available_balance
            ")->execute([$row['user_id'], $userRate, $userRate]);

            // ৪. SMS-কে Billed মার্ক করা
            $pdo->prepare("UPDATE sms_messages SET is_billed = 1 WHERE id = ?")->execute([$row['id']]);

            Database::commitTx($pdo);
            return true;
        } catch (Throwable $e) {
            if (Database::inTx()) {
                Database::rollBackTx($pdo);
            }
            return false;
        }
    }

    /**
     * Danger SMS billing.
     *
     * An SMS that arrives on a number no user had collected (it was still
     * in the Admin's stock, or its reservation had already ended), or on
     * an unknown number, never goes to a User or Agent account. It is
     * marked as Danger SMS for the Admin Danger section, and when the
     * number is ours the full provider rate is credited to the
     * Admin/platform balance only — no Agent or User share.
     */
    public static function billDangerSms(int $smsMessageId): bool
    {
        $pdo = Database::getConnection();

        try {
            Database::beginImmediate($pdo);

            $stmt = $pdo->prepare("
                SELECT s.id, s.number_id, s.attribution_status, s.danger_amount, s.smpp_account_id,
                       o.provider_rate, r.id AS range_id, r.currency_symbol
                FROM sms_messages s
                LEFT JOIN numbers n ON n.id = s.number_id
                LEFT JOIN operators o ON o.id = COALESCE(s.operator_id, n.operator_id)
                LEFT JOIN cli_ranges r ON r.id = n.cli_range_id
                WHERE s.id = ?
                LIMIT 1
            ");
            $stmt->execute([$smsMessageId]);
            $row = $stmt->fetch();

            if (!$row || $row['attribution_status'] === 'matched' || $row['danger_amount'] !== null) {
                Database::rollBackTx($pdo);
                return false;
            }

            if ($row['number_id'] !== null && $row['provider_rate'] !== null) {
                $amount = round((float)$row['provider_rate'], 6);
                if (!empty($row['smpp_account_id']) && !empty($row['range_id'])) {
                    try {
                        $opStmt = $pdo->prepare(
                            "SELECT rate FROM smpp_range_rates WHERE smpp_account_id = ? AND cli_range_id = ? LIMIT 1"
                        );
                        $opStmt->execute([(int)$row['smpp_account_id'], (int)$row['range_id']]);
                        $opRate = $opStmt->fetchColumn();
                        if ($opRate !== false) {
                            $amount = round((float)$opRate, 6);
                        }
                    } catch (Throwable $e) {
                    }
                }
                $currency = $row['currency_symbol'] ?: '$';
                $pdo->prepare(
                    "UPDATE sms_messages SET is_danger = 1, danger_amount = ?, danger_currency = ? WHERE id = ?"
                )->execute([$amount, $currency, $row['id']]);
                if ($amount > 0) {
                    $pdo->prepare(
                        "INSERT INTO financial_ledger (account_type, account_id, entry_type, amount, reference_type, reference_id, description)
                         VALUES ('platform', 0, 'credit', ?, 'danger_sms', ?, ?)"
                    )->execute([$amount, $row['id'], "Danger SMS #{$row['id']} (Admin balance)"]);
                }
            } else {
                // Unknown number: visible in the Danger section, no balance.
                $pdo->prepare(
                    "UPDATE sms_messages SET is_danger = 1, danger_amount = 0, danger_currency = NULL WHERE id = ?"
                )->execute([$row['id']]);
            }

            Database::commitTx($pdo);
            return true;
        } catch (Throwable $e) {
            if (Database::inTx()) {
                Database::rollBackTx($pdo);
            }
            return false;
        }
    }
}