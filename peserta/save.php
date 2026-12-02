<?php

/**
 * ==========================================================
 * SAVE PESERTA
 * File: peserta/save.php
 * ==========================================================
 *
 * Peserta hanya disimpan ke tabel kategori.
 *
 * peserta_all TIDAK di-INSERT karena peserta_all
 * merupakan VIEW / tabel gabungan.
 */


/*
|--------------------------------------------------------------------------
| AUTH
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../includes/auth.php';


/*
|--------------------------------------------------------------------------
| DATABASE
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../config/database.php';


/*
|--------------------------------------------------------------------------
| REPORT HELPER
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../helpers/report_helper.php';
require_once __DIR__ . '/../includes/session_scheduler.php';
require_once __DIR__ . '/../bracket/helper.php';


/*
|--------------------------------------------------------------------------
| VALIDASI REQUEST
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    header('Location: index.php');

    exit;
}


/*
|--------------------------------------------------------------------------
| AMBIL INPUT
|--------------------------------------------------------------------------
*/

$slug = trim(
    $_POST['kategori_slug'] ?? ''
);

$nama = trim(
    $_POST['nama_peserta'] ?? ''
);

$sekolah = trim(
    $_POST['sekolah'] ?? ''
);

$sesi = trim(
    $_POST['sesi_pertandingan'] ?? ''
);


/*
|--------------------------------------------------------------------------
| VALIDASI KATEGORI
|--------------------------------------------------------------------------
*/

if (
    $slug === '' ||
    !kategoriExists($slug)
) {

    header(
        'Location: index.php?status=invalid_category'
    );

    exit;
}


/*
|--------------------------------------------------------------------------
| CONFIG KATEGORI
|--------------------------------------------------------------------------
*/

$config = getKategoriReportConfig($slug);


if (!$config) {

    header(
        'Location: index.php?status=invalid_category'
    );

    exit;
}


/*
|--------------------------------------------------------------------------
| TABLE + NAMA KATEGORI
|--------------------------------------------------------------------------
*/

$table = $config['table'];

$kategoriNama = $config['nama'];
$bracketConfig = getKategoriConfig($slug, $conn);


/*
|--------------------------------------------------------------------------
| VALIDASI TABLE
|--------------------------------------------------------------------------
*/

if (
    !preg_match(
        '/^[A-Za-z0-9_]+$/',
        $table
    )
) {

    die('Nama tabel tidak valid.');
}


/*
|--------------------------------------------------------------------------
| CEK TABLE
|--------------------------------------------------------------------------
*/

if (!tableExists($table)) {

    die(
        'Tabel kategori tidak ditemukan: ' .
        htmlspecialchars(
            $table,
            ENT_QUOTES,
            'UTF-8'
        )
    );
}


/*
|--------------------------------------------------------------------------
| VALIDASI NAMA
|--------------------------------------------------------------------------
*/

if ($nama === '') {

    header(
        'Location: index.php?kategori=' .
        urlencode($slug) .
        '&status=invalid_name'
    );

    exit;
}


/*
|--------------------------------------------------------------------------
| VALIDASI SEKOLAH
|--------------------------------------------------------------------------
*/

if ($sekolah === '') {

    header(
        'Location: index.php?kategori=' .
        urlencode($slug) .
        '&status=invalid_school'
    );

    exit;
}


/*
|--------------------------------------------------------------------------
| VALIDASI PANJANG DATA
|--------------------------------------------------------------------------
*/

if (mb_strlen($nama) > 255) {

    header(
        'Location: index.php?kategori=' .
        urlencode($slug) .
        '&status=name_too_long'
    );

    exit;
}


if (mb_strlen($sekolah) > 255) {

    header(
        'Location: index.php?kategori=' .
        urlencode($slug) .
        '&status=school_too_long'
    );

    exit;
}


if (mb_strlen($sesi) > 100) {

    header(
        'Location: index.php?kategori=' .
        urlencode($slug) .
        '&status=session_too_long'
    );

    exit;
}


/*
|--------------------------------------------------------------------------
| TRANSACTION
|--------------------------------------------------------------------------
*/

$conn->begin_transaction();


try {

    if ($bracketConfig) {
        assertBracketCanBeRegenerated($conn, $bracketConfig);
    }

    /*
    |--------------------------------------------------------------------------
    | INSERT KE TABLE KATEGORI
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


    $stmt = $conn->prepare($sql);


    /*
    |--------------------------------------------------------------------------
    | CEK PREPARE
    |--------------------------------------------------------------------------
    */

    if (!$stmt) {

        throw new Exception(

            'Prepare gagal: ' .

            $conn->error

        );
    }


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

    if (!$stmt->execute()) {

        throw new Exception(

            'Gagal menyimpan peserta: ' .

            $stmt->error

        );
    }


    /*
    |--------------------------------------------------------------------------
    | ID BARU
    |--------------------------------------------------------------------------
    */

    $pesertaId = $stmt->insert_id;


    /*
    |--------------------------------------------------------------------------
    | CLOSE
    |--------------------------------------------------------------------------
    */

    $stmt->close();

    // Jika sesi tidak dipilih manual, sistem otomatis membuat/membagi sesi dan jadwal waktu
    if ($sesi === '') {
        assignAutoSessionForParticipant($conn, $table, (int) $pesertaId, $slug);
    }

    if ($bracketConfig) {
        generateAutomaticCategoryBracket($conn, $bracketConfig);
    }


    /*
    |--------------------------------------------------------------------------
    | PENTING
    |--------------------------------------------------------------------------
    |
    | JANGAN INSERT KE peserta_all.
    |
    | peserta_all adalah VIEW/gabungan dari tabel kategori.
    |
    | Data otomatis akan muncul di peserta_all setelah
    | berhasil masuk ke tabel kategori.
    |
    */


    /*
    |--------------------------------------------------------------------------
    | COMMIT
    |--------------------------------------------------------------------------
    */

    $conn->commit();


    /*
    |--------------------------------------------------------------------------
    | REDIRECT
    |--------------------------------------------------------------------------
    */

    header(

        'Location: index.php?kategori=' .

        urlencode($slug) .

        '&status=added'

    );


    exit;


} catch (Throwable $e) {


    /*
    |--------------------------------------------------------------------------
    | ROLLBACK
    |--------------------------------------------------------------------------
    */

    $conn->rollback();


    /*
    |--------------------------------------------------------------------------
    | ERROR
    |--------------------------------------------------------------------------
    */

    die(

        '<!DOCTYPE html>

        <html lang="id">

        <head>

            <meta charset="UTF-8">

            <meta
                name="viewport"
                content="width=device-width, initial-scale=1"
            >

            <title>
                Gagal Menambahkan Peserta
            </title>


            <style>

                body {

                    margin: 0;

                    padding: 30px 16px;

                    font-family:
                        Arial,
                        sans-serif;

                    background: #07152b;

                    color: #ffffff;

                }


                .error-box {

                    max-width: 750px;

                    margin: auto;

                    padding: 25px;

                    background: #1e293b;

                    border:
                        1px solid #ef3340;

                    border-radius: 10px;

                }


                h3 {

                    color: #ff3347;

                    margin-top: 15px;

                }


                .message {

                    background: #0f172a;

                    padding: 15px;

                    border-radius: 6px;

                    margin-top: 18px;

                    word-break: break-word;

                }


                .btn {

                    display: inline-block;

                    margin-top: 20px;

                    padding: 11px 18px;

                    background: #ffc107;

                    color: #000;

                    text-decoration: none;

                    border-radius: 6px;

                    font-weight: bold;

                }

            </style>

        </head>


        <body>


            <div class="error-box">


                <h3>
                    Gagal Menambahkan Peserta
                </h3>


                <div class="message">

                    ' .

                    htmlspecialchars(
                        $e->getMessage(),
                        ENT_QUOTES,
                        'UTF-8'
                    )

                    . '

                </div>


                <a
                    class="btn"
                    href="index.php?kategori=' .

                    urlencode($slug)

                    . '"
                >

                    Kembali ke Peserta

                </a>


            </div>


        </body>

        </html>'

    );
}