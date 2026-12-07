<?php
require_once __DIR__ . '/../../config/database.php';

$chk = $conn->query("SHOW COLUMNS FROM categories LIKE 'evaluation_type'");
if ($chk && $chk->num_rows === 0) {
    if (!$conn->query("ALTER TABLE categories ADD COLUMN evaluation_type ENUM('assessment','match_score') NOT NULL DEFAULT 'match_score' AFTER use_bracket")) {
        fwrite(STDERR, "Failed adding evaluation_type: " . $conn->error . PHP_EOL);
        exit(1);
    }
}

$sqlAssessmentTable = "
CREATE TABLE IF NOT EXISTS assessment_scores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_table VARCHAR(120) NOT NULL,
    participant_id INT NOT NULL,
    judge_id INT NULL,
    kriteria_1 DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    kriteria_2 DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    kriteria_3 DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    skor_akhir DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    catatan VARCHAR(255) DEFAULT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_assessment_participant (category_table, participant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
";
if (!$conn->query($sqlAssessmentTable)) {
    fwrite(STDERR, "Failed creating assessment_scores: " . $conn->error . PHP_EOL);
    exit(1);
}

// Backfill kategori penilaian vs skor pertandingan
$res = $conn->query("SELECT id, nama, slug, use_bracket FROM categories");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $text = strtolower($row['nama'] . ' ' . $row['slug']);
        $isMatchScore = (strpos($text, 'sumo') !== false || strpos($text, 'soccer') !== false);
        $evalType = $isMatchScore ? 'match_score' : 'assessment';

        // Kategori penilaian tidak boleh dipaksa masuk bagan pertandingan skor
        $useBracket = $isMatchScore ? (int) $row['use_bracket'] : 0;
        $bracketMode = $useBracket ? null : 'none';

        if ($useBracket === 0) {
            $stmt = $conn->prepare("UPDATE categories SET evaluation_type = ?, use_bracket = 0, bracket_mode = 'none' WHERE id = ?");
            $stmt->bind_param('si', $evalType, $row['id']);
        } else {
            $stmt = $conn->prepare("UPDATE categories SET evaluation_type = ? WHERE id = ?");
            $stmt->bind_param('si', $evalType, $row['id']);
        }
        $stmt->execute();
        $stmt->close();
    }
}

echo "Migration 20261207_add_evaluation_type_to_categories completed successfully." . PHP_EOL;
