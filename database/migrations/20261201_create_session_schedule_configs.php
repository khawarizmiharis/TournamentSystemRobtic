<?php
require_once __DIR__ . '/../../config/database.php';

$sql = "
CREATE TABLE IF NOT EXISTS session_schedule_configs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_table VARCHAR(120) NOT NULL UNIQUE,
    category_slug VARCHAR(150) NOT NULL DEFAULT '',
    start_time TIME NOT NULL DEFAULT '08:00:00',
    slot_duration_minutes INT NOT NULL DEFAULT 15,
    break_minutes INT NOT NULL DEFAULT 5,
    max_per_session INT NOT NULL DEFAULT 4,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
";

if (!$conn->query($sql)) {
    fwrite(STDERR, "Migration error: " . $conn->error . PHP_EOL);
    exit(1);
}

echo "Migration 20261201_create_session_schedule_configs completed successfully." . PHP_EOL;
