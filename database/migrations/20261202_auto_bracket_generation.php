<?php
require_once __DIR__ . '/../../config/database.php';

$sql = "
    CREATE TABLE IF NOT EXISTS bracket_category_state (
        category_id INT NOT NULL,
        phase VARCHAR(20) NOT NULL,
        participant_hash CHAR(64) NOT NULL,
        confirmed_hash CHAR(64) DEFAULT NULL,
        confirmed_at DATETIME DEFAULT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (category_id, phase)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
";

if (!$conn->query($sql)) {
    fwrite(STDERR, 'Gagal membuat status konfirmasi bagan: ' . $conn->error . PHP_EOL);
    exit(1);
}

echo "Migration 20261202_auto_bracket_generation completed successfully." . PHP_EOL;
