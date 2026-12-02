<?php
require_once __DIR__ . '/../../config/database.php';

$sqls = [
    "ALTER TABLE group_matches MODIFY COLUMN status ENUM('Belum', 'Berlangsung', 'Selesai') DEFAULT 'Belum'",
    "ALTER TABLE knockout_matches MODIFY COLUMN status ENUM('Belum', 'Berlangsung', 'Selesai') DEFAULT 'Belum'",
];

foreach ($sqls as $sql) {
    if (!$conn->query($sql)) {
        fwrite(STDERR, "Migration error: " . $conn->error . PHP_EOL);
        exit(1);
    }
}

echo "Migration 20261130_add_berlangsung_status_to_matches completed successfully." . PHP_EOL;
