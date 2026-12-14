<?php

/**
 * ==========================================================
 * TOURNAMENT - REPORT HELPER
 * File: helpers/report_helper.php
 * ==========================================================
 *
 * Digunakan untuk:
 * - Pemetaan kategori yang terdaftar
 * - Mengambil semua peserta
 * - Mengambil peserta per kategori
 * - Import batch peserta
 * - Menghitung peserta
 * - Menghitung kategori
 */


/*
|--------------------------------------------------------------------------
| LOAD CONFIG
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../library/config.php';
require_once __DIR__ . '/../bracket/helper.php';


/*
|--------------------------------------------------------------------------
| PETA TABEL UNTUK KATEGORI LEGACY
|--------------------------------------------------------------------------
|
| SLUG => TABLE DATABASE + NAMA KATEGORI
|
*/

$legacyKategoriMap = [

    'fastbuilding-sd' => [

        'table' => 'fast_building_sd',

        'nama' => 'Fast Building SD'

    ],


    'fastbuilding-tk' => [

        'table' => 'fast_building_tk',

        'nama' => 'Fast Building TK'

    ],


    'line-follower' => [

        'table' => 'line_follower',

        'nama' => 'Line Follower | 12-18 Tahun'

    ],


    'innovative-challenge' => [

        'table' => 'innovative_challenge',

        'nama' => 'Innovative Challenge'

    ],


    'creative-innovation-sd' => [

        'table' => 'creative_innovation_sd',

        'nama' => 'Creative Innovation Tingkat SD/MI'

    ],


    'creative-innovation-smp' => [

        'table' => 'creative_innovation_smp',

        'nama' => 'Creative Innovation Tingkat SMP'

    ],


    'creative-innovation-sma' => [

        'table' => 'creative_innovation_sma',

        'nama' => 'Creative Innovation Tingkat SMA/MA'

    ],


    'coding-scratch-sd' => [

        'table' => 'coding_scratch_sd',

        'nama' => 'Coding Scratch SD'

    ],


    'robot-soccer-junior' => [

        'table' => 'robot_soccer_junior',

        'nama' => 'Robot Soccer Junior'

    ],


    'robot-soccer-open-senior' => [

        'table' => 'robot_soccer_open_senior',

        'nama' => 'Robot Soccer Open Senior'

    ],


    'sumo-1kg' => [

        'table' => 'sumo_1kg',

        'nama' => 'Sumo 1 Kg'

    ],


    'sumo-basic' => [

        'table' => 'sumo_basic',

        'nama' => 'Sumo Basic'

    ]

];

$kategoriMap = [];
$categoryResult = $conn->query("
    SELECT nama, slug, participant_table
    FROM categories
    ORDER BY id ASC
");

if (!$categoryResult) {
    die('Gagal memuat kategori terdaftar: ' . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
}

while ($category = $categoryResult->fetch_assoc()) {
    $slug = trim((string) ($category['slug'] ?? ''));
    $nama = trim((string) ($category['nama'] ?? ''));
    if ($slug === '' || $nama === '') {
        continue;
    }

    $legacy = $legacyKategoriMap[$slug] ?? null;
    $table = $legacy['table'] ?? trim((string) ($category['participant_table'] ?? ''));
    if ($table === '') {
        $table = sanitizeParticipantTableName($slug);
    }

    if (preg_match('/^[A-Za-z0-9_]+$/', $table) && isBaseTableExists($conn, $table)) {
        $kategoriMap[$slug] = [
            'table' => $table,
            'nama' => $nama,
        ];
    }
}


/*
|--------------------------------------------------------------------------
| CEK KATEGORI
|--------------------------------------------------------------------------
*/

function kategoriExists($slug)
{

    global $kategoriMap;


    return isset(
        $kategoriMap[$slug]
    );

}


/*
|--------------------------------------------------------------------------
| GET CONFIG KATEGORI
|--------------------------------------------------------------------------
|
| Contoh:
|
| getKategoriReportConfig('sumo-basic');
|
*/

function getKategoriReportConfig($slug)
{

    global $kategoriMap;


    if (
        !isset($kategoriMap[$slug])
    ) {

        return null;

    }


    return $kategoriMap[$slug];

}


/*
|--------------------------------------------------------------------------
| GET TABLE KATEGORI
|--------------------------------------------------------------------------
*/

function getKategoriTable($slug)
{

    $config =
        getKategoriReportConfig(
            $slug
        );


    if (!$config) {

        return null;

    }


    return $config['table'];

}


/*
|--------------------------------------------------------------------------
| GET NAMA KATEGORI
|--------------------------------------------------------------------------
*/

function getKategoriNama($slug)
{

    $config =
        getKategoriReportConfig(
            $slug
        );


    if (!$config) {

        return null;

    }


    return $config['nama'];

}


/*
|--------------------------------------------------------------------------
| CEK TABLE DATABASE
|--------------------------------------------------------------------------
*/

function tableExists($table)
{

    $conn = db();


    /*
    |--------------------------------------------------------------------------
    | Validasi nama table
    |--------------------------------------------------------------------------
    */

    if (
        !preg_match(
            '/^[A-Za-z0-9_]+$/',
            $table
        )
    ) {

        return false;

    }


    $tableEscaped =
        $conn->real_escape_string(
            $table
        );


    $result =
        $conn->query(
            "SHOW TABLES LIKE '{$tableEscaped}'"
        );


    return (
        $result &&
        $result->num_rows > 0
    );

}


/*
|--------------------------------------------------------------------------
| AMBIL SEMUA PESERTA
|--------------------------------------------------------------------------
|
| Penting:
|
| Kita TIDAK menggunakan SELECT *.
|
| Karena setiap kategori mempunyai field penilaian berbeda:
|
| Fast Building:
| - kecepatan
| - ketepatan
| - skor akhir
|
| Creative Innovation:
| - orisinalitas
| - aplikatif
| - inovasi
| - presentasi
|
| dan seterusnya.
|
| Untuk laporan semua peserta kita hanya mengambil field umum.
|
*/

function getAllPesertaData()
{

    global $kategoriMap;


    $conn = db();


    $rows = [];


    /*
    |--------------------------------------------------------------------------
    | LOOP KATEGORI TERDAFTAR
    |--------------------------------------------------------------------------
    */

    foreach (
        $kategoriMap as $slug => $config
    ) {

        $table =
            $config['table'];


        $kategoriNama =
            $config['nama'];


        /*
        |--------------------------------------------------------------------------
        | CEK TABLE
        |--------------------------------------------------------------------------
        */

        if (
            !tableExists($table)
        ) {

            continue;

        }


        /*
        |--------------------------------------------------------------------------
        | QUERY FIELD UMUM
        |--------------------------------------------------------------------------
        */

        $sql = "

            SELECT

                id,

                nama_peserta,

                sekolah,

                kategori,

                sesi_pertandingan

            FROM `{$table}`

            ORDER BY id ASC

        ";


        $result =
            $conn->query(
                $sql
            );


        /*
        |--------------------------------------------------------------------------
        | JIKA QUERY ERROR
        |--------------------------------------------------------------------------
        */

        if (!$result) {

            continue;

        }


        /*
        |--------------------------------------------------------------------------
        | DATA
        |--------------------------------------------------------------------------
        */

        while (
            $row =
            $result->fetch_assoc()
        ) {

            /*
            |--------------------------------------------------------------------------
            | Jika kategori database kosong
            |--------------------------------------------------------------------------
            */

            if (
                !isset($row['kategori']) ||
                trim(
                    (string)
                    $row['kategori']
                ) === ''
            ) {

                $row['kategori'] =
                    $kategoriNama;

            }


            /*
            |--------------------------------------------------------------------------
            | Tambahkan slug
            |--------------------------------------------------------------------------
            */

            $row['kategori_slug'] =
                $slug;


            /*
            |--------------------------------------------------------------------------
            | Tambahkan nama tabel
            |--------------------------------------------------------------------------
            */

            $row['table_source'] =
                $table;


            /*
            |--------------------------------------------------------------------------
            | Simpan
            |--------------------------------------------------------------------------
            */

            $rows[] =
                $row;

        }

    }


    return $rows;

}


/*
|--------------------------------------------------------------------------
| AMBIL PESERTA BERDASARKAN KATEGORI
|--------------------------------------------------------------------------
*/

function getPesertaByKategori($slug)
{

    global $kategoriMap;


    /*
    |--------------------------------------------------------------------------
    | VALIDASI KATEGORI
    |--------------------------------------------------------------------------
    */

    if (
        !isset($kategoriMap[$slug])
    ) {

        return [];

    }


    $conn = db();


    /*
    |--------------------------------------------------------------------------
    | CONFIG
    |--------------------------------------------------------------------------
    */

    $table =
        $kategoriMap[$slug]['table'];


    $kategoriNama =
        $kategoriMap[$slug]['nama'];


    /*
    |--------------------------------------------------------------------------
    | CEK TABLE
    |--------------------------------------------------------------------------
    */

    if (
        !tableExists($table)
    ) {

        return [];

    }


    /*
    |--------------------------------------------------------------------------
    | QUERY
    |--------------------------------------------------------------------------
    |
    | Untuk kategori tertentu kita tetap mengambil SELECT *
    | karena bisa dibutuhkan untuk field penilaian kategori.
    |
    */

    $result =
        $conn->query(
            "

            SELECT *

            FROM `{$table}`

            ORDER BY id ASC

            "
        );


    /*
    |--------------------------------------------------------------------------
    | ERROR
    |--------------------------------------------------------------------------
    */

    if (!$result) {

        return [];

    }


    /*
    |--------------------------------------------------------------------------
    | DATA
    |--------------------------------------------------------------------------
    */

    $rows = [];


    while (
        $row =
        $result->fetch_assoc()
    ) {

        /*
        |--------------------------------------------------------------------------
        | Kategori fallback
        |--------------------------------------------------------------------------
        */

        if (
            !isset($row['kategori']) ||
            trim(
                (string)
                $row['kategori']
            ) === ''
        ) {

            $row['kategori'] =
                $kategoriNama;

        }


        /*
        |--------------------------------------------------------------------------
        | Slug
        |--------------------------------------------------------------------------
        */

        $row['kategori_slug'] =
            $slug;


        /*
        |--------------------------------------------------------------------------
        | Source table
        |--------------------------------------------------------------------------
        */

        $row['table_source'] =
            $table;


        /*
        |--------------------------------------------------------------------------
        | Add
        |--------------------------------------------------------------------------
        */

        $rows[] =
            $row;

    }


    return $rows;

}


/*
|--------------------------------------------------------------------------
| INSERT BATCH PESERTA
|--------------------------------------------------------------------------
|
| Digunakan oleh:
|
| helpers/import_excel.php
|
| Format:
|
| [
|
|   [
|       nama_peserta      => ...
|       sekolah           => ...
|       sesi_pertandingan => ...
|   ]
|
| ]
|
*/

function insertBatchPeserta(
    $slug,
    $rows
) {

    global $kategoriMap;


    /*
    |--------------------------------------------------------------------------
    | VALIDASI KATEGORI
    |--------------------------------------------------------------------------
    */

    if (
        !isset($kategoriMap[$slug])
    ) {

        return false;

    }


    /*
    |--------------------------------------------------------------------------
    | VALIDASI DATA
    |--------------------------------------------------------------------------
    */

    if (
        !is_array($rows) ||
        empty($rows)
    ) {

        return false;

    }


    /*
    |--------------------------------------------------------------------------
    | DATABASE
    |--------------------------------------------------------------------------
    */

    $conn = db();


    /*
    |--------------------------------------------------------------------------
    | CONFIG KATEGORI
    |--------------------------------------------------------------------------
    */

    $table =
        $kategoriMap[$slug]['table'];


    $kategoriNama =
        $kategoriMap[$slug]['nama'];


    /*
    |--------------------------------------------------------------------------
    | CEK TABLE
    |--------------------------------------------------------------------------
    */

    if (
        !tableExists($table)
    ) {

        throw new Exception(
            'Tabel kategori tidak ditemukan: ' .
            $table
        );

    }


    /*
    |--------------------------------------------------------------------------
    | PREPARE INSERT
    |--------------------------------------------------------------------------
    */

    $sql = "

        INSERT INTO `{$table}`

        (

            nama_peserta,

            sekolah,

            kategori,

            sesi_pertandingan

        )

        VALUES

        (

            ?,

            ?,

            ?,

            ?

        )

    ";


    $stmt =
        $conn->prepare(
            $sql
        );


    /*
    |--------------------------------------------------------------------------
    | CEK PREPARE
    |--------------------------------------------------------------------------
    */

    if (!$stmt) {

        throw new Exception(

            'Prepare import gagal pada tabel ' .

            $table .

            ': ' .

            $conn->error

        );

    }


    /*
    |--------------------------------------------------------------------------
    | COUNTER
    |--------------------------------------------------------------------------
    */

    $success =
        0;


    $failed =
        0;


    /*
    |--------------------------------------------------------------------------
    | TRANSACTION
    |--------------------------------------------------------------------------
    */

    $conn->begin_transaction();


    try {

        /*
        |--------------------------------------------------------------------------
        | LOOP DATA
        |--------------------------------------------------------------------------
        */

        foreach (
            $rows as $row
        ) {

            /*
            |--------------------------------------------------------------------------
            | NAMA PESERTA
            |--------------------------------------------------------------------------
            */

            $nama =
                trim(
                    (string)
                    ($row['nama_peserta'] ?? '')
                );


            /*
            |--------------------------------------------------------------------------
            | SKIP JIKA NAMA KOSONG
            |--------------------------------------------------------------------------
            */

            if (
                $nama === ''
            ) {

                continue;

            }


            /*
            |--------------------------------------------------------------------------
            | SEKOLAH
            |--------------------------------------------------------------------------
            */

            $sekolah =
                trim(
                    (string)
                    ($row['sekolah'] ?? '')
                );


            /*
            |--------------------------------------------------------------------------
            | SESI
            |--------------------------------------------------------------------------
            */

            $sesi =
                trim(
                    (string)
                    ($row['sesi_pertandingan'] ?? '')
                );


            /*
            |--------------------------------------------------------------------------
            | BIND PARAM
            |--------------------------------------------------------------------------
            */

            $stmt->bind_param(

                'ssss',

                $nama,

                $sekolah,

                $kategoriNama,

                $sesi

            );


            /*
            |--------------------------------------------------------------------------
            | EXECUTE
            |--------------------------------------------------------------------------
            */

            if (
                $stmt->execute()
            ) {

                $success++;

            } else {

                $failed++;

            }

        }


        /*
        |--------------------------------------------------------------------------
        | COMMIT
        |--------------------------------------------------------------------------
        */

        $conn->commit();

    }

    catch (
        Throwable $e
    ) {

        /*
        |--------------------------------------------------------------------------
        | ROLLBACK
        |--------------------------------------------------------------------------
        */

        $conn->rollback();


        /*
        |--------------------------------------------------------------------------
        | CLOSE
        |--------------------------------------------------------------------------
        */

        $stmt->close();


        /*
        |--------------------------------------------------------------------------
        | THROW
        |--------------------------------------------------------------------------
        */

        throw new Exception(

            'Import peserta gagal: ' .

            $e->getMessage()

        );

    }


    /*
    |--------------------------------------------------------------------------
    | CLOSE STATEMENT
    |--------------------------------------------------------------------------
    */

    $stmt->close();


    /*
    |--------------------------------------------------------------------------
    | RESULT
    |--------------------------------------------------------------------------
    */

    return [

        'success' =>
            $success,

        'failed' =>
            $failed,

        'kategori' =>
            $kategoriNama,

        'table' =>
            $table

    ];

}


/*
|--------------------------------------------------------------------------
| JUMLAH SEMUA PESERTA
|--------------------------------------------------------------------------
*/

function totalPeserta()
{

    global $kategoriMap;


    $conn = db();


    $total =
        0;


    /*
    |--------------------------------------------------------------------------
    | LOOP KATEGORI
    |--------------------------------------------------------------------------
    */

    foreach (
        $kategoriMap as $config
    ) {

        $table =
            $config['table'];


        /*
        |--------------------------------------------------------------------------
        | CEK TABLE
        |--------------------------------------------------------------------------
        */

        if (
            !tableExists($table)
        ) {

            continue;

        }


        /*
        |--------------------------------------------------------------------------
        | COUNT
        |--------------------------------------------------------------------------
        */

        $result =
            $conn->query(
                "

                SELECT COUNT(*) AS total

                FROM `{$table}`

                "
            );


        if ($result) {

            $row =
                $result->fetch_assoc();


            $total +=
                (int)
                ($row['total'] ?? 0);

        }

    }


    return $total;

}


/*
|--------------------------------------------------------------------------
| JUMLAH PESERTA PER KATEGORI
|--------------------------------------------------------------------------
*/

function totalPesertaByKategori(
    $slug
) {

    global $kategoriMap;


    /*
    |--------------------------------------------------------------------------
    | VALIDASI
    |--------------------------------------------------------------------------
    */

    if (
        !isset($kategoriMap[$slug])
    ) {

        return 0;

    }


    /*
    |--------------------------------------------------------------------------
    | TABLE
    |--------------------------------------------------------------------------
    */

    $table =
        $kategoriMap[$slug]['table'];


    /*
    |--------------------------------------------------------------------------
    | CEK TABLE
    |--------------------------------------------------------------------------
    */

    if (
        !tableExists($table)
    ) {

        return 0;

    }


    /*
    |--------------------------------------------------------------------------
    | DATABASE
    |--------------------------------------------------------------------------
    */

    $conn = db();


    /*
    |--------------------------------------------------------------------------
    | COUNT
    |--------------------------------------------------------------------------
    */

    $result =
        $conn->query(
            "

            SELECT COUNT(*) AS total

            FROM `{$table}`

            "
        );


    if (!$result) {

        return 0;

    }


    $row =
        $result->fetch_assoc();


    return (int)
        ($row['total'] ?? 0);

}


/*
|--------------------------------------------------------------------------
| TOTAL KATEGORI
|--------------------------------------------------------------------------
*/

function totalKategori()
{

    global $kategoriMap;


    return count(
        $kategoriMap
    );

}


/*
|--------------------------------------------------------------------------
| DAFTAR SEMUA KATEGORI
|--------------------------------------------------------------------------
*/

function getAllKategori()
{

    global $kategoriMap;


    return $kategoriMap;

}


/*
|--------------------------------------------------------------------------
| KATEGORI UNTUK DROPDOWN
|--------------------------------------------------------------------------
|
| Contoh:
|
| foreach(getKategoriOptions() as $slug => $nama)
|
*/

function getKategoriOptions()
{

    global $kategoriMap;


    $options =
        [];


    foreach (
        $kategoriMap as $slug => $config
    ) {

        $options[$slug] =
            $config['nama'];

    }


    return $options;

}


/**
 * Path dinamis ke template Excel di folder root helpers/
 */
function getReportExcelTemplatePath()
{
    return __DIR__ . '/template_excel.xlsx';
}
