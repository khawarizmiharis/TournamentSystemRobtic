<?php

/**
 * ==========================================================
 * IMPORT EXCEL PESERTA TOURNAMENT
 * File: helpers/import_excel.php
 * ==========================================================
 *
 * Format Excel:
 *
 * A = Nama Peserta
 * B = Sekolah
 * C = Sesi Pertandingan
 *
 * Penggunaan:
 *
 * helpers/import_excel.php?kategori=sumo-basic
 *
 * POST:
 * file_excel
 */


/*
|--------------------------------------------------------------------------
| LOAD HELPER
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../library/helper_excel.php';

require_once __DIR__ . '/report_helper.php';


/*
|--------------------------------------------------------------------------
| AMBIL KATEGORI
|--------------------------------------------------------------------------
*/

$kategori = isset($_GET['kategori'])
    ? trim($_GET['kategori'])
    : '';


/*
|--------------------------------------------------------------------------
| VALIDASI KATEGORI
|--------------------------------------------------------------------------
*/

if ($kategori === '') {

    die(
        'Kategori belum dipilih.'
    );

}


/*
|--------------------------------------------------------------------------
| CEK KATEGORI TERDAFTAR
|--------------------------------------------------------------------------
*/

global $kategoriMap;


if (
    !isset($kategoriMap[$kategori])
) {

    die(
        'Kategori tidak ditemukan: ' .
        htmlspecialchars(
            $kategori,
            ENT_QUOTES,
            'UTF-8'
        )
    );

}


/*
|--------------------------------------------------------------------------
| NAMA KATEGORI
|--------------------------------------------------------------------------
*/

$kategoriNama =
    $kategoriMap[$kategori]['nama'];


/*
|--------------------------------------------------------------------------
| VALIDASI REQUEST METHOD
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] !== 'POST'
) {

    die(
        'Method tidak diizinkan. Import harus menggunakan POST.'
    );

}


/*
|--------------------------------------------------------------------------
| VALIDASI FILE UPLOAD
|--------------------------------------------------------------------------
*/

if (
    !isset($_FILES['file_excel'])
) {

    die(
        'File Excel belum dipilih.'
    );

}


/*
|--------------------------------------------------------------------------
| DATA FILE
|--------------------------------------------------------------------------
*/

$fileExcel =
    $_FILES['file_excel'];


/*
|--------------------------------------------------------------------------
| VALIDASI ERROR UPLOAD
|--------------------------------------------------------------------------
*/

if (
    $fileExcel['error'] !== UPLOAD_ERR_OK
) {

    $uploadErrors = [

        UPLOAD_ERR_INI_SIZE =>
            'Ukuran file melebihi batas upload PHP.',

        UPLOAD_ERR_FORM_SIZE =>
            'Ukuran file melebihi batas form.',

        UPLOAD_ERR_PARTIAL =>
            'File hanya terupload sebagian.',

        UPLOAD_ERR_NO_FILE =>
            'Tidak ada file yang dipilih.',

        UPLOAD_ERR_NO_TMP_DIR =>
            'Folder temporary PHP tidak tersedia.',

        UPLOAD_ERR_CANT_WRITE =>
            'File gagal ditulis ke server.',

        UPLOAD_ERR_EXTENSION =>
            'Upload dihentikan oleh extension PHP.'

    ];


    $errorMessage =
        $uploadErrors[
            $fileExcel['error']
        ]
        ?? 'Terjadi kesalahan saat upload file.';


    die(
        htmlspecialchars(
            $errorMessage,
            ENT_QUOTES,
            'UTF-8'
        )
    );

}


/*
|--------------------------------------------------------------------------
| NAMA FILE
|--------------------------------------------------------------------------
*/

$originalFilename =
    $fileExcel['name'];


/*
|--------------------------------------------------------------------------
| TEMP FILE
|--------------------------------------------------------------------------
*/

$file =
    $fileExcel['tmp_name'];


/*
|--------------------------------------------------------------------------
| VALIDASI TEMP FILE
|--------------------------------------------------------------------------
*/

if (
    !is_uploaded_file($file)
) {

    die(
        'File upload tidak valid.'
    );

}


/*
|--------------------------------------------------------------------------
| VALIDASI FORMAT
|--------------------------------------------------------------------------
*/

if (
    !validateExcel(
        $originalFilename
    )
) {

    die(
        'Format file tidak didukung. Gunakan file .xlsx atau .xls.'
    );

}


/*
|--------------------------------------------------------------------------
| VALIDASI UKURAN FILE
|--------------------------------------------------------------------------
|
| Maksimal 10 MB.
|
*/

$maxFileSize =
    10 * 1024 * 1024;


if (
    $fileExcel['size'] >
    $maxFileSize
) {

    die(
        'Ukuran file terlalu besar. Maksimal 10 MB.'
    );

}


/*
|--------------------------------------------------------------------------
| BACA EXCEL
|--------------------------------------------------------------------------
*/

try {

    $excel =
        readExcel(
            $file
        );

}

catch (
    Throwable $e
) {

    die(
        'File Excel gagal dibaca: ' .
        htmlspecialchars(
            $e->getMessage(),
            ENT_QUOTES,
            'UTF-8'
        )
    );

}


/*
|--------------------------------------------------------------------------
| CEK EXCEL
|--------------------------------------------------------------------------
*/

if (
    empty($excel)
) {

    header(
        'Location: ../peserta/index.php?kategori=' .
        urlencode($kategori) .
        '&status=import_empty'
    );

    exit;

}


/*
|--------------------------------------------------------------------------
| DATA IMPORT
|--------------------------------------------------------------------------
*/

$data = [];


/*
|--------------------------------------------------------------------------
| NOMOR BARIS
|--------------------------------------------------------------------------
*/

$nomorBaris =
    0;


/*
|--------------------------------------------------------------------------
| BACA BARIS
|--------------------------------------------------------------------------
*/

foreach (
    $excel as $row
) {

    $nomorBaris++;


    /*
    |--------------------------------------------------------------------------
    | LEWATI HEADER
    |--------------------------------------------------------------------------
    |
    | Baris pertama:
    |
    | Nama Peserta | Sekolah | Sesi Pertandingan
    |
    */

    if (
        $nomorBaris === 1
    ) {

        continue;

    }


    /*
    |--------------------------------------------------------------------------
    | AMBIL DATA
    |--------------------------------------------------------------------------
    */

    $namaPeserta =
        trim(
            (string)
            ($row['A'] ?? '')
        );


    $sekolah =
        trim(
            (string)
            ($row['B'] ?? '')
        );


    $sesi =
        trim(
            (string)
            ($row['C'] ?? '')
        );


    /*
    |--------------------------------------------------------------------------
    | SKIP BARIS KOSONG
    |--------------------------------------------------------------------------
    */

    if (
        $namaPeserta === ''
        &&
        $sekolah === ''
        &&
        $sesi === ''
    ) {

        continue;

    }


    /*
    |--------------------------------------------------------------------------
    | NAMA PESERTA WAJIB
    |--------------------------------------------------------------------------
    */

    if (
        $namaPeserta === ''
    ) {

        continue;

    }


    /*
    |--------------------------------------------------------------------------
    | DATA
    |--------------------------------------------------------------------------
    */

    $data[] = [

        'nama_peserta' =>
            $namaPeserta,

        'sekolah' =>
            $sekolah,

        'sesi_pertandingan' =>
            $sesi

    ];

}


/*
|--------------------------------------------------------------------------
| CEK DATA
|--------------------------------------------------------------------------
*/

if (
    empty($data)
) {

    header(
        'Location: ../peserta/index.php?kategori=' .
        urlencode($kategori) .
        '&status=import_empty'
    );

    exit;

}


/*
|--------------------------------------------------------------------------
| SIMPAN DATABASE
|--------------------------------------------------------------------------
*/

try {

    $result =
        insertBatchPeserta(
            $kategori,
            $data
        );


    /*
    |--------------------------------------------------------------------------
    | CEK RESULT
    |--------------------------------------------------------------------------
    */

    if (
        $result === false
    ) {

        throw new Exception(
            'Data gagal disimpan ke database.'
        );

    }

}

catch (
    Throwable $e
) {

    die(
        '<h3>Import Excel Gagal</h3>

        <p>' .
        htmlspecialchars(
            $e->getMessage(),
            ENT_QUOTES,
            'UTF-8'
        ) .
        '</p>

        <p>
            Kategori:
            <strong>' .
            htmlspecialchars(
                $kategoriNama,
                ENT_QUOTES,
                'UTF-8'
            ) .
            '</strong>
        </p>

        <a href="../peserta/index.php?kategori=' .
        urlencode($kategori) .
        '">
            Kembali
        </a>'
    );

}


/*
|--------------------------------------------------------------------------
| JUMLAH DATA
|--------------------------------------------------------------------------
*/

$jumlahImport =
    count($data);


/*
|--------------------------------------------------------------------------
| REDIRECT SUCCESS
|--------------------------------------------------------------------------
*/

header(

    'Location: ../peserta/index.php?kategori=' .
    urlencode($kategori) .
    '&status=import_success' .
    '&jumlah=' .
    $jumlahImport

);


exit;