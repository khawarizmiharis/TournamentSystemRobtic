<?php
/**
 * ==========================================================
 * UPDATE KNOCKOUT MATCHES & AUTO-ADVANCE WINNER/LOSER
 * ==========================================================
 * File: bracket/update_knockout.php
 */

require_once __DIR__ . '/../includes/judge_or_admin_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/match_schedule.php';
require_once __DIR__ . '/helper.php';

// Pastikan request menggunakan method POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: sumo1kg_group.php");
    exit;
}

// Ambil input data form
$matchId    = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$score1     = isset($_POST['score1']) ? (int)$_POST['score1'] : 0;
$score2     = isset($_POST['score2']) ? (int)$_POST['score2'] : 0;
$finishMatch = !empty($_POST['finish_match']);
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

if (empty($_POST['save_schedule'])) {
    $bracketConfig = getKategoriConfig($kategori, $conn);
    if ($bracketConfig) {
        $phaseState = getBracketPhaseState($conn, $bracketConfig, 'knockout');
        if ($phaseState['has_state'] && !$phaseState['confirmed']) {
            header("Location: " . $returnPage . "?status=bracket_unconfirmed#phase2");
            exit;
        }
    }
}

if (!empty($_POST['save_schedule'])) {
    saveMatchStartTime($conn, 'knockout', $kategori, $matchId, $waktuMulai);
    header("Location: " . $returnPage . "?status=schedule_updated");
    exit;
}

if (!empty($_POST['set_live'])) {
    if (!canInputScores()) {
        header("Location: " . $returnPage . "?status=judge_only");
        exit;
    }
    $stmtLive = $conn->prepare("UPDATE knockout_matches SET status = 'Berlangsung', updated_at = NOW() WHERE id = ?");
    $stmtLive->bind_param('i', $matchId);
    $stmtLive->execute();
    $stmtLive->close();
    if ($waktuMulai !== '') {
        saveMatchStartTime($conn, 'knockout', $kategori, $matchId, $waktuMulai);
    }
    header("Location: " . $returnPage . "?status=live_updated");
    exit;
}

if (!canInputScores()) {
    header("Location: " . $returnPage . "?status=judge_only");
    exit;
}

// Deteksi nama kolom stage/babak
$check = $conn->query("SHOW COLUMNS FROM knockout_matches LIKE 'babak'");
$stageCol = ($check && $check->num_rows > 0) ? 'babak' : 'stage';
$currentStage = $currentMatch[$stageCol] ?? '';

if ($finishMatch && $score1 === $score2) {
    header("Location: " . $returnPage . "?status=draw#phase2");
    exit;
}

/*
|--------------------------------------------------------------------------
| 2. TENTUKAN PEMENANG & TIM YANG KALAH
|--------------------------------------------------------------------------
*/
$winnerId = null;
$loserId  = null;

if ($finishMatch && $score1 > $score2) {
    $winnerId = $team1_id;
    $loserId  = $team2_id;
} elseif ($finishMatch && $score2 > $score1) {
    $winnerId = $team2_id;
    $loserId  = $team1_id;
}

$oldWinnerId = !empty($currentMatch['winner_id']) ? (int) $currentMatch['winner_id'] : null;
$status = $finishMatch ? 'Selesai' : 'Berlangsung';
$updateSql = "UPDATE knockout_matches SET score1 = ?, score2 = ?, winner_id = ?, status = ?, updated_at = NOW() WHERE id = ?";
$stmtUp = $conn->prepare($updateSql);
$stmtUp->bind_param('iiisi', $score1, $score2, $winnerId, $status, $matchId);
$stmtUp->execute();
$stmtUp->close();
saveMatchStartTime($conn, 'knockout', $kategori, $matchId, $waktuMulai);

if (
    ($finishMatch && $oldWinnerId !== null && $oldWinnerId !== $winnerId)
    || (!$finishMatch && $oldWinnerId !== null)
) {
    clearKnockoutSuccessors($conn, $kategori, $matchId);

    if ($currentStage === 'Semifinal') {
        $stmtThird = $conn->prepare("SELECT id FROM knockout_matches WHERE kategori = ? AND {$stageCol} = 'Juara 3' LIMIT 1");
        if (!$stmtThird) {
            throw new RuntimeException('Gagal mencari pertandingan juara 3: ' . $conn->error);
        }
        $stmtThird->bind_param('s', $kategori);
        if (!$stmtThird->execute()) {
            throw new RuntimeException('Gagal mencari pertandingan juara 3: ' . $stmtThird->error);
        }
        $thirdMatch = $stmtThird->get_result()->fetch_assoc();
        $stmtThird->close();
        if ($thirdMatch) {
            $thirdSlot = ((int) ($currentMatch['match_no'] ?? 0) % 2 === 1) ? 'team1_id' : 'team2_id';
            clearKnockoutMatchSlot($conn, $kategori, (int) $thirdMatch['id'], $thirdSlot);
        }
    }
}

/*
|--------------------------------------------------------------------------
| 3. OTOMATISASI PENERUSAN TIM (OTOMATIS MASUK SF -> FINAL / JUARA 3)
|--------------------------------------------------------------------------
*/
if ($finishMatch && $currentStage === 'Semifinal' && !empty($winnerId)) {
    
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

    // Penerusan hanya dilakukan setelah kedua semifinal benar-benar selesai.
    if (
        count($sfMatches) >= 2
        && ($sfMatches[0]['status'] ?? '') === 'Selesai'
        && ($sfMatches[1]['status'] ?? '') === 'Selesai'
        && !empty($sfMatches[0]['winner_id'])
        && !empty($sfMatches[1]['winner_id'])
    ) {
        $sf1 = $sfMatches[0];
        $sf2 = $sfMatches[1];

        $winnerSF1 = (int) $sf1['winner_id'];
        $loserSF1 = $winnerSF1 === (int) $sf1['team1_id'] ? $sf1['team2_id'] : $sf1['team1_id'];
        $winnerSF2 = (int) $sf2['winner_id'];
        $loserSF2 = $winnerSF2 === (int) $sf2['team1_id'] ? $sf2['team2_id'] : $sf2['team1_id'];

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
header("Location: " . $returnPage . "?status=" . ($finishMatch ? 'match_finished' : 'score_saved') . "#phase2");
exit;