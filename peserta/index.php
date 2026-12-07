<?php

// ============================================================
// PESERTA / INDEX.PHP
// ============================================================

require "../includes/auth.php";
require "../config/database.php";
require_once __DIR__ . '/../bracket/helper.php';

$title = "Data Peserta";


// ============================================================
// AMBIL KATEGORI, FILTER, PENCARIAN & PAGINATION DARI URL
// ============================================================

$kategori = $_GET['kategori'] ?? '';
$filterKategori = $_GET['filter_kategori'] ?? '';
$search = trim($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;


// ============================================================
// MAPPING KATEGORI
// ============================================================

$kategoriTableMap = [

    'fastbuilding-sd' => [
        'table' => 'fast_building_sd',
        'nama' => 'Fast Building SD',
        'aliases' => ['Fastbuilding SD']
    ],

    'fastbuilding-tk' => [
        'table' => 'fast_building_tk',
        'nama' => 'Fast Building TK',
        'aliases' => ['Fastbuilding TK']
    ],

    'line-follower' => [
        'table' => 'line_follower',
        'nama' => 'Line Follower | 12-18 Tahun',
        'aliases' => ['Line Follower']
    ],

    'innovative-challenge' => [
        'table' => 'innovative_challenge',
        'nama' => 'Innovative Challenge'
    ],

    'creative-innovation-sd' => [
        'table' => 'creative_innovation_sd',
        'nama' => 'Creative Innovation Tingkat SD/MI',
        'aliases' => ['Creative Innovation SD']
    ],

    'creative-innovation-smp' => [
        'table' => 'creative_innovation_smp',
        'nama' => 'Creative Innovation Tingkat SMP',
        'aliases' => ['Creative Innovation SMP']
    ],

    'creative-innovation-sma' => [
        'table' => 'creative_innovation_sma',
        'nama' => 'Creative Innovation Tingkat SMA/MA',
        'aliases' => ['Creative Innovation SMA']
    ],

    'robot-soccer-open-senior' => [
        'table' => 'robot_soccer_open_senior',
        'nama' => 'Robot Soccer Open Senior | 12-18 Tahun',
        'aliases' => ['Robot Soccer Senior']
    ],

    'robot-soccer-junior' => [
        'table' => 'robot_soccer_junior',
        'nama' => 'Robot Soccer Junior Tingkat SD/MI',
        'aliases' => ['Robot Soccer Junior']
    ],

    'sumo-1kg' => [
        'table' => 'sumo_1kg',
        'nama' => 'Sumo 1 Kg'
    ],

    'sumo-basic' => [
        'table' => 'sumo_basic',
        'nama' => 'Sumo Basic'
    ],

    'coding-scratch-sd' => [
        'table' => 'coding_scratch_sd',
        'nama' => 'Coding Scratch SD'
    ]

];

// Tampilkan dan proses hanya kategori yang terdaftar serta memiliki tabel peserta.
$kategoriMap = [];
$kategoriResult = $conn->query("SELECT * FROM categories ORDER BY id ASC");

if (!$kategoriResult) {
    die("Gagal memuat kategori: " . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
}

$tableResult = $conn->query("
    SELECT TABLE_NAME AS table_name
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
");

if (!$tableResult) {
    die("Gagal memuat tabel peserta: " . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
}

$participantTables = [];
while ($tableRow = $tableResult->fetch_assoc()) {
    $participantTables[$tableRow['table_name']] = true;
}

while ($category = $kategoriResult->fetch_assoc()) {
    $slug = trim((string) ($category['slug'] ?? ''));
    $nama = trim((string) ($category['nama'] ?? ''));

    if ($slug === '' || $nama === '') {
        continue;
    }

    $table = $kategoriTableMap[$slug]['table']
        ?? trim((string) ($category['participant_table'] ?? ''));
    if ($table === '') {
        $table = sanitizeParticipantTableName($slug);
    }

    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        continue;
    }

    if (
        !isset($kategoriTableMap[$slug])
        && (int) ($category['use_bracket'] ?? 0) === 0
        && !isset($participantTables[$table])
    ) {
        if (!ensureBracketParticipantTable($conn, $table, $nama)) {
            die('Gagal menyiapkan tabel peserta dan sesi: ' . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
        }
        $participantTables[$table] = true;
    }

    if (!isset($participantTables[$table])) {
        continue;
    }

    $kategoriMap[$slug] = [
        'table' => $table,
        'nama' => $nama,
    ];
}

// Keep built-in categories importable even when their category records are missing.
foreach ($kategoriTableMap as $slug => $category) {
    $table = $category['table'];

    if (!isset($participantTables[$table])) {
        continue;
    }

    if (!isset($kategoriMap[$slug])) {
        $kategoriMap[$slug] = [
            'table' => $table,
            'nama' => $category['nama'],
        ];
    }

    $kategoriMap[$slug]['aliases'] = $category['aliases'] ?? [];
}


// ============================================================
// VALIDASI KATEGORI
// ============================================================

if ($kategori !== '' && !isset($kategoriMap[$kategori])) {

    http_response_code(404);

    die("Kategori peserta tidak ditemukan.");

}


// ============================================================
// HELPER IMPORT EXCEL (XLSX) TANPA COMPOSER
// ============================================================

function normalizeExcelHeader(string $header): string
{
    $header = trim(mb_strtolower($header));
    $header = preg_replace('/\s+/', '_', $header);
    $header = str_replace(['-', '.', '/', '\\'], '_', $header);
    return trim($header, '_');
}

function excelColumnToNumber(string $column): int
{
    $number = 0;
    $column = strtoupper($column);

    for ($i = 0, $len = strlen($column); $i < $len; $i++) {
        $number = ($number * 26) + (ord($column[$i]) - 64);
    }

    return $number;
}

/**
 * Membaca XLSX langsung menggunakan ZipArchive + SimpleXML.
 * Tidak membutuhkan PhpSpreadsheet / Composer.
 */
function readXlsxRows(string $filePath): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Ekstensi PHP ZipArchive belum aktif. Aktifkan extension=zip di php.ini lalu restart Apache.');
    }

    $zip = new ZipArchive();

    if ($zip->open($filePath) !== true) {
        throw new RuntimeException('File Excel (.xlsx) tidak dapat dibuka.');
    }

    $sharedStrings = [];

    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedXml !== false) {
        $xml = simplexml_load_string($sharedXml);
        if ($xml !== false) {
            $namespaces = $xml->getNamespaces(true);
            $mainNs = $namespaces[''] ?? 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

            foreach ($xml->si as $si) {
                $text = '';
                $si->registerXPathNamespace('a', $mainNs);
                foreach ($si->xpath('.//a:t') ?: [] as $t) {
                    $text .= (string) $t;
                }

                if ($text === '') {
                    $text = (string) $si->t;
                }

                $sharedStrings[] = $text;
            }
        }
    }

    // Ambil sheet pertama dari workbook.
    $workbookXml = $zip->getFromName('xl/workbook.xml');
    $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

    if ($workbookXml === false) {
        $zip->close();
        throw new RuntimeException('Struktur workbook.xlsx tidak valid.');
    }

    $workbook = simplexml_load_string($workbookXml);
    if ($workbook === false) {
        $zip->close();
        throw new RuntimeException('Workbook Excel tidak dapat dibaca.');
    }

    $wbNs = $workbook->getNamespaces(true);
    $wbMain = $wbNs[''] ?? 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    $sheetNodes = $workbook->children($wbMain)->sheets->sheet ?? [];
    if (count($sheetNodes) === 0) {
        $zip->close();
        throw new RuntimeException('Tidak ada worksheet pada file Excel.');
    }

    $firstSheet = $sheetNodes[0];
    $rid = (string) $firstSheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];

    $target = null;

    if ($relsXml !== false) {
        $rels = simplexml_load_string($relsXml);
        if ($rels !== false) {
            foreach ($rels->Relationship as $relationship) {
                $relationshipAttributes = $relationship->attributes();
                if ((string) ($relationshipAttributes['Id'] ?? '') === $rid) {
                    $target = (string) ($relationshipAttributes['Target'] ?? '');
                    break;
                }
            }
        }
    }

    if ($target === null) {
        $target = 'worksheets/sheet1.xml';
    }

    $target = ltrim($target, '/');
    if (strpos($target, 'xl/') !== 0) {
        $target = 'xl/' . $target;
    }

    $sheetXml = $zip->getFromName($target);

    // Beberapa workbook memakai path relatif.
    if ($sheetXml === false) {
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    }

    if ($sheetXml === false) {
        $zip->close();
        throw new RuntimeException('Worksheet pertama tidak ditemukan.');
    }

    $sheet = simplexml_load_string($sheetXml);
    if ($sheet === false) {
        $zip->close();
        throw new RuntimeException('Worksheet Excel tidak dapat dibaca.');
    }

    $sheetNs = $sheet->getNamespaces(true);
    $sheetMain = $sheetNs[''] ?? 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    $rows = [];

    foreach ($sheet->children($sheetMain)->sheetData->row ?? [] as $rowNode) {
        $rowAttributes = $rowNode->attributes();
        $sourceRowNumber = (int) ($rowAttributes['r'] ?? 0);
        $row = [];

        foreach ($rowNode->c as $cell) {
            $cellAttributes = $cell->attributes();
            $cellRef = (string) ($cellAttributes['r'] ?? '');
            preg_match('/([A-Z]+)\d+/', strtoupper($cellRef), $match);

            if (!$match) {
                continue;
            }

            $columnNumber = excelColumnToNumber($match[1]);
            $type = (string) ($cellAttributes['t'] ?? '');
            $value = '';

            if ($type === 'inlineStr') {
                foreach ($cell->is->t ?? [] as $t) {
                    $value .= (string) $t;
                }
            } else {
                $rawValue = (string) ($cell->v ?? '');

                if ($type === 's') {
                    $index = (int) $rawValue;
                    $value = $sharedStrings[$index] ?? '';
                } else if ($type === 'b') {
                    $value = $rawValue === '1' ? 'TRUE' : 'FALSE';
                } else {
                    $value = $rawValue;
                }
            }

            $row[$columnNumber] = trim($value);
        }

        if (!empty($row)) {
            $rows[$sourceRowNumber > 0 ? $sourceRowNumber : count($rows) + 1] = $row;
        }
    }

    $zip->close();

    if (empty($rows)) {
        throw new RuntimeException('File Excel tidak memiliki data.');
    }

    // Ubah nomor kolom menjadi array indeks 0-based.
    $result = [];
    foreach ($rows as $sourceRowNumber => $row) {
        $maxColumn = empty($row) ? 0 : max(array_keys($row));
        $normalized = [];

        for ($i = 1; $i <= $maxColumn; $i++) {
            $normalized[] = $row[$i] ?? '';
        }

        $result[$sourceRowNumber] = $normalized;
    }

    return $result;
}

function findImportColumn(array $headers, array $aliases): ?int
{
    foreach ($aliases as $alias) {
        $alias = normalizeExcelHeader($alias);

        foreach ($headers as $index => $header) {
            if ($header === $alias) {
                return $index;
            }
        }
    }

    return null;
}

function resolveCategorySlug(string $value, array $kategoriMap): ?string
{
    $value = trim($value);

    if ($value === '') {
        return null;
    }

    $normalized = normalizeExcelHeader($value);

    // Bisa menerima slug langsung.
    foreach ($kategoriMap as $slug => $item) {
        if ($normalized === normalizeExcelHeader($slug)) {
            return $slug;
        }

        if ($normalized === normalizeExcelHeader($item['nama'])) {
            return $slug;
        }

        foreach ($item['aliases'] ?? [] as $alias) {
            if ($normalized === normalizeExcelHeader($alias)) {
                return $slug;
            }
        }
    }

    // Pencocokan lebih longgar.
    foreach ($kategoriMap as $slug => $item) {
        $name = normalizeExcelHeader($item['nama']);

        if ($normalized !== '' && (
            strpos($name, $normalized) !== false ||
            strpos($normalized, $name) !== false
        )) {
            return $slug;
        }
    }

    return null;
}

// ============================================================
// PROSES POST
// ============================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    $postKategori = $_POST['kategori_slug'] ?? $kategori;

    // Pada halaman "Semua Peserta", kategori dipilih langsung dari modal tambah.
    if ($action === 'tambah' && $postKategori === '') {
        $postKategori = trim((string) ($_POST['tambah_kategori'] ?? ''));
    }

    // ========================================================
    // IMPORT PESERTA DARI EXCEL
    // ========================================================
    if ($action === 'import_excel') {
        $defaultKategori = trim((string) ($_POST['import_kategori_default'] ?? $postKategori));
        $file = $_FILES['file_excel'] ?? null;

        if (!$file || !isset($file['error'])) {
            die("File Excel belum dipilih.");
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE   => 'Ukuran file melebihi batas upload PHP.',
                UPLOAD_ERR_FORM_SIZE  => 'Ukuran file melebihi batas form.',
                UPLOAD_ERR_PARTIAL    => 'File hanya terupload sebagian.',
                UPLOAD_ERR_NO_FILE    => 'Tidak ada file yang dipilih.',
                UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary PHP tidak tersedia.',
                UPLOAD_ERR_CANT_WRITE => 'File gagal ditulis ke server.',
            ];

            die($uploadErrors[$file['error']] ?? 'Upload file Excel gagal.');
        }

        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if ($extension !== 'xlsx') {
            die("Format file harus .xlsx. Simpan file Excel sebagai Excel Workbook (*.xlsx).");
        }

        try {
            $excelRows = readXlsxRows($file['tmp_name']);
        } catch (Throwable $e) {
            die("Import Excel gagal: " . htmlspecialchars($e->getMessage()));
        }

        if (count($excelRows) < 2) {
            die("Excel harus memiliki minimal 1 baris header dan 1 baris data.");
        }

        // Header may follow title and instruction rows in the provided template.
        $headerRowNumber = null;
        $namaCol = null;
        $sekolahCol = null;
        $namaHeaderFound = false;
        $sekolahHeaderFound = false;
        $headers = [];

        foreach ($excelRows as $rowNumber => $row) {
            $rowHeaders = array_map(
                static fn($value) => normalizeExcelHeader((string) $value),
                $row
            );

            $rowNamaCol = findImportColumn($rowHeaders, [
                'nama_peserta',
                'nama peserta',
                'nama',
                'peserta',
                'nama tim',
                'nama_tim'
            ]);

            $rowSekolahCol = findImportColumn($rowHeaders, [
                'sekolah',
                'asal sekolah',
                'asal_sekolah',
                'nama sekolah'
            ]);

            $namaHeaderFound = $namaHeaderFound || $rowNamaCol !== null;
            $sekolahHeaderFound = $sekolahHeaderFound || $rowSekolahCol !== null;

            if ($rowNamaCol !== null && $rowSekolahCol !== null) {
                $headerRowNumber = $rowNumber;
                $namaCol = $rowNamaCol;
                $sekolahCol = $rowSekolahCol;
                $headers = $rowHeaders;
                break;
            }
        }

        if ($headerRowNumber === null) {
            if (!$namaHeaderFound) {
                die("Kolom 'Nama Peserta' tidak ditemukan di Excel.");
            }

            if (!$sekolahHeaderFound) {
                die("Kolom 'Sekolah' / 'Asal Sekolah' tidak ditemukan di Excel.");
            }

            die("Kolom 'Nama Peserta' dan 'Sekolah' harus berada pada baris header yang sama.");
        }

        $kategoriCol = findImportColumn($headers, [
            'kategori',
            'category',
            'kategori lomba',
            'kategori_lomba'
        ]);

        $sesiCol = findImportColumn($headers, [
            'sesi',
            'sesi pertandingan',
            'sesi_pertandingan',
            'session'
        ]);

        if ($kategoriCol === null && !isset($kategoriMap[$defaultKategori])) {
            die("Kolom 'Kategori' tidak ditemukan. Pilih kategori default pada form import.");
        }

        $success = 0;
        $skipped = 0;
        $errors = [];
        $bracketConfigs = [];

        $conn->begin_transaction();
        foreach ($excelRows as $excelRowNumber => $row) {
            if ($excelRowNumber <= $headerRowNumber) {
                continue;
            }

            $displayRow = $excelRowNumber;

            $namaPeserta = trim((string) ($row[$namaCol] ?? ''));
            $sekolah = trim((string) ($row[$sekolahCol] ?? ''));
            $kategoriValue = $kategoriCol !== null
                ? trim((string) ($row[$kategoriCol] ?? ''))
                : '';

            $sesiPertandingan = $sesiCol !== null
                ? trim((string) ($row[$sesiCol] ?? ''))
                : '';

            // Abaikan baris kosong.
            if ($namaPeserta === '' && $sekolah === '' && $kategoriValue === '' && $sesiPertandingan === '') {
                continue;
            }

            if ($namaPeserta === '') {
                $errors[] = "Baris {$displayRow}: nama peserta kosong.";
                $skipped++;
                continue;
            }

            if ($sekolah === '') {
                $errors[] = "Baris {$displayRow}: sekolah kosong.";
                $skipped++;
                continue;
            }

            $slug = resolveCategorySlug(
                $kategoriValue !== '' ? $kategoriValue : $defaultKategori,
                $kategoriMap
            );

            if ($slug === null) {
                $errors[] = "Baris {$displayRow}: kategori '{$kategoriValue}' tidak dikenali.";
                $skipped++;
                continue;
            }

            $importTable = $kategoriMap[$slug]['table'];
            $importCategoryName = $kategoriMap[$slug]['nama'];

            try {
                $bracketConfig = getKategoriConfig($slug, $conn);
                if ($bracketConfig) {
                    assertBracketCanBeRegenerated($conn, $bracketConfig);
                }
                $stmt = $conn->prepare(
                    "INSERT INTO {$importTable}
                    (nama_peserta, sekolah, kategori, sesi_pertandingan)
                    VALUES (?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "ssss",
                    $namaPeserta,
                    $sekolah,
                    $importCategoryName,
                    $sesiPertandingan
                );

                if (!$stmt->execute()) {
                    throw new RuntimeException('Gagal menyimpan data: ' . $stmt->error);
                }
                $stmt->close();

                if ($bracketConfig) {
                    $bracketConfigs[(int) $bracketConfig['id']] = $bracketConfig;
                }
                $success++;
            } catch (Throwable $e) {
                $errors[] = "Baris {$displayRow}: gagal disimpan - " . $e->getMessage();
                $skipped++;
            }
        }

        try {
            foreach ($bracketConfigs as $bracketConfig) {
                generateAutomaticCategoryBracket($conn, $bracketConfig);
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }

        // Simpan hasil import di session agar tidak hilang saat redirect.
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $_SESSION['import_result'] = [
            'success' => $success,
            'skipped' => $skipped,
            'errors' => array_slice($errors, 0, 20),
        ];

        header(
            "Location: index.php" .
            ($postKategori !== '' ? "?kategori=" . urlencode($postKategori) : "?")
        );
        exit;
    }


    // Validasi kategori untuk tambah/edit/hapus
    if (!isset($kategoriMap[$postKategori])) {

        die("Kategori tidak valid.");

    }


    $table = $kategoriMap[$postKategori]['table'];

    $namaKategori = $kategoriMap[$postKategori]['nama'];


    // ========================================================
    // TAMBAH PESERTA
    // ========================================================

    if ($action === 'tambah') {

        $namaPeserta = trim(
            $_POST['nama_peserta'] ?? ''
        );

        $sekolah = trim(
            $_POST['sekolah'] ?? ''
        );

        $sesiPertandingan = trim(
            $_POST['sesi_pertandingan'] ?? ''
        );


        if ($namaPeserta === '') {
            header(
                "Location: index.php?kategori="
                . urlencode($postKategori)
                . "&status=nama_kosong"
            );
            exit;
        }

        if ($sekolah === '') {
            header(
                "Location: index.php?kategori="
                . urlencode($postKategori)
                . "&status=sekolah_kosong"
            );
            exit;
        }

        // ====================================================
        // INSERT KE TABEL KATEGORI
        // ====================================================

        $bracketConfig = getKategoriConfig($postKategori, $conn);
        $conn->begin_transaction();
        try {
            if ($bracketConfig) {
                assertBracketCanBeRegenerated($conn, $bracketConfig);
            }

            $stmt = $conn->prepare(
                "INSERT INTO {$table}
                (
                    nama_peserta,
                    sekolah,
                    kategori,
                    sesi_pertandingan
                )
                VALUES (?, ?, ?, ?)"
            );
            $stmt->bind_param(
                "ssss",
                $namaPeserta,
                $sekolah,
                $namaKategori,
                $sesiPertandingan
            );
            if (!$stmt->execute()) {
                throw new RuntimeException('Gagal menambahkan peserta: ' . $stmt->error);
            }
            $stmt->close();

            if ($bracketConfig) {
                generateAutomaticCategoryBracket($conn, $bracketConfig);
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }


        header(
            "Location: index.php?kategori="
            . urlencode($postKategori)
            . "&status=added"
        );

        exit;

    }



    // ========================================================
    // EDIT PESERTA
    // ========================================================

    if ($action === 'edit') {

        $id = (int)(
            $_POST['id'] ?? 0
        );


        $namaPeserta = trim(
            $_POST['nama_peserta'] ?? ''
        );


        $sekolah = trim(
            $_POST['sekolah'] ?? ''
        );


        $sesiPertandingan = trim(
            $_POST['sesi_pertandingan'] ?? ''
        );


        if ($id <= 0) {

            die("ID peserta tidak valid.");

        }


        // Ambil data lama
        $stmtOld = $conn->prepare(
            "SELECT
                nama_peserta,
                sekolah
             FROM {$table}
             WHERE id = ?"
        );


        $stmtOld->bind_param(
            "i",
            $id
        );


        $stmtOld->execute();


        $oldData = $stmtOld
            ->get_result()
            ->fetch_assoc();


        if (!$oldData) {

            die("Data peserta tidak ditemukan.");

        }


        // ====================================================
        // UPDATE TABEL KATEGORI
        // ====================================================

        $stmt = $conn->prepare(
            "UPDATE {$table}

             SET
                nama_peserta = ?,
                sekolah = ?,
                kategori = ?,
                sesi_pertandingan = ?

             WHERE id = ?"
        );


        $stmt->bind_param(
            "ssssi",
            $namaPeserta,
            $sekolah,
            $namaKategori,
            $sesiPertandingan,
            $id
        );


        $stmt->execute();


        header(
            "Location: index.php?kategori="
            . urlencode($postKategori)
            . "&status=updated"
        );

        exit;

    }



    // ========================================================
    // HAPUS PESERTA
    // ========================================================

    if ($action === 'hapus') {

        $id = (int)(
            $_POST['id'] ?? 0
        );


        if ($id <= 0) {

            die("ID peserta tidak valid.");

        }


        // Ambil data sebelum dihapus
        $stmtOld = $conn->prepare(
            "SELECT
                nama_peserta,
                sekolah
             FROM {$table}
             WHERE id = ?"
        );


        $stmtOld->bind_param(
            "i",
            $id
        );


        $stmtOld->execute();


        $oldData = $stmtOld
            ->get_result()
            ->fetch_assoc();


        if (!$oldData) {

            die("Data peserta tidak ditemukan.");

        }


        // ====================================================
        // HAPUS DARI TABEL KATEGORI
        // ====================================================

        $bracketConfig = getKategoriConfig($postKategori, $conn);
        $conn->begin_transaction();
        try {
            if ($bracketConfig) {
                assertBracketCanBeRegenerated($conn, $bracketConfig);
            }

            $stmt = $conn->prepare(
                "DELETE FROM {$table}
                 WHERE id = ?"
            );
            $stmt->bind_param("i", $id);
            if (!$stmt->execute()) {
                throw new RuntimeException('Gagal menghapus peserta: ' . $stmt->error);
            }
            $stmt->close();

            if ($bracketConfig) {
                generateAutomaticCategoryBracket($conn, $bracketConfig);
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }


        header(
            "Location: index.php?kategori="
            . urlencode($postKategori)
            . "&status=deleted"
        );

        exit;

    }

}



// ============================================================
// HEADER & NAVBAR
// ============================================================

include "../includes/header.php";
include "../includes/navbar.php";

?>

<style>
:root {
    --src-navy: #071a33;
    --src-blue: #0b4f8a;
    --src-blue-2: #1677c8;
    --src-gold: #d9a441;
    --src-gold-light: #f3d58a;
    --src-green: #16a36a;
    --src-bg: #f4f7fb;
    --src-card: #ffffff;
    --src-text: #142033;
    --src-muted: #6b778c;
    --src-border: #dfe6ef;
    --src-shadow: 0 12px 35px rgba(7, 26, 51, .08);
}

html, body {
    min-height: 100%;
}

body {
    background:
        radial-gradient(circle at 10% 0%, rgba(22,119,200,.10), transparent 28%),
        radial-gradient(circle at 90% 5%, rgba(217,164,65,.10), transparent 25%),
        var(--src-bg);
    color: var(--src-text);
    overflow-x: hidden;
    font-family: Inter, "Segoe UI", Arial, sans-serif;
}

/* Page heading and actions */
.peserta-page-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 22px;
    padding: 22px 24px;
    border: 1px solid var(--src-border);
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 6px 20px rgba(7, 26, 51, .05);
}

.peserta-page-eyebrow {
    margin-bottom: 5px;
    color: var(--src-blue);
    font-size: .72rem;
    font-weight: 750;
    letter-spacing: .08em;
    text-transform: uppercase;
}

.peserta-page-heading h1 {
    margin: 0;
    color: var(--src-navy);
    font-size: clamp(1.35rem, 2.4vw, 1.8rem);
    font-weight: 750;
    letter-spacing: -.025em;
}

.peserta-page-heading p {
    margin: 5px 0 0;
    color: var(--src-muted);
    font-size: .9rem;
}

.peserta-page-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 8px;
}

.peserta-page-actions .btn {
    min-height: 40px;
    padding: 8px 13px;
    border-radius: 9px;
    font-weight: 650;
}

/* Cards */
.card-greentech {
    background: #fff;
    border: 1px solid var(--src-border);
    border-radius: 18px;
    box-shadow: var(--src-shadow);
    color: var(--src-text);
}

.card-greentech .card-header {
    background: linear-gradient(180deg, #fff, #f8fafc);
    border-bottom: 1px solid var(--src-border);
    padding: 15px 20px;
    color: var(--src-navy);
    border-radius: 18px 18px 0 0;
}

.card-greentech .card-header h5 {
    color: var(--src-navy) !important;
}

/* Table */
.table-responsive {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    border-radius: 0 0 18px 18px;
}

.table-greentech {
    width: 100%;
    min-width: 650px;
    --bs-table-bg: #fff;
    --bs-table-color: var(--src-text);
    --bs-table-striped-bg: #f8fafc;
    --bs-table-striped-color: var(--src-text);
    --bs-table-hover-bg: #f4f9ff;
    --bs-table-hover-color: var(--src-text);
    border-color: var(--src-border);
}

.table-greentech thead th {
    background: var(--src-navy);
    color: #fff;
    border-bottom: 0;
    font-weight: 700;
    font-size: 11px;
    letter-spacing: .06em;
    text-transform: uppercase;
    padding: 13px 12px;
}

.table-greentech tbody td {
    padding: 13px 12px;
    border-color: var(--src-border);
    vertical-align: middle;
}

.table-greentech tbody tr {
    background: #fff;
    transition: background-color .15s ease;
}

.table-greentech tbody tr:hover {
    background: #f4f9ff !important;
}

.table-greentech tbody tr:nth-child(even) {
    background: #fbfcfe;
}

/* Badges */
.badge-greentech {
    background: #edf5fd;
    color: var(--src-blue);
    border: 1px solid #d5e7f7;
    font-weight: 700;
    padding: 6px 10px;
    border-radius: 999px;
    font-size: 10px;
    display: inline-flex;
    max-width: 100%;
    white-space: normal;
    line-height: 1.35;
}

/* Buttons */
.btn-greentech-accent {
    background: linear-gradient(135deg, var(--src-gold), #b98320);
    border: none;
    color: #fff;
    font-weight: 750;
    border-radius: 10px;
    transition: .25s ease;
    box-shadow: 0 5px 15px rgba(217,164,65,.20);
}

.btn-greentech-accent:hover {
    color: #fff;
    transform: translateY(-1px);
    box-shadow: 0 8px 22px rgba(217,164,65,.28);
}

.btn-greentech-primary {
    background: linear-gradient(135deg, var(--src-blue-2), var(--src-blue));
    border: none;
    color: #fff;
    font-weight: 750;
    border-radius: 10px;
    transition: .25s ease;
    box-shadow: 0 5px 15px rgba(11,79,138,.16);
}

.btn-greentech-primary:hover {
    color: #fff;
    transform: translateY(-1px);
    box-shadow: 0 8px 22px rgba(11,79,138,.25);
}

.btn-outline-greentech {
    border: 1px solid var(--src-border);
    color: var(--src-navy);
    background: #fff;
    border-radius: 10px;
    font-weight: 650;
    transition: .2s ease;
}

.btn-outline-greentech:hover {
    border-color: var(--src-blue-2);
    color: var(--src-blue);
    background: #f4f9ff;
}

/* Modal */
.modal-greentech {
    background: #fff;
    border: 1px solid var(--src-border);
    color: var(--src-text);
    border-radius: 18px;
    box-shadow: 0 25px 70px rgba(7,26,51,.22);
}

.modal-greentech .modal-header {
    background: linear-gradient(135deg, var(--src-navy), var(--src-blue));
    border-bottom: 0;
    color: #fff;
    border-radius: 18px 18px 0 0;
}

.modal-greentech .modal-title {
    color: #fff !important;
}

.modal-greentech .modal-footer {
    border-top: 1px solid var(--src-border);
    background: #fafbfd;
    border-radius: 0 0 18px 18px;
}

.form-control-greentech,
.form-select-greentech {
    background: #fff;
    border: 1px solid #d7e0eb;
    color: var(--src-text);
    border-radius: 10px;
    min-height: 42px;
}

.form-control-greentech:focus,
.form-select-greentech:focus {
    background: #fff;
    border-color: var(--src-blue-2);
    color: var(--src-text);
    box-shadow: 0 0 0 3px rgba(22,119,200,.10);
}

.form-select-greentech option {
    background: #fff;
    color: var(--src-text);
}

.text-muted-greentech {
    color: var(--src-muted) !important;
}

.form-label {
    color: var(--src-text);
    font-weight: 650;
}

/* Pagination */
.pagination-greentech .page-link {
    background: #fff;
    border-color: var(--src-border);
    color: var(--src-navy);
    border-radius: 8px;
    margin: 0 2px;
}

.pagination-greentech .page-item.active .page-link {
    background: var(--src-blue);
    border-color: var(--src-blue);
    color: #fff;
    font-weight: 700;
}

.pagination-greentech .page-link:hover {
    background: #f1f7fd;
    color: var(--src-blue);
    border-color: #b8cee2;
}

/* Statistic cards */
.src-stat {
    border-radius: 14px;
}

.src-stat .card-body {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.src-stat-value {
    color: var(--src-navy) !important;
    font-size: 1.4rem;
    text-align: right;
}

/* Alert */
.alert {
    border-radius: 14px;
    box-shadow: 0 7px 20px rgba(7,26,51,.06);
}

.import-format-note {
    border-color: var(--src-border) !important;
    background: #f8fafc;
}

.import-format-note .note-title {
    color: var(--src-navy);
}

/* Mobile */
@media (max-width: 768px) {
    .container-fluid {
        padding-left: 12px !important;
        padding-right: 12px !important;
    }

    .peserta-page-heading {
        align-items: stretch;
        flex-direction: column;
        gap: 16px;
        padding: 18px;
    }

    .peserta-page-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        justify-content: stretch;
    }

    .peserta-page-actions .btn {
        width: 100%;
    }

    .src-stat-value {
        font-size: 1.2rem;
    }

    .table-responsive {
        overflow: visible;
    }

    .table-greentech {
        display: block;
        min-width: 0;
    }

    .table-greentech thead {
        display: none;
    }

    .table-greentech tbody {
        display: grid;
        gap: 10px;
        padding: 12px;
    }

    .table-greentech tbody tr {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px 14px;
        padding: 12px;
        border: 1px solid var(--src-border);
        border-radius: 12px;
    }

    .table-greentech tbody td {
        display: block;
        min-width: 0;
        padding: 0 !important;
        border: 0;
        overflow-wrap: anywhere;
    }

    .table-greentech tbody td::before {
        display: block;
        margin-bottom: 3px;
        color: var(--src-muted);
        content: attr(data-label);
        font-size: .64rem;
        font-weight: 750;
        letter-spacing: .04em;
        text-transform: uppercase;
    }

    .table-greentech tbody td:nth-child(1) {
        display: none;
    }

    .table-greentech tbody td:nth-child(2) {
        grid-column: 1 / -1;
    }

    .table-greentech tbody td:last-child {
        grid-column: 1 / -1;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
        padding-top: 9px !important;
        border-top: 1px solid var(--src-border);
    }

    .table-greentech tbody td:last-child::before {
        flex: 0 0 100%;
        margin-bottom: 0;
    }

    .table-greentech tbody td[colspan] {
        grid-column: 1 / -1;
        text-align: center;
    }

    .table-greentech tbody td[colspan]::before {
        display: none;
    }

    .table-greentech tbody td form {
        margin: 0;
    }

    .btn {
        font-size: .82rem;
        padding: 7px 10px;
    }

    .card-greentech {
        border-radius: 15px;
    }
}
</style>

<div id="peserta-management" class="container-fluid px-3 px-md-4 py-4">

<?php
// ============================================================
// JIKA SEMUA PESERTA
// ============================================================
if ($kategori === ''):
?>

<div class="peserta-page-heading">
    <div>
        <div class="peserta-page-eyebrow">Manajemen kompetisi</div>
        <h1>Data Peserta</h1>
        <p>Kelola peserta dan pendaftaran dari seluruh kategori lomba.</p>
    </div>
    <div class="peserta-page-actions">
        <button type="button" class="btn btn-greentech-accent" data-bs-toggle="modal" data-bs-target="#modalTambah" title="Tambah Peserta">
            <i class="fas fa-plus me-1"></i> Tambah Peserta
        </button>
        <button type="button" class="btn btn-greentech-primary" data-bs-toggle="modal" data-bs-target="#modalImportExcel" title="Import Excel">
            <i class="fas fa-file-import me-1"></i> Import Excel
        </button>
        <a href="../helpers/export_excel.php" class="btn btn-outline-greentech" title="Export Excel">
            <i class="fas fa-file-excel text-success me-1"></i> Export Excel
        </a>
        <a href="../helpers/export_pdf.php" class="btn btn-outline-greentech" target="_blank" title="Unduh PDF">
            <i class="fas fa-file-pdf text-danger me-1"></i> Export PDF
        </a>
    </div>
</div>

    <?php
    // AMBIL SEMUA PESERTA DENGAN FILTER KATEGORI, PENCARIAN & PAGINATION
    $semuaPeserta = [];
    
    // Tentukan list kategori yang akan diloop berdasarkan filter
    $targetKategoriMap = $kategoriMap;
    if ($filterKategori !== '' && isset($kategoriMap[$filterKategori])) {
        $targetKategoriMap = [$filterKategori => $kategoriMap[$filterKategori]];
    }

    foreach ($targetKategoriMap as $slug => $item) {
        $tableName = $item['table'];

        $whereClauses = [];
        $params = [];
        $types = "";

        if ($search !== '') {
            $whereClauses[] = "(nama_peserta LIKE ? OR sekolah LIKE ? OR sesi_pertandingan LIKE ?)";
            $searchTerm = "%{$search}%";
            $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm]);
            $types .= "sss";
        }

        $whereSql = !empty($whereClauses) ? " WHERE " . implode(" AND ", $whereClauses) : "";
        $queryStr = "SELECT id, nama_peserta, sekolah, kategori, sesi_pertandingan FROM {$tableName}{$whereSql} ORDER BY id ASC";
        
        $stmtQuery = $conn->prepare($queryStr);
        if (!empty($params)) {
            $stmtQuery->bind_param($types, ...$params);
        }
        
        $stmtQuery->execute();
        $result = $stmtQuery->get_result();

        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $row['kategori_slug'] = $slug;
                $semuaPeserta[] = $row;
            }
        }
    }

    $totalSemua = count($semuaPeserta);
    $semuaPesertaPaginated = array_slice($semuaPeserta, $offset, $limit);
    $totalPagesAll = max(1, ceil($totalSemua / $limit));
    ?>

    <?php
    // NOTIFIKASI HASIL IMPORT UNTUK HALAMAN SEMUA PESERTA
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $importResultAll = $_SESSION['import_result'] ?? null;
    unset($_SESSION['import_result']);
    ?>

    <?php if ($importResultAll): ?>
        <div class="alert <?= $importResultAll['success'] > 0 ? 'alert-success' : 'alert-warning' ?> alert-dismissible fade show">
            <strong>📥 Import selesai.</strong>
            Berhasil: <strong><?= (int) $importResultAll['success'] ?></strong> data.
            <?php if ((int) $importResultAll['skipped'] > 0): ?>
                Dilewati/gagal: <strong><?= (int) $importResultAll['skipped'] ?></strong>.
            <?php endif; ?>

            <?php if (!empty($importResultAll['errors'])): ?>
                <details class="mt-2">
                    <summary>Lihat detail baris yang dilewati</summary>
                    <ul class="mb-0 mt-2 small">
                        <?php foreach ($importResultAll['errors'] as $error): ?>
                            <li><?= htmlspecialchars($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            <?php endif; ?>

            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    <?php endif; ?>

    <!-- FORM PENCARIAN & PEMILAHAN / FILTER KATEGORI -->
    <div class="card card-greentech mb-4">
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-center">
                <div class="col-12 col-md-4">
                    <select name="filter_kategori" class="form-select form-select-greentech">
                        <option value="">-- Pilih Kategori (Semua) --</option>
                        <?php foreach ($kategoriMap as $slugKey => $val): ?>
                            <option value="<?= $slugKey ?>" <?= ($filterKategori === $slugKey) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($val['nama']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <input type="text" name="search" class="form-control form-control-greentech" placeholder="Cari nama peserta, sekolah, atau sesi..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="col-12 col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-greentech-accent w-100">Filter</button>
                    <?php if ($search !== '' || $filterKategori !== ''): ?>
                        <a href="index.php" class="btn btn-outline-greentech" title="Reset">Reset</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- TOTAL PESERTA STATS -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6">
            <div class="card card-greentech src-stat">
                <div class="card-body py-3">
                    <h6 class="text-muted-greentech small mb-1">Total Peserta Ditampilkan</h6>
                    <h2 class="fw-bold mb-0 src-stat-value"><?= $totalSemua ?></h2>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6">
            <div class="card card-greentech src-stat">
                <div class="card-body py-3">
                    <h6 class="text-muted-greentech small mb-1">Kategori Aktif</h6>
                    <h2 class="fw-bold mb-0 src-stat-value"><?= $filterKategori !== '' ? htmlspecialchars($kategoriMap[$filterKategori]['nama']) : 'Semua Kategori' ?></h2>
                </div>
            </div>
        </div>
    </div>

    <!-- TABEL SEMUA PESERTA -->
    <div class="card card-greentech mb-4">
        <div class="card-header">
            <h5 class="mb-0 fw-bold fs-6">📋 Data Peserta</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-greentech align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3 ps-md-4" style="width: 60px;">No</th>
                            <th>Nama Peserta</th>
                            <th>Sekolah</th>
                            <th>Kategori</th>
                            <th>Sesi</th>
                            <th class="pe-3 pe-md-4" style="width: 120px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (count($semuaPesertaPaginated) > 0): ?>
                        <?php foreach ($semuaPesertaPaginated as $index => $row): ?>
                            <tr>
                                <td data-label="No" class="ps-3 ps-md-4"><?= $offset + $index + 1 ?></td>
                                <td data-label="Nama Peserta">
                                    <strong><?= htmlspecialchars($row['nama_peserta']) ?></strong>
                                </td>
                                <td data-label="Sekolah"><?= htmlspecialchars($row['sekolah']) ?></td>
                                <td data-label="Kategori">
                                    <span class="badge badge-greentech">
                                        <?= htmlspecialchars($row['kategori'] ?? $kategoriMap[$row['kategori_slug']]['nama']) ?>
                                    </span>
                                </td>
                                <td data-label="Sesi"><?= htmlspecialchars($row['sesi_pertandingan'] ?? '-') ?></td>
                                <td data-label="Aksi" class="pe-3 pe-md-4">
                                    <a href="index.php?kategori=<?= urlencode($row['kategori_slug']) ?>" class="btn btn-outline-greentech btn-sm">
                                        Kelola
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted-greentech">
                                Belum ada data peserta yang ditemukan.
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- PAGINATION SEMUA PESERTA -->
    <?php if ($totalPagesAll > 1): ?>
        <nav aria-label="Page navigation" class="mb-4">
            <ul class="pagination pagination-greentech justify-content-center">
                <?php for ($i = 1; $i <= $totalPagesAll; $i++): ?>
                    <li class="page-item <?= ($page === $i) ? 'active' : '' ?>">
                        <a class="page-link" href="index.php?page=<?= $i ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?><?= $filterKategori !== '' ? '&filter_kategori=' . urlencode($filterKategori) : '' ?>"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
            </ul>
        </nav>
    <?php endif; ?>


    <!-- MODAL TAMBAH PESERTA - HALAMAN SEMUA KATEGORI -->
    <div class="modal fade" id="modalTambah" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content modal-greentech">
                <form method="POST" id="formTambahAll">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold fs-6">➕ Tambah Peserta</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">
                        <input type="hidden" name="action" value="tambah">
                        <input type="hidden" name="kategori_slug" id="tambah_kategori_slug" value="">

                        <div class="mb-3">
                            <label class="form-label small">Kategori <span class="text-danger">*</span></label>
                            <select name="tambah_kategori" id="tambah_kategori"
                                    class="form-select form-select-greentech" required>
                                <option value="">-- Pilih Kategori --</option>
                                <?php foreach ($kategoriMap as $slugKey => $val): ?>
                                    <option value="<?= htmlspecialchars($slugKey) ?>">
                                        <?= htmlspecialchars($val['nama']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small">Nama Peserta <span class="text-danger">*</span></label>
                            <input type="text" name="nama_peserta"
                                   class="form-control form-control-greentech"
                                   placeholder="Masukkan nama peserta" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small">Sekolah <span class="text-danger">*</span></label>
                            <input type="text" name="sekolah"
                                   class="form-control form-control-greentech"
                                   placeholder="Masukkan nama sekolah" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small">Sesi Pertandingan</label>
                            <input type="text" name="sesi_pertandingan"
                                   class="form-control form-control-greentech"
                                   placeholder="Contoh: Sesi 1">
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-greentech btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-greentech-accent btn-sm">
                            <i class="fas fa-save"></i> Simpan Peserta
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL IMPORT EXCEL - HALAMAN SEMUA KATEGORI -->
    <div class="modal fade" id="modalImportExcel" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content modal-greentech">
                <form method="POST" enctype="multipart/form-data" id="formImportExcelAll">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold fs-6">📥 Import Data Peserta</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">
                        <input type="hidden" name="action" value="import_excel">
                        <input type="hidden" name="kategori_slug" value="">

                        <div class="mb-3">
                            <label class="form-label small">Kategori Default</label>
                            <select name="import_kategori_default" class="form-select form-select-greentech">
                                <option value="">-- Gunakan kolom Kategori dari Excel --</option>
                                <?php foreach ($kategoriMap as $slugKey => $val): ?>
                                    <option value="<?= htmlspecialchars($slugKey) ?>">
                                        <?= htmlspecialchars($val['nama']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text text-muted-greentech">
                                Jika Excel tidak memiliki kolom Kategori, pilih kategori yang akan digunakan untuk semua baris.
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small">File Excel (.xlsx) <span class="text-danger">*</span></label>
                            <input type="file" name="file_excel"
                                   class="form-control form-control-greentech"
                                   accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                   required>
                        </div>

                        <div class="p-3 rounded border" style="border-color: var(--border) !important; background: rgba(0,0,0,.15);">
                            <div class="fw-bold mb-2" style="color:var(--neon-cyan);">
                                Format kolom Excel
                            </div>
                            <div class="small text-muted-greentech">
                                <div><strong>Wajib:</strong> Nama Peserta, Sekolah</div>
                                <div><strong>Opsional:</strong> Kategori, Sesi Pertandingan</div>
                                <div class="mt-2">Contoh header:</div>
                                <code>Nama Peserta | Sekolah | Kategori | Sesi Pertandingan</code>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-greentech btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-greentech-primary btn-sm">
                            <i class="fas fa-file-import"></i> Mulai Import
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

<?php
// ============================================================
// JIKA MEMILIH KATEGORI KHUSUS
// ============================================================
else:

    $dataKategori = $kategoriMap[$kategori];
    $table = $dataKategori['table'];
    $judulKategori = $dataKategori['nama'];

    // HITUNG TOTAL DENGAN PENCARIAN
    $whereQuery = "";
    $paramsQuery = [];
    $typesQuery = "";

    if ($search !== '') {
        $whereQuery = " WHERE nama_peserta LIKE ? OR sekolah LIKE ? OR sesi_pertandingan LIKE ?";
        $searchTerm = "%{$search}%";
        $paramsQuery = [$searchTerm, $searchTerm, $searchTerm];
        $typesQuery = "sss";
    }

    $countStmt = $conn->prepare("SELECT COUNT(*) as total FROM {$table}{$whereQuery}");
    if (!empty($paramsQuery)) {
        $countStmt->bind_param($typesQuery, ...$paramsQuery);
    }
    $countStmt->execute();
    $totalRows = $countStmt->get_result()->fetch_assoc()['total'];
    $totalPages = max(1, ceil($totalRows / $limit));

    // AMBIL DATA PESERTA DENGAN LIMIT & OFFSET
    $dataQueryStr = "SELECT * FROM {$table}{$whereQuery} ORDER BY id ASC LIMIT ? OFFSET ?";
    $dataStmt = $conn->prepare($dataQueryStr);

    if (!empty($paramsQuery)) {
        $bindTypes = $typesQuery . "ii";
        $bindParams = array_merge($paramsQuery, [$limit, $offset]);
        $dataStmt->bind_param($bindTypes, ...$bindParams);
    } else {
        $dataStmt->bind_param("ii", $limit, $offset);
    }

    $dataStmt->execute();
    $queryResult = $dataStmt->get_result();

    $rows = [];
    while ($row = $queryResult->fetch_assoc()) {
        $rows[] = $row;
    }
?>

    <!-- HEADER KATEGORI -->
<div class="peserta-page-heading">
    <div>
        <div class="peserta-page-eyebrow">Peserta per kategori</div>
        <h1><?= htmlspecialchars($judulKategori) ?></h1>
        <p>Kelola data dan sesi pertandingan untuk kategori ini.</p>
    </div>
    <div class="peserta-page-actions">
        <a href="index.php" class="btn btn-outline-greentech">
            <i class="fas fa-arrow-left me-1"></i> Semua Peserta
        </a>
        <button type="button" class="btn btn-greentech-primary" data-bs-toggle="modal" data-bs-target="#modalImportExcel">
            <i class="fas fa-file-import me-1"></i> Import Excel
        </button>
        <button type="button" class="btn btn-greentech-accent" data-bs-toggle="modal" data-bs-target="#modalTambah">
            <i class="fas fa-plus me-1"></i> Tambah Peserta
        </button>
    </div>
</div>

    <!-- NOTIFIKASI -->
    <?php
    $status = $_GET['status'] ?? '';

    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $importResult = $_SESSION['import_result'] ?? null;
    unset($_SESSION['import_result']);
    ?>

    <?php if ($importResult): ?>
        <div class="alert <?= $importResult['success'] > 0 ? 'alert-success' : 'alert-warning' ?> alert-dismissible fade show">
            <strong>📥 Import selesai.</strong>
            Berhasil: <strong><?= (int) $importResult['success'] ?></strong>
            data.
            <?php if ((int) $importResult['skipped'] > 0): ?>
                Dilewati/gagal: <strong><?= (int) $importResult['skipped'] ?></strong>.
            <?php endif; ?>

            <?php if (!empty($importResult['errors'])): ?>
                <details class="mt-2">
                    <summary>Lihat detail baris yang dilewati</summary>
                    <ul class="mb-0 mt-2 small">
                        <?php foreach ($importResult['errors'] as $error): ?>
                            <li><?= htmlspecialchars($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            <?php endif; ?>

            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    <?php endif; ?>

    <?php if ($status === 'added'): ?>
        <div class="alert alert-success alert-dismissible fade show">
            ✅ Peserta berhasil ditambahkan.
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    <?php elseif ($status === 'sekolah_kosong'): ?>
        <div class="alert alert-warning alert-dismissible fade show">
            ⚠️ Nama sekolah wajib diisi.
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    <?php elseif ($status === 'updated'): ?>
        <div class="alert alert-success alert-dismissible fade show">
            ✅ Data peserta berhasil diperbarui.
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    <?php elseif ($status === 'deleted'): ?>
        <div class="alert alert-success alert-dismissible fade show">
            ✅ Peserta berhasil dihapus.
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    <?php endif; ?>

    <!-- FORM PENCARIAN -->
    <div class="card card-greentech mb-4">
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-center">
                <input type="hidden" name="kategori" value="<?= htmlspecialchars($kategori) ?>">
                <div class="col-12 col-md-10">
                    <input type="text" name="search" class="form-control form-control-greentech" placeholder="Cari berdasarkan nama peserta, sekolah, atau sesi..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="col-12 col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-greentech-accent w-100">Cari</button>
                    <?php if ($search !== ''): ?>
                        <a href="index.php?kategori=<?= urlencode($kategori) ?>" class="btn btn-outline-greentech">Reset</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- INFO TOTAL -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="card card-greentech src-stat">
                <div class="card-body py-3">
                    <div class="text-muted-greentech small mb-1">Total Peserta Kategori Ini</div>
                    <h2 class="fw-bold mb-0 src-stat-value"><?= $totalRows ?></h2>
                </div>
            </div>
        </div>
    </div>

    <!-- TABEL PESERTA KATEGORI -->
    <div class="card card-greentech mb-4">
        <div class="card-header">
            <h5 class="mb-0 fw-bold fs-6">📋 Data Peserta Kategori</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-greentech align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3 ps-md-4" style="width:60px">No</th>
                            <th>Nama Peserta</th>
                            <th>Sekolah</th>
                            <th>Kategori</th>
                            <th>Sesi Pertandingan</th>
                            <th class="pe-3 pe-md-4" style="width:120px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (count($rows) > 0): ?>
                        <?php foreach ($rows as $index => $row): ?>
                            <tr>
                                <td data-label="No" class="ps-3 ps-md-4"><?= $offset + $index + 1 ?></td>
                                <td data-label="Nama Peserta"><strong><?= htmlspecialchars($row['nama_peserta']) ?></strong></td>
                                <td data-label="Sekolah"><?= htmlspecialchars($row['sekolah']) ?></td>
                                <td data-label="Kategori">
                                    <span class="badge badge-greentech">
                                        <?= htmlspecialchars($row['kategori'] ?? $judulKategori) ?>
                                    </span>
                                </td>
                                <td data-label="Sesi Pertandingan"><?= htmlspecialchars($row['sesi_pertandingan'] ?? '-') ?></td>
                                <td data-label="Aksi" class="pe-3 pe-md-4">
                                    <button type="button" class="btn btn-greentech-primary btn-sm btn-edit"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalEdit"
                                        data-id="<?= (int)$row['id'] ?>"
                                        data-nama="<?= htmlspecialchars($row['nama_peserta'], ENT_QUOTES) ?>"
                                        data-sekolah="<?= htmlspecialchars($row['sekolah'], ENT_QUOTES) ?>"
                                        data-sesi="<?= htmlspecialchars($row['sesi_pertandingan'] ?? '', ENT_QUOTES) ?>">
                                        Edit
                                    </button>

                                    <form method="POST" class="d-inline" onsubmit="return confirm('Yakin ingin menghapus peserta ini?');">
                                        <input type="hidden" name="action" value="hapus">
                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                        <input type="hidden" name="kategori_slug" value="<?= htmlspecialchars($kategori) ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted-greentech">
                                Belum ada peserta di kategori ini.
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- PAGINATION KATEGORI -->
    <?php if ($totalPages > 1): ?>
        <nav aria-label="Page navigation" class="mb-4">
            <ul class="pagination pagination-greentech justify-content-center">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <li class="page-item <?= ($page === $i) ? 'active' : '' ?>">
                        <a class="page-link" href="index.php?kategori=<?= urlencode($kategori) ?>&page=<?= $i ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
            </ul>
        </nav>
    <?php endif; ?>

    <!-- MODAL TAMBAH PESERTA -->
    <div class="modal fade" id="modalTambah" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content modal-greentech">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold fs-6">➕ Tambah Peserta</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="tambah">
                        <input type="hidden" name="kategori_slug" value="<?= htmlspecialchars($kategori) ?>">

                        <div class="mb-3">
                            <label class="form-label text-muted-greentech small">Kategori</label>
                            <input type="text" class="form-control form-control-greentech" value="<?= htmlspecialchars($judulKategori) ?>" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small">Nama Peserta</label>
                            <input type="text" name="nama_peserta" class="form-control form-control-greentech" placeholder="Masukkan nama peserta" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small">Sekolah</label>
                            <input type="text" name="sekolah" class="form-control form-control-greentech" placeholder="Masukkan nama sekolah" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small">Sesi Pertandingan</label>
                            <input type="text" name="sesi_pertandingan" class="form-control form-control-greentech" placeholder="Contoh: Sesi 1">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-greentech btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-greentech-accent btn-sm">Simpan Peserta</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL EDIT PESERTA -->
    <div class="modal fade" id="modalEdit" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content modal-greentech">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold fs-6">✏️ Edit Peserta</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="id" id="edit_id">
                        <input type="hidden" name="kategori_slug" value="<?= htmlspecialchars($kategori) ?>">

                        <div class="mb-3">
                            <label class="form-label text-muted-greentech small">Kategori</label>
                            <input type="text" class="form-control form-control-greentech" value="<?= htmlspecialchars($judulKategori) ?>" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small">Nama Peserta</label>
                            <input type="text" name="nama_peserta" id="edit_nama" class="form-control form-control-greentech" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small">Sekolah</label>
                            <input type="text" name="sekolah" id="edit_sekolah" class="form-control form-control-greentech" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small">Sesi Pertandingan</label>
                            <input type="text" name="sesi_pertandingan" id="edit_sesi" class="form-control form-control-greentech">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-greentech btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-greentech-accent btn-sm">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>


    <!-- MODAL IMPORT EXCEL -->
    <div class="modal fade" id="modalImportExcel" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content modal-greentech">
                <form method="POST" enctype="multipart/form-data">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold fs-6">📥 Import Data Peserta</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">
                        <input type="hidden" name="action" value="import_excel">
                        <input type="hidden" name="kategori_slug" value="<?= htmlspecialchars($kategori) ?>">

                        <div class="mb-3">
                            <label class="form-label small">Kategori Default</label>
                            <select name="import_kategori_default" class="form-select form-select-greentech">
                                <option value="">-- Gunakan kolom Kategori dari Excel --</option>
                                <?php foreach ($kategoriMap as $slugKey => $val): ?>
                                    <option
                                        value="<?= htmlspecialchars($slugKey) ?>"
                                        <?= ($kategori !== '' && $kategori === $slugKey) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($val['nama']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text text-muted-greentech">
                                Jika Excel tidak memiliki kolom Kategori, kategori ini akan digunakan.
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small">File Excel (.xlsx)</label>
                            <input
                                type="file"
                                name="file_excel"
                                class="form-control form-control-greentech"
                                accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                required>
                        </div>

                        <div class="import-format-note p-3 rounded border">
                            <div class="note-title fw-bold mb-2">
                                Format kolom Excel
                            </div>
                            <div class="small text-muted-greentech">
                                <div><strong>Wajib:</strong> Nama Peserta, Sekolah</div>
                                <div><strong>Opsional:</strong> Kategori, Sesi Pertandingan</div>
                                <div class="mt-2">Contoh header:</div>
                                <code>Nama Peserta | Sekolah | Kategori | Sesi Pertandingan</code>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-greentech btn-sm" data-bs-dismiss="modal">
                            Batal
                        </button>
                        <button type="submit" class="btn btn-greentech-primary btn-sm">
                            <i class="fas fa-file-import"></i> Mulai Import
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

<?php endif; ?>

</div>

<!-- JAVASCRIPT MODAL EDIT -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Modal Tambah dari halaman "Semua Peserta"
    const tambahKategori = document.getElementById('tambah_kategori');
    const tambahKategoriSlug = document.getElementById('tambah_kategori_slug');

    if (tambahKategori && tambahKategoriSlug) {
        tambahKategori.addEventListener('change', function () {
            tambahKategoriSlug.value = this.value;
        });

        const formTambahAll = document.getElementById('formTambahAll');
        if (formTambahAll) {
            formTambahAll.addEventListener('submit', function (e) {
                if (!tambahKategori.value) {
                    e.preventDefault();
                    alert('Silakan pilih kategori peserta terlebih dahulu.');
                    tambahKategori.focus();
                    return;
                }
                tambahKategoriSlug.value = tambahKategori.value;
            });
        }
    }

    document.querySelectorAll('.btn-edit').forEach(function (button) {
        button.addEventListener('click', function () {
            const id = document.getElementById('edit_id');
            const nama = document.getElementById('edit_nama');
            const sekolah = document.getElementById('edit_sekolah');
            const sesi = document.getElementById('edit_sesi');

            if (id) id.value = this.dataset.id;
            if (nama) nama.value = this.dataset.nama;
            if (sekolah) sekolah.value = this.dataset.sekolah;
            if (sesi) sesi.value = this.dataset.sesi;
        });
    });
});
</script>

<?php include "../includes/footer.php"; ?>