<?php

/**
 * ==========================================================
 * EXPORT PDF PESERTA TOURNAMENT
 * File: helpers/export_pdf.php
 * ==========================================================
 *
 * Penggunaan:
 *
 * Semua peserta:
 * helpers/export_pdf.php
 *
 * Per kategori:
 * helpers/export_pdf.php?kategori=sumo-basic
 *
 * Contoh kategori:
 * - fastbuilding-sd
 * - fastbuilding-tk
 * - line-follower
 * - innovative-challenge
 * - creative-innovation-sd
 * - creative-innovation-smp
 * - creative-innovation-sma
 * - coding-scratch-sd
 * - robot-soccer-junior
 * - robot-soccer-open-senior
 * - sumo-1kg
 * - sumo-basic
 */


/*
|--------------------------------------------------------------------------
| LOAD HELPER
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../library/helper_pdf.php';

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
| VARIABLE DEFAULT
|--------------------------------------------------------------------------
*/

$data = [];

$judul = '';

$filename = '';

$kategoriNama = '';


/*
|--------------------------------------------------------------------------
| SEMUA PESERTA
|--------------------------------------------------------------------------
*/

if ($kategori === '') {

    /*
    |--------------------------------------------------------------------------
    | AMBIL DATA
    |--------------------------------------------------------------------------
    */

    $data = getAllPesertaData();


    /*
    |--------------------------------------------------------------------------
    | JUDUL
    |--------------------------------------------------------------------------
    */

    $judul = 'LAPORAN SEMUA PESERTA TOURNAMENT';


    /*
    |--------------------------------------------------------------------------
    | FILE
    |--------------------------------------------------------------------------
    */

    $filename =
        'Semua_Peserta_Tournament_' .
        date('Ymd_His') .
        '.pdf';

}


/*
|--------------------------------------------------------------------------
| PESERTA BERDASARKAN KATEGORI
|--------------------------------------------------------------------------
*/

else {

    /*
    |--------------------------------------------------------------------------
    | KATEGORI MAP
    |--------------------------------------------------------------------------
    */

    global $kategoriMap;


    /*
    |--------------------------------------------------------------------------
    | VALIDASI KATEGORI
    |--------------------------------------------------------------------------
    */

    if (
        !isset($kategoriMap[$kategori])
    ) {

        die(
            '<!DOCTYPE html>

            <html lang="id">

            <head>

                <meta charset="UTF-8">

                <title>
                    Kategori Tidak Ditemukan
                </title>

            </head>

            <body>

                <h3>
                    Kategori tidak ditemukan.
                </h3>

                <p>
                    Kategori:
                    ' .
                    htmlspecialchars(
                        $kategori,
                        ENT_QUOTES,
                        'UTF-8'
                    ) .
                    '
                </p>

                <a href="../peserta/index.php">
                    Kembali
                </a>

            </body>

            </html>'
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
    | AMBIL DATA
    |--------------------------------------------------------------------------
    */

    $data =
        getPesertaByKategori(
            $kategori
        );


    /*
    |--------------------------------------------------------------------------
    | JUDUL
    |--------------------------------------------------------------------------
    */

    $judul =
        'LAPORAN PESERTA ' .
        strtoupper(
            $kategoriNama
        );


    /*
    |--------------------------------------------------------------------------
    | NAMA FILE
    |--------------------------------------------------------------------------
    */

    $filename =
        safeFilename(
            $kategoriNama
        ) .
        '_' .
        date('Ymd_His') .
        '.pdf';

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
        ? 'Belum ada data peserta Tournament.'
        : 'Belum ada peserta pada kategori ' .
          $kategoriNama .
          '.';


    die(
        '<!DOCTYPE html>

        <html lang="id">

        <head>

            <meta charset="UTF-8">

            <title>
                Export PDF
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


                .card {

                    max-width:
                        600px;

                    margin:
                        auto;

                    background:
                        #1f2937;

                    padding:
                        25px;

                    border-radius:
                        10px;

                    border:
                        1px solid #374151;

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

                    padding:
                        10px 20px;

                    background:
                        #ffc107;

                    color:
                        #000000;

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

            <div class="card">

                <h3>
                    Export PDF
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
| HTML PDF
|--------------------------------------------------------------------------
*/

$html = '

<!DOCTYPE html>

<html lang="id">

<head>

    <meta charset="UTF-8">

    <title>
        ' .
        htmlspecialchars(
            $judul,
            ENT_QUOTES,
            'UTF-8'
        ) .
        '
    </title>

';


/*
|--------------------------------------------------------------------------
| CSS
|--------------------------------------------------------------------------
*/

$html .= pdfStyle();


$html .= '

</head>

<body>

';


/*
|--------------------------------------------------------------------------
| HEADER
|--------------------------------------------------------------------------
*/

$html .=
    pdfHeader(
        $judul
    );


/*
|--------------------------------------------------------------------------
| INFORMASI LAPORAN
|--------------------------------------------------------------------------
*/

$html .= '

<table
    class="report-info"
    style="
        width:100%;
        margin-bottom:10px;
    "
>

    <tr>

        <td
            style="
                border:none;
                width:130px;
            "
        >

            <strong>
                Jenis Laporan
            </strong>

        </td>

        <td
            style="
                border:none;
                width:10px;
            "
        >
            :
        </td>

        <td
            style="
                border:none;
            "
        >

';


if ($kategori === '') {

    $html .=
        'Semua Peserta Tournament';

} else {

    $html .=
        htmlspecialchars(
            $kategoriNama,
            ENT_QUOTES,
            'UTF-8'
        );

}


$html .= '

        </td>

    </tr>


    <tr>

        <td
            style="
                border:none;
            "
        >

            <strong>
                Total Peserta
            </strong>

        </td>

        <td
            style="
                border:none;
            "
        >
            :
        </td>

        <td
            style="
                border:none;
            "
        >

            ' .
            count($data) .
            ' Peserta

        </td>

    </tr>


    <tr>

        <td
            style="
                border:none;
            "
        >

            <strong>
                Tanggal Cetak
            </strong>

        </td>

        <td
            style="
                border:none;
            "
        >
            :
        </td>

        <td
            style="
                border:none;
            "
        >

            ' .
            date('d-m-Y H:i') .
            '

        </td>

    </tr>

</table>

';


/*
|--------------------------------------------------------------------------
| TABLE PESERTA
|--------------------------------------------------------------------------
*/

$html .= '

<table class="data-table">

    <thead>

        <tr>

            <th style="width:40px;">
                No
            </th>

            <th>
                Nama Peserta
            </th>

            <th>
                Sekolah
            </th>

            <th>
                Kategori
            </th>

            <th style="width:120px;">
                Sesi
            </th>

        </tr>

    </thead>

    <tbody>

';


/*
|--------------------------------------------------------------------------
| DATA PESERTA
|--------------------------------------------------------------------------
*/

$no = 1;


foreach (
    $data as $row
) {

    /*
    |--------------------------------------------------------------------------
    | NAMA PESERTA
    |--------------------------------------------------------------------------
    */

    $namaPeserta =
        htmlspecialchars(
            (string)
            ($row['nama_peserta'] ?? '-'),
            ENT_QUOTES,
            'UTF-8'
        );


    /*
    |--------------------------------------------------------------------------
    | SEKOLAH
    |--------------------------------------------------------------------------
    */

    $sekolah =
        htmlspecialchars(
            (string)
            ($row['sekolah'] ?? '-'),
            ENT_QUOTES,
            'UTF-8'
        );


    /*
    |--------------------------------------------------------------------------
    | KATEGORI
    |--------------------------------------------------------------------------
    */

    $namaKategoriRow =
        $row['kategori']
        ?? '';


    /*
    | Jika kategori dari database kosong,
    | gunakan kategori dari URL.
    */

    if (
        trim(
            (string)
            $namaKategoriRow
        ) === ''
        &&
        $kategori !== ''
    ) {

        $namaKategoriRow =
            $kategoriNama;

    }


    $namaKategoriRow =
        htmlspecialchars(
            (string)
            $namaKategoriRow,
            ENT_QUOTES,
            'UTF-8'
        );


    /*
    |--------------------------------------------------------------------------
    | SESI
    |--------------------------------------------------------------------------
    */

    $sesi =
        htmlspecialchars(
            (string)
            ($row['sesi_pertandingan'] ?? '-'),
            ENT_QUOTES,
            'UTF-8'
        );


    /*
    |--------------------------------------------------------------------------
    | ROW
    |--------------------------------------------------------------------------
    */

    $html .= '

        <tr>

            <td class="text-center">

                ' .
                $no .
                '

            </td>


            <td>

                ' .
                $namaPeserta .
                '

            </td>


            <td>

                ' .
                $sekolah .
                '

            </td>


            <td>

                ' .
                $namaKategoriRow .
                '

            </td>


            <td class="text-center">

                ' .
                $sesi .
                '

            </td>

        </tr>

    ';


    $no++;

}


/*
|--------------------------------------------------------------------------
| TUTUP TABLE
|--------------------------------------------------------------------------
*/

$html .= '

    </tbody>

</table>

';


/*
|--------------------------------------------------------------------------
| TOTAL
|--------------------------------------------------------------------------
*/

$html .= '

<div
    style="
        margin-top:10px;
        font-weight:bold;
    "
>

    Total Peserta:

    ' .
    count($data) .
    '

</div>

';


/*
|--------------------------------------------------------------------------
| TANDA TANGAN
|--------------------------------------------------------------------------
*/

$html .= '

<table
    style="
        width:100%;
        margin-top:35px;
    "
>

    <tr>

        <td
            style="
                width:60%;
                border:none;
            "
        >
        </td>


        <td
            style="
                width:40%;
                border:none;
                text-align:center;
            "
        >

            Sukabumi,

            ' .
            formatTanggalIndonesia(
                date('Y-m-d')
            ) .
            '

            <br>

            Panitia Tournament


            <br><br><br><br>


            <strong>

                __________________________

            </strong>

        </td>

    </tr>

</table>

';


/*
|--------------------------------------------------------------------------
| FOOTER
|--------------------------------------------------------------------------
*/

$html .=
    pdfFooter();


/*
|--------------------------------------------------------------------------
| TUTUP HTML
|--------------------------------------------------------------------------
*/

$html .= '

</body>

</html>

';


/*
|--------------------------------------------------------------------------
| GENERATE PDF
|--------------------------------------------------------------------------
*/

generatePDF(

    $html,

    $filename,

    'A4',

    'landscape'

);