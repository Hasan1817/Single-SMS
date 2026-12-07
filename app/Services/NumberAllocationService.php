<?php
declare(strict_types=1);

class NumberAllocationService
{
    /** Seconds a user must wait after taking one number before taking the next. */
    public const CLAIM_COOLDOWN_SECONDS = 20;

    /**
     * Seconds left before this user may take another number (0 = may take now).
     * Measured from the user's most recent allocation.
     */
    public static function cooldownSeconds(int $userId): int
    {
        $pdo = Database::getConnection();
        try {
            $st = $pdo->prepare("SELECT TIMESTAMPDIFF(SECOND, MAX(allocated_at), NOW()) AS since_last FROM number_allocations WHERE user_id = ?");
            $st->execute([$userId]);
            $since = $st->fetchColumn();
            if ($since === false || $since === null) {
                return 0;
            }
            $wait = self::CLAIM_COOLDOWN_SECONDS - (int)$since;
            return $wait > 0 ? $wait : 0;
        } catch (Throwable $e) {
            return 0;
        }
    }

    /** Shared cooldown refusal for both allocate paths. */
    private static function cooldownRefusal(int $userId): ?array
    {
        $wait = self::cooldownSeconds($userId);
        if ($wait <= 0) {
            return null;
        }
        return ['ok' => false, 'message' => "Please wait {$wait} second(s) before taking another number.", 'wait_seconds' => $wait];
    }

    /**
     * ইউজারের জন্য ১টি Available নম্বর ২৪ ঘণ্টার জন্য Allocate করা
     */
    public static function allocateNumber(int $userId, int $agentId, int $countryId, int $operatorId, string $format = 'national'): array
    {
        $pdo = Database::getConnection();
        $format = ($format === 'remove_plus') ? 'remove_plus' : 'national';

        // প্রথমে মেয়াদোত্তীর্ণ নম্বরগুলো রিলিজ করে নেওয়া
        self::releaseExpiredAllocations();

        if ($refusal = self::cooldownRefusal($userId)) {
            return $refusal;
        }

        try {
            $pdo->beginTransaction();

            // ইউজার অ্যাক্টিভ আছে কিনা যাচাই
            $uStmt = $pdo->prepare("SELECT status FROM users WHERE id = ? LIMIT 1");
            $uStmt->execute([$userId]);
            $uRow = $uStmt->fetch();
            if (!$uRow || $uRow['status'] !== 'active') {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Your account is not active.'];
            }

            // অপারেটর ও দেশ অ্যাক্টিভ আছে কিনা যাচাই
            $opStmt = $pdo->prepare("
                SELECT o.id FROM operators o
                JOIN countries c ON c.id = o.country_id
                WHERE o.id = ? AND o.country_id = ? AND o.status = 'active' AND c.status = 'active'
                LIMIT 1
            ");
            $opStmt->execute([$operatorId, $countryId]);
            if (!$opStmt->fetch()) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Selected country or operator is unavailable.'];
            }

            // Atomic Row Lock (FOR UPDATE) দিয়ে ১টি Available নম্বর নেওয়া
            $numStmt = $pdo->prepare("
                SELECT id, phone_number, local_number
                FROM numbers
                WHERE country_id = ? AND operator_id = ? AND status = 'available'
                ORDER BY updated_at ASC, id ASC
                LIMIT 1
                FOR UPDATE
            ");
            $numStmt->execute([$countryId, $operatorId]);
            $number = $numStmt->fetch();

            if (!$number) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'No Available Number'];
            }

            // নম্বরের স্ট্যাটাস allocated করা
            $pdo->prepare("UPDATE numbers SET status = 'allocated', updated_at = NOW() WHERE id = ?")
                ->execute([$number['id']]);

            // ২৪ ঘণ্টার রিজার্ভেশন তৈরি
            $allocStmt = $pdo->prepare("
                INSERT INTO number_allocations (number_id, user_id, agent_id, number_format, allocated_at, expires_at, status)
                VALUES (?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 24 HOUR), 'active')
            ");
            $allocStmt->execute([$number['id'], $userId, $agentId, $format]);
            $allocId = (int)$pdo->lastInsertId();

            $pdo->commit();

            return [
                'ok'            => true,
                'allocation_id' => $allocId,
                'phone_number'  => $number['phone_number'],
                'local_number'  => $number['local_number'],
                'display'       => $format === 'remove_plus' ? $number['local_number'] : $number['phone_number'],
                'message'       => 'Number Allocated',
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'message' => 'Allocation error. Please try again.'];
        }
    }

    /**
     * Allocate ONE available number from a CLI Range for 24 hours.
     * Numbers are one-time use: once taken by a user, a number is never
     * given to anyone else again (it becomes 'used' when the reservation
     * ends). Numbers added under the range match by cli_range_id; older
     * numbers without a range match by the range prefix.
     */
    public static function allocateNumberByRange(int $userId, int $agentId, int $rangeId, string $format = 'national'): array
    {
        $pdo = Database::getConnection();
        $format = ($format === 'remove_plus') ? 'remove_plus' : 'national';

        self::releaseExpiredAllocations();

        if ($refusal = self::cooldownRefusal($userId)) {
            return $refusal;
        }

        try {
            $pdo->beginTransaction();

            $uStmt = $pdo->prepare("SELECT status FROM users WHERE id = ? LIMIT 1");
            $uStmt->execute([$userId]);
            $uRow = $uStmt->fetch();
            if (!$uRow || $uRow['status'] !== 'active') {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Your account is not active.'];
            }

            $rStmt = $pdo->prepare("
                SELECT r.id, r.country_id, r.prefix
                FROM cli_ranges r
                JOIN countries c ON c.id = r.country_id
                WHERE r.id = ? AND r.status = 'active' AND c.status = 'active'
                LIMIT 1
            ");
            $rStmt->execute([$rangeId]);
            $range = $rStmt->fetch();
            if (!$range) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Selected CLI Range is unavailable.'];
            }

            $hasRangeCol = (bool)$pdo->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'numbers' AND COLUMN_NAME = 'cli_range_id'"
            )->fetchColumn();

            if ($hasRangeCol) {
                $numStmt = $pdo->prepare("
                    SELECT id, phone_number, local_number, cli_range_id
                    FROM numbers
                    WHERE country_id = ? AND status = 'available'
                      AND (cli_range_id = ? OR (cli_range_id IS NULL AND REPLACE(REPLACE(phone_number, '+', ''), ' ', '') LIKE CONCAT(?, '%')))
                    ORDER BY updated_at ASC, id ASC
                    LIMIT 1
                    FOR UPDATE
                ");
                $numStmt->execute([(int)$range['country_id'], $rangeId, (string)$range['prefix']]);
            } else {
                $numStmt = $pdo->prepare("
                    SELECT id, phone_number, local_number
                    FROM numbers
                    WHERE country_id = ? AND status = 'available'
                      AND REPLACE(REPLACE(phone_number, '+', ''), ' ', '') LIKE CONCAT(?, '%')
                    ORDER BY updated_at ASC, id ASC
                    LIMIT 1
                    FOR UPDATE
                ");
                $numStmt->execute([(int)$range['country_id'], (string)$range['prefix']]);
            }
            $number = $numStmt->fetch();

            if (!$number) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'No Available Number'];
            }

            if ($hasRangeCol && empty($number['cli_range_id'])) {
                $pdo->prepare("UPDATE numbers SET status = 'allocated', cli_range_id = ?, updated_at = NOW() WHERE id = ?")
                    ->execute([$rangeId, $number['id']]);
            } else {
                $pdo->prepare("UPDATE numbers SET status = 'allocated', updated_at = NOW() WHERE id = ?")
                    ->execute([$number['id']]);
            }

            $allocStmt = $pdo->prepare("
                INSERT INTO number_allocations (number_id, user_id, agent_id, number_format, allocated_at, expires_at, status)
                VALUES (?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 24 HOUR), 'active')
            ");
            $allocStmt->execute([$number['id'], $userId, $agentId, $format]);
            $allocId = (int)$pdo->lastInsertId();

            $pdo->commit();

            return [
                'ok'            => true,
                'allocation_id' => $allocId,
                'phone_number'  => $number['phone_number'],
                'local_number'  => $number['local_number'],
                'display'       => $format === 'remove_plus' ? $number['local_number'] : $number['phone_number'],
                'message'       => 'Number Allocated',
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'message' => 'Allocation error. Please try again.'];
        }
    }

    /**
     * ২৪ ঘণ্টা পূর্ণ হলে Allocation Expire করা। নম্বর একবারের জন্য ব্যবহারযোগ্য:
     * মেয়াদ শেষে নম্বর 'used' হয়ে যাবে — দ্বিতীয়বার আর কাউকে দেওয়া হবে না
     * (পুরোনো Allocation History অক্ষত থাকবে)
     */
    public static function releaseExpiredAllocations(): int
    {
        $pdo = Database::getConnection();
        try {
            $pdo->beginTransaction();

            $expired = $pdo->query("
                SELECT id, number_id FROM number_allocations
                WHERE status = 'active' AND expires_at <= NOW()
                FOR UPDATE
            ")->fetchAll();

            if (empty($expired)) {
                $pdo->commit();
                return 0;
            }

            $allocIds = array_column($expired, 'id');
            $numIds   = array_column($expired, 'number_id');

            $inAlloc = implode(',', array_fill(0, count($allocIds), '?'));
            $pdo->prepare("UPDATE number_allocations SET status = 'expired', released_at = NOW() WHERE id IN ({$inAlloc})")
                ->execute($allocIds);

            $inNum = implode(',', array_fill(0, count($numIds), '?'));
            // One-time use: the number is finished forever, never re-allocated.
            $pdo->prepare("UPDATE numbers SET status = 'used', updated_at = NOW() WHERE id IN ({$inNum}) AND status = 'allocated'")
                ->execute($numIds);

            $pdo->commit();
            return count($expired);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return 0;
        }
    }
}