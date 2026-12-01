<?php
declare(strict_types=1);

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

        $host = 'sql101.byethost22.com';
        $db   = 'b22_43571065_mydb';
        $user = 'b22_43571065';
        $pass = 's97_SB7$J.n@$A4';
        $charset = 'utf8mb4';

        $dsn = "mysql:host={$host};dbname={$db};charset={$charset}";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            self::$instance = new PDO($dsn, $user, $pass, $options);
        } catch (PDOException $e) {
            http_response_code(500);
            exit('Database connection failed: ' . $e->getMessage());
        }

        return self::$instance;
    }
}