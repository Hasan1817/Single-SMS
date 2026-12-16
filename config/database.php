<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

/**
 * SQLite database — no separate database setup, ever.
 *
 * The database is a single file (storage/database.sqlite) that the
 * system creates by itself on first start, together with all tables
 * from database/database.sql. There is no database server, name,
 * username or password to configure. Backing up = copying that one
 * file. The storage/ folder must be writable by the web server and
 * is blocked from direct web access by .htaccess.
 */
class Database
{
    /** Bump when database/database.sql gains tables/columns. */
    private const SCHEMA_VERSION = 8;

    private static ?PDO $instance = null;
    private static int $txDepth = 0;

    public static function dbPath(): string
    {
        return dirname(__DIR__) . '/storage/database.sqlite';
    }

    public static function getConnection(): PDO
    {
        if (self::$instance !== null) {
            try {
                self::$instance->query('SELECT 1');
                return self::$instance;
            } catch (PDOException $e) {
                self::$instance = null;
                self::$txDepth = 0;
            }
        }

        $dir = dirname(self::dbPath());
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        try {
            $pdo = new PDO('sqlite:' . self::dbPath(), null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            // WAL lets readers and one writer work at the same time;
            // busy_timeout makes a second writer wait instead of erroring.
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
            $pdo->exec('PRAGMA synchronous = NORMAL');
            self::ensureSchema($pdo);
        } catch (Throwable $e) {
            // Never leak file paths or internals to the client.
            error_log('Database setup failed: ' . $e->getMessage());
            http_response_code(500);
            exit('Database setup failed. Please make sure the storage folder is writable, then reload.');
        }

        self::$instance = $pdo;
        return self::$instance;
    }

    /**
     * Create the tables on first start and add any columns that a newer
     * version of the system needs. Runs only when the schema version
     * stored inside the database file is behind; data is always kept.
     */
    private static function ensureSchema(PDO $pdo): void
    {
        $version = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
        if ($version >= self::SCHEMA_VERSION) {
            return;
        }

        // Data safety: before ANY database update, keep an automatic
        // backup copy of the existing database (all users, balances and
        // income). The update itself only ADDS tables/columns — it
        // never deletes or rewrites existing data — and this backup is
        // the extra guarantee if anything ever goes wrong.
        if ($version > 0) {
            self::backupBeforeMigration($pdo, $version);
        }

        $sql = file_get_contents(dirname(__DIR__) . '/database/database.sql');
        if ($sql === false) {
            throw new RuntimeException('Database schema file not found.');
        }
        // Every statement is IF NOT EXISTS / INSERT OR IGNORE, so this is
        // safe on a brand-new file and on an existing database alike.
        $pdo->exec($sql);
        self::ensureColumns($pdo);
        if ($version < 2) {
            self::backfillDangerSms($pdo);
        }
        try {
            $pdo->exec("UPDATE smpp_accounts SET company_name = label WHERE company_name IS NULL OR company_name = ''");
        } catch (Throwable $e) {
        }
        $pdo->exec('PRAGMA user_version = ' . self::SCHEMA_VERSION);
    }

    /**
     * Copy the current database into storage/backups/ before a schema
     * update runs. Keeps the newest 10 backups. Never blocks the update
     * if the backup itself fails.
     */
    private static function backupBeforeMigration(PDO $pdo, int $fromVersion): void
    {
        try {
            $backupDir = dirname(self::dbPath()) . '/backups';
            if (!is_dir($backupDir)) {
                @mkdir($backupDir, 0775, true);
            }
            if (!is_dir($backupDir) || !is_writable($backupDir)) {
                return;
            }
            $name = 'database-v' . $fromVersion . '-to-v' . self::SCHEMA_VERSION
                . '-' . date('Ymd-His') . '.sqlite';
            $target = $backupDir . '/' . $name;
            $pdo->exec("VACUUM INTO " . $pdo->quote($target));
            // Keep only the newest 10 backups.
            $files = glob($backupDir . '/database-*.sqlite') ?: [];
            sort($files);
            while (count($files) > 10) {
                @unlink(array_shift($files));
            }
        } catch (Throwable $e) {
            error_log('Database backup before update failed: ' . $e->getMessage());
        }
    }

    /** Columns added after a table first shipped (older database files). */
    private static function ensureColumns(PDO $pdo): void
    {
        $wanted = [
            'admins' => [
                'theme_preference' => "TEXT NOT NULL DEFAULT 'light'",
                'username' => 'TEXT NULL DEFAULT NULL',
            ],
            'smpp_accounts' => [
                'company_name' => 'TEXT NULL DEFAULT NULL',
            ],
            'agents' => [
                'theme_preference' => "TEXT NOT NULL DEFAULT 'light'",
                'min_user_withdrawal' => 'NUMERIC NOT NULL DEFAULT 0',
                'is_deleted' => 'INTEGER NOT NULL DEFAULT 0',
            ],
            'users' => [
                'username' => 'TEXT NULL DEFAULT NULL',
                'password_hash' => 'TEXT NULL DEFAULT NULL',
                'login_key_fingerprint' => 'TEXT NULL DEFAULT NULL',
                'theme_preference' => "TEXT NOT NULL DEFAULT 'light'",
            ],
            'providers' => [
                'website' => 'TEXT NULL DEFAULT NULL',
                'contact_email' => 'TEXT NULL DEFAULT NULL',
                'integration_type' => "TEXT NOT NULL DEFAULT 'REST_API'",
                'connection_status' => "TEXT NOT NULL DEFAULT 'unknown'",
            ],
            'provider_credentials' => [
                'username' => 'TEXT NULL DEFAULT NULL',
                'system_id' => 'TEXT NULL DEFAULT NULL',
                'password_encrypted' => 'TEXT NULL DEFAULT NULL',
            ],
            'countries' => [
                'national_format' => 'TEXT NULL DEFAULT NULL',
            ],
            'numbers' => [
                'cli_range_id' => 'INTEGER NULL DEFAULT NULL',
                'last_used_at' => 'TEXT NULL DEFAULT NULL',
            ],
            'number_upload_batches' => [
                'cli_range_id' => 'INTEGER NULL DEFAULT NULL',
            ],
            'billing_events' => [
                'cli_range_id' => 'INTEGER NULL DEFAULT NULL',
                'currency_symbol' => 'TEXT NULL DEFAULT NULL',
            ],
            'payment_methods' => [
                'method_type' => "TEXT NOT NULL DEFAULT 'other'",
                'fields' => 'TEXT NULL DEFAULT NULL',
            ],
            'user_payment_accounts' => [
                'payment_details' => 'TEXT NULL DEFAULT NULL',
            ],
            'payment_requests' => [
                'payment_details' => 'TEXT NULL DEFAULT NULL',
            ],
            'agent_payment_requests' => [
                'payment_details' => 'TEXT NULL DEFAULT NULL',
            ],
            'sms_messages' => [
                'is_danger' => 'INTEGER NOT NULL DEFAULT 0',
                'danger_amount' => 'NUMERIC NULL DEFAULT NULL',
                'danger_currency' => 'TEXT NULL DEFAULT NULL',
                'smpp_account_id' => 'INTEGER NULL DEFAULT NULL',
            ],
        ];
        foreach ($wanted as $table => $columns) {
            foreach ($columns as $column => $definition) {
                if (!self::columnExists($pdo, $table, $column)) {
                    $pdo->exec("ALTER TABLE \"{$table}\" ADD COLUMN \"{$column}\" {$definition}");
                }
            }
        }
        // Unique indexes for columns that may have been added later.
        foreach ([
            'CREATE UNIQUE INDEX IF NOT EXISTS uq_users_username ON users (username)',
            'CREATE UNIQUE INDEX IF NOT EXISTS uq_users_login_fingerprint ON users (login_key_fingerprint)',
            'CREATE UNIQUE INDEX IF NOT EXISTS uq_admins_username ON admins (username)',
        ] as $indexSql) {
            try {
                $pdo->exec($indexSql);
            } catch (Throwable $e) {
                // Duplicate values from an older file: login still works
                // without the index; never block startup over it.
            }
        }
    }

    /**
     * One-time upgrade (schema v2): SMS that arrived on a number no user
     * had collected — or on an unknown number — become Danger SMS. When
     * the number is ours, the full provider rate is credited once to the
     * Admin/platform balance (financial_ledger), with no Agent/User share.
     */
    private static function backfillDangerSms(PDO $pdo): void
    {
        $rows = $pdo->query("
            SELECT s.id, s.number_id, o.provider_rate, r.currency_symbol
            FROM sms_messages s
            LEFT JOIN numbers n ON n.id = s.number_id
            LEFT JOIN operators o ON o.id = COALESCE(s.operator_id, n.operator_id)
            LEFT JOIN cli_ranges r ON r.id = n.cli_range_id
            WHERE s.attribution_status != 'matched' AND s.danger_amount IS NULL
        ")->fetchAll();
        $upd = $pdo->prepare(
            "UPDATE sms_messages SET is_danger = 1, danger_amount = ?, danger_currency = ? WHERE id = ?"
        );
        $led = $pdo->prepare(
            "INSERT INTO financial_ledger (account_type, account_id, entry_type, amount, reference_type, reference_id, description)
             VALUES ('platform', 0, 'credit', ?, 'danger_sms', ?, ?)"
        );
        foreach ($rows as $row) {
            if ($row['number_id'] !== null && $row['provider_rate'] !== null) {
                $amount = round((float)$row['provider_rate'], 6);
                $upd->execute([$amount, $row['currency_symbol'] ?: '$', $row['id']]);
                if ($amount > 0) {
                    $led->execute([$amount, $row['id'], "Danger SMS #{$row['id']} (Admin balance)"]);
                }
            } else {
                $upd->execute([0, null, $row['id']]);
            }
        }
    }

    public static function columnExists(PDO $pdo, string $table, string $column): bool
    {
        $rows = $pdo->query('PRAGMA table_info("' . str_replace('"', '', $table) . '")')->fetchAll();
        foreach ($rows as $row) {
            if (($row['name'] ?? '') === $column) {
                return true;
            }
        }
        return false;
    }

    /**
     * Write transaction. BEGIN IMMEDIATE takes SQLite's writer lock up
     * front, so two users claiming numbers at the same moment are
     * serialized and can never receive the same number (this replaces
     * MySQL's SELECT ... FOR UPDATE). Nesting is depth-counted: only
     * the outermost commit/rollback touches the database.
     */
    public static function beginImmediate(PDO $pdo): void
    {
        if (self::$txDepth === 0) {
            $pdo->exec('BEGIN IMMEDIATE');
        }
        self::$txDepth++;
    }

    public static function commitTx(PDO $pdo): void
    {
        if (self::$txDepth <= 0) {
            return;
        }
        self::$txDepth--;
        if (self::$txDepth === 0) {
            $pdo->exec('COMMIT');
        }
    }

    public static function rollBackTx(PDO $pdo): void
    {
        if (self::$txDepth <= 0) {
            return;
        }
        self::$txDepth = 0;
        try {
            $pdo->exec('ROLLBACK');
        } catch (Throwable $e) {
            // Already rolled back by SQLite itself; nothing to do.
        }
    }

    public static function inTx(): bool
    {
        return self::$txDepth > 0;
    }
}
