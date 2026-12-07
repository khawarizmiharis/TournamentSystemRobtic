<?php

/**
 * ==========================================================
 * SUMO 1 KG - KNOCKOUT (GREENTECH & AI EDITION)
 * ==========================================================
 *
 * File:
 * bracket/sumo1kg_knockout.php
 *
 * Tema:
 * GreenTech & AI Edition (Dark Cyber Green & Glassmorphism)
 *
 * Fitur:
 * - Bracket Knockout Horizontal
 * - Round dinamis (Quarter Final, Semifinal, Final, dsb)
 * - Input / Update skor & pemenang otomatis
 * - Penanganan BYE & Babak Selanjutnya
 * - Tampilan Champion / Juara
 *
 * ==========================================================
 */


/*
|--------------------------------------------------------------------------
| AUTH & DATABASE
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../includes/judge_or_admin_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/match_schedule.php';
require_once __DIR__ . '/../includes/participant_actions.php';
require_once __DIR__ . '/helper.php';

$canScore = canInputScores();
$isAdmin  = canManageCompetition();


/*
|--------------------------------------------------------------------------
| KONFIGURASI
|--------------------------------------------------------------------------
*/

$catMeta = getBracketCategoryByTable($conn, 'sumo_1kg', ['nama' => 'Sumo 1 Kg', 'bracket_key' => 'Sumo 1 Kg']);
$kategori = $catMeta['bracket_key'];
$tablePeserta = 'sumo_1kg';
$title = $catMeta['nama'] . ' - Knockout';


/*
|--------------------------------------------------------------------------
| HEADER
|--------------------------------------------------------------------------
*/

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';


/*
|--------------------------------------------------------------------------
| QUERY KNOCKOUT
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        km.*,
        TIME_FORMAT(smt.waktu_mulai, '%H:%i') AS waktu_mulai,
        t1.nama_peserta AS team1,
        t1.sekolah AS sekolah1,
        t2.nama_peserta AS team2,
        t2.sekolah AS sekolah2,
        w.nama_peserta AS winner
    FROM knockout_matches km
    LEFT JOIN match_schedule_times smt
        ON smt.source = 'knockout' AND smt.category_key = km.kategori AND smt.match_id = km.id
    LEFT JOIN sumo_1kg t1 ON km.team1_id = t1.id
    LEFT JOIN sumo_1kg t2 ON km.team2_id = t2.id
    LEFT JOIN sumo_1kg w  ON km.winner_id = w.id
    WHERE km.kategori = ?
    ORDER BY
        km.round_no ASC,
        km.match_no ASC
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die('Query knockout gagal: ' . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
}

$stmt->bind_param('s', $kategori);
$stmt->execute();
$result = $stmt->get_result();


/*
|--------------------------------------------------------------------------
| KELOMPOKKAN MATCH BERDASARKAN ROUND
|--------------------------------------------------------------------------
*/

$rounds = [];

while ($row = $result->fetch_assoc()) {
    $roundNo = (int) $row['round_no'];
    if (!isset($rounds[$roundNo])) {
        $rounds[$roundNo] = [];
    }
    $rounds[$roundNo][] = $row;
}

$stmt->close();


/*
|--------------------------------------------------------------------------
| TOTAL ROUND
|--------------------------------------------------------------------------
*/

$totalRounds = !empty($rounds) ? max(array_keys($rounds)) : 0;


/*
|--------------------------------------------------------------------------
| FUNCTION NAMA ROUND
|--------------------------------------------------------------------------
*/

function sumoRoundTitle($round, $totalRounds) {
    if ($round === $totalRounds) {
        return 'FINAL';
    }
    if ($totalRounds >= 2 && $round === ($totalRounds - 1)) {
        return 'SEMIFINAL';
    }
    if ($totalRounds >= 3 && $round === ($totalRounds - 2)) {
        return 'QUARTER FINAL';
    }
    return 'ROUND ' . $round;
}


/*
|--------------------------------------------------------------------------
| CHAMPION
|--------------------------------------------------------------------------
*/

$champion = null;

if ($totalRounds > 0) {
    $sqlChampion = "
        SELECT
            p.id,
            p.nama_peserta,
            p.sekolah
        FROM knockout_matches km
        INNER JOIN sumo_1kg p ON km.winner_id = p.id
        WHERE km.kategori = ?
          AND km.round_no = ?
          AND km.status = 'Selesai'
          AND km.winner_id IS NOT NULL
        ORDER BY km.match_no ASC
        LIMIT 1
    ";

    $stmtChampion = $conn->prepare($sqlChampion);

    if ($stmtChampion) {
        $stmtChampion->bind_param('si', $kategori, $totalRounds);
        $stmtChampion->execute();
        $resultChampion = $stmtChampion->get_result();

        if ($resultChampion->num_rows > 0) {
            $champion = $resultChampion->fetch_assoc();
        }
        $stmtChampion->close();
    }
}

?>

<!-- =========================================================
     STYLE GREENTECH & AI THEME
========================================================== -->
<style>
    body {
        background-color: #070d19 !important;
        color: #e2e8f0;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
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

    /* BRACKET SCROLLBAR */
    .bracket-scroll {
        overflow-x: auto;
        padding-bottom: 20px;
        scrollbar-width: thin;
        scrollbar-color: #10b981 #0b1322;
    }

    .bracket-scroll::-webkit-scrollbar {
        height: 8px;
    }

    .bracket-scroll::-webkit-scrollbar-track {
        background: #0b1322;
    }

    .bracket-scroll::-webkit-scrollbar-thumb {
        background: #10b981;
        border-radius: 10px;
    }

    /* ROUND CARD */
    .round-card {
        background: rgba(15, 23, 42, 0.85);
        border: 1px solid #1e293b !important;
        border-radius: 14px;
        box-shadow: 0 10px 30px -5px rgba(0, 0, 0, 0.6);
        backdrop-filter: blur(8px);
        overflow: hidden;
    }

    .round-header {
        background: linear-gradient(135deg, #059669 0%, #10b981 100%);
        color: #ffffff;
        padding: 14px;
        text-align: center;
        font-size: 16px;
        font-weight: 700;
        letter-spacing: 0.5px;
        text-shadow: 0 1px 2px rgba(0,0,0,0.3);
    }

    .round-body {
        padding: 15px;
    }

    /* MATCH CARD */
    .match-card {
        background: #0b1322;
        border: 1px solid #1e293b;
        border-radius: 10px;
        padding: 15px;
        margin-bottom: 15px;
        transition: all 0.2s ease;
    }

    .match-card:hover {
        border-color: #10b981;
        box-shadow: 0 0 12px rgba(16, 185, 129, 0.2);
    }

    .match-card:last-child {
        margin-bottom: 0;
    }

    .match-title {
        color: #38bdf8;
        font-weight: 700;
    }

    /* TEAM BOX */
    .team-box {
        background: #0f172a;
        border: 1px solid #1e293b;
        color: #ffffff;
        padding: 10px 12px;
        border-radius: 8px;
        transition: all 0.2s ease;
    }

    .team-name {
        color: #f8fafc;
        font-weight: 600;
    }

    .team-school {
        color: #94a3b8;
        font-size: 12px;
        margin-top: 2px;
    }

    /* WINNER TEAM */
    .team-winner {
        background: rgba(16, 185, 129, 0.15);
        border-color: #10b981;
    }

    .team-winner .team-name {
        color: #34d399;
        font-weight: 700;
    }

    .team-winner .team-school {
        color: #a7f3d3;
    }

    /* SCORE BADGE */
    .score-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 36px;
        min-height: 32px;
        background: #080f1d;
        color: #38bdf8;
        padding: 4px 8px;
        border-radius: 6px;
        font-size: 15px;
        font-weight: 800;
    }

    .vs-text {
        color: #64748b;
        text-align: center;
        font-size: 11px;
        font-weight: 700;
        padding: 6px 0;
    }

    /* FORM INPUTS */
    .score-label {
        color: #94a3b8;
        font-size: 11px;
        font-weight: 600;
    }

    .form-control-dark {
        background-color: #162032 !important;
        border: 1px solid #334155 !important;
        color: #f8fafc !important;
        border-radius: 8px;
        text-align: center;
        font-weight: 700;
    }

    .form-control-dark:focus {
        border-color: #10b981 !important;
        box-shadow: 0 0 0 0.25rem rgba(16, 185, 129, 0.25) !important;
    }

    /* WINNER INFO & BYE / WAITING BOXES */
    .winner-box {
        border-top: 1px solid #1e293b;
        margin-top: 12px;
        padding-top: 10px;
        text-align: center;
    }

    .winner-label {
        color: #64748b;
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .winner-name {
        color: #34d399;
        font-weight: 700;
        margin-top: 3px;
    }

    .bye-box {
        background: rgba(16, 185, 129, 0.1);
        border: 1px solid #10b981;
        color: #34d399;
        padding: 10px;
        border-radius: 8px;
        margin-top: 12px;
        font-size: 13px;
    }

    .waiting-box {
        background: #0f172a;
        border: 1px dashed #334155;
        color: #64748b;
        padding: 10px;
        border-radius: 8px;
        text-align: center;
        margin-top: 12px;
        font-size: 13px;
    }

    /* CHAMPION CARD */
    .champion-card {
        background: linear-gradient(135deg, #0b1322 0%, #0f172a 100%);
        border: 2px solid #f59e0b !important;
        border-radius: 14px;
        box-shadow: 0 0 25px rgba(245, 158, 11, 0.25);
        overflow: hidden;
    }

    .champion-icon {
        font-size: 60px;
        line-height: 1;
    }

    .champion-category {
        color: #94a3b8;
        font-size: 13px;
        font-weight: 700;
        letter-spacing: 1.5px;
    }

    .champion-title {
        color: #f59e0b;
        font-size: 28px;
        font-weight: 800;
    }

    .champion-name {
        color: #ffffff;
        font-size: 28px;
        font-weight: 800;
    }

    .champion-school {
        color: #cbd5e1;
        font-size: 16px;
    }

    .alert-ai-info {
        background-color: #111a2e;
        border: 1px solid #1e293b;
        color: #94a3b8;
        border-radius: 8px;
    }
</style>

<!-- =========================================================
     CONTENT
========================================================= -->

<div class="container-fluid py-4">

    <!-- HEADER -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
        <div>
            <h2 class="fw-bold mb-1 text-white d-flex align-items-center gap-2">
                <i class="fas fa-sitemap text-success"></i> Bracket Knockout - Sumo 1 Kg
            </h2>
            <p class="text-secondary mb-0">
                Sistem eliminasi hingga menentukan juara • GreenTech & AI Edition
            </p>
        </div>

        <div>
            <a
                href="generate_knockout.php?kategori=<?= urlencode($kategori) ?>"
                class="btn btn-greentech-warning px-3 py-2"
                onclick="return confirm('Generate ulang Knockout akan mereset seluruh hasil pertandingan. Lanjutkan?');"
            >
                <i class="fas fa-random me-1"></i> Generate Knockout
            </a>
        </div>
    </div>

    <!-- NOTIFIKASI STATUS -->
    <?php if (($_GET['status'] ?? '') === 'score_saved'): ?>
        <div class="alert alert-success alert-dismissible fade show bg-success text-white border-0 shadow mb-4">
            <i class="fas fa-save me-1"></i>
            Skor berhasil disimpan. Pertandingan tetap berstatus Berlangsung.
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif (($_GET['status'] ?? '') === 'match_finished'): ?>
        <div class="alert alert-success alert-dismissible fade show bg-success text-white border-0 shadow mb-4">
            <i class="fas fa-check-circle me-1"></i>
            Pertandingan selesai dan hasil akhir berhasil disimpan.
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif (($_GET['status'] ?? '') === 'updated'): ?>
        <div class="alert alert-success alert-dismissible fade show bg-success text-white border-0 shadow mb-4">
            <i class="fas fa-check-circle me-1"></i>
            Hasil pertandingan berhasil disimpan. Pemenang otomatis masuk ke babak berikutnya!
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif (($_GET['status'] ?? '') === 'schedule_updated'): ?>
        <div class="alert alert-success alert-dismissible fade show bg-success text-white border-0 shadow mb-4">
            Waktu mulai pertandingan berhasil disimpan.
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif (($_GET['status'] ?? '') === 'live_updated'): ?>
        <div class="alert alert-warning alert-dismissible fade show border-0 shadow mb-4">
            <i class="fas fa-broadcast-tower me-1"></i>
            Status pertandingan berhasil diubah menjadi <strong>Sedang Berlangsung</strong> dan tampil di Live Score!
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif (($_GET['status'] ?? '') === 'invalid_time'): ?>
        <div class="alert alert-danger mb-4">Format waktu mulai tidak valid; gunakan HH:MM.</div>
    <?php elseif (($_GET['status'] ?? '') === 'bracket_unconfirmed'): ?>
        <div class="alert alert-warning mb-4">Konfirmasi bagan pada halaman Manajemen Bagan sebelum pertandingan dimulai.</div>
    <?php endif; ?>

    <?php if (($_GET['status'] ?? '') === 'draw'): ?>
        <div class="alert alert-warning alert-dismissible fade show bg-warning text-dark border-0 shadow mb-4">
            <i class="fas fa-exclamation-triangle me-1"></i>
            <strong>Skor Seri!</strong> Pertandingan Knockout harus memiliki pemenang.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- BRACKET KOSONG -->
    <?php if (empty($rounds)): ?>

        <div class="alert alert-ai-info p-4 text-center">
            <i class="fas fa-info-circle fa-2x mb-2 text-info"></i><br>
            Belum ada bracket untuk <strong>Sumo 1 Kg</strong>. Silakan klik tombol <strong>Generate Knockout</strong> di atas.
        </div>

    <?php else: ?>

        <!-- BRACKET HORIZONTAL -->
        <div class="row flex-nowrap bracket-scroll">

            <?php foreach ($rounds as $round => $matches): ?>

                <div class="col-xl-3 col-lg-4 col-md-6" style="min-width: 340px;">

                    <!-- ROUND CARD -->
                    <div class="card round-card h-100">

                        <!-- ROUND HEADER -->
                        <div class="round-header">
                            <i class="fas fa-trophy me-1"></i>
                            <?= htmlspecialchars(sumoRoundTitle((int) $round, $totalRounds), ENT_QUOTES, 'UTF-8') ?>
                        </div>

                        <!-- ROUND BODY -->
                        <div class="round-body">

                            <?php foreach ($matches as $m): ?>

                                <!-- MATCH CARD -->
                                <div class="match-card">

                                    <!-- MATCH HEADER -->
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="match-title">
                                            <i class="fas fa-gamepad me-1"></i> Match <?= (int) $m['match_no'] ?>
                                        </div>

                                        <?= renderMatchStatusBadge((string) ($m['status'] ?? 'Belum')) ?>
                                    </div>

                                    <!-- TEAM 1 -->
                                    <div class="team-box <?= (!empty($m['winner_id']) && (int)$m['winner_id'] === (int)$m['team1_id']) ? 'team-winner' : '' ?>">
                                        <div class="d-flex justify-content-between align-items-center gap-2">
                                            <div>
                                                <div class="team-name">
                                                    <?= !empty($m['team1']) ? htmlspecialchars($m['team1'], ENT_QUOTES, 'UTF-8') : '<span class="text-secondary">TBD</span>' ?>
                                                    <?= participantEditAction((int) $m['team1_id'], 'sumo_1kg', 'sumo1kg_knockout') ?>
                                                </div>
                                                <?php if (!empty($m['sekolah1'])): ?>
                                                    <div class="team-school"><?= htmlspecialchars($m['sekolah1'], ENT_QUOTES, 'UTF-8') ?></div>
                                                <?php endif; ?>
                                            </div>
                                            <span class="score-badge"><?= (int) $m['score1'] ?></span>
                                        </div>
                                    </div>

                                    <div class="vs-text">VS</div>

                                    <!-- TEAM 2 -->
                                    <div class="team-box <?= (!empty($m['winner_id']) && (int)$m['winner_id'] === (int)$m['team2_id']) ? 'team-winner' : '' ?>">
                                        <div class="d-flex justify-content-between align-items-center gap-2">
                                            <div>
                                                <div class="team-name">
                                                    <?= !empty($m['team2']) ? htmlspecialchars($m['team2'], ENT_QUOTES, 'UTF-8') : '<span class="text-secondary">TBD</span>' ?>
                                                    <?= participantEditAction((int) $m['team2_id'], 'sumo_1kg', 'sumo1kg_knockout') ?>
                                                </div>
                                                <?php if (!empty($m['sekolah2'])): ?>
                                                    <div class="team-school"><?= htmlspecialchars($m['sekolah2'], ENT_QUOTES, 'UTF-8') ?></div>
                                                <?php endif; ?>
                                            </div>
                                            <span class="score-badge"><?= (int) $m['score2'] ?></span>
                                        </div>
                                    </div>

                                    <!-- INPUT SCORE FORM -->
                                    <?php if (!empty($m['team1_id']) && !empty($m['team2_id'])): ?>

                                        <form action="update.php" method="POST" class="mt-3">
                                            <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                            <input type="hidden" name="kategori" value="<?= htmlspecialchars($kategori, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="return_page" value="sumo1kg_knockout.php">
                                            <input type="hidden" name="match_source" value="knockout">

                                            <label class="score-label mb-1" for="match-time-<?= (int) $m['id'] ?>">Waktu mulai</label>
                                            <input type="time" id="match-time-<?= (int) $m['id'] ?>" name="waktu_mulai" class="form-control form-control-sm form-control-dark mb-2" value="<?= htmlspecialchars($m['waktu_mulai'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                            <?php if ($canScore): ?>
                                                <div class="row g-2">
                                                    <div class="col-6">
                                                        <label class="score-label mb-1 text-truncate w-100">
                                                            <?= htmlspecialchars($m['team1'], ENT_QUOTES, 'UTF-8') ?>
                                                        </label>
                                                        <input type="number" name="score1" class="form-control form-control-sm form-control-dark" value="<?= (int) $m['score1'] ?>" min="0" required>
                                                    </div>
                                                    <div class="col-6">
                                                        <label class="score-label mb-1 text-truncate w-100">
                                                            <?= htmlspecialchars($m['team2'], ENT_QUOTES, 'UTF-8') ?>
                                                        </label>
                                                        <input type="number" name="score2" class="form-control form-control-sm form-control-dark" value="<?= (int) $m['score2'] ?>" min="0" required>
                                                    </div>
                                                </div>

                                                <button type="submit" class="btn btn-greentech-success btn-sm w-100 mt-2">
                                                    <i class="fas fa-save me-1"></i>
                                                    Simpan Skor
                                                </button>
                                                <?php if (($m['status'] ?? 'Belum') !== 'Selesai'): ?>
                                                    <button type="submit" name="finish_match" value="1" class="btn btn-outline-success btn-sm w-100 mt-2" onclick="return confirm('Selesaikan pertandingan ini dengan skor yang tertera?')">
                                                        <i class="fas fa-flag-checkered me-1"></i>Selesaikan Pertandingan
                                                    </button>
                                                    <button type="submit" name="set_live" value="1" class="btn <?= (($m['status'] ?? '') === 'Berlangsung') ? 'btn-warning' : 'btn-outline-warning' ?> btn-sm w-100 mt-2">
                                                        <i class="fas fa-play me-1"></i>
                                                        <?= (($m['status'] ?? '') === 'Berlangsung') ? 'Sedang Berlangsung' : 'Tandai Berlangsung' ?>
                                                    </button>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <button type="submit" name="save_schedule" value="1" class="btn btn-outline-info btn-sm w-100 mt-2">
                                                <i class="fas fa-clock me-1"></i>Simpan Waktu
                                            </button>
                                        </form>

                                    <!-- BYE BOX -->
                                    <?php elseif (!empty($m['winner_id']) && !empty($m['winner'])): ?>

                                        <div class="bye-box">
                                            <i class="fas fa-forward me-1"></i> <strong>BYE</strong><br>
                                            <strong><?= htmlspecialchars($m['winner'], ENT_QUOTES, 'UTF-8') ?></strong> otomatis lolos ke babak berikutnya.
                                        </div>

                                    <!-- WAITING BOX -->
                                    <?php else: ?>

                                        <div class="waiting-box">
                                            <i class="fas fa-clock me-1"></i> Menunggu pemenang babak sebelumnya.
                                        </div>

                                    <?php endif; ?>

                                    <!-- WINNER FOOTER -->
                                    <?php if (!empty($m['winner_id']) && !empty($m['winner']) && !empty($m['team1_id']) && !empty($m['team2_id'])): ?>
                                        <div class="winner-box">
                                            <div class="winner-label">Pemenang Match</div>
                                            <div class="winner-name">
                                                <i class="fas fa-trophy text-warning me-1"></i>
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

        <!-- CHAMPION SECTION -->
        <?php if ($champion): ?>

            <div class="card champion-card mt-4">
                <div class="card-body text-center py-5">
                    <div class="champion-icon">🏆</div>
                    <div class="champion-category mt-3">SUMO 1 KG</div>
                    <div class="champion-title mt-1">CHAMPION</div>

                    <div class="champion-name mt-3">
                        <?= htmlspecialchars($champion['nama_peserta'], ENT_QUOTES, 'UTF-8') ?>
                    </div>

                    <?php if (!empty($champion['sekolah'])): ?>
                        <div class="champion-school mt-1">
                            <?= htmlspecialchars($champion['sekolah'], ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    <?php endif; ?>

                    <div class="mt-4">
                        <span class="badge bg-warning text-dark px-4 py-2 fs-6 rounded-pill">
                            <i class="fas fa-trophy me-1"></i> JUARA 1 SUMO 1 KG
                        </span>
                    </div>
                </div>
            </div>

        <?php endif; ?>

    <?php endif; ?>

</div>

<?php
include __DIR__ . '/../includes/footer.php';
?>