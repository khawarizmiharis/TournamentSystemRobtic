<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin']) && !isset($_SESSION['judge_id'])) {
    header('Location: ../admin/login.php');
    exit;
}

if (!function_exists('isAdminSession')) {
    function isAdminSession(): bool
    {
        return isset($_SESSION['admin']);
    }
}

if (!function_exists('isJudgeSession')) {
    function isJudgeSession(): bool
    {
        return isset($_SESSION['judge_id']);
    }
}

if (!function_exists('canInputScores')) {
    function canInputScores(): bool
    {
        // Penginputan dan pembaruan skor hanya dilakukan oleh Juri (bukan Admin).
        return isJudgeSession();
    }
}

if (!function_exists('canManageCompetition')) {
    function canManageCompetition(): bool
    {
        // Pengelolaan kategori, peserta, grup, sesi, jadwal, dan konfigurasi bagan tetap milik Admin.
        return isAdminSession();
    }
}
