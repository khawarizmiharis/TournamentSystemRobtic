<?php

/**
 * ==========================================================
 * TOURNAMENT - EXCEL HELPER
 * File: library/helper_excel.php
 * ==========================================================
 *
 * Digunakan untuk:
 * - Export Excel
 * - Import Excel
 * - Validasi Excel
 * - Membaca Excel
 * - Export tabel database
 * - Import tabel database
 *
 * Composer autoload sudah dipanggil melalui:
 * library/config.php
 */

require_once __DIR__ . '/config.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;


/*
|--------------------------------------------------------------------------
| CEK PHPSPREADSHEET
|--------------------------------------------------------------------------
*/

if (!class_exists(Spreadsheet::class)) {

    die(
        'PhpSpreadsheet belum tersedia. ' .
        'Pastikan sudah menjalankan: ' .
        'composer require phpoffice/phpspreadsheet'
    );

}


/*
|--------------------------------------------------------------------------
| GENERATE / EXPORT EXCEL
|--------------------------------------------------------------------------
|
| Contoh:
|
| generateExcel(
|     $data,
|     'Data_Peserta.xlsx'
| );
|
*/

function generateExcel(
    array $data,
    string $filename = 'Data_Peserta.xlsx',
    string $judul = 'DATA PESERTA TOURNAMENT'
) {

    /*
    |--------------------------------------------------------------------------
    | BUAT SPREADSHEET
    |--------------------------------------------------------------------------
    */

    $spreadsheet = new Spreadsheet();

    $sheet = $spreadsheet->getActiveSheet();

    $sheet->setTitle('Peserta');


    /*
    |--------------------------------------------------------------------------
    | TENTUKAN HEADER
    |--------------------------------------------------------------------------
    */

    if (!empty($data)) {

        $headers = array_keys($data[0]);

    } else {

        $headers = [

            'id',

            'nama_peserta',

            'sekolah',

            'kategori',

            'sesi_pertandingan'

        ];

    }


    /*
    |--------------------------------------------------------------------------
    | HITUNG KOLOM TERAKHIR
    |--------------------------------------------------------------------------
    */

    $jumlahKolom = count($headers);

    $lastColumn = Coordinate::stringFromColumnIndex(
        max(1, $jumlahKolom)
    );


    /*
    |--------------------------------------------------------------------------
    | JUDUL
    |--------------------------------------------------------------------------
    */

    $sheet->setCellValue(
        'A1',
        $judul
    );


    $sheet->mergeCells(
        "A1:{$lastColumn}1"
    );


    $sheet->getStyle(
        "A1:{$lastColumn}1"
    )
    ->getFont()
    ->setBold(true)
    ->setSize(16);


    $sheet->getStyle(
        "A1:{$lastColumn}1"
    )
    ->getAlignment()
    ->setHorizontal(
        Alignment::HORIZONTAL_CENTER
    )
    ->setVertical(
        Alignment::VERTICAL_CENTER
    );


    $sheet->getRowDimension(1)
        ->setRowHeight(28);


    /*
    |--------------------------------------------------------------------------
    | HEADER
    |--------------------------------------------------------------------------
    */

    $columnIndex = 1;


    foreach ($headers as $header) {

        $columnLetter =
            Coordinate::stringFromColumnIndex(
                $columnIndex
            );


        /*
        | Ubah:
        |
        | nama_peserta
        |
        | menjadi:
        |
        | NAMA PESERTA
        */

        $headerLabel = strtoupper(
            str_replace(
                '_',
                ' ',
                $header
            )
        );


        $sheet->setCellValue(
            $columnLetter . '2',
            $headerLabel
        );


        $columnIndex++;

    }


    /*
    |--------------------------------------------------------------------------
    | STYLE HEADER
    |--------------------------------------------------------------------------
    */

    $sheet->getStyle(
        "A2:{$lastColumn}2"
    )
    ->getFont()
    ->setBold(true);


    $sheet->getStyle(
        "A2:{$lastColumn}2"
    )
    ->getFill()
    ->setFillType(
        Fill::FILL_SOLID
    )
    ->getStartColor()
    ->setRGB(
        'FFC107'
    );


    $sheet->getStyle(
        "A2:{$lastColumn}2"
    )
    ->getBorders()
    ->getAllBorders()
    ->setBorderStyle(
        Border::BORDER_THIN
    );


    $sheet->getStyle(
        "A2:{$lastColumn}2"
    )
    ->getAlignment()
    ->setHorizontal(
        Alignment::HORIZONTAL_CENTER
    )
    ->setVertical(
        Alignment::VERTICAL_CENTER
    );


    /*
    |--------------------------------------------------------------------------
    | DATA
    |--------------------------------------------------------------------------
    */

    $rowNumber = 3;


    foreach ($data as $row) {

        $columnIndex = 1;


        foreach ($headers as $header) {

            $columnLetter =
                Coordinate::stringFromColumnIndex(
                    $columnIndex
                );


            $value = $row[$header] ?? '';


            $sheet->setCellValue(
                $columnLetter . $rowNumber,
                $value
            );


            $columnIndex++;

        }


        $rowNumber++;

    }


    /*
    |--------------------------------------------------------------------------
    | BORDER DATA
    |--------------------------------------------------------------------------
    */

    $lastRow = max(
        2,
        $rowNumber - 1
    );


    $sheet->getStyle(
        "A2:{$lastColumn}{$lastRow}"
    )
    ->getBorders()
    ->getAllBorders()
    ->setBorderStyle(
        Border::BORDER_THIN
    );


    /*
    |--------------------------------------------------------------------------
    | ALIGNMENT
    |--------------------------------------------------------------------------
    */

    $sheet->getStyle(
        "A2:{$lastColumn}{$lastRow}"
    )
    ->getAlignment()
    ->setVertical(
        Alignment::VERTICAL_CENTER
    );


    /*
    |--------------------------------------------------------------------------
    | AUTO SIZE COLUMN
    |--------------------------------------------------------------------------
    */

    for (
        $i = 1;
        $i <= $jumlahKolom;
        $i++
    ) {

        $columnLetter =
            Coordinate::stringFromColumnIndex(
                $i
            );


        $sheet
            ->getColumnDimension(
                $columnLetter
            )
            ->setAutoSize(true);

    }


    /*
    |--------------------------------------------------------------------------
    | FREEZE HEADER
    |--------------------------------------------------------------------------
    */

    $sheet->freezePane('A3');


    /*
    |--------------------------------------------------------------------------
    | AUTO FILTER
    |--------------------------------------------------------------------------
    */

    $sheet->setAutoFilter(
        "A2:{$lastColumn}2"
    );


    /*
    |--------------------------------------------------------------------------
    | NAMA FILE
    |--------------------------------------------------------------------------
    */

    $filename = trim($filename);


    if ($filename === '') {

        $filename =
            'Data_Peserta_' .
            date('Ymd_His') .
            '.xlsx';

    }


    /*
    | Pastikan extension XLSX
    */

    if (
        strtolower(
            pathinfo(
                $filename,
                PATHINFO_EXTENSION
            )
        ) !== 'xlsx'
    ) {

        $filename .= '.xlsx';

    }


    /*
    | Bersihkan karakter berbahaya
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
    | Sangat penting supaya file Excel tidak corrupt akibat whitespace,
    | warning, atau output lain sebelum header.
    |
    */

    while (
        ob_get_level() > 0
    ) {

        ob_end_clean();

    }


    /*
    |--------------------------------------------------------------------------
    | HEADER DOWNLOAD
    |--------------------------------------------------------------------------
    */

    header(
        'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    );


    header(
        'Content-Disposition: attachment; filename="' .
        $filename .
        '"'
    );


    header(
        'Cache-Control: max-age=0'
    );


    header(
        'Cache-Control: max-age=1'
    );


    header(
        'Expires: Mon, 26 Jul 1997 05:00:00 GMT'
    );


    header(
        'Last-Modified: ' .
        gmdate('D, d M Y H:i:s') .
        ' GMT'
    );


    header(
        'Cache-Control: cache, must-revalidate'
    );


    header(
        'Pragma: public'
    );


    /*
    |--------------------------------------------------------------------------
    | WRITE XLSX
    |--------------------------------------------------------------------------
    */

    $writer =
        new Xlsx(
            $spreadsheet
        );


    $writer->save(
        'php://output'
    );


    /*
    |--------------------------------------------------------------------------
    | RELEASE MEMORY
    |--------------------------------------------------------------------------
    */

    $spreadsheet
        ->disconnectWorksheets();


    unset(
        $spreadsheet
    );


    exit;

}


/*
|--------------------------------------------------------------------------
| READ EXCEL
|--------------------------------------------------------------------------
|
| Mendukung:
|
| .xlsx
| .xls
|
*/

function readExcel(
    string $file
): array {

    /*
    |--------------------------------------------------------------------------
    | CEK FILE
    |--------------------------------------------------------------------------
    */

    if (
        !file_exists($file)
    ) {

        throw new Exception(
            'File Excel tidak ditemukan.'
        );

    }


    /*
    |--------------------------------------------------------------------------
    | CEK FILE BISA DIBACA
    |--------------------------------------------------------------------------
    */

    if (
        !is_readable($file)
    ) {

        throw new Exception(
            'File Excel tidak dapat dibaca.'
        );

    }


    try {

        /*
        |--------------------------------------------------------------------------
        | LOAD FILE
        |--------------------------------------------------------------------------
        */

        $spreadsheet =
            IOFactory::load(
                $file
            );


        /*
        |--------------------------------------------------------------------------
        | ACTIVE SHEET
        |--------------------------------------------------------------------------
        */

        $sheet =
            $spreadsheet
                ->getActiveSheet();


        /*
        |--------------------------------------------------------------------------
        | CONVERT ARRAY
        |--------------------------------------------------------------------------
        |
        | Hasil:
        |
        | [
        |
        |   1 => [
        |       'A' => 'Nama Peserta',
        |       'B' => 'Sekolah'
        |   ]
        |
        | ]
        |
        */

        $rows =
            $sheet->toArray(
                null,
                true,
                true,
                true
            );


        /*
        |--------------------------------------------------------------------------
        | RELEASE MEMORY
        |--------------------------------------------------------------------------
        */

        $spreadsheet
            ->disconnectWorksheets();


        unset(
            $spreadsheet
        );


        return $rows;

    }

    catch (
        Throwable $e
    ) {

        throw new Exception(
            'Gagal membaca Excel: ' .
            $e->getMessage()
        );

    }

}


/*
|--------------------------------------------------------------------------
| VALIDASI EXCEL
|--------------------------------------------------------------------------
|
| Parameter adalah nama file asli:
|
| $_FILES['file_excel']['name']
|
*/

function validateExcel(
    string $filename
): bool {

    $extension =
        strtolower(
            pathinfo(
                $filename,
                PATHINFO_EXTENSION
            )
        );


    return in_array(
        $extension,
        [
            'xlsx',
            'xls'
        ],
        true
    );

}


/*
|--------------------------------------------------------------------------
| TEMPLATE KOLOM PESERTA
|--------------------------------------------------------------------------
*/

function getTemplatePeserta(): array
{

    return [

        'nama_peserta',

        'sekolah',

        'kategori',

        'sesi_pertandingan'

    ];

}


/*
|--------------------------------------------------------------------------
| VALIDASI NAMA TABEL
|--------------------------------------------------------------------------
|
| Penting karena nama tabel tidak dapat menggunakan bind_param().
|
| Hanya izinkan:
|
| a-z
| A-Z
| 0-9
| underscore
|
*/

function validTableName(
    string $table
): bool {

    return (bool)
        preg_match(
            '/^[A-Za-z0-9_]+$/',
            $table
        );

}


/*
|--------------------------------------------------------------------------
| EXPORT DATABASE TABLE
|--------------------------------------------------------------------------
*/

function exportTable(
    string $table,
    ?string $judul = null
) {

    /*
    |--------------------------------------------------------------------------
    | VALIDASI TABLE
    |--------------------------------------------------------------------------
    */

    if (
        !validTableName($table)
    ) {

        throw new Exception(
            'Nama tabel tidak valid.'
        );

    }


    /*
    |--------------------------------------------------------------------------
    | DATABASE
    |--------------------------------------------------------------------------
    */

    $conn = db();


    /*
    |--------------------------------------------------------------------------
    | QUERY
    |--------------------------------------------------------------------------
    */

    $sql = "

        SELECT *

        FROM `{$table}`

        ORDER BY id ASC

    ";


    $result =
        $conn->query(
            $sql
        );


    if (
        !$result
    ) {

        throw new Exception(
            'Gagal mengambil data tabel ' .
            $table .
            ': ' .
            $conn->error
        );

    }


    /*
    |--------------------------------------------------------------------------
    | DATA
    |--------------------------------------------------------------------------
    */

    $data = [];


    while (
        $row =
        $result->fetch_assoc()
    ) {

        $data[] =
            $row;

    }


    /*
    |--------------------------------------------------------------------------
    | JUDUL
    |--------------------------------------------------------------------------
    */

    if (
        $judul === null
    ) {

        $judul =
            'DATA ' .
            strtoupper(
                str_replace(
                    '_',
                    ' ',
                    $table
                )
            );

    }


    /*
    |--------------------------------------------------------------------------
    | FILE
    |--------------------------------------------------------------------------
    */

    $filename =

        $table .

        '_' .

        date(
            'Ymd_His'
        ) .

        '.xlsx';


    /*
    |--------------------------------------------------------------------------
    | EXPORT
    |--------------------------------------------------------------------------
    */

    generateExcel(

        $data,

        $filename,

        $judul

    );

}


/*
|--------------------------------------------------------------------------
| IMPORT DATABASE TABLE
|--------------------------------------------------------------------------
|
| Format Excel:
|
| A = Nama Peserta
| B = Sekolah
| C = Kategori
| D = Sesi Pertandingan
|
*/

function importTable(
    string $table,
    string $file
): array {

    /*
    |--------------------------------------------------------------------------
    | VALIDASI TABLE
    |--------------------------------------------------------------------------
    */

    if (
        !validTableName(
            $table
        )
    ) {

        throw new Exception(
            'Nama tabel tidak valid.'
        );

    }


    /*
    |--------------------------------------------------------------------------
    | DATABASE
    |--------------------------------------------------------------------------
    */

    $conn =
        db();


    /*
    |--------------------------------------------------------------------------
    | READ EXCEL
    |--------------------------------------------------------------------------
    */

    $rows =
        readExcel(
            $file
        );


    /*
    |--------------------------------------------------------------------------
    | TIDAK ADA DATA
    |--------------------------------------------------------------------------
    */

    if (
        empty($rows)
    ) {

        return [

            'success' => 0,

            'failed' => 0,

            'message' =>
                'File Excel kosong.'

        ];

    }


    /*
    |--------------------------------------------------------------------------
    | HAPUS HEADER
    |--------------------------------------------------------------------------
    */

    if (
        isset(
            $rows[1]
        )
    ) {

        unset(
            $rows[1]
        );

    }


    /*
    |--------------------------------------------------------------------------
    | PREPARE
    |--------------------------------------------------------------------------
    */

    $stmt =
        $conn->prepare(
            "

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

            "
        );


    if (
        !$stmt
    ) {

        throw new Exception(
            'Prepare import gagal: ' .
            $conn->error
        );

    }


    /*
    |--------------------------------------------------------------------------
    | COUNTER
    |--------------------------------------------------------------------------
    */

    $success = 0;

    $failed = 0;


    /*
    |--------------------------------------------------------------------------
    | TRANSACTION
    |--------------------------------------------------------------------------
    */

    $conn->begin_transaction();


    try {

        foreach (
            $rows as $row
        ) {

            /*
            |--------------------------------------------------------------------------
            | AMBIL DATA
            |--------------------------------------------------------------------------
            */

            $nama =
                trim(
                    (string)
                    ($row['A'] ?? '')
                );


            $sekolah =
                trim(
                    (string)
                    ($row['B'] ?? '')
                );


            $kategori =
                trim(
                    (string)
                    ($row['C'] ?? '')
                );


            $sesi =
                trim(
                    (string)
                    ($row['D'] ?? '')
                );


            /*
            |--------------------------------------------------------------------------
            | SKIP BARIS KOSONG
            |--------------------------------------------------------------------------
            */

            if (
                $nama === ''
            ) {

                continue;

            }


            /*
            |--------------------------------------------------------------------------
            | BIND
            |--------------------------------------------------------------------------
            */

            $stmt->bind_param(

                'ssss',

                $nama,

                $sekolah,

                $kategori,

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


        $stmt->close();


        throw new Exception(
            'Import gagal: ' .
            $e->getMessage()
        );

    }


    /*
    |--------------------------------------------------------------------------
    | CLOSE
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

        'message' =>

            $success .
            ' data berhasil diimport, ' .
            $failed .
            ' data gagal.'

    ];

}