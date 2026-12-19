-- ====================================================================
-- Webhook Subscriptions Schema
-- ====================================================================

CREATE TABLE IF NOT EXISTS `webhook_subscriptions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `client_id` VARCHAR(100) NOT NULL,
    `target_url` VARCHAR(500) NOT NULL,
    `events` JSON NOT NULL,
    `secret_key` VARCHAR(255) NOT NULL,
    `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_dispatched_at` TIMESTAMP NULL DEFAULT NULL,
    `failure_count` INT UNSIGNED NOT NULL DEFAULT 0,
    INDEX `idx_client_status` (`client_id`, `status`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
