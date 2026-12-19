<?php
declare(strict_types=1);

namespace App\Api\V1\Database;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Scalable Database Connection Manager
 */
class Database
{
    private static ?PDO $pdo = null;

    public static function getConnection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        // Reuse existing global PDO if initialized in config.php
        if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
            self::$pdo = $GLOBALS['pdo'];
            return self::$pdo;
        }

        // Otherwise connect from environment
        $host   = $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost';
        $port   = (int)($_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: 3306);
        $dbname = $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: 'ak23studiokits_ak';
        $user   = $_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root';
        $pass   = $_ENV['DB_PASS'] ?? getenv('DB_PASS');
        if ($pass === null || $pass === false) {
            $pass = '';
        }

        try {
            $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];

            self::$pdo = new PDO($dsn, $user, $pass, $options);
            return self::$pdo;
        } catch (PDOException $e) {
            $msg = "Database connection error: " . $e->getMessage();
            error_log($msg);
            throw new RuntimeException($msg, 500, $e);
        }
    }

    public static function setConnection(PDO $pdo): void
    {
        self::$pdo = $pdo;
    }
}
