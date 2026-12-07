<?php

require "../includes/judge_or_admin_auth.php";
require "../config/database.php";
require_once __DIR__ . '/../includes/match_schedule.php';
require_once __DIR__ . '/../includes/participant_actions.php';
require_once __DIR__ . '/helper.php';

$canScore = canInputScores();
$isAdmin  = canManageCompetition();

$title = "Robot Soccer Junior - Knockout & Third Place";

include "../includes/header.php";
include "../includes/navbar.php";


/*
|--------------------------------------------------------------------------
| KONFIGURASI
|--------------------------------------------------------------------------
*/

$catMeta = getBracketCategoryByTable($conn, 'robot_soccer_junior', ['nama' => 'Robot Soccer Junior', 'bracket_key' => 'Robot Soccer Junior']);
$kategori = $catMeta['bracket_key'];
$tablePeserta = "robot_soccer_junior";


/*
|--------------------------------------------------------------------------
| LOGIKA OTOMATIS MEMINDAHKAN PEMENANG BYE KE BABAK BERIKUTNYA
|--------------------------------------------------------------------------
*/

$sqlCheckBye = "
    SELECT * FROM knockout_matches 
    WHERE kategori = ? 
      AND status != 'Selesai'
      AND (
        (team1_id IS NOT NULL AND team2_id IS NULL) OR 
        (team1_id IS NULL AND team2_id IS NOT NULL)
      )
";

$stmtBye = $conn->prepare($sqlCheckBye);
if ($stmtBye) {
    $stmtBye->bind_param("s", $kategori);
    $stmtBye->execute();
    $resBye = $stmtBye->get_result();

    while ($byeMatch = $resBye->fetch_assoc()) {
        $winnerId     = !empty($byeMatch['team1_id']) ? $byeMatch['team1_id'] : $byeMatch['team2_id'];
        $matchNo      = (int) $byeMatch['match_no'];
        $currentRound = (int) $byeMatch['round_no'];
        $matchId      = (int) $byeMatch['id'];

        // 1. Tandai match BYE ini sebagai Selesai
        $uSelf = $conn->prepare("UPDATE knockout_matches SET winner_id = ?, status = 'Selesai' WHERE id = ?");
        if ($uSelf) {
            $uSelf->bind_param("ii", $winnerId, $matchId);
            $uSelf->execute();
            $uSelf->close();
        }

        // 2. Pindahkan tim BYE ke babak berikutnya
        $nextRound   = $currentRound + 1;
        $nextMatchNo = (int) ceil($matchNo / 2);

        if ($matchNo % 2 != 0) {
            $uNext = $conn->prepare("UPDATE knockout_matches SET team1_id = ? WHERE kategori = ? AND round_no = ? AND match_no = ?");
        } else {
            $uNext = $conn->prepare("UPDATE knockout_matches SET team2_id = ? WHERE kategori = ? AND round_no = ? AND match_no = ?");
        }

        if ($uNext) {
            $uNext->bind_param("isii", $winnerId, $kategori, $nextRound, $nextMatchNo);
            $uNext->execute();
            $uNext->close();
        }
    }
    $stmtBye->close();
}


/*
|--------------------------------------------------------------------------
| LOGIKA OTOMATIS PENGISIAN PEREBUTAN JUARA 3 (LOSER SEMIFINAL)
|--------------------------------------------------------------------------
*/

$sqlMaxRound = "SELECT MAX(round_no) as max_r FROM knockout_matches WHERE kategori = ?";
$stmtMax = $conn->prepare($sqlMaxRound);
$stmtMax->bind_param("s", $kategori);
$stmtMax->execute();
$resMax = $stmtMax->get_result()->fetch_assoc();
$totalRounds = (int) ($resMax['max_r'] ?? 0);
$stmtMax->close();

if ($totalRounds >= 2) {
    $semiRound = $totalRounds - 1;
    
    // Ambil semua match semifinal yang sudah Selesai secara penuh
    $sqlSemi = "SELECT * FROM knockout_matches WHERE kategori = ? AND round_no = ? AND status = 'Selesai' AND team1_id IS NOT NULL AND team2_id IS NOT NULL";
    $stmtSemi = $conn->prepare($sqlSemi);
    $stmtSemi->bind_param("si", $kategori, $semiRound);
    $stmtSemi->execute();
    $resSemi = $stmtSemi->get_result();

    $losers = [];
    while ($mSemi = $resSemi->fetch_assoc()) {
        if (!empty($mSemi['winner_id'])) {
            $loserId = ($mSemi['winner_id'] == $mSemi['team1_id']) ? $mSemi['team2_id'] : $mSemi['team1_id'];
            $losers[] = $loserId;
        }
    }
    $stmtSemi->close();

    // Masukkan tim yang kalah dari semifinal ke match perebutan juara 3 (match_no = 2 di round final)
    if (count($losers) > 0) {
        if (isset($losers[0])) {
            $uT1 = $conn->prepare("UPDATE knockout_matches SET team1_id = ? WHERE kategori = ? AND round_no = ? AND match_no = 2");
            $uT1->bind_param("isi", $losers[0], $kategori, $totalRounds);
            $uT1->execute();
            $uT1->close();
        }
        if (isset($losers[1])) {
            $uT2 = $conn->prepare("UPDATE knockout_matches SET team2_id = ? WHERE kategori = ? AND round_no = ? AND match_no = 2");
            $uT2->bind_param("isi", $losers[1], $kategori, $totalRounds);
            $uT2->execute();
            $uT2->close();
        }
    }
}


/*
|--------------------------------------------------------------------------
| AMBIL DATA BRACKET TERBARU
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        km.*,
        TIME_FORMAT(smt.waktu_mulai, '%H:%i') AS waktu_mulai,
        t1.nama_peserta AS team1,
        t2.nama_peserta AS team2,
        w.nama_peserta AS winner
    FROM knockout_matches km
    LEFT JOIN match_schedule_times smt
        ON smt.source = 'knockout' AND smt.category_key = km.kategori AND smt.match_id = km.id
    LEFT JOIN {$tablePeserta} t1 ON km.team1_id = t1.id
    LEFT JOIN {$tablePeserta} t2 ON km.team2_id = t2.id
    LEFT JOIN {$tablePeserta} w  ON km.winner_id = w.id
    WHERE km.kategori = ?
    ORDER BY
        km.round_no ASC,
        km.match_no ASC
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die('Query bracket gagal: ' . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
}

$stmt->bind_param("s", $kategori);
$stmt->execute();
$result = $stmt->get_result();


/*
|--------------------------------------------------------------------------
| KELOMPOKKAN BERDASARKAN ROUND
|--------------------------------------------------------------------------
*/

$rounds = [];
while ($row = $result->fetch_assoc()) {
    $rounds[(int)$row['round_no']][] = $row;
}
$stmt->close();

$totalRounds = !empty($rounds) ? max(array_keys($rounds)) : 0;

function roundName($round, $totalRounds) {
    if ($round === $totalRounds) {
        return "FINAL & REBUTAN JUARA 3";
    }
    if ($totalRounds >= 2 && $round === ($totalRounds - 1)) {
        return "SEMIFINAL";
    }
    if ($totalRounds >= 3 && $round === ($totalRounds - 2)) {
        return "QUARTER FINAL";
    }
    return "ROUND " . $round;
}

?>

<!-- =========================================================
     STYLE GREENTECH & RESPONSIVE AI THEME
========================================================== -->
<style>
    body {
        background-color: #070d19 !important;
        color: #e2e8f0;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        overflow-x: hidden;
    }

    .card-greentech {
        background: rgba(15, 23, 42, 0.85);
        border: 1px solid #1e293b;
        border-radius: 14px;
        box-shadow: 0 10px 30px -5px rgba(0, 0, 0, 0.6);
        backdrop-filter: blur(8px);
    }

    .card-header-ai {
        background: linear-gradient(135deg, #059669 0%, #10b981 100%);
        color: #ffffff;
        font-weight: 700;
        letter-spacing: 1px;
        border-top-left-radius: 13px !important;
        border-top-right-radius: 13px !important;
        text-shadow: 0 1px 2px rgba(0,0,0,0.3);
    }

    .match-box {
        background-color: #0b1322;
        border: 1px solid #1e293b;
        border-radius: 12px;
        transition: all 0.25s ease-in-out;
    }

    .match-box:hover {
        border-color: #10b981;
        box-shadow: 0 0 15px rgba(16, 185, 129, 0.15);
    }

    .team-row {
        background-color: #162032;
        color: #cbd5e1;
        border-radius: 8px;
        border: 1px solid #1e293b;
    }

    .team-winner {
        background: linear-gradient(90deg, #059669 0%, #10b981 100%) !important;
        color: #ffffff !important;
        font-weight: 700;
        box-shadow: 0 0 12px rgba(16, 185, 129, 0.3);
        border: none !important;
    }

    .badge-score {
        background-color: #080f1d !important;
        color: #38bdf8 !important;
        font-weight: 700;
        border-radius: 6px;
    }

    .form-control-dark {
        background-color: #162032 !important;
        border: 1px solid #334155 !important;
        color: #f8fafc !important;
        border-radius: 8px;
    }

    .form-control-dark:focus {
        border-color: #10b981 !important;
        box-shadow: 0 0 0 0.25rem rgba(16, 185, 129, 0.25) !important;
    }

    .btn-greentech-success {
        background: linear-gradient(135deg, #059669 0%, #10b981 100%);
        border: none;
        color: #fff;
        font-weight: 600;
        border-radius: 8px;
    }

    .btn-greentech-success:hover {
        background: linear-gradient(135deg, #047857 0%, #059669 100%);
        color: #fff;
    }

    .btn-greentech-warning {
        background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
        border: none;
        color: #ffffff;
        font-weight: 700;
        border-radius: 8px;
    }

    .btn-greentech-warning:hover {
        background: linear-gradient(135deg, #d97706 0%, #b45309 100%);
        color: #ffffff;
    }

    .btn-edit-match {
        background: rgba(245, 158, 11, 0.15);
        color: #fbbf24;
        border: 1px solid rgba(245, 158, 11, 0.3);
        font-size: 0.75rem;
        padding: 3px 8px;
        border-radius: 6px;
        transition: all 0.2s ease;
    }

    .btn-edit-match:hover {
        background: #f59e0b;
        color: #000;
    }

    .alert-ai-info {
        background-color: #111a2e;
        border: 1px solid #1e293b;
        color: #94a3b8;
        border-radius: 8px;
    }

    .card-champion {
        background: linear-gradient(180deg, #111c2e 0%, #070d19 100%);
        border: 2px solid #f59e0b;
        box-shadow: 0 0 30px rgba(245, 158, 11, 0.25);
        border-radius: 16px;
    }

    /* =========================================================
       RESPONSIVE MEDIA QUERIES
    ========================================================== */
    .bracket-container {
        display: flex;
        flex-wrap: nowrap;
        overflow-x: auto;
        gap: 1.5rem;
        padding-bottom: 1.5rem;
        -webkit-overflow-scrolling: touch;
    }

    .bracket-column {
        flex: 0 0 340px;
        min-width: 340px;
    }

    @media (max-width: 768px) {
        .container-fluid {
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }

        .bracket-column {
            flex: 0 0 300px;
            min-width: 300px;
        }
    }
</style>

<div class="container-fluid py-4">

    <!-- =========================================================
         HEADER
    ========================================================== -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
        <div>
            <h2 class="fw-bold mb-1 text-white d-flex align-items-center gap-2">
                <i class="fas fa-robot text-success"></i> Robot Soccer Junior
            </h2>
            <p class="text-secondary mb-0 small">
                Sistem Knockout Tournament, Final & Juara 3 • GreenTech & AI Edition
            </p>
        </div>

        <div>
            <a
                href="generate_knockout.php?kategori=<?= urlencode($kategori) ?>"
                class="btn btn-greentech-warning px-3 py-2 btn-sm"
                onclick="return confirm('Generate ulang bracket akan mereset pertandingan. Lanjutkan?');"
            >
                <i class="fas fa-random me-1"></i> Generate Knockout
            </a>
        </div>
    </div>


    <!-- =========================================================
         NOTIFIKASI STATUS
    ========================================================== -->
    <?php if (($_GET['status'] ?? '') === 'score_saved'): ?>
        <div class="alert alert-success alert-dismissible fade show bg-success text-white border-0 shadow">
            <i class="fas fa-save me-1"></i>
            Skor berhasil disimpan. Pertandingan tetap berstatus Berlangsung.
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif (($_GET['status'] ?? '') === 'match_finished'): ?>
        <div class="alert alert-success alert-dismissible fade show bg-success text-white border-0 shadow">
            <i class="fas fa-check-circle me-1"></i>
            Pertandingan selesai dan hasil akhir berhasil disimpan.
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif (($_GET['status'] ?? '') === 'updated'): ?>
        <div class="alert alert-success alert-dismissible fade show bg-success text-white border-0 shadow">
            <i class="fas fa-check-circle me-1"></i>
            Hasil pertandingan berhasil disimpan. Pemenang otomatis masuk ke babak berikutnya!
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif (($_GET['status'] ?? '') === 'schedule_updated'): ?>
        <div class="alert alert-success alert-dismissible fade show bg-success text-white border-0 shadow">
            Waktu mulai pertandingan berhasil disimpan.
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif (($_GET['status'] ?? '') === 'live_updated'): ?>
        <div class="alert alert-warning alert-dismissible fade show border-0 shadow">
            <i class="fas fa-broadcast-tower me-1"></i>
            Status pertandingan berhasil diubah menjadi <strong>Sedang Berlangsung</strong> dan tampil di Live Score!
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif (($_GET['status'] ?? '') === 'invalid_time'): ?>
        <div class="alert alert-danger">Format waktu mulai tidak valid; gunakan HH:MM.</div>
    <?php elseif (($_GET['status'] ?? '') === 'bracket_unconfirmed'): ?>
        <div class="alert alert-warning">Konfirmasi bagan pada halaman Manajemen Bagan sebelum pertandingan dimulai.</div>
    <?php endif; ?>

    <?php if (($_GET['status'] ?? '') === 'draw'): ?>
        <div class="alert alert-warning alert-dismissible fade show bg-warning text-dark border-0 shadow">
            <i class="fas fa-exclamation-triangle me-1"></i>
            Skor tidak boleh seri pada pertandingan knockout. Tentukan pemenang dengan skor berbeda.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>


    <!-- =========================================================
         BRACKET KOSONG
    ========================================================== -->
    <?php if (empty($rounds)): ?>

        <div class="alert alert-ai-info p-4 text-center">
            <i class="fas fa-info-circle fa-2x mb-2 text-info"></i><br>
            Belum ada bracket Robot Soccer Junior. Silakan klik tombol <strong>Generate Knockout</strong> di atas.
        </div>

    <?php else: ?>

        <!-- =====================================================
             BRACKET CONTAINER
        ====================================================== -->
        <div class="bracket-container">

            <?php foreach ($rounds as $round => $matches): ?>

                <div class="bracket-column">

                    <div class="card card-greentech h-100">

                        <div class="card-header card-header-ai text-center py-3">
                            <strong class="text-uppercase" style="font-size: 0.85rem;">
                                <?= htmlspecialchars(roundName((int)$round, $totalRounds), ENT_QUOTES, 'UTF-8') ?>
                            </strong>
                        </div>

                        <div class="card-body p-3">

                            <?php foreach ($matches as $m): ?>

                                <div class="match-box p-3 mb-3">

                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <div class="fw-bold text-light small">
                                            <?php if ((int)$round === (int)$totalRounds && (int)$m['match_no'] === 2): ?>
                                                🏆 Perebutan Juara 3
                                            <?php elseif ((int)$round === (int)$totalRounds && (int)$m['match_no'] === 1): ?>
                                                ⭐ Final Utama
                                            <?php else: ?>
                                                Match <?= (int) $m['match_no'] ?>
                                            <?php endif; ?>
                                        </div>

                                        <div class="d-flex align-items-center gap-2">
                                            <?= renderMatchStatusBadge((string) ($m['status'] ?? 'Belum')) ?>

                                            <?php if ($canScore && !empty($m['team1_id']) && !empty($m['team2_id'])): ?>
                                                <button 
                                                    type="button" 
                                                    class="btn btn-edit-match"
                                                    onclick="toggleEdit(<?= (int)$m['id'] ?>)"
                                                    title="Edit Skor"
                                                >
                                                    <i class="fas fa-edit"></i> Edit
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <!-- TEAM 1 -->
                                    <div class="d-flex justify-content-between align-items-center p-2 team-row mb-1 <?= (!empty($m['winner_id']) && (int)$m['winner_id'] === (int)$m['team1_id']) ? 'team-winner' : '' ?>">
                                        <span class="text-truncate small" style="max-width: 170px;">
                                            <?= !empty($m['team1']) ? htmlspecialchars($m['team1'], ENT_QUOTES, 'UTF-8') : '<span class="text-muted">TBD</span>' ?>
                                            <?= participantEditAction((int) $m['team1_id'], $tablePeserta, 'soccerjunior') ?>
                                        </span>
                                        <span class="badge badge-score px-2 py-1"><?= (int) $m['score1'] ?></span>
                                    </div>

                                    <div class="text-center text-muted small my-1 fw-bold opacity-50" style="font-size: 0.75rem;">VS</div>

                                    <!-- TEAM 2 -->
                                    <div class="d-flex justify-content-between align-items-center p-2 team-row <?= (!empty($m['winner_id']) && (int)$m['winner_id'] === (int)$m['team2_id']) ? 'team-winner' : '' ?>">
                                        <span class="text-truncate small" style="max-width: 170px;">
                                            <?= !empty($m['team2']) ? htmlspecialchars($m['team2'], ENT_QUOTES, 'UTF-8') : '<span class="text-muted">TBD</span>' ?>
                                            <?= participantEditAction((int) $m['team2_id'], $tablePeserta, 'soccerjunior') ?>
                                        </span>
                                        <span class="badge badge-score px-2 py-1"><?= (int) $m['score2'] ?></span>
                                    </div>

                                    <?php 
                                    $isByeMatch = (!empty($m['team1_id']) && empty($m['team2_id'])) || (empty($m['team1_id']) && !empty($m['team2_id']));
                                    ?>

                                    <?php if (!empty($m['team1_id']) && !empty($m['team2_id'])): ?>

                                        <div id="form-match-<?= (int)$m['id'] ?>" class="<?= ($m['status'] === 'Selesai') ? 'd-none' : 'd-block' ?>">
                                            <form action="update.php" method="POST" class="mt-3">
                                                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                                <input type="hidden" name="kategori" value="<?= htmlspecialchars($kategori, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="return_page" value="soccerjunior.php">
                                                <input type="hidden" name="match_source" value="knockout">

                                                <label class="form-label small text-secondary mb-1" for="match-time-<?= (int) $m['id'] ?>">Waktu mulai</label>
                                                <input type="time" id="match-time-<?= (int) $m['id'] ?>" name="waktu_mulai" class="form-control form-control-sm form-control-dark mb-2" value="<?= htmlspecialchars($m['waktu_mulai'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                                <?php if ($canScore): ?>
                                                    <div class="row g-2">
                                                        <div class="col-6">
                                                            <label class="form-label small text-secondary mb-1 text-truncate w-100" style="font-size: 0.7rem;">
                                                                <?= htmlspecialchars($m['team1'], ENT_QUOTES, 'UTF-8') ?>
                                                            </label>
                                                            <input type="number" name="score1" class="form-control form-control-dark text-center" value="<?= (int) $m['score1'] ?>" min="0" required>
                                                        </div>
                                                        <div class="col-6">
                                                            <label class="form-label small text-secondary mb-1 text-truncate w-100" style="font-size: 0.7rem;">
                                                                <?= htmlspecialchars($m['team2'], ENT_QUOTES, 'UTF-8') ?>
                                                            </label>
                                                            <input type="number" name="score2" class="form-control form-control-dark text-center" value="<?= (int) $m['score2'] ?>" min="0" required>
                                                        </div>
                                                    </div>

                                                    <button type="submit" class="btn btn-greentech-success btn-sm w-100 mt-3 py-2">
                                                        <i class="fas fa-save me-1"></i> Simpan Skor
                                                    </button>
                                                    <?php if (($m['status'] ?? 'Belum') !== 'Selesai'): ?>
                                                        <button type="submit" name="finish_match" value="1" class="btn btn-outline-success btn-sm w-100 mt-2 py-2" onclick="return confirm('Selesaikan pertandingan ini dengan skor yang tertera?')">
                                                            <i class="fas fa-flag-checkered me-1"></i> Selesaikan Pertandingan
                                                        </button>
                                                        <button type="submit" name="set_live" value="1" class="btn <?= (($m['status'] ?? '') === 'Berlangsung') ? 'btn-warning' : 'btn-outline-warning' ?> btn-sm w-100 mt-2 py-2">
                                                            <i class="fas fa-play me-1"></i>
                                                            <?= (($m['status'] ?? '') === 'Berlangsung') ? 'Sedang Berlangsung' : 'Tandai Berlangsung' ?>
                                                        </button>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                <button type="submit" name="save_schedule" value="1" class="btn btn-outline-info btn-sm w-100 mt-2 py-2">
                                                    <i class="fas fa-clock me-1"></i> Simpan Waktu
                                                </button>
                                            </form>
                                        </div>

                                    <?php elseif ($isByeMatch): ?>

                                        <div class="alert alert-ai-info mt-3 mb-0 p-2 text-center border-success bg-success bg-opacity-10 small">
                                            <i class="fas fa-forward me-1 text-success"></i>
                                            <strong>BYE</strong><br>
                                            <span class="text-success fw-bold"><?= htmlspecialchars($m['winner'] ?? 'Peserta', ENT_QUOTES, 'UTF-8') ?></span> otomatis lolos ke babak berikutnya.
                                        </div>

                                    <?php else: ?>

                                        <div class="alert alert-ai-info mt-3 mb-0 p-2 text-center small">
                                            <i class="fas fa-clock me-1 text-warning"></i>
                                            Menunggu hasil pertandingan babak sebelumnya.
                                        </div>

                                    <?php endif; ?>

                                    <?php if (!empty($m['winner_id']) && !empty($m['winner']) && !empty($m['team1_id']) && !empty($m['team2_id'])): ?>
                                        <div class="mt-3 text-center border-top border-secondary pt-2">
                                            <small class="text-secondary" style="font-size: 0.75rem;">Pemenang</small>
                                            <div class="fw-bold text-success small">
                                                <i class="fas fa-trophy me-1 text-warning"></i>
                                                <?= htmlspecialchars($m['winner'], ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

        <?php
        /*
        |--------------------------------------------------------------------------
        | CARI CHAMPION (Hanya dari Match Final Utama & Bukan Jalur BYE)
        |--------------------------------------------------------------------------
        */
        $champion = null;

        $sqlChampion = "
            SELECT
                p.id,
                p.nama_peserta,
                p.sekolah
            FROM knockout_matches km
            INNER JOIN {$tablePeserta} p ON km.winner_id = p.id
            WHERE km.kategori = ?
            AND km.round_no = ?
            AND km.match_no = 1
            AND km.status = 'Selesai'
            AND km.winner_id IS NOT NULL
            AND km.team1_id IS NOT NULL
            AND km.team2_id IS NOT NULL
            LIMIT 1
        ";

        $stmtChampion = $conn->prepare($sqlChampion);
        if ($stmtChampion) {
            $stmtChampion->bind_param("si", $kategori, $totalRounds);
            $stmtChampion->execute();
            $resultChampion = $stmtChampion->get_result();

            if ($resultChampion->num_rows > 0) {
                $champion = $resultChampion->fetch_assoc();
            }

            $stmtChampion->close();
        }
        ?>

        <!-- CHAMPION CARD -->
        <?php if ($champion): ?>

            <div class="card card-champion mt-4">
                <div class="card-body text-center py-5">
                    <div style="font-size:50px;" class="mb-2">🏆</div>
                    <h2 class="fw-bold text-warning letter-spacing-1 h4">CHAMPION</h2>
                    <h3 class="text-white fw-bold my-2 fs-4">
                        <?= htmlspecialchars($champion['nama_peserta'], ENT_QUOTES, 'UTF-8') ?>
                    </h3>
                    <?php if (!empty($champion['sekolah'])): ?>
                        <div class="text-secondary small fs-6">
                            <?= htmlspecialchars($champion['sekolah'], ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    <?php endif; ?>
                    <div class="mt-3 text-success font-monospace fw-bold small">
                        Robot Soccer Junior • Robotic Competition
                    </div>
                </div>
            </div>

        <?php endif; ?>

    <?php endif; ?>

</div>

<!-- SCRIPT JS EDIT MATCH -->
<script>
function toggleEdit(matchId) {
    var formElement = document.getElementById('form-match-' + matchId);
    if (formElement) {
        if (formElement.classList.contains('d-none')) {
            formElement.classList.remove('d-none');
            formElement.classList.add('d-block');
        } else {
            formElement.classList.remove('d-block');
            formElement.classList.add('d-none');
        }
    }
}
</script>

<?php
include "../includes/footer.php";
?>