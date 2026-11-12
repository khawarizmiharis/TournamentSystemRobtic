<?php

/**
 * ==========================================================
 * TOURNAMENT - PDF HELPER
 * File: library/helper_pdf.php
 * ==========================================================
 *
 * Digunakan untuk:
 * - Generate PDF
 * - Export laporan peserta
 * - Membuat tabel peserta
 * - Header PDF
 * - Footer PDF
 *
 * Dompdf dimuat menggunakan Composer melalui:
 *
 * library/config.php
 *        ↓
 * vendor/autoload.php
 */

require_once __DIR__ . '/config.php';

use Dompdf\Dompdf;
use Dompdf\Options;


/*
|--------------------------------------------------------------------------
| CEK DOMPDF
|--------------------------------------------------------------------------
*/

if (!class_exists(Dompdf::class)) {

    die(
        '<h3>Dompdf belum tersedia.</h3>
        <p>Silakan jalankan:</p>
        <pre>composer require dompdf/dompdf</pre>'
    );

}


if (!class_exists(Options::class)) {

    die(
        '<h3>Dompdf Options tidak ditemukan.</h3>
        <p>Pastikan instalasi Dompdf melalui Composer berhasil.</p>'
    );

}


/*
|--------------------------------------------------------------------------
| GENERATE PDF
|--------------------------------------------------------------------------
|
| Contoh:
|
| generatePDF(
|     $html,
|     "Peserta.pdf",
|     "A4",
|     "landscape"
| );
|
*/

function generatePDF(
    $html,
    $filename = 'Laporan_Peserta.pdf',
    $paper = 'A4',
    $orientation = 'landscape'
) {

    /*
    |--------------------------------------------------------------------------
    | OPTIONS
    |--------------------------------------------------------------------------
    */

    $options = new Options();


    /*
    | Izinkan gambar / asset eksternal
    */

    $options->set(
        'isRemoteEnabled',
        true
    );


    /*
    | Font default
    */

    $options->set(
        'defaultFont',
        'DejaVu Sans'
    );


    /*
    | Aktifkan PHP dalam HTML?
    |
    | Untuk keamanan kita matikan.
    */

    $options->set(
        'isPhpEnabled',
        false
    );


    /*
    |--------------------------------------------------------------------------
    | DOMPDF
    |--------------------------------------------------------------------------
    */

    $dompdf = new Dompdf(
        $options
    );


    /*
    |--------------------------------------------------------------------------
    | HTML
    |--------------------------------------------------------------------------
    */

    $dompdf->loadHtml(
        $html,
        'UTF-8'
    );


    /*
    |--------------------------------------------------------------------------
    | PAPER
    |--------------------------------------------------------------------------
    */

    $orientation = strtolower(
        $orientation
    );


    if (
        !in_array(
            $orientation,
            [
                'portrait',
                'landscape'
            ],
            true
        )
    ) {

        $orientation =
            'landscape';

    }


    $dompdf->setPaper(
        $paper,
        $orientation
    );


    /*
    |--------------------------------------------------------------------------
    | RENDER
    |--------------------------------------------------------------------------
    */

    $dompdf->render();


    /*
    |--------------------------------------------------------------------------
    | NAMA FILE
    |--------------------------------------------------------------------------
    */

    $filename = trim(
        $filename
    );


    if (
        $filename === ''
    ) {

        $filename =
            'Laporan_' .
            date('Ymd_His') .
            '.pdf';

    }


    /*
    | Pastikan extension PDF
    */

    if (
        strtolower(
            pathinfo(
                $filename,
                PATHINFO_EXTENSION
            )
        ) !== 'pdf'
    ) {

        $filename .= '.pdf';

    }


    /*
    | Bersihkan nama file
    */

    $filename = preg_replace(
        '/[^A-Za-z0-9_\-.]/',
        '_',
        $filename
    );


    /*
    |--------------------------------------------------------------------------
    | BERSIHKAN OUTPUT BUFFER
    |--------------------------------------------------------------------------
    |
    | Penting supaya file PDF tidak corrupt.
    |
    */

    while (
        ob_get_level() > 0
    ) {

        ob_end_clean();

    }


    /*
    |--------------------------------------------------------------------------
    | DOWNLOAD PDF
    |--------------------------------------------------------------------------
    */

    $dompdf->stream(

        $filename,

        [

            'Attachment' => true

        ]

    );


    exit;

}


/*
|--------------------------------------------------------------------------
| STYLE PDF
|--------------------------------------------------------------------------
*/

function pdfStyle()
{

    return '

    <style>

        @page {

            margin:
                20px
                25px
                25px
                25px;

        }


        * {

            box-sizing:
                border-box;

        }


        body {

            font-family:
                "DejaVu Sans",
                sans-serif;

            font-size:
                11px;

            color:
                #222;

            margin:
                0;

            padding:
                0;

        }


        h1,
        h2,
        h3 {

            margin:
                0;

            padding:
                0;

            text-align:
                center;

        }


        h2 {

            font-size:
                20px;

            margin-bottom:
                5px;

        }


        .subtitle {

            text-align:
                center;

            margin-top:
                5px;

            margin-bottom:
                20px;

            color:
                #555;

            font-size:
                11px;

        }


        .report-info {

            width:
                100%;

            margin-bottom:
                10px;

        }


        .report-info td {

            border:
                none;

            padding:
                2px;

        }


        table.data-table {

            width:
                100%;

            border-collapse:
                collapse;

            margin-top:
                10px;

        }


        table.data-table th {

            background:
                #ffc107;

            color:
                #000;

            border:
                1px solid #555;

            padding:
                7px 5px;

            text-align:
                center;

            font-weight:
                bold;

        }


        table.data-table td {

            border:
                1px solid #777;

            padding:
                6px 5px;

            vertical-align:
                middle;

        }


        table.data-table tbody tr:nth-child(even) {

            background:
                #f7f7f7;

        }


        .text-center {

            text-align:
                center;

        }


        .text-left {

            text-align:
                left;

        }


        .text-right {

            text-align:
                right;

        }


        .footer {

            margin-top:
                25px;

            padding-top:
                8px;

            border-top:
                1px solid #aaa;

            text-align:
                right;

            font-size:
                9px;

            color:
                #666;

        }


        .total {

            margin-top:
                10px;

            font-weight:
                bold;

        }


        .signature {

            width:
                100%;

            margin-top:
                30px;

        }


        .signature td {

            border:
                none;

            text-align:
                center;

        }

    </style>

    ';

}


/*
|--------------------------------------------------------------------------
| HEADER PDF
|--------------------------------------------------------------------------
*/

function pdfHeader(
    $judul
) {

    /*
    |--------------------------------------------------------------------------
    | ESCAPE
    |--------------------------------------------------------------------------
    */

    $judul = htmlspecialchars(

        (string) $judul,

        ENT_QUOTES,

        'UTF-8'

    );


    /*
    |--------------------------------------------------------------------------
    | OUTPUT
    |--------------------------------------------------------------------------
    */

    return '

        <div class="pdf-header">

            <h2>
                SUKAROBOT TOURNAMENT
            </h2>

            <div class="subtitle">

                ' . $judul . '

                <br>

                Dicetak:

                ' .
                date(
                    'd-m-Y H:i'
                ) .

                '

            </div>

        </div>

    ';

}


/*
|--------------------------------------------------------------------------
| FOOTER PDF
|--------------------------------------------------------------------------
*/

function pdfFooter()
{

    return '

        <div class="footer">

            Sistem Tournament

            &nbsp; | &nbsp;

            Generated:

            ' .
            date(
                'd-m-Y H:i:s'
            ) .

            '

        </div>

    ';

}


/*
|--------------------------------------------------------------------------
| TABLE PESERTA
|--------------------------------------------------------------------------
*/

function pesertaTable(
    $rows
) {

    /*
    |--------------------------------------------------------------------------
    | MULAI TABLE
    |--------------------------------------------------------------------------
    */

    $html = '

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
    | DATA
    |--------------------------------------------------------------------------
    */

    $no = 1;


    foreach (
        $rows as $row
    ) {

        /*
        |--------------------------------------------------------------------------
        | AMBIL DATA
        |--------------------------------------------------------------------------
        */

        $nama = htmlspecialchars(

            (string)
            ($row['nama_peserta'] ?? '-'),

            ENT_QUOTES,

            'UTF-8'

        );


        $sekolah = htmlspecialchars(

            (string)
            ($row['sekolah'] ?? '-'),

            ENT_QUOTES,

            'UTF-8'

        );


        $kategori = htmlspecialchars(

            (string)
            ($row['kategori'] ?? '-'),

            ENT_QUOTES,

            'UTF-8'

        );


        $sesi = htmlspecialchars(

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

                    ' . $no . '

                </td>

                <td>

                    ' . $nama . '

                </td>

                <td>

                    ' . $sekolah . '

                </td>

                <td>

                    ' . $kategori . '

                </td>

                <td class="text-center">

                    ' . $sesi . '

                </td>

            </tr>

        ';


        $no++;

    }


    /*
    |--------------------------------------------------------------------------
    | JIKA KOSONG
    |--------------------------------------------------------------------------
    */

    if (
        empty($rows)
    ) {

        $html .= '

            <tr>

                <td
                    colspan="5"
                    class="text-center"
                >

                    Belum ada data peserta.

                </td>

            </tr>

        ';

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

        <div class="total">

            Total Peserta:

            ' .
            count($rows) .

            '

        </div>

    ';


    return $html;

}


/*
|--------------------------------------------------------------------------
| LAPORAN PESERTA
|--------------------------------------------------------------------------
|
| Contoh:
|
| exportPesertaPDF(
|     "Data Peserta Sumo Basic",
|     $data,
|     "Sumo_Basic.pdf"
| );
|
*/

function exportPesertaPDF(
    $judul,
    $rows,
    $filename = 'Peserta.pdf'
) {

    /*
    |--------------------------------------------------------------------------
    | HTML
    |--------------------------------------------------------------------------
    */

    $html = '

        <!DOCTYPE html>

        <html lang="id">

        <head>

            <meta charset="UTF-8">

            <title>
                Laporan Peserta
            </title>

    ';


    /*
    |--------------------------------------------------------------------------
    | STYLE
    |--------------------------------------------------------------------------
    */

    $html .=
        pdfStyle();


    /*
    |--------------------------------------------------------------------------
    | HEAD
    |--------------------------------------------------------------------------
    */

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
    | TABLE
    |--------------------------------------------------------------------------
    */

    $html .=
        pesertaTable(
            $rows
        );


    /*
    |--------------------------------------------------------------------------
    | FOOTER
    |--------------------------------------------------------------------------
    */

    $html .=
        pdfFooter();


    /*
    |--------------------------------------------------------------------------
    | END
    |--------------------------------------------------------------------------
    */

    $html .= '

        </body>

        </html>

    ';


    /*
    |--------------------------------------------------------------------------
    | GENERATE
    |--------------------------------------------------------------------------
    */

    generatePDF(

        $html,

        $filename,

        'A4',

        'landscape'

    );

}