-- Idempotent enhancement for juri assessment data.
CREATE TABLE IF NOT EXISTS `assessment_scores` (
    `id` int NOT NULL AUTO_INCREMENT,
    `category_table` varchar(120) NOT NULL,
    `category_slug` varchar(150) NOT NULL DEFAULT '',
    `session_name` varchar(150) NOT NULL DEFAULT '',
    `participant_id` int NOT NULL,
    `judge_id` int DEFAULT NULL,
    `kriteria_1` decimal(6,2) NOT NULL DEFAULT 0.00,
    `kriteria_2` decimal(6,2) NOT NULL DEFAULT 0.00,
    `kriteria_3` decimal(6,2) NOT NULL DEFAULT 0.00,
    `skor_akhir` decimal(8,2) NOT NULL DEFAULT 0.00,
    `catatan` varchar(255) DEFAULT NULL,
    `status` enum('draft','completed') NOT NULL DEFAULT 'draft',
    `completed_at` datetime DEFAULT NULL,
    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assessment_scores' AND COLUMN_NAME = 'category_slug');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE `assessment_scores` ADD COLUMN `category_slug` varchar(150) NOT NULL DEFAULT '''' AFTER `category_table`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assessment_scores' AND COLUMN_NAME = 'session_name');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE `assessment_scores` ADD COLUMN `session_name` varchar(150) NOT NULL DEFAULT '''' AFTER `category_slug`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assessment_scores' AND COLUMN_NAME = 'status');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE `assessment_scores` ADD COLUMN `status` enum(''draft'',''completed'') NOT NULL DEFAULT ''draft'' AFTER `catatan`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assessment_scores' AND COLUMN_NAME = 'completed_at');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE `assessment_scores` ADD COLUMN `completed_at` datetime DEFAULT NULL AFTER `status`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assessment_scores' AND COLUMN_NAME = 'created_at');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE `assessment_scores` ADD COLUMN `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `completed_at`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @index_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assessment_scores' AND INDEX_NAME = 'uniq_assessment_participant');
SET @sql := IF(@index_exists > 0, 'ALTER TABLE `assessment_scores` DROP INDEX `uniq_assessment_participant`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @index_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assessment_scores' AND INDEX_NAME = 'uniq_assessment_participant_session');
SET @sql := IF(@index_exists = 0, 'ALTER TABLE `assessment_scores` ADD UNIQUE KEY `uniq_assessment_participant_session` (`category_table`,`participant_id`,`session_name`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

