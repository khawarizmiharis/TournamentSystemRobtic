-- Idempotent migration for MySQL 8.0+ and MariaDB
SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categories' AND COLUMN_NAME = 'bracket_mode');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE `categories` ADD COLUMN `bracket_mode` ENUM(''none'',''group'',''knockout'',''group_knockout'') NOT NULL DEFAULT ''none'' AFTER `use_bracket`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categories' AND COLUMN_NAME = 'participant_table');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE `categories` ADD COLUMN `participant_table` VARCHAR(120) NULL DEFAULT NULL AFTER `bracket_mode`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categories' AND COLUMN_NAME = 'bracket_key');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE `categories` ADD COLUMN `bracket_key` VARCHAR(150) NULL DEFAULT NULL AFTER `participant_table`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE `categories` SET `bracket_mode` = 'group_knockout', `participant_table` = 'sumo_1kg', `bracket_key` = 'Sumo 1 Kg' WHERE `slug` = 'sumo-1kg';
UPDATE `categories` SET `bracket_mode` = 'group', `participant_table` = 'sumo_basic', `bracket_key` = 'Sumo Basic' WHERE `slug` = 'sumo-basic';
UPDATE `categories` SET `bracket_mode` = 'knockout', `participant_table` = 'robot_soccer_junior', `bracket_key` = 'Robot Soccer Junior' WHERE `slug` = 'robot-soccer-junior';
UPDATE `categories` SET `bracket_mode` = 'knockout', `participant_table` = 'robot_soccer_open_senior', `bracket_key` = 'Robot Soccer Senior' WHERE `slug` = 'robot-soccer-open-senior';
