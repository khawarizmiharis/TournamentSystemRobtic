<?php
require_once __DIR__ . '/../../config/database.php';

$columnsToAdd = [
    'bracket_mode' => "ALTER TABLE categories ADD COLUMN bracket_mode ENUM('none','group','knockout','group_knockout') NOT NULL DEFAULT 'none' AFTER use_bracket",
    'participant_table' => "ALTER TABLE categories ADD COLUMN participant_table VARCHAR(120) NULL DEFAULT NULL AFTER bracket_mode",
    'bracket_key' => "ALTER TABLE categories ADD COLUMN bracket_key VARCHAR(150) NULL DEFAULT NULL AFTER participant_table",
];

foreach ($columnsToAdd as $col => $alterSql) {
    $chk = $conn->query("SHOW COLUMNS FROM categories LIKE '" . $conn->real_escape_string($col) . "'");
    if ($chk && $chk->num_rows === 0) {
        if (!$conn->query($alterSql)) {
            fwrite(STDERR, "Failed adding column {$col}: " . $conn->error . PHP_EOL);
            exit(1);
        }
    }
}

$backfills = [
    "UPDATE categories SET bracket_mode = 'group_knockout', participant_table = 'sumo_1kg', bracket_key = 'Sumo 1 Kg' WHERE slug = 'sumo-1kg' AND (participant_table IS NULL OR participant_table = '')",
    "UPDATE categories SET bracket_mode = 'group', participant_table = 'sumo_basic', bracket_key = 'Sumo Basic' WHERE slug = 'sumo-basic' AND (participant_table IS NULL OR participant_table = '')",
    "UPDATE categories SET bracket_mode = 'knockout', participant_table = 'robot_soccer_junior', bracket_key = 'Robot Soccer Junior' WHERE slug = 'robot-soccer-junior' AND (participant_table IS NULL OR participant_table = '')",
    "UPDATE categories SET bracket_mode = 'knockout', participant_table = 'robot_soccer_open_senior', bracket_key = 'Robot Soccer Senior' WHERE slug = 'robot-soccer-open-senior' AND (participant_table IS NULL OR participant_table = '')",
];

foreach ($backfills as $sql) {
    if (!$conn->query($sql)) {
        fwrite(STDERR, "Backfill failed: " . $conn->error . PHP_EOL);
        exit(1);
    }
}

// Backfill any other use_bracket = 1 categories that might exist
$res = $conn->query("SELECT id, nama, slug FROM categories WHERE use_bracket = 1 AND (participant_table IS NULL OR participant_table = '')");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $tbl = preg_replace('/[^a-z0-9_]/', '_', strtolower($row['slug']));
        $stmt = $conn->prepare("UPDATE categories SET bracket_mode = 'knockout', participant_table = ?, bracket_key = ? WHERE id = ?");
        $stmt->bind_param("ssi", $tbl, $row['nama'], $row['id']);
        $stmt->execute();
        $stmt->close();
    }
}

echo "Migration 20261201_enhance_categories_for_bracket completed successfully." . PHP_EOL;
