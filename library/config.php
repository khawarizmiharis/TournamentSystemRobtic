<?php

/**
 * ==========================================================
 * TOURNAMENT LIBRARY CONFIG
 * File: library/config.php
 * ==========================================================
 *
 * Konfigurasi utama untuk:
 * - Database
 * - Composer Autoload
 * - PhpSpreadsheet
 * - Dompdf
 * - Path project
 * - Helper umum
 */


/*
|--------------------------------------------------------------------------
| ERROR REPORTING
|--------------------------------------------------------------------------
|
| Gunakan ini selama development di localhost.
| Saat production/hosting, display_errors sebaiknya dimatikan.
|
*/

error_reporting(E_ALL);
ini_set('display_errors', '1');


/*
|--------------------------------------------------------------------------
| TIMEZONE
|--------------------------------------------------------------------------
*/

date_default_timezone_set('Asia/Jakarta');


/*
|--------------------------------------------------------------------------
| BASE PATH
|--------------------------------------------------------------------------
|
| Posisi file:
|
| tournament/
| ├── config/
| ├── helpers/
| ├── library/
| │   └── config.php
| ├── peserta/
| ├── sesi/
| ├── bracket/
| └── vendor/
|
*/

define('BASE_PATH', dirname(__DIR__));

define('CONFIG_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'config');

define('LIBRARY_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'library');

define('HELPERS_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'helpers');

define('VENDOR_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'vendor');


/*
|--------------------------------------------------------------------------
| COMPOSER AUTOLOAD
|--------------------------------------------------------------------------
|
| Semua library Composer:
|
| - Dompdf
| - PhpSpreadsheet
|
| dimuat melalui:
|
| vendor/autoload.php
|
*/

$composerAutoload = VENDOR_PATH . DIRECTORY_SEPARATOR . 'autoload.php';


if (!file_exists($composerAutoload)) {

    die(
        '<h3>Composer Autoload Tidak Ditemukan</h3>

        <p>File berikut tidak ditemukan:</p>

        <pre>' .
        htmlspecialchars($composerAutoload) .
        '</pre>

        <p>Jalankan perintah berikut dari folder project:</p>

        <pre>
cd C:\xampp\htdocs\tournament
composer install
        </pre>

        <p>Jika library belum diinstall:</p>

        <pre>
composer require dompdf/dompdf
composer require phpoffice/phpspreadsheet
        </pre>'
    );

}


require_once $composerAutoload;


/*
|--------------------------------------------------------------------------
| DATABASE
|--------------------------------------------------------------------------
|
| Gunakan koneksi database bawaan project:
|
| tournament/config/database.php
|
*/

$databaseFile = CONFIG_PATH . DIRECTORY_SEPARATOR . 'database.php';


if (!file_exists($databaseFile)) {

    die(
        'File database.php tidak ditemukan: ' .
        htmlspecialchars($databaseFile)
    );

}


require_once $databaseFile;


/*
|--------------------------------------------------------------------------
| CEK KONEKSI DATABASE
|--------------------------------------------------------------------------
*/

if (!isset($conn)) {

    die(
        'Variabel $conn tidak ditemukan. ' .
        'Pastikan config/database.php membuat koneksi menggunakan $conn.'
    );

}


if (!($conn instanceof mysqli)) {

    die(
        'Koneksi database tidak valid. ' .
        '$conn harus berupa object mysqli.'
    );

}


if ($conn->connect_errno) {

    die(
        'Koneksi database Tournament gagal: ' .
        htmlspecialchars($conn->connect_error)
    );

}


/*
|--------------------------------------------------------------------------
| SET CHARACTER DATABASE
|--------------------------------------------------------------------------
*/

$conn->set_charset('utf8mb4');


/*
|--------------------------------------------------------------------------
| CEK DOMPDF
|--------------------------------------------------------------------------
|
| Tidak melakukan require manual.
| Hanya memastikan class tersedia dari Composer.
|
*/

function dompdfTersedia()
{
    return class_exists('\Dompdf\Dompdf')
        && class_exists('\Dompdf\Options');
}


/*
|--------------------------------------------------------------------------
| CEK PHPSPREADSHEET
|--------------------------------------------------------------------------
*/

function phpSpreadsheetTersedia()
{
    return class_exists(
        '\PhpOffice\PhpSpreadsheet\Spreadsheet'
    );
}


/*
|--------------------------------------------------------------------------
| DATABASE HELPER
|--------------------------------------------------------------------------
*/

function db()
{
    global $conn;

    return $conn;
}


/*
|--------------------------------------------------------------------------
| BASE PATH HELPER
|--------------------------------------------------------------------------
*/

function base_path($path = '')
{

    if ($path === '') {

        return BASE_PATH;

    }

    return BASE_PATH
        . DIRECTORY_SEPARATOR
        . ltrim(
            str_replace(
                ['/', '\\'],
                DIRECTORY_SEPARATOR,
                $path
            ),
            DIRECTORY_SEPARATOR
        );

}


/*
|--------------------------------------------------------------------------
| CONFIG PATH HELPER
|--------------------------------------------------------------------------
*/

function config_path($path = '')
{

    if ($path === '') {

        return CONFIG_PATH;

    }

    return CONFIG_PATH
        . DIRECTORY_SEPARATOR
        . ltrim(
            str_replace(
                ['/', '\\'],
                DIRECTORY_SEPARATOR,
                $path
            ),
            DIRECTORY_SEPARATOR
        );

}


/*
|--------------------------------------------------------------------------
| LIBRARY PATH HELPER
|--------------------------------------------------------------------------
*/

function library_path($path = '')
{

    if ($path === '') {

        return LIBRARY_PATH;

    }

    return LIBRARY_PATH
        . DIRECTORY_SEPARATOR
        . ltrim(
            str_replace(
                ['/', '\\'],
                DIRECTORY_SEPARATOR,
                $path
            ),
            DIRECTORY_SEPARATOR
        );

}


/*
|--------------------------------------------------------------------------
| HELPERS PATH
|--------------------------------------------------------------------------
*/

function helper_path($path = '')
{

    if ($path === '') {

        return HELPERS_PATH;

    }

    return HELPERS_PATH
        . DIRECTORY_SEPARATOR
        . ltrim(
            str_replace(
                ['/', '\\'],
                DIRECTORY_SEPARATOR,
                $path
            ),
            DIRECTORY_SEPARATOR
        );

}


/*
|--------------------------------------------------------------------------
| FORMAT TANGGAL
|--------------------------------------------------------------------------
*/

function formatTanggal($tanggal)
{

    if (
        $tanggal === null ||
        $tanggal === ''
    ) {

        return '-';

    }


    $timestamp = strtotime($tanggal);


    if ($timestamp === false) {

        return '-';

    }


    return date(
        'd-m-Y H:i',
        $timestamp
    );

}


/*
|--------------------------------------------------------------------------
| FORMAT TANGGAL INDONESIA
|--------------------------------------------------------------------------
*/

function formatTanggalIndonesia($tanggal)
{

    if (
        $tanggal === null ||
        $tanggal === ''
    ) {

        return '-';

    }


    $timestamp = strtotime($tanggal);


    if ($timestamp === false) {

        return '-';

    }


    $bulan = [

        1  => 'Januari',

        2  => 'Februari',

        3  => 'Maret',

        4  => 'April',

        5  => 'Mei',

        6  => 'Juni',

        7  => 'Juli',

        8  => 'Agustus',

        9  => 'September',

        10 => 'Oktober',

        11 => 'November',

        12 => 'Desember'

    ];


    $tanggalNomor = date('d', $timestamp);

    $bulanNomor = (int) date('m', $timestamp);

    $tahun = date('Y', $timestamp);


    return $tanggalNomor
        . ' '
        . $bulan[$bulanNomor]
        . ' '
        . $tahun;

}


/*
|--------------------------------------------------------------------------
| HTML ESCAPE
|--------------------------------------------------------------------------
|
| Digunakan ketika menampilkan data ke HTML.
|
*/

function bersihkan($text)
{

    return htmlspecialchars(
        trim((string) $text),
        ENT_QUOTES,
        'UTF-8'
    );

}


/*
|--------------------------------------------------------------------------
| CLEAN STRING
|--------------------------------------------------------------------------
|
| Untuk membersihkan input tanpa HTML escaping.
| Cocok sebelum data disimpan ke database.
|
*/

function cleanString($text)
{

    return trim((string) $text);

}


/*
|--------------------------------------------------------------------------
| GENERATE SAFE FILENAME
|--------------------------------------------------------------------------
|
| Contoh:
|
| safeFilename("Robot Soccer Junior")
|
| hasil:
|
| Robot_Soccer_Junior
|
*/

function safeFilename($filename)
{

    $filename = trim($filename);


    $filename = preg_replace(
        '/[^A-Za-z0-9\-_]+/',
        '_',
        $filename
    );


    $filename = preg_replace(
        '/_+/',
        '_',
        $filename
    );


    return trim(
        $filename,
        '_'
    );

}


/*
|--------------------------------------------------------------------------
| DEBUG LIBRARY
|--------------------------------------------------------------------------
|
| Contoh:
|
| libraryStatus();
|
*/

function libraryStatus()
{

    return [

        'composer' => file_exists(
            VENDOR_PATH
            . DIRECTORY_SEPARATOR
            . 'autoload.php'
        ),

        'dompdf' => dompdfTersedia(),

        'phpspreadsheet' => phpSpreadsheetTersedia(),

        'database' => db() instanceof mysqli

    ];

}