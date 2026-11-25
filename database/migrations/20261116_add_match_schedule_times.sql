CREATE TABLE IF NOT EXISTS `match_schedule_times` (
  `source` enum('session','group','knockout') NOT NULL,
  `category_key` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `match_id` int(11) NOT NULL,
  `waktu_mulai` time DEFAULT NULL,
  PRIMARY KEY (`source`, `category_key`, `match_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `match_schedule_times`
  MODIFY `category_key` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL;
