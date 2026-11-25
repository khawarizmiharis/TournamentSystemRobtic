<?php

/**
 * ==========================================================
 * UPDATE HASIL PERTANDINGAN (GROUP & KNOCKOUT)
 * File: bracket/update.php
 * ==========================================================
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/match_schedule.php';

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
    'index.php'
];

if (!in_array($returnPage, $allowedPages, true)) {
    $returnPage = 'index.php';
}

/**
 * Helper Redirect kembali ke halaman asal beserta parameter group
 */
function redirectBack(string $page, string $status, string $group = ''): void
{
    $url = $page . '?status=' . urlencode($status);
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

    // Gunakan Kategori & Group dari Database (Mencegah Error Mismatch/Spasi)
    $kategori  = !empty($match['kategori']) ? $match['kategori'] : $kategori;
    $groupName = !empty($match['group_name']) ? $match['group_name'] : $groupName;

    // Aturan Seri Khusus Sumo (TIDAK BOLEH SERI)
    if (stripos($kategori, 'sumo') !== false && $score1 === $score2) {
        $conn->rollback();
        redirectBack($returnPage, 'draw', $groupName);
    }

    // Cek Kelengkapan Peserta
    $team1Id = (int) $match['team1_id'];
    $team2Id = (int) $match['team2_id'];

    if ($team1Id <= 0 || $team2Id <= 0) {
        throw new Exception("Peserta pertandingan belum lengkap.");
    }

    // Validasi Seri pada Sistem Knockout
    if (!$isGroup && $score1 === $score2) {
        $conn->rollback();
        redirectBack($returnPage, 'draw', $groupName);
    }

    // Tentukan Pemenang
    $oldWinner = !empty($match['winner_id']) ? (int) $match['winner_id'] : null;

    if ($score1 > $score2) {
        $winnerId = $team1Id;
        $loserId  = $team2Id;
        $status   = 'Selesai';
    } elseif ($score2 > $score1) {
        $winnerId = $team2Id;
        $loserId  = $team1Id;
        $status   = 'Selesai';
    } else {
        // Seri (Hanya berlaku untuk Group Non-Sumo)
        $winnerId = null;
        $loserId  = null;
        $status   = 'Belum';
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
                        resetSubsequentMatches($conn, $kategori, $nextId);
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
                            resetMatchState($conn, $thirdId);
                        }
                    }
                }
            }
        }
    }

    // Commit Transaksi Database
    $conn->commit();

    // Redirect Kembali ke Halaman Asal
    $finalStatus = ($status === 'Belum') ? 'draw' : 'updated';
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

/**
 * Helper: Reset Match State
 */
function resetMatchState($conn, $matchId) {
    $sql  = "UPDATE knockout_matches SET score1 = 0, score2 = 0, winner_id = NULL, status = 'Belum' WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $matchId);
        $stmt->execute();
        $stmt->close();
    }
}

/**
 * Helper: Reset Rekursif Babak Turunan jika pemenang berubah
 */
function resetSubsequentMatches($conn, $kategori, $currentMatchId) {
    resetMatchState($conn, $currentMatchId);

    $sql  = "SELECT round_no, match_no FROM knockout_matches WHERE id = ? LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return;

    $stmt->bind_param("i", $currentMatchId);
    $stmt->execute();
    $match = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$match) return;

    $nextRound   = (int) $match['round_no'] + 1;
    $nextMatchNo = (int) ceil((int) $match['match_no'] / 2);

    $sqlNext  = "SELECT id FROM knockout_matches WHERE kategori = ? AND round_no = ? AND match_no = ? LIMIT 1";
    $stmtNext = $conn->prepare($sqlNext);
    if ($stmtNext) {
        $stmtNext->bind_param("sii", $kategori, $nextRound, $nextMatchNo);
        $stmtNext->execute();
        $next = $stmtNext->get_result()->fetch_assoc();
        $stmtNext->close();

        if ($next) {
            resetSubsequentMatches($conn, $kategori, (int) $next['id']);
        }
    }
}