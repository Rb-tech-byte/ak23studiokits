-- ====================================================================
-- API Clients Registry Schema (OAuth2 / JWT Asymmetric Handshake)
-- ====================================================================

CREATE TABLE IF NOT EXISTS `api_clients` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `client_id` VARCHAR(100) NOT NULL UNIQUE,
    `public_key` TEXT NOT NULL,
    `tier` ENUM('command_center', 'developer', 'integrator') NOT NULL DEFAULT 'developer',
    `scopes` JSON NOT NULL,
    `status` ENUM('active', 'revoked') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_used_at` TIMESTAMP NULL DEFAULT NULL,
    INDEX `idx_client_id_status` (`client_id`, `status`),
    INDEX `idx_tier` (`tier`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
