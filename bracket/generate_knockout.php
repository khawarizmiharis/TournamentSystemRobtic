<?php
/**
 * ==========================================================
 * GENERATE KNOCKOUT BRACKET (SUMO 1 KG & KATEGORI LAIN)
 * ==========================================================
 * File: bracket/generate_knockout.php
 */

require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/helper.php";

$kategori = $_GET['kategori'] ?? 'Sumo 1 Kg';

$config = getKategoriConfig($kategori);

if (!$config) {
    die("Kategori tidak ditemukan.");
}

$table = $config['table'];

// Ambil data peserta
$peserta = getPeserta($conn, $table);

if (count($peserta) < 2) {
    header("Location: index.php?msg=" . urlencode("Peserta minimal 2 orang"));
    exit;
}

// Buat tabel knockout_matches jika belum ada (Lengkap dengan kolom babak & stage)
$conn->query("
    CREATE TABLE IF NOT EXISTS knockout_matches (
        id INT AUTO_INCREMENT PRIMARY KEY,
        kategori VARCHAR(100),
        babak VARCHAR(50) DEFAULT NULL,
        stage VARCHAR(50) DEFAULT NULL,
        round_no INT DEFAULT 1,
        match_no INT DEFAULT 1,
        team1_id INT NULL,
        team2_id INT NULL,
        score1 INT DEFAULT 0,
        score2 INT DEFAULT 0,
        winner_id INT NULL,
        status ENUM('Belum','Selesai') DEFAULT 'Belum',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )
");

// Pastikan kolom 'babak' dan 'stage' ada jika tabel sudah dibuat sebelumnya
$checkBabak = $conn->query("SHOW COLUMNS FROM knockout_matches LIKE 'babak'");
if ($checkBabak && $checkBabak->num_rows == 0) {
    $conn->query("ALTER TABLE knockout_matches ADD COLUMN babak VARCHAR(50) DEFAULT NULL AFTER kategori");
}

$checkStage = $conn->query("SHOW COLUMNS FROM knockout_matches LIKE 'stage'");
if ($checkStage && $checkStage->num_rows == 0) {
    $conn->query("ALTER TABLE knockout_matches ADD COLUMN stage VARCHAR(50) DEFAULT NULL AFTER babak");
}

// Hapus bracket lama untuk kategori ini
$stmt = $conn->prepare("DELETE FROM knockout_matches WHERE kategori = ?");
$stmt->bind_param("s", $kategori);
$stmt->execute();
$stmt->close();

// Acak peserta untuk babak knockout
$peserta = shufflePeserta($peserta);

/*
|--------------------------------------------------------------------------
| LOGIK GENERASI BRACKET (KHUSUS FORMAT SEMIFINAL - FINAL / GENERAL)
|--------------------------------------------------------------------------
*/

// Jika total peserta 4 (Format 2 Semifinal + Perebutan Juara 3 + Final)
if (count($peserta) <= 4) {

    $t1 = $peserta[0]['id'] ?? null;
    $t2 = $peserta[1]['id'] ?? null;
    $t3 = $peserta[2]['id'] ?? null;
    $t4 = $peserta[3]['id'] ?? null;

    // SF 1
    $stmt = $conn->prepare("INSERT INTO knockout_matches (kategori, babak, stage, round_no, match_no, team1_id, team2_id, status) VALUES (?, 'Semifinal', 'Semifinal', 1, 1, ?, ?, 'Belum')");
    $stmt->bind_param("sii", $kategori, $t1, $t2);
    $stmt->execute();

    // SF 2
    $stmt = $conn->prepare("INSERT INTO knockout_matches (kategori, babak, stage, round_no, match_no, team1_id, team2_id, status) VALUES (?, 'Semifinal', 'Semifinal', 1, 2, ?, ?, 'Belum')");
    $stmt->bind_param("sii", $kategori, $t3, $t4);
    $stmt->execute();

    // Bronze Match (Perebutan Juara 3)
    $stmt = $conn->prepare("INSERT INTO knockout_matches (kategori, babak, stage, round_no, match_no, status) VALUES (?, 'Juara 3', 'Juara 3', 2, 1, 'Belum')");
    $stmt->bind_param("s", $kategori);
    $stmt->execute();

    // Grand Final
    $stmt = $conn->prepare("INSERT INTO knockout_matches (kategori, babak, stage, round_no, match_no, status) VALUES (?, 'Final', 'Final', 2, 2, 'Belum')");
    $stmt->bind_param("s", $kategori);
    $stmt->execute();

    $stmt->close();

} else {

    // FORMAT GENERAL DENGAN FUNCTION HELPER (JUMLAH PESERTA BANYAK)
    $matches = generateKnockout($peserta);
    if (function_exists('autoBye')) {
        autoBye($matches);
    }

    $matchNo = 1;

    foreach ($matches as $m) {
        $team1  = $m['team1']['id'] ?? null;
        $team2  = $m['team2']['id'] ?? null;
        $winner = $m['winner']['id'] ?? null;

        $stmt = $conn->prepare("
            INSERT INTO knockout_matches (kategori, babak, stage, round_no, match_no, team1_id, team2_id, winner_id)
            VALUES (?, 'Babak 1', 'Babak 1', 1, ?, ?, ?, ?)
        ");

        $stmt->bind_param("siiii", $kategori, $matchNo, $team1, $team2, $winner);
        $stmt->execute();
        $stmt->close();

        $matchNo++;
    }

    // Generasi ronde lanjutan
    $total = count($peserta);
    $round = 2;

    while ($total > 2) {
        $total = ceil($total / 2);
        $match = ceil($total / 2);

        for ($i = 1; $i <= $match; $i++) {
            $namaBabak = ($match == 1) ? 'Final' : (($match == 2) ? 'Semifinal' : "Ronde $round");

            $stmt = $conn->prepare("
                INSERT INTO knockout_matches (kategori, babak, stage, round_no, match_no)
                VALUES (?, ?, ?, ?, ?)
            ");

            $stmt->bind_param("sssii", $kategori, $namaBabak, $namaBabak, $round, $i);
            $stmt->execute();
            $stmt->close();
        }

        $round++;
    }
}

/*
|--------------------------------------------------------------------------
| REDIRECT DINAMIS BERDASARKAN KATEGORI
|--------------------------------------------------------------------------
*/

$redirectPage = "index.php"; // Default fallback

if ($kategori === 'Sumo 1 Kg') {
    $redirectPage = "sumo1kg_group.php?status=generated#phase2";
    $redirectPage = "sumo1kg_knockout.php?status=generated";
} elseif ($kategori === 'Robot Soccer Junior') {
    $redirectPage = "soccerjunior.php?status=generated";
} elseif ($kategori === 'Robot Soccer Senior') {
    $redirectPage = "soccersenior.php?status=generated";
} else {
    $redirectPage = "index.php?status=generated";
}

header("Location: " . $redirectPage);
exit;
?>