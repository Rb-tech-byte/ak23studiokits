-- Bundles Table and related tables
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `bundles`;
CREATE TABLE `bundles` (
    `id` CHAR(36) NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `slug` VARCHAR(255) NOT NULL,
    `description` TEXT NOT NULL,
    `long_description` LONGTEXT,
    `image_url` TEXT NOT NULL,
    `video_url` TEXT,
    `original_price` DECIMAL(12, 2) NOT NULL,
    `bundle_price` DECIMAL(12, 2) NOT NULL,
    `discount_percentage` INT DEFAULT 0,
    `category` VARCHAR(50),
    `is_active` TINYINT(1) DEFAULT 1,
    `in_stock` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_bundles_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `bundle_products`;
CREATE TABLE `bundle_products` (
    `bundle_id` CHAR(36) NOT NULL,
    `product_id` CHAR(36) NOT NULL,
    PRIMARY KEY (`bundle_id`, `product_id`),
    CONSTRAINT `fk_bp_bundle` FOREIGN KEY (`bundle_id`) REFERENCES `bundles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `bundle_features`;
CREATE TABLE `bundle_features` (
    `id` CHAR(36) NOT NULL,
    `bundle_id` CHAR(36) NOT NULL,
    `feature_text` TEXT NOT NULL,
    `display_order` INT DEFAULT 0,
    PRIMARY KEY (`id`),
    CONSTRAINT `fk_bf_bundle` FOREIGN KEY (`bundle_id`) REFERENCES `bundles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `bundle_ideal_for`;
CREATE TABLE `bundle_ideal_for` (
    `id` CHAR(36) NOT NULL,
    `bundle_id` CHAR(36) NOT NULL,
    `ideal_for_text` TEXT NOT NULL,
    `display_order` INT DEFAULT 0,
    PRIMARY KEY (`id`),
    CONSTRAINT `fk_bif_bundle` FOREIGN KEY (`bundle_id`) REFERENCES `bundles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `bundle_gallery`;
CREATE TABLE `bundle_gallery` (
    `id` CHAR(36) NOT NULL,
    `bundle_id` CHAR(36) NOT NULL,
    `image_url` TEXT NOT NULL,
    `display_order` INT DEFAULT 0,
    PRIMARY KEY (`id`),
    CONSTRAINT `fk_bg_bundle` FOREIGN KEY (`bundle_id`) REFERENCES `bundles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Triggers for UUID
DELIMITER //
CREATE TRIGGER `before_insert_bundles` BEFORE INSERT ON `bundles` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_bundle_features` BEFORE INSERT ON `bundle_features` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_bundle_ideal_for` BEFORE INSERT ON `bundle_ideal_for` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
CREATE TRIGGER `before_insert_bundle_gallery` BEFORE INSERT ON `bundle_gallery` FOR EACH ROW BEGIN IF NEW.id IS NULL THEN SET NEW.id = UUID(); END IF; END //
DELIMITER ;

SET FOREIGN_KEY_CHECKS = 1;
