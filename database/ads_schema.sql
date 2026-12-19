CREATE TABLE IF NOT EXISTS `ads_categories` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `slug` VARCHAR(255) NOT NULL UNIQUE,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ads_platforms` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `icon` VARCHAR(255) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ads_campaigns` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(255) NOT NULL,
  `slug` VARCHAR(255) NOT NULL UNIQUE,
  `platform` VARCHAR(100) NOT NULL,
  `short_description` TEXT,
  `full_description` LONGTEXT,
  
  `thumbnail` VARCHAR(255),
  `banner` VARCHAR(255),
  
  `video_type` ENUM('youtube', 'vimeo', 'upload') DEFAULT 'youtube',
  `video_url` VARCHAR(255),
  
  `cta_text` VARCHAR(100),
  `cta_url` VARCHAR(255),
  
  `whatsapp_enabled` TINYINT(1) DEFAULT 0,
  `seller_name` VARCHAR(100),
  `whatsapp_number` VARCHAR(50),
  `whatsapp_message` TEXT,
  
  `status` ENUM('draft', 'published', 'archived') DEFAULT 'draft',
  `display_order` INT DEFAULT 0,
  `featured` TINYINT(1) DEFAULT 0,
  
  `views` INT DEFAULT 0,
  `click_count` INT DEFAULT 0,
  `whatsapp_clicks` INT DEFAULT 0,
  
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ads_campaign_categories` (
  `campaign_id` INT NOT NULL,
  `category_id` INT NOT NULL,
  PRIMARY KEY (`campaign_id`, `category_id`),
  FOREIGN KEY (`campaign_id`) REFERENCES `ads_campaigns`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`category_id`) REFERENCES `ads_categories`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ads_gallery` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `campaign_id` INT NOT NULL,
  `image_url` VARCHAR(255) NOT NULL,
  `display_order` INT DEFAULT 0,
  FOREIGN KEY (`campaign_id`) REFERENCES `ads_campaigns`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ads_analytics_log` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `campaign_id` INT NOT NULL,
  `action_type` ENUM('view', 'click', 'whatsapp_click') NOT NULL,
  `ip_address` VARCHAR(45),
  `user_agent` TEXT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`campaign_id`) REFERENCES `ads_campaigns`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert default platforms
INSERT IGNORE INTO `ads_platforms` (`name`, `icon`) VALUES 
('YouTube', 'youtube'),
('Google', 'google'),
('Facebook', 'facebook'),
('Instagram', 'instagram'),
('TikTok', 'tiktok'),
('LinkedIn', 'linkedin');
