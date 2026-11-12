<?php

/**
 * ==========================================================
 * HAPUS PESERTA
 * File: peserta/delete.php
 * ==========================================================
 *
 * Menghapus peserta berdasarkan:
 *
 * - ID peserta
 * - kategori_slug
 *
 * Peserta akan dihapus dari:
 *
 * 1. Tabel kategori
 * 2. peserta_all (jika tabel tersedia)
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
|
| Berisi mapping 12 kategori.
|
*/

require_once __DIR__ . '/../helpers/report_helper.php';


/*
|--------------------------------------------------------------------------
| VALIDASI REQUEST
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] !== 'POST'
) {

    header(
        'Location: index.php'
    );

    exit;

}


/*
|--------------------------------------------------------------------------
| AMBIL INPUT
|--------------------------------------------------------------------------
*/

$id = isset($_POST['id'])
    ? (int) $_POST['id']
    : 0;


$slug = isset($_POST['kategori_slug'])
    ? trim($_POST['kategori_slug'])
    : '';


/*
|--------------------------------------------------------------------------
| VALIDASI ID
|--------------------------------------------------------------------------
*/

if (
    $id <= 0
) {

    header(
        'Location: index.php?status=invalid_id'
    );

    exit;

}


/*
|--------------------------------------------------------------------------
| VALIDASI KATEGORI
|--------------------------------------------------------------------------
*/

if (
    $slug === ''
    ||
    !kategoriExists($slug)
) {

    header(
        'Location: index.php?status=invalid_category'
    );

    exit;

}


/*
|--------------------------------------------------------------------------
| AMBIL CONFIG KATEGORI
|--------------------------------------------------------------------------
*/

$config =
    getKategoriReportConfig(
        $slug
    );


if (
    !$config
) {

    header(
        'Location: index.php?status=invalid_category'
    );

    exit;

}


/*
|--------------------------------------------------------------------------
| TABLE
|--------------------------------------------------------------------------
*/

$table =
    $config['table'];


/*
|--------------------------------------------------------------------------
| NAMA KATEGORI
|--------------------------------------------------------------------------
*/

$kategoriNama =
    $config['nama'];


/*
|--------------------------------------------------------------------------
| VALIDASI NAMA TABLE
|--------------------------------------------------------------------------
*/

if (
    !preg_match(
        '/^[A-Za-z0-9_]+$/',
        $table
    )
) {

    die(
        'Nama tabel tidak valid.'
    );

}


/*
|--------------------------------------------------------------------------
| CEK TABLE
|--------------------------------------------------------------------------
*/

if (
    !tableExists($table)
) {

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
| MULAI TRANSACTION
|--------------------------------------------------------------------------
*/

$conn->begin_transaction();


try {


    /*
    |--------------------------------------------------------------------------
    | AMBIL DATA PESERTA
    |--------------------------------------------------------------------------
    |
    | Data ini dibutuhkan sebelum peserta dihapus.
    |
    */

    $sqlGet = "

        SELECT

            id,

            nama_peserta,

            sekolah,

            kategori,

            sesi_pertandingan

        FROM `{$table}`

        WHERE id = ?

        LIMIT 1

    ";


    $stmtGet =
        $conn->prepare(
            $sqlGet
        );


    /*
    |--------------------------------------------------------------------------
    | CEK PREPARE
    |--------------------------------------------------------------------------
    */

    if (
        !$stmtGet
    ) {

        throw new Exception(

            'Prepare pencarian peserta gagal: ' .

            $conn->error

        );

    }


    /*
    |--------------------------------------------------------------------------
    | BIND ID
    |--------------------------------------------------------------------------
    */

    $stmtGet->bind_param(
        'i',
        $id
    );


    /*
    |--------------------------------------------------------------------------
    | EXECUTE
    |--------------------------------------------------------------------------
    */

    if (
        !$stmtGet->execute()
    ) {

        throw new Exception(

            'Gagal mengambil data peserta: ' .

            $stmtGet->error

        );

    }


    /*
    |--------------------------------------------------------------------------
    | GET RESULT
    |--------------------------------------------------------------------------
    */

    $result =
        $stmtGet->get_result();


    $data =
        $result->fetch_assoc();


    /*
    |--------------------------------------------------------------------------
    | CLOSE
    |--------------------------------------------------------------------------
    */

    $stmtGet->close();


    /*
    |--------------------------------------------------------------------------
    | PESERTA TIDAK DITEMUKAN
    |--------------------------------------------------------------------------
    */

    if (
        !$data
    ) {

        throw new Exception(
            'Data peserta tidak ditemukan.'
        );

    }


    /*
    |--------------------------------------------------------------------------
    | SIMPAN DATA SEBELUM DELETE
    |--------------------------------------------------------------------------
    */

    $namaPeserta =
        $data['nama_peserta']
        ?? '';


    $sekolah =
        $data['sekolah']
        ?? '';


    /*
    |--------------------------------------------------------------------------
    | DELETE DARI TABLE KATEGORI
    |--------------------------------------------------------------------------
    */

    $sqlDelete = "

        DELETE FROM `{$table}`

        WHERE id = ?

        LIMIT 1

    ";


    $stmtDelete =
        $conn->prepare(
            $sqlDelete
        );


    /*
    |--------------------------------------------------------------------------
    | CEK PREPARE
    |--------------------------------------------------------------------------
    */

    if (
        !$stmtDelete
    ) {

        throw new Exception(

            'Prepare hapus peserta gagal: ' .

            $conn->error

        );

    }


    /*
    |--------------------------------------------------------------------------
    | BIND
    |--------------------------------------------------------------------------
    */

    $stmtDelete->bind_param(
        'i',
        $id
    );


    /*
    |--------------------------------------------------------------------------
    | EXECUTE DELETE
    |--------------------------------------------------------------------------
    */

    if (
        !$stmtDelete->execute()
    ) {

        throw new Exception(

            'Gagal menghapus peserta: ' .

            $stmtDelete->error

        );

    }


    /*
    |--------------------------------------------------------------------------
    | CEK AFFECTED ROW
    |--------------------------------------------------------------------------
    */

    if (
        $stmtDelete->affected_rows <= 0
    ) {

        throw new Exception(
            'Peserta gagal dihapus atau sudah tidak tersedia.'
        );

    }


    /*
    |--------------------------------------------------------------------------
    | CLOSE
    |--------------------------------------------------------------------------
    */

    $stmtDelete->close();


    /*
    |--------------------------------------------------------------------------
    | CEK TABLE peserta_all
    |--------------------------------------------------------------------------
    */

    $cekPesertaAll =
        $conn->query(
            "SHOW TABLES LIKE 'peserta_all'"
        );


    /*
    |--------------------------------------------------------------------------
    | JIKA peserta_all ADA
    |--------------------------------------------------------------------------
    */

    if (
        $cekPesertaAll
        &&
        $cekPesertaAll->num_rows > 0
    ) {


        /*
        |--------------------------------------------------------------------------
        | HAPUS peserta_all
        |--------------------------------------------------------------------------
        |
        | Karena peserta_all versi Anda belum menyimpan source_id,
        | kita cocokkan berdasarkan:
        |
        | source_table
        | category_slug
        | nama_peserta
        | sekolah
        |
        */

        $sqlDeleteAll = "

            DELETE FROM peserta_all

            WHERE source_table = ?

            AND category_slug = ?

            AND nama_peserta = ?

            AND sekolah = ?

        ";


        $stmtDeleteAll =
            $conn->prepare(
                $sqlDeleteAll
            );


        /*
        |--------------------------------------------------------------------------
        | CEK PREPARE
        |--------------------------------------------------------------------------
        */

        if (
            !$stmtDeleteAll
        ) {

            throw new Exception(

                'Prepare hapus peserta_all gagal: ' .

                $conn->error

            );

        }


        /*
        |--------------------------------------------------------------------------
        | BIND
        |--------------------------------------------------------------------------
        */

        $stmtDeleteAll->bind_param(

            'ssss',

            $table,

            $slug,

            $namaPeserta,

            $sekolah

        );


        /*
        |--------------------------------------------------------------------------
        | EXECUTE
        |--------------------------------------------------------------------------
        */

        if (
            !$stmtDeleteAll->execute()
        ) {

            throw new Exception(

                'Gagal menghapus data peserta_all: ' .

                $stmtDeleteAll->error

            );

        }


        /*
        |--------------------------------------------------------------------------
        | CLOSE
        |--------------------------------------------------------------------------
        */

        $stmtDeleteAll->close();

    }


    /*
    |--------------------------------------------------------------------------
    | COMMIT
    |--------------------------------------------------------------------------
    */

    $conn->commit();


    /*
    |--------------------------------------------------------------------------
    | REDIRECT SUCCESS
    |--------------------------------------------------------------------------
    */

    header(

        'Location: index.php?kategori=' .

        urlencode($slug) .

        '&status=deleted'

    );


    exit;

}


/*
|--------------------------------------------------------------------------
| ERROR
|--------------------------------------------------------------------------
*/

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
    | TAMPILKAN ERROR
    |--------------------------------------------------------------------------
    */

    die(

        '<!DOCTYPE html>

        <html lang="id">

        <head>

            <meta charset="UTF-8">

            <title>
                Gagal Menghapus Peserta
            </title>

            <style>

                body {

                    font-family:
                        Arial,
                        sans-serif;

                    background:
                        #111827;

                    color:
                        #ffffff;

                    padding:
                        40px;

                }


                .error-box {

                    max-width:
                        700px;

                    margin:
                        auto;

                    background:
                        #1f2937;

                    border:
                        1px solid #dc3545;

                    border-radius:
                        10px;

                    padding:
                        25px;

                }


                h3 {

                    color:
                        #dc3545;

                }


                .error-message {

                    margin-top:
                        15px;

                    padding:
                        15px;

                    background:
                        #111827;

                    border-radius:
                        6px;

                    word-break:
                        break-word;

                }


                a {

                    display:
                        inline-block;

                    margin-top:
                        20px;

                    padding:
                        10px 18px;

                    background:
                        #ffc107;

                    color:
                        #000;

                    text-decoration:
                        none;

                    border-radius:
                        5px;

                    font-weight:
                        bold;

                }

            </style>

        </head>


        <body>


            <div class="error-box">


                <h3>

                    <i>
                        Gagal Menghapus Peserta
                    </i>

                </h3>


                <div class="error-message">

                    ' .

                    htmlspecialchars(

                        $e->getMessage(),

                        ENT_QUOTES,

                        'UTF-8'

                    )

                    . '

                </div>


                <a href="index.php?kategori=' .

                    urlencode($slug)

                    . '">

                    Kembali ke Peserta

                </a>


            </div>


        </body>

        </html>'

    );

}