-- Idempotent migration for MySQL 8.0+ and MariaDB
SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categories' AND COLUMN_NAME = 'evaluation_type');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE `categories` ADD COLUMN `evaluation_type` ENUM(''assessment'',''match_score'') NOT NULL DEFAULT ''match_score'' AFTER `use_bracket`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS `assessment_scores` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `category_table` VARCHAR(120) NOT NULL,
    `participant_id` INT NOT NULL,
    `judge_id` INT NULL,
    `kriteria_1` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    `kriteria_2` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    `kriteria_3` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    `skor_akhir` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `catatan` VARCHAR(255) DEFAULT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_assessment_participant` (`category_table`, `participant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
