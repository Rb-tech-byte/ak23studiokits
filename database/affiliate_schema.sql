-- ============================================================================
-- 13. AFFILIATE SYSTEM SCHEMA
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- Affiliate Tiers
DROP TABLE IF EXISTS `affiliate_tiers`;
CREATE TABLE `affiliate_tiers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL,
    `min_sales` INT DEFAULT 0,
    `commission_rate` DECIMAL(5, 2) NOT NULL, -- percentage
    `perks` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Affiliates table
DROP TABLE IF EXISTS `affiliates`;
CREATE TABLE `affiliates` (
    `id` CHAR(36) NOT NULL,
    `user_id` CHAR(36) NOT NULL,
    `affiliate_code` VARCHAR(50) NOT NULL,
    `status` ENUM('pending', 'active', 'suspended', 'rejected') DEFAULT 'active',
    `tier_id` INT DEFAULT 1,
    `total_clicks` INT DEFAULT 0,
    `total_sales` INT DEFAULT 0,
    `total_commission_earned` DECIMAL(12, 2) DEFAULT 0.00,
    `total_commission_paid` DECIMAL(12, 2) DEFAULT 0.00,
    `total_commission_pending` DECIMAL(12, 2) DEFAULT 0.00,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_affiliate_user` (`user_id`),
    UNIQUE KEY `uk_affiliate_code` (`affiliate_code`),
    CONSTRAINT `fk_affiliate_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_affiliate_tier` FOREIGN KEY (`tier_id`) REFERENCES `affiliate_tiers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Referral Tracking
DROP TABLE IF EXISTS `affiliate_referrals`;
CREATE TABLE `affiliate_referrals` (
    `id` CHAR(36) NOT NULL,
    `affiliate_id` CHAR(36) NOT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `user_agent` TEXT,
    `referrer_url` TEXT,
    `landing_page` TEXT,
    `converted` TINYINT(1) DEFAULT 0,
    `order_id` CHAR(36) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_referral_affiliate` (`affiliate_id`),
    INDEX `idx_referral_created` (`created_at`),
    CONSTRAINT `fk_referral_affiliate` FOREIGN KEY (`affiliate_id`) REFERENCES `affiliates` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Commissions table
DROP TABLE IF EXISTS `affiliate_commissions`;
CREATE TABLE `affiliate_commissions` (
    `id` CHAR(36) NOT NULL,
    `affiliate_id` CHAR(36) NOT NULL,
    `order_id` CHAR(36) NOT NULL,
    `sale_amount` DECIMAL(12, 2) NOT NULL,
    `commission_rate` DECIMAL(5, 2) NOT NULL,
    `commission_amount` DECIMAL(12, 2) NOT NULL,
    `status` ENUM('pending', 'approved', 'rejected', 'paid') DEFAULT 'pending',
    `payout_id` CHAR(36) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `approved_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    INDEX `idx_commission_affiliate` (`affiliate_id`),
    INDEX `idx_commission_status` (`status`),
    CONSTRAINT `fk_commission_affiliate` FOREIGN KEY (`affiliate_id`) REFERENCES `affiliates` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_commission_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Payouts table
DROP TABLE IF EXISTS `affiliate_payouts`;
CREATE TABLE `affiliate_payouts` (
    `id` CHAR(36) NOT NULL,
    `affiliate_id` CHAR(36) NOT NULL,
    `amount` DECIMAL(12, 2) NOT NULL,
    `method` VARCHAR(50) NOT NULL, -- 'selcom_mobile_money', 'selcom_card', 'bank_transfer'
    `payout_details` TEXT, -- JSON data
    `status` ENUM('pending', 'processing', 'completed', 'failed', 'cancelled') DEFAULT 'pending',
    `transaction_reference` VARCHAR(255) DEFAULT NULL,
    `admin_notes` TEXT,
    `requested_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `processed_at` TIMESTAMP NULL DEFAULT NULL,
    `completed_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    INDEX `idx_payout_affiliate` (`affiliate_id`),
    INDEX `idx_payout_status` (`status`),
    CONSTRAINT `fk_payout_affiliate` FOREIGN KEY (`affiliate_id`) REFERENCES `affiliates` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Marketing Assets
DROP TABLE IF EXISTS `affiliate_marketing_assets`;
CREATE TABLE `affiliate_marketing_assets` (
    `id` CHAR(36) NOT NULL,
    `type` ENUM('banner', 'social_image', 'text_snippet', 'qr_code') NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `content` TEXT, 
    `preview_url` TEXT,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Settings for Affiliate
DROP TABLE IF EXISTS `affiliate_settings`;
CREATE TABLE `affiliate_settings` (
    `setting_key` VARCHAR(50) NOT NULL PRIMARY KEY,
    `setting_value` TEXT,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default tiers
INSERT INTO `affiliate_tiers` (`name`, `min_sales`, `commission_rate`, `perks`) VALUES
('Starter Affiliate', 0, 20.00, 'Earn 20% on every sale.'),
('Pro Affiliate', 10, 25.00, 'Earn 25% on every sale + Early access to products.'),
('Elite Affiliate', 100, 30.00, 'Earn 30% on every sale + Exclusive promotions + Priority support.');

-- Insert default settings
INSERT INTO `affiliate_settings` (`setting_key`, `setting_value`) VALUES
('global_commission_rate', '20.00'),
('min_payout_amount', '50.00'),
('cookie_duration_days', '30'),
('allow_self_referral', '0');

-- UUID Triggers
DELIMITER //
CREATE TRIGGER `before_insert_affiliates` BEFORE INSERT ON `affiliates` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_affiliate_referrals` BEFORE INSERT ON `affiliate_referrals` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_affiliate_commissions` BEFORE INSERT ON `affiliate_commissions` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_affiliate_payouts` BEFORE INSERT ON `affiliate_payouts` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_affiliate_marketing_assets` BEFORE INSERT ON `affiliate_marketing_assets` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
DELIMITER ;

-- Link Commissions to Payouts
ALTER TABLE `affiliate_commissions` ADD CONSTRAINT `fk_commission_payout` FOREIGN KEY (`payout_id`) REFERENCES `affiliate_payouts` (`id`) ON DELETE SET NULL;

-- Add affiliate_id to orders
ALTER TABLE `orders` ADD COLUMN `affiliate_id` CHAR(36) DEFAULT NULL;
ALTER TABLE `orders` ADD INDEX `idx_orders_affiliate` (`affiliate_id`);
ALTER TABLE `orders` ADD CONSTRAINT `fk_orders_affiliate` FOREIGN KEY (`affiliate_id`) REFERENCES `affiliates` (`id`) ON DELETE SET NULL;

-- Add product commission rate
ALTER TABLE `products` ADD COLUMN `affiliate_commission_rate` DECIMAL(5, 2) DEFAULT NULL;

SET FOREIGN_KEY_CHECKS = 1;
