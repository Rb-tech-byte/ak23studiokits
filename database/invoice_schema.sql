-- ============================================================================
-- INVOICE SYSTEM ENHANCEMENT
-- Adds unique invoice numbers, tracking, and PDF caching
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- 1. Add invoice fields to orders table
ALTER TABLE `orders` 
    ADD COLUMN `invoice_number` VARCHAR(50) NULL UNIQUE AFTER `order_number`,
    ADD COLUMN `invoice_generated_at` TIMESTAMP NULL AFTER `invoice_number`,
    ADD COLUMN `invoice_format` VARCHAR(20) DEFAULT 'branded' AFTER `invoice_generated_at`;

-- 2. Create invoices table for tracking generated PDFs
DROP TABLE IF EXISTS `invoices`;
CREATE TABLE `invoices` (
    `id` CHAR(36) NOT NULL,
    `order_id` CHAR(36) NOT NULL,
    `invoice_number` VARCHAR(50) UNIQUE NOT NULL,
    `invoice_pdf_path` VARCHAR(500) DEFAULT NULL,
    `branding_data` JSON DEFAULT NULL,
    `format` VARCHAR(20) DEFAULT 'branded',
    `generated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `downloaded_count` INT DEFAULT 0,
    `last_downloaded_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    INDEX `idx_invoices_order` (`order_id`),
    INDEX `idx_invoices_number` (`invoice_number`),
    INDEX `idx_invoices_generated` (`generated_at` DESC),
    CONSTRAINT `fk_inv_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;