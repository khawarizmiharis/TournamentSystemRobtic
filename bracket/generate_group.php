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
    if ($config['mode'] !== 'group_knockout') {
        throw new RuntimeException('Kategori ini tidak menggunakan fase knockout setelah grup.');
    }
    $generated = generateGroupKnockoutPhase($conn, $config);
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    throw $e;
}

$phase = $generated ? 'knockout_generated' : 'group_incomplete';
$redirect = $generated
    ? ($config['urls']['knockout_url'] ?: 'index.php')
    : ($config['urls']['group_url'] ?: 'index.php');
$separator = strpos($redirect, '?') === false ? '?' : '&';
header('Location: ' . $redirect . $separator . 'status=' . $phase);
exit;
