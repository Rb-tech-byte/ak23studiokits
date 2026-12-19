<?php
declare(strict_types=1);

namespace App\Api\V1\Security;

/**
 * Centralized JWT Key & Configuration Manager
 */
class JwtManager
{
    private static ?string $secret = null;

    public static function getSecret(): string
    {
        if (self::$secret !== null) {
            return self::$secret;
        }

        // 1. From environment
        $envSecret = $_ENV['JWT_SECRET'] ?? getenv('JWT_SECRET');
        if (!empty($envSecret)) {
            self::$secret = $envSecret;
            return self::$secret;
        }

        // 2. From storage key file
        $secretFile = dirname(__DIR__, 4) . '/storage/jwt_secret.key';
        if (file_exists($secretFile)) {
            $stored = trim((string)file_get_contents($secretFile));
            if (!empty($stored)) {
                self::$secret = $stored;
                return self::$secret;
            }
        }

        // 3. Generate and persist key securely
        $generated = bin2hex(random_bytes(32));
        $dir = dirname($secretFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        file_put_contents($secretFile, $generated);
        self::$secret = $generated;
        return self::$secret;
    }

    public static function setSecret(string $secret): void
    {
        self::$secret = $secret;
    }
}
