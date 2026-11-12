<?php
/**
 * ==========================================================
 * GENERATE KNOCKOUT STAGE (MULTI-CATEGORY SUPPORT)
 * ==========================================================
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helper.php';

// Ambil parameter kategori, berikan default 'Sumo Basic' jika kosong
$kategori = $_GET['kategori'] ?? 'Sumo Basic';

// Validasi kategori menggunakan konfigurasi dari helper
$config = getKategoriConfig($kategori);
if (!$config) {
    die("Kategori tidak valid.");
}

$table = $config['table']; // Dinamis sesuai kategori (misal: sumo_basic, sumo_1kg, dll)

// 1. Ambil daftar semua group yang ada pada group_matches untuk kategori ini
$groupQuery = $conn->prepare("SELECT DISTINCT group_name FROM group_matches WHERE kategori = ? ORDER BY group_name ASC");
$groupQuery->bind_param("s", $kategori);
$groupQuery->execute();
$groupResult = $groupQuery->get_result();

$groupsData = [];
while ($row = $groupResult->fetch_assoc()) {
    $groupName = $row['group_name'];
    
    // Cari Juara 1 dan Juara 2 dari setiap grup berdasarkan klasemen poin, menang, dan selisih gol
    $standingsQuery = $conn->prepare("
        SELECT 
            t.id,
            t.nama_peserta,
            SUM(CASE WHEN gm.winner_id = t.id THEN 3 ELSE 0 END) AS poin,
            SUM(CASE WHEN gm.winner_id = t.id THEN 1 ELSE 0 END) AS menang,
            (SUM(CASE WHEN gm.team1_id = t.id THEN gm.score1 WHEN gm.team2_id = t.id THEN gm.score2 ELSE 0 END) - 
             SUM(CASE WHEN gm.team1_id = t.id THEN gm.score2 WHEN gm.team2_id = t.id THEN gm.score1 ELSE 0 END)) AS selisih
        FROM {$table} t
        JOIN group_matches gm ON (gm.team1_id = t.id OR gm.team2_id = t.id)
        WHERE gm.kategori = ? AND gm.group_name = ?
        GROUP BY t.id, t.nama_peserta
        ORDER BY poin DESC, menang DESC, selisih DESC
        LIMIT 2
    ");
    
    $standingsQuery->bind_param("ss", $kategori, $groupName);
    $standingsQuery->execute();
    $standingsResult = $standingsQuery->get_result();
    
    $topTwo = [];
    while ($team = $standingsResult->fetch_assoc()) {
        $topTwo[] = $team['id'];
    }
    
    if (count($topTwo) >= 2) {
        $groupsData[$groupName] = [
            'rank1' => $topTwo[0],
            'rank2' => $topTwo[1]
        ];
    }
}

// Pastikan minimal ada 2 grup yang memenuhi syarat untuk masuk Semifinal (total 4 tim)
if (count($groupsData) < 2) {
    $redirect_url = $_SERVER['HTTP_REFERER'] ?? 'sumobasic_group.php';
    $base_url = strtok($redirect_url, '#');
    $separator = (parse_url($base_url, PHP_URL_QUERY) == NULL) ? '?' : '&';
    header("Location: " . $base_url . $separator . "msg=" . urlencode("Grup belum selesai atau peserta kurang lengkap untuk generate knockout") . "#phase2");
    exit;
}

// Ambil kunci group (misal: 'A' dan 'B')
$groupKeys = array_keys($groupsData);
$groupA = $groupKeys[0];
$groupB = $groupKeys[1] ?? $groupKeys[0]; // Fallback aman jika hanya ada 1 grup

// Menentukan pasangan Semifinal secara silang (Cross):
// SF 1: Juara 1 Group A vs Runner-up Group B
$sf1_team1 = $groupsData[$groupA]['rank1'];
$sf1_team2 = $groupsData[$groupB]['rank2'];

// SF 2: Juara 1 Group B vs Runner-up Group A
$sf2_team1 = $groupsData[$groupB]['rank1'];
$sf2_team2 = $groupsData[$groupA]['rank2'];

// Cek apakah kolom babak menggunakan 'babak' atau 'stage' pada database
$checkCol = $conn->query("SHOW COLUMNS FROM knockout_matches LIKE 'babak'");
$stageCol = ($checkCol && $checkCol->num_rows > 0) ? 'babak' : 'stage';

// Reset/Hapus data knockout sebelumnya untuk kategori ini agar tidak menumpuk
$stmtDel = $conn->prepare("DELETE FROM knockout_matches WHERE kategori = ?");
$stmtDel->bind_param("s", $kategori);
$stmtDel->execute();
$stmtDel->close();

// Pastikan tabel knockout_matches memiliki struktur yang sesuai
$conn->query("
CREATE TABLE IF NOT EXISTS knockout_matches (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kategori VARCHAR(100),
    $stageCol VARCHAR(50),
    team1_id INT NULL,
    team2_id INT NULL,
    score1 INT DEFAULT 0,
    score2 INT DEFAULT 0,
    winner_id INT NULL,
    status ENUM('Belum','Selesai') DEFAULT 'Belum',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// Insert Semifinal 1
$stmt = $conn->prepare("INSERT INTO knockout_matches (kategori, $stageCol, team1_id, team2_id) VALUES (?, 'Semifinal 1', ?, ?)");
$stmt->bind_param("sii", $kategori, $sf1_team1, $sf1_team2);
$stmt->execute();
$stmt->close();

// Insert Semifinal 2
$stmt = $conn->prepare("INSERT INTO knockout_matches (kategori, $stageCol, team1_id, team2_id) VALUES (?, 'Semifinal 2', ?, ?)");
$stmt->bind_param("sii", $kategori, $sf2_team1, $sf2_team2);
$stmt->execute();
$stmt->close();

// Insert Perebutan Juara 3 (Bronze Match) - Tim 1 & 2 diisi NULL (menunggu tim kalah Semifinal)
$stmt = $conn->prepare("INSERT INTO knockout_matches (kategori, $stageCol, team1_id, team2_id) VALUES (?, 'Juara 3', NULL, NULL)");
$stmt->bind_param("s", $kategori);
$stmt->execute();
$stmt->close();

// Insert Grand Final - Tim 1 & 2 diisi NULL (menunggu pemenang Semifinal)
$stmt = $conn->prepare("INSERT INTO knockout_matches (kategori, $stageCol, team1_id, team2_id) VALUES (?, 'Final', NULL, NULL)");
$stmt->bind_param("s", $kategori);
$stmt->execute();
$stmt->close();

// REDIRECT DINAMIS KEMBALI KE HALAMAN ASAL DENGAN MEMBAWA PARAMETER KATEGORI
$redirect_url = $_SERVER['HTTP_REFERER'] ?? 'sumobasic_group.php';
$base_url = strtok($redirect_url, '#'); // Bersihkan fragment lama (#phase2)

// Pastikan parameter kategori tetap terbawa pada URL redirect
$query_params = [];
parse_str(parse_url($base_url, PHP_URL_QUERY) ?? '', $query_params);
$query_params['kategori'] = $kategori;
$query_params['status'] = 'knockout_generated';

$clean_base_url = strtok($base_url, '?');
$final_redirect = $clean_base_url . '?' . http_build_query($query_params) . '#phase2';

header("Location: " . $final_redirect);
exit;
?>