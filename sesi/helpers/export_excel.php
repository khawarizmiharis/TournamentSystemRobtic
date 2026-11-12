<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../helpers/report_helper.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$kategori = $_GET['kategori'] ?? '';

if (!kategoriExists($kategori)) {
    die("Kategori tidak valid.");
}

$pesertaList  = getPesertaByKategori($kategori);
$kategoriNama = getKategoriNama($kategori);

$spreadsheet = new Spreadsheet();
$sheet       = $spreadsheet->getActiveSheet();

// Set Header
$sheet->fromArray(['ID', 'Nama Peserta', 'Sekolah', 'Sesi Pertandingan', 'Skor Akhir'], NULL, 'A1');

// Isi Data
$rowIndex = 2;
foreach ($pesertaList as $r) {
    $sheet->fromArray([
        $r['id'],
        $r['nama_peserta'],
        $r['sekolah'],
        $r['sesi_pertandingan'] ?? '-',
        $r['skor_akhir'] ?? 0
    ], NULL, "A{$rowIndex}");
    $rowIndex++;
}

$filename = "Sesi_" . preg_replace('/[^A-Za-z0-9_]/', '_', $kategori) . ".xlsx";

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;