<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../helpers/report_helper.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use Dompdf\Dompdf;

$kategori = $_GET['kategori'] ?? '';

if (!kategoriExists($kategori)) {
    die("Kategori tidak ditemukan.");
}

$pesertaList  = getPesertaByKategori($kategori);
$kategoriNama = getKategoriNama($kategori);

$html = '
<!DOCTYPE html>
<html>
<head>
    <style>
        body { font-family: sans-serif; font-size: 11px; }
        h2 { text-align: center; margin-bottom: 5px; }
        p { text-align: center; margin-top: 0; color: #555; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { border: 1px solid #999; padding: 6px 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        .text-center { text-align: center; }
    </style>
</head>
<body>
    <h2>Laporan Sesi Pertandingan</h2>
    <p>Kategori: <strong>' . htmlspecialchars($kategoriNama) . '</strong></p>

    <table>
        <thead>
            <tr>
                <th width="30" class="text-center">No</th>
                <th>Nama Peserta</th>
                <th>Sekolah</th>
                <th class="text-center">Sesi</th>
                <th class="text-center">Skor Akhir</th>
            </tr>
        </thead>
        <tbody>';

$no = 1;
foreach ($pesertaList as $r) {
    $html .= '<tr>
        <td class="text-center">' . $no++ . '</td>
        <td>' . htmlspecialchars($r['nama_peserta']) . '</td>
        <td>' . htmlspecialchars($r['sekolah']) . '</td>
        <td class="text-center">' . htmlspecialchars($r['sesi_pertandingan'] ?? '-') . '</td>
        <td class="text-center">' . number_format((float)($r['skor_akhir'] ?? 0), 2) . '</td>
    </tr>';
}

$html .= '
        </tbody>
    </table>
</body>
</html>';

$dompdf = new Dompdf();
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$dompdf->stream("Laporan_" . $kategori . ".pdf", ["Attachment" => true]);
exit;