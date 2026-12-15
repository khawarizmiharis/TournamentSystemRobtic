<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../bracket/helper.php';

if (!ensureAssessmentScoreSchema($conn)) {
    fwrite(STDERR, "Failed enhancing assessment_scores: " . $conn->error . PHP_EOL);
    exit(1);
}

echo "Migration 20261214_enhance_assessment_scores completed successfully." . PHP_EOL;
