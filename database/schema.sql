-- ============================================================================
-- SONICMARKET DATABASE SCHEMA (MySQL Version)
-- E-Commerce Platform for Music Producers and Artists
-- Designed for High Performance and Scalability
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

-- ============================================================================
-- 1. USERS & AUTHENTICATION
-- ============================================================================

-- Users table (main user accounts)
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
    `id` CHAR(36) NOT NULL,
    `email` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(255) NOT NULL,
    `avatar_url` TEXT,
    `google_id` VARCHAR(255) DEFAULT NULL,
    `role` ENUM('user', 'admin', 'super_admin') DEFAULT 'user',
    `country` VARCHAR(100) DEFAULT NULL,
    `city` VARCHAR(100) DEFAULT NULL,
    `phone_number` VARCHAR(50) DEFAULT NULL,
    `preferred_language` VARCHAR(10) DEFAULT 'sw', -- sw or en
    `preferred_currency` VARCHAR(10) DEFAULT 'TZS', -- TZS or USD
    `is_creator` TINYINT(1) DEFAULT 0,
    `is_verified` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `last_login_at` TIMESTAMP NULL DEFAULT NULL,
    `is_active` TINYINT(1) DEFAULT 1,
    `is_banned` TINYINT(1) DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_users_email` (`email`),
    UNIQUE KEY `uk_users_google_id` (`google_id`),
    INDEX `idx_users_created_at` (`created_at` DESC),
    INDEX `idx_users_is_creator` (`is_creator`),
    INDEX `idx_users_active` (`is_active`),
    INDEX `idx_users_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Settings table for global configuration
DROP TABLE IF EXISTS `settings`;
CREATE TABLE `settings` (
    `setting_key` VARCHAR(64) NOT NULL,
    `setting_value` TEXT,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- User sessions for tracking
DROP TABLE IF EXISTS `user_sessions`;
CREATE TABLE `user_sessions` (
    `id` CHAR(36) NOT NULL,
    `user_id` CHAR(36) NOT NULL,
    `session_token` VARCHAR(255) NOT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `user_agent` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `expires_at` TIMESTAMP NOT NULL,
    `is_active` TINYINT(1) DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_sessions_token` (`session_token`),
    INDEX `idx_sessions_user_id` (`user_id`),
    INDEX `idx_sessions_expires` (`expires_at`),
    CONSTRAINT `fk_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 2. CREATORS
-- ============================================================================

DROP TABLE IF EXISTS `creators`;
CREATE TABLE `creators` (
    `id` CHAR(36) NOT NULL,
    `user_id` CHAR(36) NOT NULL,
    `display_name` VARCHAR(255) NOT NULL,
    `bio` TEXT,
    `cover_image_url` TEXT,
    `followers_count` INT DEFAULT 0,
    `products_count` INT DEFAULT 0,
    `total_sales` INT DEFAULT 0,
    `total_revenue` DECIMAL(12, 2) DEFAULT 0.00,
    `instagram_handle` VARCHAR(255) DEFAULT NULL,
    `twitter_handle` VARCHAR(255) DEFAULT NULL,
    `youtube_channel` VARCHAR(255) DEFAULT NULL,
    `website_url` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `is_verified` TINYINT(1) DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_creators_user_id` (`user_id`),
    INDEX `idx_creators_followers` (`followers_count` DESC),
    INDEX `idx_creators_sales` (`total_sales` DESC),
    CONSTRAINT `fk_creators_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Creator followers
DROP TABLE IF EXISTS `creator_followers`;
CREATE TABLE `creator_followers` (
    `id` CHAR(36) NOT NULL,
    `creator_id` CHAR(36) NOT NULL,
    `follower_user_id` CHAR(36) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_creator_follower` (`creator_id`, `follower_user_id`),
    INDEX `idx_creator_followers_creator` (`creator_id`),
    INDEX `idx_creator_followers_user` (`follower_user_id`),
    CONSTRAINT `fk_cf_creator` FOREIGN KEY (`creator_id`) REFERENCES `creators` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cf_user` FOREIGN KEY (`follower_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 3. CATEGORIES & SUBCATEGORIES
-- ============================================================================

DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories` (
    `id` VARCHAR(50) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL,
    `description` TEXT,
    `icon_name` VARCHAR(50) DEFAULT NULL,
    `display_order` INT DEFAULT 0,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_categories_slug` (`slug`),
    INDEX `idx_categories_active` (`is_active`),
    INDEX `idx_categories_order` (`display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `subcategories`;
CREATE TABLE `subcategories` (
    `id` VARCHAR(50) NOT NULL,
    `category_id` VARCHAR(50) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL,
    `description` TEXT,
    `display_order` INT DEFAULT 0,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_subcategories_cat_slug` (`category_id`, `slug`),
    INDEX `idx_subcategories_slug` (`slug`),
    INDEX `idx_subcategories_active` (`is_active`),
    CONSTRAINT `fk_sub_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 4. PRODUCTS
-- ============================================================================

DROP TABLE IF EXISTS `products`;
CREATE TABLE `products` (
    `id` CHAR(36) NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `slug` VARCHAR(255) NOT NULL,
    `category_id` VARCHAR(50) NOT NULL,
    `subcategory_id` VARCHAR(50) DEFAULT NULL,
    `creator_id` CHAR(36) NOT NULL,
    `price_usd` DECIMAL(10, 2) NOT NULL,
    `price_tzs` DECIMAL(12, 2) NOT NULL,
    `description` TEXT NOT NULL,
    `full_description` TEXT,
    `image_url` TEXT NOT NULL,
    `audio_preview_url` TEXT,
    `file_url` TEXT,
    `file_size_mb` DECIMAL(10, 2) DEFAULT NULL,
    `file_format` VARCHAR(100) DEFAULT NULL,
    `rating_average` DECIMAL(3, 2) DEFAULT 0.00,
    `rating_count` INT DEFAULT 0,
    `reviews_count` INT DEFAULT 0,
    `sales_count` INT DEFAULT 0,
    `views_count` INT DEFAULT 0,
    `favorites_count` INT DEFAULT 0,
    `is_featured` TINYINT(1) DEFAULT 0,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `published_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_products_slug` (`slug`),
    INDEX `idx_products_category` (`category_id`),
    INDEX `idx_products_subcategory` (`subcategory_id`),
    INDEX `idx_products_creator` (`creator_id`),
    INDEX `idx_products_price_usd` (`price_usd`),
    INDEX `idx_products_rating` (`rating_average` DESC),
    INDEX `idx_products_sales` (`sales_count` DESC),
    INDEX `idx_products_views` (`views_count` DESC),
    INDEX `idx_products_created` (`created_at` DESC),
    INDEX `idx_products_featured` (`is_featured`),
    FULLTEXT KEY `ft_products_search` (`name`, `description`),
    CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`),
    CONSTRAINT `fk_products_subcategory` FOREIGN KEY (`subcategory_id`) REFERENCES `subcategories` (`id`),
    CONSTRAINT `fk_products_creator` FOREIGN KEY (`creator_id`) REFERENCES `creators` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `product_images`;
CREATE TABLE `product_images` (
    `id` CHAR(36) NOT NULL,
    `product_id` CHAR(36) NOT NULL,
    `image_url` TEXT NOT NULL,
    `sort_order` INT DEFAULT 0,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_product_images_product` (`product_id`),
    CONSTRAINT `fk_product_images_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `tags`;
CREATE TABLE `tags` (
    `id` CHAR(36) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL,
    `usage_count` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_tags_name` (`name`),
    UNIQUE KEY `uk_tags_slug` (`slug`),
    INDEX `idx_tags_usage` (`usage_count` DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `product_tags`;
CREATE TABLE `product_tags` (
    `product_id` CHAR(36) NOT NULL,
    `tag_id` CHAR(36) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`product_id`, `tag_id`),
    INDEX `idx_product_tags_tag` (`tag_id`),
    CONSTRAINT `fk_pt_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pt_tag` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `product_features`;
CREATE TABLE `product_features` (
    `id` CHAR(36) NOT NULL,
    `product_id` CHAR(36) NOT NULL,
    `feature_text` TEXT NOT NULL,
    `display_order` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_product_features_product` (`product_id`),
    CONSTRAINT `fk_pf_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 5. REVIEWS & RATINGS
-- ============================================================================

DROP TABLE IF EXISTS `reviews`;
CREATE TABLE `reviews` (
    `id` CHAR(36) NOT NULL,
    `product_id` CHAR(36) NOT NULL,
    `user_id` CHAR(36) NOT NULL,
    `rating` INT NOT NULL CHECK (`rating` >= 1 AND `rating` <= 5),
    `comment` TEXT,
    `is_verified_purchase` TINYINT(1) DEFAULT 0,
    `helpful_count` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `is_visible` TINYINT(1) DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_reviews_product_user` (`product_id`, `user_id`),
    INDEX `idx_reviews_product` (`product_id`),
    INDEX `idx_reviews_user` (`user_id`),
    INDEX `idx_reviews_rating` (`rating`),
    INDEX `idx_reviews_created` (`created_at` DESC),
    INDEX `idx_reviews_helpful` (`helpful_count` DESC),
    CONSTRAINT `fk_reviews_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_reviews_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `review_votes`;
CREATE TABLE `review_votes` (
    `id` CHAR(36) NOT NULL,
    `review_id` CHAR(36) NOT NULL,
    `user_id` CHAR(36) NOT NULL,
    `is_helpful` TINYINT(1) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_review_votes` (`review_id`, `user_id`),
    INDEX `idx_review_votes_review` (`review_id`),
    INDEX `idx_review_votes_user` (`user_id`),
    CONSTRAINT `fk_rv_review` FOREIGN KEY (`review_id`) REFERENCES `reviews` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rv_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 6. ORDERS & PURCHASES
-- ============================================================================

DROP TABLE IF EXISTS `orders`;
CREATE TABLE `orders` (
    `id` CHAR(36) NOT NULL,
    `order_number` VARCHAR(50) NOT NULL,
    `user_id` CHAR(36) NOT NULL,
    `subtotal_usd` DECIMAL(10, 2) NOT NULL,
    `subtotal_tzs` DECIMAL(12, 2) NOT NULL,
    `tax_usd` DECIMAL(10, 2) DEFAULT 0.00,
    `tax_tzs` DECIMAL(12, 2) DEFAULT 0.00,
    `total_usd` DECIMAL(10, 2) NOT NULL,
    `total_tzs` DECIMAL(12, 2) NOT NULL,
    `currency` VARCHAR(10) NOT NULL, -- TZS or USD
    `payment_method` VARCHAR(50) DEFAULT NULL,
    `payment_status` VARCHAR(50) DEFAULT 'pending',
    `payment_provider` VARCHAR(50) DEFAULT NULL,
    `payment_transaction_id` VARCHAR(255) DEFAULT NULL,
    `billing_full_name` VARCHAR(255) DEFAULT NULL,
    `billing_email` VARCHAR(255) DEFAULT NULL,
    `billing_country` VARCHAR(100) DEFAULT NULL,
    `billing_city` VARCHAR(100) DEFAULT NULL,
    `billing_phone` VARCHAR(50) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `completed_at` TIMESTAMP NULL DEFAULT NULL,
    `refunded_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_orders_number` (`order_number`),
    INDEX `idx_orders_user` (`user_id`),
    INDEX `idx_orders_status` (`payment_status`),
    INDEX `idx_orders_created` (`created_at` DESC),
    INDEX `idx_orders_completed` (`completed_at` DESC),
    CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `order_items`;
CREATE TABLE `order_items` (
    `id` CHAR(36) NOT NULL,
    `order_id` CHAR(36) NOT NULL,
    `product_id` CHAR(36) NOT NULL,
    `product_name` VARCHAR(255) NOT NULL,
    `product_price_usd` DECIMAL(10, 2) NOT NULL,
    `product_price_tzs` DECIMAL(12, 2) NOT NULL,
    `quantity` INT DEFAULT 1,
    `subtotal_usd` DECIMAL(10, 2) NOT NULL,
    `subtotal_tzs` DECIMAL(12, 2) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_order_items_order` (`order_id`),
    INDEX `idx_order_items_product` (`product_id`),
    CONSTRAINT `fk_oi_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_oi_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 7. USER LIBRARY (Purchased Products)
-- ============================================================================

DROP TABLE IF EXISTS `user_library`;
CREATE TABLE `user_library` (
    `id` CHAR(36) NOT NULL,
    `user_id` CHAR(36) NOT NULL,
    `product_id` CHAR(36) NOT NULL,
    `order_id` CHAR(36) NOT NULL,
    `download_count` INT DEFAULT 0,
    `last_downloaded_at` TIMESTAMP NULL DEFAULT NULL,
    `purchased_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_user_library` (`user_id`, `product_id`),
    INDEX `idx_library_product` (`product_id`),
    INDEX `idx_library_purchased` (`purchased_at` DESC),
    CONSTRAINT `fk_ul_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ul_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ul_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 8. CART
-- ============================================================================

DROP TABLE IF EXISTS `cart_items`;
CREATE TABLE `cart_items` (
    `id` CHAR(36) NOT NULL,
    `user_id` CHAR(36) NOT NULL,
    `product_id` CHAR(36) NOT NULL,
    `quantity` INT DEFAULT 1,
    `added_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_cart_user_product` (`user_id`, `product_id`),
    INDEX `idx_cart_product` (`product_id`),
    INDEX `idx_cart_updated` (`updated_at`),
    CONSTRAINT `fk_cart_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cart_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 9. WISHLIST / FAVORITES
-- ============================================================================

DROP TABLE IF EXISTS `favorites`;
CREATE TABLE `favorites` (
    `id` CHAR(36) NOT NULL,
    `user_id` CHAR(36) NOT NULL,
    `product_id` CHAR(36) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_favorites_user_product` (`user_id`, `product_id`),
    INDEX `idx_favorites_product` (`product_id`),
    INDEX `idx_favorites_created` (`created_at` DESC),
    CONSTRAINT `fk_fav_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_fav_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 10. ANALYTICS & TRACKING
-- ============================================================================

DROP TABLE IF EXISTS `product_views`;
CREATE TABLE `product_views` (
    `id` CHAR(36) NOT NULL,
    `product_id` CHAR(36) NOT NULL,
    `user_id` CHAR(36) DEFAULT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `user_agent` TEXT,
    `referrer` TEXT,
    `viewed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_product_views_product` (`product_id`),
    INDEX `idx_product_views_user` (`user_id`),
    INDEX `idx_product_views_date` (`viewed_at` DESC),
    CONSTRAINT `fk_pv_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pv_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `search_queries`;
CREATE TABLE `search_queries` (
    `id` CHAR(36) NOT NULL,
    `user_id` CHAR(36) DEFAULT NULL,
    `query` TEXT NOT NULL,
    `results_count` INT DEFAULT NULL,
    `clicked_product_id` CHAR(36) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_search_queries_user` (`user_id`),
    INDEX `idx_search_queries_created` (`created_at` DESC),
    CONSTRAINT `fk_sq_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_sq_product` FOREIGN KEY (`clicked_product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 11. NOTIFICATIONS
-- ============================================================================

DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
    `id` CHAR(36) NOT NULL,
    `user_id` CHAR(36) NOT NULL,
    `type` VARCHAR(50) NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `message` TEXT,
    `link_url` TEXT,
    `is_read` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `read_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    INDEX `idx_notifications_user` (`user_id`),
    INDEX `idx_notifications_unread` (`user_id`, `is_read`),
    INDEX `idx_notifications_created` (`created_at` DESC),
    CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- 12. PROMOTIONAL / DISCOUNT CODES
-- ============================================================================

DROP TABLE IF EXISTS `discount_codes`;
CREATE TABLE `discount_codes` (
    `id` CHAR(36) NOT NULL,
    `code` VARCHAR(50) NOT NULL,
    `description` TEXT,
    `discount_type` VARCHAR(20) NOT NULL,
    `discount_value` DECIMAL(10, 2) NOT NULL,
    `min_purchase_usd` DECIMAL(10, 2) DEFAULT NULL,
    `max_discount_usd` DECIMAL(10, 2) DEFAULT NULL,
    `usage_limit` INT DEFAULT NULL,
    `usage_count` INT DEFAULT 0,
    `valid_from` TIMESTAMP NULL DEFAULT NULL,
    `valid_until` TIMESTAMP NULL DEFAULT NULL,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_discount_code` (`code`),
    INDEX `idx_discount_codes_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 13. OFFERS / CAMPAIGNS (Fixed Product Prices)
-- ============================================================================

DROP TABLE IF EXISTS `offer_items`;
DROP TABLE IF EXISTS `offers`;

CREATE TABLE `offers` (
    `id` VARCHAR(64) NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `badge_label` VARCHAR(64) DEFAULT 'Sale',
    `ends_at` DATETIME NOT NULL,
    `banner_text` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_offers_window` (`ends_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `offer_items` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `offer_id` VARCHAR(64) NOT NULL,
    `product_id` CHAR(36) NOT NULL,
    `discount_price_usd` DECIMAL(10, 2) NOT NULL,
    `discount_price_tzs` DECIMAL(12, 2) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_offer_items_offer_product` (`offer_id`, `product_id`),
    INDEX `idx_offer_items_offer` (`offer_id`),
    INDEX `idx_offer_items_product` (`product_id`),
    CONSTRAINT `fk_offer_items_offer` FOREIGN KEY (`offer_id`) REFERENCES `offers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_offer_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- TRIGGERS FOR UUID GENERATION
-- ============================================================================

DELIMITER //

-- Function to check specific tables and add UUID trigger
CREATE PROCEDURE `create_uuid_trigger`(IN `tbl_name` VARCHAR(64))
BEGIN
    SET @sql = CONCAT('CREATE TRIGGER before_insert_', tbl_name, ' BEFORE INSERT ON `', tbl_name, '` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END;');
    PREPARE stmt FROM @sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
END //

-- Manually creating triggers for all tables with UUID id
CREATE TRIGGER `before_insert_users` BEFORE INSERT ON `users` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_user_sessions` BEFORE INSERT ON `user_sessions` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_creators` BEFORE INSERT ON `creators` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_creator_followers` BEFORE INSERT ON `creator_followers` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
-- Categories and Subcategories use varchar IDs (manual slugs), so no UUID trigger
CREATE TRIGGER `before_insert_products` BEFORE INSERT ON `products` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_tags` BEFORE INSERT ON `tags` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_product_features` BEFORE INSERT ON `product_features` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_reviews` BEFORE INSERT ON `reviews` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_review_votes` BEFORE INSERT ON `review_votes` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_orders` BEFORE INSERT ON `orders` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_order_items` BEFORE INSERT ON `order_items` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_user_library` BEFORE INSERT ON `user_library` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_cart_items` BEFORE INSERT ON `cart_items` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_favorites` BEFORE INSERT ON `favorites` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_product_views` BEFORE INSERT ON `product_views` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_search_queries` BEFORE INSERT ON `search_queries` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_notifications` BEFORE INSERT ON `notifications` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_discount_codes` BEFORE INSERT ON `discount_codes` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //


-- ============================================================================
-- TRIGGERS FOR LOGIC (Ratings, Stats)
-- ============================================================================

-- Update Product Rating on New/Updated Review
CREATE TRIGGER `after_review_insert` AFTER INSERT ON `reviews`
FOR EACH ROW
BEGIN
    UPDATE products 
    SET 
        rating_average = (SELECT IFNULL(AVG(rating), 0) FROM reviews WHERE product_id = NEW.product_id AND is_visible = 1),
        rating_count = (SELECT COUNT(*) FROM reviews WHERE product_id = NEW.product_id AND is_visible = 1),
        reviews_count = (SELECT COUNT(*) FROM reviews WHERE product_id = NEW.product_id AND is_visible = 1)
    WHERE id = NEW.product_id;
END //

CREATE TRIGGER `after_review_update` AFTER UPDATE ON `reviews`
FOR EACH ROW
BEGIN
    UPDATE products 
    SET 
        rating_average = (SELECT IFNULL(AVG(rating), 0) FROM reviews WHERE product_id = NEW.product_id AND is_visible = 1),
        rating_count = (SELECT COUNT(*) FROM reviews WHERE product_id = NEW.product_id AND is_visible = 1),
        reviews_count = (SELECT COUNT(*) FROM reviews WHERE product_id = NEW.product_id AND is_visible = 1)
    WHERE id = NEW.product_id;
END //

CREATE TRIGGER `after_review_delete` AFTER DELETE ON `reviews`
FOR EACH ROW
BEGIN
    UPDATE products 
    SET 
        rating_average = (SELECT IFNULL(AVG(rating), 0) FROM reviews WHERE product_id = OLD.product_id AND is_visible = 1),
        rating_count = (SELECT COUNT(*) FROM reviews WHERE product_id = OLD.product_id AND is_visible = 1),
        reviews_count = (SELECT COUNT(*) FROM reviews WHERE product_id = OLD.product_id AND is_visible = 1)
    WHERE id = OLD.product_id;
END //


-- Update Creator Stats on Product Changes
CREATE TRIGGER `after_product_insert` AFTER INSERT ON `products`
FOR EACH ROW
BEGIN
    UPDATE creators
    SET products_count = (SELECT COUNT(*) FROM products WHERE creator_id = NEW.creator_id AND is_active = 1)
    WHERE id = NEW.creator_id;
END //

CREATE TRIGGER `after_product_update` AFTER UPDATE ON `products`
FOR EACH ROW
BEGIN
    IF NEW.is_active != OLD.is_active THEN
        UPDATE creators
        SET products_count = (SELECT COUNT(*) FROM products WHERE creator_id = NEW.creator_id AND is_active = 1)
        WHERE id = NEW.creator_id;
    END IF;
END //

CREATE TRIGGER `after_product_delete` AFTER DELETE ON `products`
FOR EACH ROW
BEGIN
    UPDATE creators
    SET products_count = (SELECT COUNT(*) FROM products WHERE creator_id = OLD.creator_id AND is_active = 1)
    WHERE id = OLD.creator_id;
END //


-- Update Creator Stats on Follower Changes
CREATE TRIGGER `after_follower_insert` AFTER INSERT ON `creator_followers`
FOR EACH ROW
BEGIN
    UPDATE creators
    SET followers_count = (SELECT COUNT(*) FROM creator_followers WHERE creator_id = NEW.creator_id)
    WHERE id = NEW.creator_id;
END //

CREATE TRIGGER `after_follower_delete` AFTER DELETE ON `creator_followers`
FOR EACH ROW
BEGIN
    UPDATE creators
    SET followers_count = (SELECT COUNT(*) FROM creator_followers WHERE creator_id = OLD.creator_id)
    WHERE id = OLD.creator_id;
END //

DELIMITER ;


-- ============================================================================
-- VIEWS
-- ============================================================================

-- Popular products view
CREATE OR REPLACE VIEW `popular_products` AS
SELECT 
    p.id, p.name, p.slug, p.category_id, p.subcategory_id, p.creator_id, p.price_usd, p.price_tzs,
    p.description, p.image_url, p.rating_average, p.sales_count, p.views_count, p.is_featured,
    c.display_name as creator_name,
    u.avatar_url as creator_avatar,
    cat.name as category_name,
    sub.name as subcategory_name
FROM products p
JOIN creators c ON p.creator_id = c.id
JOIN users u ON c.user_id = u.id
JOIN categories cat ON p.category_id = cat.id
LEFT JOIN subcategories sub ON p.subcategory_id = sub.id
WHERE p.is_active = 1
ORDER BY p.sales_count DESC, p.rating_average DESC;

-- Featured products view
CREATE OR REPLACE VIEW `featured_products` AS
SELECT 
    p.id, p.name, p.slug, p.category_id, p.subcategory_id, p.creator_id, p.price_usd, p.price_tzs,
    p.description, p.image_url, p.rating_average, p.sales_count, p.views_count, p.is_featured,
    c.display_name as creator_name,
    u.avatar_url as creator_avatar,
    cat.name as category_name,
    sub.name as subcategory_name
FROM products p
JOIN creators c ON p.creator_id = c.id
JOIN users u ON c.user_id = u.id
JOIN categories cat ON p.category_id = cat.id
LEFT JOIN subcategories sub ON p.subcategory_id = sub.id
WHERE p.is_active = 1 AND p.is_featured = 1
ORDER BY p.created_at DESC;

-- User purchase history view
CREATE OR REPLACE VIEW `user_purchase_history` AS
SELECT 
    ul.id, ul.user_id, ul.product_id, ul.order_id, ul.download_count, ul.last_downloaded_at, ul.purchased_at,
    p.name as product_name,
    p.image_url,
    p.category_id,
    o.order_number,
    o.completed_at
FROM user_library ul
JOIN products p ON ul.product_id = p.id
JOIN orders o ON ul.order_id = o.id
ORDER BY ul.purchased_at DESC;

SET FOREIGN_KEY_CHECKS = 1;
