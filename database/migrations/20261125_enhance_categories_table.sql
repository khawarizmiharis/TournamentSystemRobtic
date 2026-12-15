-- Migration: Enhance categories table with description, icon, and timestamps (Idempotent)
-- Date: 2026-11-25

SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categories' AND COLUMN_NAME = 'deskripsi');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE `categories` ADD COLUMN `deskripsi` TEXT NULL AFTER `use_bracket`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categories' AND COLUMN_NAME = 'icon');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE `categories` ADD COLUMN `icon` VARCHAR(50) DEFAULT ''fa-robot'' AFTER `deskripsi`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categories' AND COLUMN_NAME = 'updated_at');
SET @sql := IF(@col_exists = 0, 'ALTER TABLE `categories` ADD COLUMN `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT INTO `categories` (`nama`, `slug`, `use_bracket`, `deskripsi`, `icon`)
SELECT 'Innovative Challenge', 'innovative-challenge', 0, 'Kompetisi perancangan ide inovasi robotika dan tantangan teknologi aplikatif.', 'fa-lightbulb'
WHERE NOT EXISTS (SELECT 1 FROM `categories` WHERE `slug` = 'innovative-challenge');

UPDATE `categories` SET `icon` = 'fa-cubes', `deskripsi` = 'Kategori perakitan robot cepat dan tepat untuk tingkat Sekolah Dasar.' WHERE `slug` = 'fastbuilding-sd' AND (`icon` IS NULL OR `icon` = 'fa-robot');
UPDATE `categories` SET `icon` = 'fa-cube', `deskripsi` = 'Kategori perakitan konstruksi robot dasar untuk tingkat Taman Kanak-Kanak.' WHERE `slug` = 'fastbuilding-tk' AND (`icon` IS NULL OR `icon` = 'fa-robot');
UPDATE `categories` SET `icon` = 'fa-route', `deskripsi` = 'Kompetisi robot pengikut garis berkecepatan tinggi dengan sensor presisi untuk usia 12-18 tahun.' WHERE `slug` = 'line-follower' AND (`icon` IS NULL OR `icon` = 'fa-robot');
UPDATE `categories` SET `icon` = 'fa-lightbulb', `deskripsi` = 'Pameran karya dan proyek inovasi robotika kreatif untuk tingkat SD/MI.' WHERE `slug` = 'creative-innovation-sd' AND (`icon` IS NULL OR `icon` = 'fa-robot');
UPDATE `categories` SET `icon` = 'fa-microchip', `deskripsi` = 'Proyek inovasi teknologi robotika dan otomatisasi untuk tingkat SMP.' WHERE `slug` = 'creative-innovation-smp' AND (`icon` IS NULL OR `icon` = 'fa-robot');
UPDATE `categories` SET `icon` = 'fa-brain', `deskripsi` = 'Inovasi teknologi terapan, AI, dan robotika cerdas untuk tingkat SMA/MA.' WHERE `slug` = 'creative-innovation-sma' AND (`icon` IS NULL OR `icon` = 'fa-robot');
UPDATE `categories` SET `icon` = 'fa-futbol', `deskripsi` = 'Pertandingan sepak bola robot tingkat lanjut kategori senior usia 12-18 tahun.' WHERE `slug` = 'robot-soccer-open-senior' AND (`icon` IS NULL OR `icon` = 'fa-robot');
UPDATE `categories` SET `icon` = 'fa-futbol', `deskripsi` = 'Pertandingan sepak bola robotik kompetitif untuk tingkat SD/MI.' WHERE `slug` = 'robot-soccer-junior' AND (`icon` IS NULL OR `icon` = 'fa-robot');
UPDATE `categories` SET `icon` = 'fa-shield-halved', `deskripsi` = 'Kompetisi tarung robot sumo kelas berat 1 Kg dengan sistem bagan eliminasi.' WHERE `slug` = 'sumo-1kg' AND (`icon` IS NULL OR `icon` = 'fa-robot');
UPDATE `categories` SET `icon` = 'fa-shield', `deskripsi` = 'Kompetisi pertarungan robot sumo kelas dasar dengan adu strategi dan dorongan sensorik.' WHERE `slug` = 'sumo-basic' AND (`icon` IS NULL OR `icon` = 'fa-robot');
UPDATE `categories` SET `icon` = 'fa-code', `deskripsi` = 'Kompetisi logika pemrograman animasi, game, dan algoritma menggunakan Scratch untuk SD.' WHERE `slug` = 'coding-scratch-sd' AND (`icon` IS NULL OR `icon` = 'fa-robot');
