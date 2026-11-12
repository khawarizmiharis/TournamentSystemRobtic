<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/report_helper.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$kategori = $_GET['kategori'] ?? '';

// Validasi keberadaan kategori
if (!kategoriExists($kategori)) {
    die("Kategori tidak valid.");
}

$table = getKategoriTable($kategori);
$conn  = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['excel_file'])) {
    $fileTmp = $_FILES['excel_file']['tmp_name'];

    try {
        $spreadsheet = IOFactory::load($fileTmp);
        $sheet       = $spreadsheet->getActiveSheet();
        $rows        = $sheet->toArray(null, true, true, true);

        // Baris 1 adalah Header, data dimulai dari Baris 2
        for ($i = 2; $i <= count($rows); $i++) {
            $row = $rows[$i];
            $id  = (int)($row['A'] ?? 0); // Kolom A: ID Unik Peserta

            if ($id <= 0) continue;

            $sesi = trim((string)($row['D'] ?? ''));

            // Update data sesi pertandingan berdasarkan ID dan tabel kategori
            $stmt = $conn->prepare("UPDATE `{$table}` SET sesi_pertandingan = ? WHERE id = ?");
            $stmt->bind_param("si", $sesi, $id);
            $stmt->execute();
            $stmt->close();
        }

        header("Location: index.php?kategori=" . urlencode($kategori) . "&status=success");
        exit;

    } catch (Exception $e) {
        die("Gagal mengimpor file: " . $e->getMessage());
    }
}