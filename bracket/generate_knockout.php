<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helper.php';

$kategori = trim($_GET['kategori'] ?? '');
$config = getKategoriConfig($kategori, $conn);
if (!$config) {
    http_response_code(404);
    exit('Kategori bagan tidak ditemukan.');
}

$conn->begin_transaction();
try {
    if ($config['mode'] === 'group_knockout') {
        $generated = generateGroupKnockoutPhase($conn, $config);
        if (!$generated) {
            throw new RuntimeException('Fase grup harus selesai sebelum knockout dibuat.');
        }
    } elseif ($config['mode'] === 'knockout') {
        generateAutomaticCategoryBracket($conn, $config);
    } else {
        throw new RuntimeException('Kategori ini tidak menggunakan format knockout.');
    }
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    throw $e;
}

$redirect = $config['urls']['knockout_url'] ?: 'index.php';
$separator = strpos($redirect, '?') === false ? '?' : '&';
header('Location: ' . $redirect . $separator . 'status=generated');
exit;
