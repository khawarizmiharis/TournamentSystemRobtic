<?php

/**
 * ==========================================================
 * EXPORT EXCEL PESERTA TOURNAMENT
 * File: helpers/export_excel.php
 * ==========================================================
 *
 * Penggunaan:
 *
 * Semua peserta:
 * helpers/export_excel.php
 *
 * Per kategori:
 * helpers/export_excel.php?kategori=sumo-basic
 *
 * helpers/export_excel.php?kategori=fastbuilding-sd
 *
 * helpers/export_excel.php?kategori=robot-soccer-junior
 *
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
| AMBIL PARAMETER KATEGORI
|--------------------------------------------------------------------------
*/

$kategori = isset($_GET['kategori'])
    ? trim($_GET['kategori'])
    : '';


/*
|--------------------------------------------------------------------------
| DEFAULT VARIABLE
|--------------------------------------------------------------------------
*/

$data = [];

$judul = '';

$filename = '';


/*
|--------------------------------------------------------------------------
| EXPORT SEMUA PESERTA
|--------------------------------------------------------------------------
*/

if ($kategori === '') {

    /*
    |--------------------------------------------------------------------------
    | AMBIL SEMUA PESERTA
    |--------------------------------------------------------------------------
    */

    $data = getAllPesertaData();


    /*
    |--------------------------------------------------------------------------
    | JUDUL
    |--------------------------------------------------------------------------
    */

    $judul = 'DATA SEMUA PESERTA TOURNAMENT';


    /*
    |--------------------------------------------------------------------------
    | NAMA FILE
    |--------------------------------------------------------------------------
    */

    $filename =
        'Semua_Peserta_Tournament_' .
        date('Ymd_His') .
        '.xlsx';

}


/*
|--------------------------------------------------------------------------
| EXPORT BERDASARKAN KATEGORI
|--------------------------------------------------------------------------
*/

else {

    /*
    |--------------------------------------------------------------------------
    | CEK KATEGORI
    |--------------------------------------------------------------------------
    */

    global $kategoriMap;


    if (
        !isset($kategoriMap[$kategori])
    ) {

        die(
            '<h3>Kategori tidak ditemukan.</h3>' .
            '<p>Kategori: ' .
            htmlspecialchars(
                $kategori,
                ENT_QUOTES,
                'UTF-8'
            ) .
            '</p>'
        );

    }


    /*
    |--------------------------------------------------------------------------
    | AMBIL DATA
    |--------------------------------------------------------------------------
    */

    $data =
        getPesertaByKategori(
            $kategori
        );


    /*
    |--------------------------------------------------------------------------
    | NAMA KATEGORI
    |--------------------------------------------------------------------------
    */

    $kategoriNama =
        $kategoriMap[$kategori]['nama']
        ?? str_replace(
            '-',
            ' ',
            $kategori
        );


    /*
    |--------------------------------------------------------------------------
    | JUDUL EXCEL
    |--------------------------------------------------------------------------
    */

    $judul =
        'DATA PESERTA ' .
        strtoupper(
            $kategoriNama
        );


    /*
    |--------------------------------------------------------------------------
    | NAMA FILE
    |--------------------------------------------------------------------------
    */

    $namaFileKategori =
        safeFilename(
            $kategoriNama
        );


    $filename =
        $namaFileKategori .
        '_' .
        date('Ymd_His') .
        '.xlsx';

}


/*
|--------------------------------------------------------------------------
| CEK DATA
|--------------------------------------------------------------------------
*/

if (
    empty($data)
) {

    $pesan =
        $kategori === ''
        ? 'Belum ada data peserta yang dapat diexport.'
        : 'Belum ada peserta pada kategori tersebut.';


    die(
        '<!DOCTYPE html>

        <html lang="id">

        <head>

            <meta charset="UTF-8">

            <title>
                Export Excel
            </title>

            <style>

                body {

                    font-family:
                        Arial,
                        sans-serif;

                    background:
                        #111827;

                    color:
                        #fff;

                    padding:
                        40px;

                }


                .alert {

                    max-width:
                        600px;

                    margin:
                        auto;

                    background:
                        #1f2937;

                    border:
                        1px solid #374151;

                    border-radius:
                        10px;

                    padding:
                        25px;

                }


                h3 {

                    color:
                        #ffc107;

                }


                a {

                    display:
                        inline-block;

                    margin-top:
                        15px;

                    background:
                        #ffc107;

                    color:
                        #000;

                    text-decoration:
                        none;

                    padding:
                        10px 20px;

                    border-radius:
                        5px;

                    font-weight:
                        bold;

                }

            </style>

        </head>

        <body>

            <div class="alert">

                <h3>
                    Export Excel
                </h3>

                <p>' .
                    htmlspecialchars(
                        $pesan,
                        ENT_QUOTES,
                        'UTF-8'
                    ) .
                '</p>

                <a href="../peserta/index.php' .
                    (
                        $kategori !== ''
                        ? '?kategori=' .
                            urlencode($kategori)
                        : ''
                    ) .
                '">

                    Kembali ke Peserta

                </a>

            </div>

        </body>

        </html>'
    );

}


/*
|--------------------------------------------------------------------------
| RAPIIKAN DATA UNTUK EXCEL
|--------------------------------------------------------------------------
|
| Jangan langsung export seluruh kolom database karena tabel kategori
| kemungkinan memiliki field penilaian yang berbeda-beda.
|
| Untuk export peserta utama kita gunakan:
|
| No
| Nama Peserta
| Sekolah
| Kategori
| Sesi Pertandingan
|
*/

$excelData = [];

$no = 1;


foreach (
    $data as $row
) {

    /*
    |--------------------------------------------------------------------------
    | KATEGORI
    |--------------------------------------------------------------------------
    */

    $namaKategori =
        $row['kategori']
        ?? '';


    /*
    | Jika field kategori kosong,
    | gunakan kategori dari URL.
    */

    if (
        $namaKategori === ''
        &&
        $kategori !== ''
    ) {

        $namaKategori =
            $kategoriMap[$kategori]['nama']
            ?? $kategori;

    }


    /*
    |--------------------------------------------------------------------------
    | DATA EXCEL
    |--------------------------------------------------------------------------
    */

    $excelData[] = [

        'no' =>
            $no,

        'nama_peserta' =>
            $row['nama_peserta']
            ?? '',

        'sekolah' =>
            $row['sekolah']
            ?? '',

        'kategori' =>
            $namaKategori,

        'sesi_pertandingan' =>
            $row['sesi_pertandingan']
            ?? ''

    ];


    $no++;

}


/*
|--------------------------------------------------------------------------
| GENERATE EXCEL
|--------------------------------------------------------------------------
|
| Fungsi ini berasal dari:
|
| library/helper_excel.php
|
*/

generateExcel(

    $excelData,

    $filename,

    $judul

);