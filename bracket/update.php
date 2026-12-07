<?php

/**
 * ==========================================================
 * UPDATE HASIL PERTANDINGAN (GROUP & KNOCKOUT)
 * File: bracket/update.php
 * ==========================================================
 */

require_once __DIR__ . '/../includes/judge_or_admin_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/match_schedule.php';
require_once __DIR__ . '/helper.php';

/*
|--------------------------------------------------------------------------
| 1. VALIDASI METHOD HTTP
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| 2. AMBIL & SANITISASI INPUT FORM
|--------------------------------------------------------------------------
*/
$id          = isset($_POST['id']) ? (int) $_POST['id'] : 0;
$score1      = isset($_POST['score1']) ? (int) $_POST['score1'] : -1;
$score2      = isset($_POST['score2']) ? (int) $_POST['score2'] : -1;
$kategori    = trim($_POST['kategori'] ?? '');
$groupName   = trim($_POST['group_name'] ?? '');
$returnPage  = basename($_POST['return_page'] ?? 'index.php');
$waktuMulai  = trim($_POST['waktu_mulai'] ?? '');
$finishMatch = !empty($_POST['finish_match']);

/*
|--------------------------------------------------------------------------
| 3. DAFTAR HALAMAN REDIRECT YANG DIIZINKAN
|--------------------------------------------------------------------------
*/
$allowedPages = [
    'sumo1kg_group.php',
    'sumo1kg_knockout.php',
    'sumobasic_group.php',
    'soccerjunior.php',
    'soccersenior.php',
    'group_view.php',
    'knockout_view.php',
    'index.php'
];

if (!in_array($returnPage, $allowedPages, true)) {
    $returnPage = 'index.php';
}

/**
 * Helper Redirect kembali ke halaman asal beserta parameter group / slug
 */
function redirectBack(string $page, string $status, string $group = ''): void
{
    $url = $page . '?status=' . urlencode($status);
    $slug = trim($_POST['slug'] ?? '');
    if ($slug !== '') {
        $url .= '&slug=' . urlencode($slug);
    }
    if ($group !== '') {
        $url .= '&group=' . urlencode($group);
    }
    header('Location: ' . $url);
    exit;
}

/*
|--------------------------------------------------------------------------
| 4. VALIDASI INPUT DASAR
|--------------------------------------------------------------------------
*/
if ($id <= 0) {
    redirectBack($returnPage, 'invalid_id', $groupName);
}

if (!empty($_POST['save_schedule'])) {
    if ($waktuMulai !== '' && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $waktuMulai)) {
        redirectBack($returnPage, 'invalid_time', $groupName);
    }

    $scheduleSource = $_POST['match_source'] ?? '';
    if (!in_array($scheduleSource, ['group', 'knockout'], true)) {
        redirectBack($returnPage, 'invalid_id', $groupName);
    }

    $scheduleTable = $scheduleSource === 'group' ? 'group_matches' : 'knockout_matches';
    $stmt = $conn->prepare("SELECT kategori FROM {$scheduleTable} WHERE id = ? AND kategori = ? LIMIT 1");
    $stmt->bind_param("is", $id, $kategori);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        redirectBack($returnPage, 'invalid_id', $groupName);
    }

    saveMatchStartTime($conn, $scheduleSource, $kategori, $id, $waktuMulai);
    redirectBack($returnPage, 'schedule_updated', $groupName);
}

if (!empty($_POST['set_live'])) {
    if (!canInputScores()) {
        redirectBack($returnPage, 'judge_only', $groupName);
    }
    $liveSource = $_POST['match_source'] ?? '';
    if (!in_array($liveSource, ['group', 'knockout'], true)) {
        redirectBack($returnPage, 'invalid_id', $groupName);
    }

    if ($waktuMulai !== '' && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $waktuMulai)) {
        redirectBack($returnPage, 'invalid_time', $groupName);
    }

    $liveTable = $liveSource === 'group' ? 'group_matches' : 'knockout_matches';
    $bracketConfig = getKategoriConfig($kategori, $conn);
    if ($bracketConfig) {
        $phaseState = getBracketPhaseState($conn, $bracketConfig, $liveSource);
        if ($phaseState['has_state'] && !$phaseState['confirmed']) {
            redirectBack($returnPage, 'bracket_unconfirmed', $groupName);
        }
    }
    $stmt = $conn->prepare("UPDATE {$liveTable} SET status = 'Berlangsung', updated_at = NOW() WHERE id = ? AND kategori = ?");
    $stmt->bind_param("is", $id, $kategori);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected === 0) {
        // Check if row exists (already Berlangsung)
        $chk = $conn->prepare("SELECT id FROM {$liveTable} WHERE id = ? AND kategori = ? LIMIT 1");
        $chk->bind_param("is", $id, $kategori);
        $chk->execute();
        $exists = $chk->get_result()->fetch_assoc();
        $chk->close();
        if (!$exists) {
            redirectBack($returnPage, 'invalid_id', $groupName);
        }
    }

    if ($waktuMulai !== '') {
        saveMatchStartTime($conn, $liveSource, $kategori, $id, $waktuMulai);
    }
    redirectBack($returnPage, 'live_updated', $groupName);
}

if (!canInputScores()) {
    redirectBack($returnPage, 'judge_only', $groupName);
}

if ($score1 < 0 || $score2 < 0) {
    redirectBack($returnPage, 'invalid_score', $groupName);
}

if ($waktuMulai !== '' && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $waktuMulai)) {
    redirectBack($returnPage, 'invalid_time', $groupName);
}

/*
|--------------------------------------------------------------------------
| 5. EKSEKUSI TRANSAKSI DATABASE
|--------------------------------------------------------------------------
*/
$conn->begin_transaction();

try {
    $match   = null;
    $isGroup = false;

    // A. Cek di tabel GROUP_MATCHES terlebih dahulu
    $sqlGroup = "SELECT * FROM group_matches WHERE id = ? LIMIT 1 FOR UPDATE";
    $stmtG    = $conn->prepare($sqlGroup);
    if ($stmtG) {
        $stmtG->bind_param("i", $id);
        $stmtG->execute();
        $match = $stmtG->get_result()->fetch_assoc();
        $stmtG->close();
        if ($match) {
            $isGroup = true;
        }
    }

    // B. Jika tidak ditemukan di group, cari di tabel KNOCKOUT_MATCHES
    if (!$match) {
        $sqlKnock = "SELECT * FROM knockout_matches WHERE id = ? LIMIT 1 FOR UPDATE";
        $stmtK    = $conn->prepare($sqlKnock);
        if ($stmtK) {
            $stmtK->bind_param("i", $id);
            $stmtK->execute();
            $match = $stmtK->get_result()->fetch_assoc();
            $stmtK->close();
        }
    }

    if (!$match) {
        throw new Exception("Pertandingan dengan ID ($id) tidak ditemukan.");
    }

    $matchKategori = trim((string) ($match['kategori'] ?? ''));
    if ($matchKategori === '') {
        $matchKategori = $kategori;
    }
    if ($matchKategori === '') {
        throw new Exception("Kategori pertandingan tidak ditemukan.");
    }
    $kategori = $matchKategori;

    $bracketConfig = getKategoriConfig($kategori, $conn);
    if ($bracketConfig) {
        $phase = $isGroup ? 'group' : 'knockout';
        $phaseState = getBracketPhaseState($conn, $bracketConfig, $phase);
        if ($phaseState['has_state'] && !$phaseState['confirmed']) {
            $conn->rollback();
            redirectBack($returnPage, 'bracket_unconfirmed', $groupName);
        }
    }

    // Gunakan Kategori & Group dari Database (Mencegah Error Mismatch/Spasi)
    $groupName = !empty($match['group_name']) ? $match['group_name'] : $groupName;

    // Aturan seri hanya berlaku saat admin menyelesaikan pertandingan.
    if ($finishMatch && stripos($kategori, 'sumo') !== false && $score1 === $score2) {
        $conn->rollback();
        redirectBack($returnPage, 'draw', $groupName);
    }

    // Cek Kelengkapan Peserta
    $team1Id = (int) $match['team1_id'];
    $team2Id = (int) $match['team2_id'];

    if ($team1Id <= 0 || $team2Id <= 0) {
        throw new Exception("Peserta pertandingan belum lengkap.");
    }

    // Knockout tidak boleh selesai dengan skor seri, tetapi skor sementara boleh seri.
    if ($finishMatch && !$isGroup && $score1 === $score2) {
        $conn->rollback();
        redirectBack($returnPage, 'draw', $groupName);
    }

    // Tentukan Pemenang
    $oldWinner = !empty($match['winner_id']) ? (int) $match['winner_id'] : null;

    if (
        !$finishMatch
        && $isGroup
        && $oldWinner !== null
        && ($bracketConfig['mode'] ?? '') === 'group_knockout'
    ) {
        $stmtKnockoutStarted = $conn->prepare("
            SELECT COUNT(*) AS started
            FROM knockout_matches
            WHERE kategori = ?
              AND (
                  status = 'Berlangsung'
                  OR COALESCE(score1, 0) <> 0
                  OR COALESCE(score2, 0) <> 0
                  OR (status = 'Selesai' AND team1_id IS NOT NULL AND team2_id IS NOT NULL)
              )
        ");
        if (!$stmtKnockoutStarted) {
            throw new Exception('Gagal memeriksa status babak knockout: ' . $conn->error);
        }
        $stmtKnockoutStarted->bind_param('s', $kategori);
        if (!$stmtKnockoutStarted->execute()) {
            throw new Exception('Gagal memeriksa status babak knockout: ' . $stmtKnockoutStarted->error);
        }
        $knockoutStarted = (int) $stmtKnockoutStarted->get_result()->fetch_assoc()['started'] > 0;
        $stmtKnockoutStarted->close();

        if ($knockoutStarted) {
            $conn->rollback();
            redirectBack($returnPage, 'bracket_locked', $groupName);
        }

        deleteCategoryMatches($conn, 'knockout_matches', $kategori, 'knockout');
        if (isBaseTableExists($conn, 'bracket_category_state')) {
            $stmtKnockoutState = $conn->prepare("
                DELETE FROM bracket_category_state
                WHERE category_id = ? AND phase = 'knockout'
            ");
            if (!$stmtKnockoutState) {
                throw new Exception('Gagal mengatur ulang status bagan knockout: ' . $conn->error);
            }
            $categoryId = (int) ($bracketConfig['id'] ?? 0);
            $stmtKnockoutState->bind_param('i', $categoryId);
            if (!$stmtKnockoutState->execute()) {
                throw new Exception('Gagal mengatur ulang status bagan knockout: ' . $stmtKnockoutState->error);
            }
            $stmtKnockoutState->close();
        }
    }

    if ($finishMatch && $score1 > $score2) {
        $winnerId = $team1Id;
        $loserId  = $team2Id;
        $status   = 'Selesai';
    } elseif ($finishMatch && $score2 > $score1) {
        $winnerId = $team2Id;
        $loserId  = $team1Id;
        $status   = 'Selesai';
    } else {
        $winnerId = null;
        $loserId  = null;
        $status   = $finishMatch ? 'Selesai' : 'Berlangsung';
    }

    // C. UPDATE DATA PERTANDINGAN SAAT INI
    $targetTable = $isGroup ? 'group_matches' : 'knockout_matches';
    $sqlUpdate   = "UPDATE {$targetTable} 
                    SET score1 = ?, score2 = ?, winner_id = ?, status = ?, updated_at = NOW() 
                    WHERE id = ?";

    $stmtUpdate = $conn->prepare($sqlUpdate);
    if (!$stmtUpdate) {
        throw new Exception("Prepare update gagal: " . $conn->error);
    }

    $stmtUpdate->bind_param("iiisi", $score1, $score2, $winnerId, $status, $id);
    if (!$stmtUpdate->execute()) {
        throw new Exception("Gagal mengupdate skor pertandingan: " . $stmtUpdate->error);
    }
    $stmtUpdate->close();
    saveMatchStartTime($conn, $isGroup ? 'group' : 'knockout', $kategori, $id, $waktuMulai);

    if (!$finishMatch && !$isGroup && $oldWinner !== null) {
        clearKnockoutSuccessors($conn, $kategori, $id);

        if (isset($match['is_semifinal']) && (int) $match['is_semifinal'] === 1) {
            $stmtThird = $conn->prepare("
                SELECT id
                FROM knockout_matches
                WHERE kategori = ? AND (is_third_place = 1 OR round_no = 99)
                LIMIT 1
            ");
            if (!$stmtThird) {
                throw new Exception('Gagal mencari pertandingan juara 3: ' . $conn->error);
            }
            $stmtThird->bind_param('s', $kategori);
            if (!$stmtThird->execute()) {
                throw new Exception('Gagal mencari pertandingan juara 3: ' . $stmtThird->error);
            }
            $thirdMatch = $stmtThird->get_result()->fetch_assoc();
            $stmtThird->close();
            if ($thirdMatch) {
                $thirdSlot = ((int) ($match['match_no'] ?? 0) % 2 === 1) ? 'team1_id' : 'team2_id';
                clearKnockoutMatchSlot($conn, $kategori, (int) $thirdMatch['id'], $thirdSlot);
            }
        }
    }

    // D. KHUSUS SISTEM KNOCKOUT: Teruskan Pemenang ke Babak Selanjutnya
    if (!$isGroup && $status === 'Selesai') {
        $roundNo = (int) ($match['round_no'] ?? 0);
        $matchNo = (int) ($match['match_no'] ?? 0);

        if ($roundNo > 0 && $matchNo > 0) {
            $nextRound   = $roundNo + 1;
            $nextMatchNo = (int) ceil($matchNo / 2);
            $nextSlot    = ($matchNo % 2 === 1) ? 'team1_id' : 'team2_id';

            // Cari Match Babak Selanjutnya
            $sqlNext = "SELECT id FROM knockout_matches 
                        WHERE kategori = ? AND round_no = ? AND match_no = ? 
                        LIMIT 1 FOR UPDATE";
            $stmtNext = $conn->prepare($sqlNext);
            if ($stmtNext) {
                $stmtNext->bind_param("sii", $kategori, $nextRound, $nextMatchNo);
                $stmtNext->execute();
                $nextMatch = $stmtNext->get_result()->fetch_assoc();
                $stmtNext->close();

                if ($nextMatch) {
                    $nextId = (int) $nextMatch['id'];

                    // Memajukan Pemenang
                    $sqlNextUpdate = "UPDATE knockout_matches SET {$nextSlot} = ? WHERE id = ?";
                    $stmtNextUp    = $conn->prepare($sqlNextUpdate);
                    if ($stmtNextUp) {
                        $stmtNextUp->bind_param("ii", $winnerId, $nextId);
                        $stmtNextUp->execute();
                        $stmtNextUp->close();
                    }

                    // Reset Babak Turunan jika Pemenang Berubah
                    if ($oldWinner !== null && $oldWinner !== $winnerId) {
                        resetKnockoutMatchAndSuccessors($conn, $kategori, $nextId);
                    }
                }

                $stageColumn = array_key_exists('babak', $match) ? 'babak' : 'stage';
                if (stripos((string) ($match[$stageColumn] ?? ''), 'Semifinal') !== false) {
                    $semifinals = $conn->prepare("
                        SELECT team1_id, team2_id, score1, score2, status
                        FROM knockout_matches
                        WHERE kategori = ? AND round_no = 1 AND {$stageColumn} LIKE '%Semifinal%'
                        ORDER BY match_no ASC
                    ");
                    if (!$semifinals) {
                        throw new Exception('Gagal membaca hasil semifinal: ' . $conn->error);
                    }
                    $semifinals->bind_param('s', $kategori);
                    if (!$semifinals->execute()) {
                        throw new Exception('Gagal membaca hasil semifinal: ' . $semifinals->error);
                    }
                    $losers = [];
                    $semiResult = $semifinals->get_result();
                    while ($semi = $semiResult->fetch_assoc()) {
                        if ($semi['status'] !== 'Selesai') {
                            $losers = [];
                            break;
                        }
                        $losers[] = (int) ($semi['score1'] > $semi['score2'] ? $semi['team2_id'] : $semi['team1_id']);
                    }
                    $semifinals->close();

                    if (count($losers) === 2 && $losers[0] > 0 && $losers[1] > 0) {
                        $bronze = $conn->prepare("
                            UPDATE knockout_matches SET team1_id = ?, team2_id = ?
                            WHERE kategori = ? AND round_no = 2 AND match_no = 2
                        ");
                        $bronze->bind_param('iis', $losers[0], $losers[1], $kategori);
                        if (!$bronze->execute()) {
                            throw new Exception('Gagal memajukan peserta ke perebutan juara 3: ' . $bronze->error);
                        }
                        $bronze->close();
                    }
                }
            }

            // Penanganan Match Juara 3 (Third Place Match)
            if (isset($match['is_semifinal']) && $match['is_semifinal'] == 1) {
                $sql3rd = "SELECT id FROM knockout_matches 
                           WHERE kategori = ? AND (is_third_place = 1 OR round_no = 99) 
                           LIMIT 1 FOR UPDATE";
                $stmt3rd = $conn->prepare($sql3rd);
                if ($stmt3rd) {
                    $stmt3rd->bind_param("s", $kategori);
                    $stmt3rd->execute();
                    $thirdMatch = $stmt3rd->get_result()->fetch_assoc();
                    $stmt3rd->close();

                    if ($thirdMatch) {
                        $thirdId   = (int) $thirdMatch['id'];
                        $thirdSlot = ($matchNo % 2 === 1) ? 'team1_id' : 'team2_id';

                        $sql3rdUpdate = "UPDATE knockout_matches SET {$thirdSlot} = ? WHERE id = ?";
                        $stmt3rdUp    = $conn->prepare($sql3rdUpdate);
                        if ($stmt3rdUp) {
                            $stmt3rdUp->bind_param("ii", $loserId, $thirdId);
                            $stmt3rdUp->execute();
                            $stmt3rdUp->close();
                        }

                        if ($oldWinner !== null && $oldWinner !== $winnerId) {
                            resetKnockoutMatchState($conn, $kategori, $thirdId);
                        }
                    }
                }
            }
        }
    }

    if ($isGroup && $status === 'Selesai') {
        $bracketConfig = getKategoriConfig($kategori, $conn);
        if ($bracketConfig) {
            generateGroupKnockoutPhase($conn, $bracketConfig);
        }
    }

    // Commit Transaksi Database
    $conn->commit();

    // Redirect Kembali ke Halaman Asal
    $finalStatus = $finishMatch ? 'match_finished' : 'score_saved';
    redirectBack($returnPage, $finalStatus, $groupName);

} catch (Throwable $e) {
    // Rollback Transaksi Jika Terjadi Exception
    $conn->rollback();

    $message = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    $back    = htmlspecialchars($returnPage, ENT_QUOTES, 'UTF-8');
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Update Pertandingan Gagal</title>
        <style>
            body { margin: 0; padding: 40px; background: #070d19; color: #fff; font-family: Arial, sans-serif; }
            .error-card { max-width: 600px; margin: auto; background: #0f172a; border: 1px solid #ef4444; border-radius: 16px; padding: 30px; box-shadow: 0 20px 50px rgba(0,0,0,.5); }
            .error-title { color: #ef4444; margin-top: 0; }
            .error-message { background: #080f1d; padding: 15px; border-radius: 8px; color: #e2e8f0; margin-bottom: 20px; font-family: monospace; }
            .btn-back { display: inline-block; background: #10b981; color: white; padding: 12px 20px; border-radius: 8px; text-decoration: none; font-weight: bold; }
            .btn-back:hover { background: #059669; }
        </style>
    </head>
    <body>
        <div class="error-card">
            <h2 class="error-title">Gagal Menyimpan Hasil</h2>
            <div class="error-message"><?= $message ?></div>
            <a href="<?= $back ?>" class="btn-back">Kembali ke Pertandingan</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}
