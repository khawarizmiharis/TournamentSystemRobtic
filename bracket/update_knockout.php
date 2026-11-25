<?php
/**
 * ==========================================================
 * UPDATE KNOCKOUT MATCHES & AUTO-ADVANCE WINNER/LOSER
 * ==========================================================
 * File: bracket/update_knockout.php
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/match_schedule.php';

// Pastikan request menggunakan method POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: sumo1kg_group.php");
    exit;
}

// Ambil input data form
$matchId    = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$score1     = isset($_POST['score1']) ? (int)$_POST['score1'] : 0;
$score2     = isset($_POST['score2']) ? (int)$_POST['score2'] : 0;
$waktuMulai = trim($_POST['waktu_mulai'] ?? '');
$returnPage = basename($_POST['return_page'] ?? 'sumo1kg_group.php');
if ($returnPage !== 'sumo1kg_group.php') {
    $returnPage = 'sumo1kg_group.php';
}

if ($matchId <= 0) {
    header("Location: " . $returnPage);
    exit;
}

if ($waktuMulai !== '' && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $waktuMulai)) {
    http_response_code(400);
    exit("Format waktu harus HH:MM.");
}

/*
|--------------------------------------------------------------------------
| 1. AMBIL DETAIL MATCH KNOCKOUT SAAT INI
|--------------------------------------------------------------------------
*/
$sql = "SELECT * FROM knockout_matches WHERE id = ? LIMIT 1";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $matchId);
$stmt->execute();
$currentMatch = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$currentMatch) {
    header("Location: " . $returnPage);
    exit;
}

$kategori = $currentMatch['kategori'];
$team1_id = $currentMatch['team1_id'];
$team2_id = $currentMatch['team2_id'];

if (!empty($_POST['save_schedule'])) {
    saveMatchStartTime($conn, 'knockout', $kategori, $matchId, $waktuMulai);
    header("Location: " . $returnPage . "?status=schedule_updated");
    exit;
}

// Deteksi nama kolom stage/babak
$check = $conn->query("SHOW COLUMNS FROM knockout_matches LIKE 'babak'");
$stageCol = ($check && $check->num_rows > 0) ? 'babak' : 'stage';
$currentStage = $currentMatch[$stageCol] ?? '';

/*
|--------------------------------------------------------------------------
| 2. TENTUKAN PEMENANG & TIM YANG KALAH
|--------------------------------------------------------------------------
*/
$winner_id = null;
$loser_id  = null;

if ($score1 > $score2) {
    $winner_id = $team1_id;
    $loser_id  = $team2_id;
} elseif ($score2 > $score1) {
    $winner_id = $team2_id;
    $loser_id  = $team1_id;
}

// Update skor dan pemenang pada match yang sedang diisi
$updateSql = "UPDATE knockout_matches SET score1 = ?, score2 = ?, winner_id = ?, status = 'Selesai', updated_at = NOW() WHERE id = ?";
$stmtUp = $conn->prepare($updateSql);
$stmtUp->bind_param('iiii', $score1, $score2, $winner_id, $matchId);
$stmtUp->execute();
$stmtUp->close();
saveMatchStartTime($conn, 'knockout', $kategori, $matchId, $waktuMulai);

/*
|--------------------------------------------------------------------------
| 3. OTOMATISASI PENERUSAN TIM (OTOMATIS MASUK SF -> FINAL / JUARA 3)
|--------------------------------------------------------------------------
*/
if ($currentStage === 'Semifinal' && !empty($winner_id)) {
    
    // Ambil semua match Semifinal untuk kategori ini
    $sfSql = "SELECT * FROM knockout_matches WHERE kategori = ? AND {$stageCol} = 'Semifinal' ORDER BY id ASC";
    $stmtSf = $conn->prepare($sfSql);
    $stmtSf->bind_param('s', $kategori);
    $stmtSf->execute();
    $sfResult = $stmtSf->get_result();
    
    $sfMatches = [];
    while ($row = $sfResult->fetch_assoc()) {
        $sfMatches[] = $row;
    }
    $stmtSf->close();

    // Pastikan minimal ada 2 Match Semifinal
    if (count($sfMatches) >= 2) {
        $sf1 = $sfMatches[0];
        $sf2 = $sfMatches[1];

        // Tentukan Pemenang & Pecundang dari SF1 dan SF2
        $winnerSF1 = ($sf1['score1'] > $sf1['score2']) ? $sf1['team1_id'] : (($sf1['score2'] > $sf1['score1']) ? $sf1['team2_id'] : $sf1['winner_id']);
        $loserSF1  = ($sf1['score1'] > $sf1['score2']) ? $sf1['team2_id'] : (($sf1['score2'] > $sf1['score1']) ? $sf1['team1_id'] : null);

        $winnerSF2 = ($sf2['score1'] > $sf2['score2']) ? $sf2['team1_id'] : (($sf2['score2'] > $sf2['score1']) ? $sf2['team2_id'] : $sf2['winner_id']);
        $loserSF2  = ($sf2['score1'] > $sf2['score2']) ? $sf2['team2_id'] : (($sf2['score2'] > $sf2['score1']) ? $sf2['team1_id'] : null);

        // Update / Set Tim di Match PEREBUTAN JUARA 3 (Bronze Match)
        $upJ3 = $conn->prepare("UPDATE knockout_matches SET team1_id = ?, team2_id = ? WHERE kategori = ? AND {$stageCol} = 'Juara 3'");
        if ($upJ3) {
            $upJ3->bind_param('iss', $loserSF1, $loserSF2, $kategori);
            $upJ3->execute();
            $upJ3->close();
        }

        // Update / Set Tim di Match GRAND FINAL
        $upFinal = $conn->prepare("UPDATE knockout_matches SET team1_id = ?, team2_id = ? WHERE kategori = ? AND {$stageCol} = 'Final'");
        if ($upFinal) {
            $upFinal->bind_param('iss', $winnerSF1, $winnerSF2, $kategori);
            $upFinal->execute();
            $upFinal->close();
        }
    }
}

/*
|--------------------------------------------------------------------------
| REDIRECT KEMBALI KE HALAMAN BRACKET
|--------------------------------------------------------------------------
*/
header("Location: " . $returnPage . "?status=updated#phase2");
exit;