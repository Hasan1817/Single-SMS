<?php
declare(strict_types=1);

/**
 * First-run setup.
 *
 * Runs only while the project has no .env file. Lets the owner set the
 * database name (and host / username / password) himself in the browser,
 * creates the database if it does not exist, imports the single database
 * file (database/database.sql), creates the first Super Admin, and writes
 * the .env file. Once .env exists, setup is locked and never runs again.
 * The manual path (create .env by hand + import the SQL file in phpMyAdmin)
 * keeps working exactly as before.
 */
class SetupController
{
    public static function isInstalled(): bool
    {
        return is_file(dirname(__DIR__, 2) . '/.env');
    }

    public static function detectAdminSegment(): ?string
    {
        $matches = glob(dirname(__DIR__, 2) . '/admin/*/file/login.php') ?: [];
        if (count($matches) !== 1) {
            return null;
        }
        return basename(dirname(dirname($matches[0])));
    }

    /**
     * Import a .sql file through PDO, honouring DELIMITER directives
     * (needed for the stored procedures in database.sql).
     */
    public static function importSqlFile(PDO $pdo, string $path): void
    {
        $sql = file_get_contents($path);
        if ($sql === false) {
            throw new RuntimeException('Database file not found.');
        }
        $delimiter = ';';
        $buffer = '';
        foreach (preg_split('/\r\n|\r|\n/', $sql) as $line) {
            $trimmed = trim($line);
            if (preg_match('/^DELIMITER\s+(\S+)$/i', $trimmed, $m)) {
                $delimiter = $m[1];
                continue;
            }
            $buffer .= $line . "\n";
            $rtrimmed = rtrim($buffer);
            if ($rtrimmed !== '' && str_ends_with($rtrimmed, $delimiter)) {
                $statement = trim(substr($rtrimmed, 0, -strlen($delimiter)));
                $buffer = '';
                if ($statement !== '') {
                    $pdo->exec($statement);
                }
            }
        }
        $rest = trim($buffer);
        if ($rest !== '') {
            $pdo->exec($rest);
        }
    }

    public static function run(): array
    {
        if (self::isInstalled()) {
            return ['ok' => false, 'message' => 'Setup is already completed.'];
        }
        if (!Security::verifyCsrf($_POST['_csrf'] ?? '')) {
            return ['ok' => false, 'message' => 'Invalid security token. Refresh the page and try again.'];
        }

        $host      = trim((string)($_POST['db_host'] ?? '127.0.0.1'));
        $port      = trim((string)($_POST['db_port'] ?? '3306'));
        $dbName    = trim((string)($_POST['db_name'] ?? ''));
        $dbUser    = trim((string)($_POST['db_user'] ?? ''));
        $dbPass    = (string)($_POST['db_pass'] ?? '');
        $appEnv    = (($_POST['app_env'] ?? 'development') === 'production') ? 'production' : 'development';
        $adminName = trim((string)($_POST['admin_name'] ?? 'Super Admin'));
        $adminEmail = strtolower(trim((string)($_POST['admin_email'] ?? '')));
        $adminPass = (string)($_POST['admin_pass'] ?? '');

        foreach ([$host, $port, $dbName, $dbUser, $dbPass, $adminName, $adminEmail, $adminPass] as $value) {
            if (str_contains($value, "\n") || str_contains($value, "\r")) {
                return ['ok' => false, 'message' => 'Invalid input. Please check the form and try again.'];
            }
        }
        if ($host === '' || $dbUser === '') {
            return ['ok' => false, 'message' => 'Database host and username are required.'];
        }
        if (!ctype_digit($port) || (int)$port < 1 || (int)$port > 65535) {
            return ['ok' => false, 'message' => 'Database port must be a number between 1 and 65535.'];
        }
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $dbName)) {
            return ['ok' => false, 'message' => 'Database name can use only letters, numbers and underscore (no spaces or dashes).'];
        }
        if ($adminName === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Please enter a valid Super Admin name and email.'];
        }
        if (strlen($adminPass) < 8) {
            return ['ok' => false, 'message' => 'Super Admin password must be at least 8 characters.'];
        }

        $segment = self::detectAdminSegment();
        if ($segment === null) {
            return ['ok' => false, 'message' => 'Admin folder not found. Please re-upload the complete project files.'];
        }

        try {
            $pdo = new PDO(
                "mysql:host={$host};port={$port};charset=utf8mb4",
                $dbUser,
                $dbPass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `{$dbName}`");

            self::importSqlFile($pdo, dirname(__DIR__, 2) . '/database/database.sql');

            $existing = (int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn();
            if ($existing === 0) {
                $pdo->prepare("INSERT INTO admins (name, email, password_hash, status) VALUES (?, ?, ?, 'active')")
                    ->execute([$adminName, $adminEmail, password_hash($adminPass, PASSWORD_BCRYPT)]);
            }

            $envLines = [
                'APP_NAME=SMS MONSTER',
                'APP_ENV=' . $appEnv,
                'APP_ENC_KEY=' . bin2hex(random_bytes(16)),
                'ADMIN_SECRET_PATH=admin/' . $segment,
                'DB_HOST=' . $host,
                'DB_PORT=' . $port,
                'DB_DATABASE=' . $dbName,
                'DB_USERNAME=' . $dbUser,
                'DB_PASSWORD=' . $dbPass,
                'WEBHOOK_SECRET=' . bin2hex(random_bytes(16)),
                'PROVIDER_API_BASE_URL=',
                'PROVIDER_API_KEY=',
                'PROVIDER_API_TIMEOUT=10',
                'PROVIDER_API_MAX_RETRIES=2',
            ];
            $written = file_put_contents(
                dirname(__DIR__, 2) . '/.env',
                implode("\n", $envLines) . "\n",
                LOCK_EX
            );
            if ($written === false) {
                return ['ok' => false, 'message' => 'Database is ready, but the .env file could not be written. Please make the project folder writable and run setup again.'];
            }

            return [
                'ok' => true,
                'message' => 'Setup completed successfully.',
                'admin_path' => 'admin/' . $segment,
                'admin_kept' => $existing > 0,
            ];
        } catch (Throwable $e) {
            error_log('Setup failed: ' . $e->getMessage());
            $hint = 'Please check the database host, name, username and password, then try again.';
            if ($e instanceof PDOException) {
                $driverCode = (int)($e->errorInfo[1] ?? 0);
                if ($driverCode === 1045) {
                    $hint = 'Access denied: the database username or password is wrong.';
                } elseif ($driverCode === 2002 || $driverCode === 2003 || $driverCode === 2006) {
                    $hint = 'Cannot connect to the MySQL server: check the host and port, and make sure MySQL is running.';
                } elseif ($driverCode === 1044 || $driverCode === 1049) {
                    $hint = 'This database user has no permission to create or use that database name.';
                }
            }
            return ['ok' => false, 'message' => 'Setup failed. ' . $hint];
        }
    }
}
