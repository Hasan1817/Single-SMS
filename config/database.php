<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

class Database
{
    private static ?PDO $instance = null;

    public static function getConnection(): PDO
    {
        if (self::$instance !== null) {
            try {
                self::$instance->query('SELECT 1');
                return self::$instance;
            } catch (PDOException $e) {
                self::$instance = null;
            }
        }

        $host = sms_env('DB_HOST', '127.0.0.1');
        $port = sms_env('DB_PORT', '3306');
        $db   = sms_env('DB_DATABASE', 'sms_monster');
        $user = sms_env('DB_USERNAME', 'root');
        $pass = sms_env('DB_PASSWORD', '');
        $charset = 'utf8mb4';

        $dsn = "mysql:host={$host};port={$port};dbname={$db};charset={$charset}";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            self::$instance = new PDO($dsn, $user, $pass, $options);
            self::$instance->exec("SET time_zone = '+00:00'");
        } catch (PDOException $e) {
            // Never leak credentials or DSN details to the client.
            error_log('Database connection failed: ' . $e->getMessage());
            http_response_code(500);
            exit('Database connection failed. Please contact the administrator.');
        }

        return self::$instance;
    }
}
