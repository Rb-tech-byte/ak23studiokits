-- ============================================================================
-- Migration 001: Standardize table charset/collation to utf8mb4_unicode_ci
-- ============================================================================
-- Eliminates collation mismatches that break index usage in JOINs and require
-- manual COLLATE workarounds across queries.
--
-- Tables converted:
--   utf8mb4_0900_ai_ci -> utf8mb4_unicode_ci (6 tables)
--   latin1_swedish_ci  -> utf8mb4_unicode_ci (3 tables)
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- 6 tables previously using utf8mb4_0900_ai_ci
ALTER TABLE `ads_analytics_log`       CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `ads_campaigns`           CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `ads_campaign_categories` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `ads_categories`          CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `ads_gallery`             CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `ads_platforms`           CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 3 tables previously using legacy latin1_swedish_ci
ALTER TABLE `selcom_transactions`     CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `shared_links`            CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `user_purchase_history`   CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

