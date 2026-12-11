<?php
declare(strict_types=1);

/**
 * First-run setup.
 *
 * The database needs no setup at all: it is a SQLite file the system
 * creates by itself (storage/database.sqlite, tables included). This
 * page only asks for the first Super Admin account, then writes the
 * .env file (encryption key, secret admin path, webhook secret).
 * Setup is shown while the .env file is missing OR no Super Admin
 * exists yet, and locks automatically once both are in place.
 */
class SetupController
{
    public static function isInstalled(): bool
    {
        if (!is_file(dirname(__DIR__, 2) . '/.env')) {
            return false;
        }
        try {
            $pdo = Database::getConnection();
            return (int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function detectAdminSegment(): ?string
    {
        $matches = glob(dirname(__DIR__, 2) . '/admin/*/file/login.php') ?: [];
        if (count($matches) !== 1) {
            return null;
        }
        return basename(dirname(dirname($matches[0])));
    }

    public static function run(): array
    {
        if (self::isInstalled()) {
            return ['ok' => false, 'message' => 'Setup is already completed.'];
        }
        if (!Security::verifyCsrf($_POST['_csrf'] ?? '')) {
            return ['ok' => false, 'message' => 'Invalid security token. Refresh the page and try again.'];
        }

        $appEnv    = (($_POST['app_env'] ?? 'development') === 'production') ? 'production' : 'development';
        $adminName = trim((string)($_POST['admin_name'] ?? 'Super Admin'));
        $adminEmail = strtolower(trim((string)($_POST['admin_email'] ?? '')));
        $adminPass = (string)($_POST['admin_pass'] ?? '');

        foreach ([$adminName, $adminEmail, $adminPass] as $value) {
            if (str_contains($value, "\n") || str_contains($value, "\r")) {
                return ['ok' => false, 'message' => 'Invalid input. Please check the form and try again.'];
            }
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
            // Connecting creates the SQLite database file and all tables.
            $pdo = Database::getConnection();

            $existing = (int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn();
            if ($existing === 0) {
                $pdo->prepare("INSERT INTO admins (name, email, password_hash, status) VALUES (?, ?, ?, 'active')")
                    ->execute([$adminName, $adminEmail, password_hash($adminPass, PASSWORD_BCRYPT)]);
            }

            $envPath = dirname(__DIR__, 2) . '/.env';
            if (!is_file($envPath)) {
                $envLines = [
                    'APP_NAME=SMS MONSTER',
                    'APP_ENV=' . $appEnv,
                    'APP_ENC_KEY=' . bin2hex(random_bytes(16)),
                    'ADMIN_SECRET_PATH=admin/' . $segment,
                    'WEBHOOK_SECRET=' . bin2hex(random_bytes(16)),
                    'PROVIDER_API_BASE_URL=',
                    'PROVIDER_API_KEY=',
                    'PROVIDER_API_TIMEOUT=10',
                    'PROVIDER_API_MAX_RETRIES=2',
                ];
                $written = file_put_contents($envPath, implode("\n", $envLines) . "\n", LOCK_EX);
                if ($written === false) {
                    return ['ok' => false, 'message' => 'The database and Super Admin are ready, but the .env file could not be written. Please make the project folder writable and run setup again.'];
                }
            }

            return [
                'ok' => true,
                'message' => 'Setup completed successfully.',
                'admin_path' => 'admin/' . $segment,
                'admin_kept' => $existing > 0,
            ];
        } catch (Throwable $e) {
            error_log('Setup failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Setup failed. Please make sure the project folder and its storage folder are writable, then try again.'];
        }
    }
}
