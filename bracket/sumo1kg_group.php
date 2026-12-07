<?php

/**
 * ==========================================================
 * SUMO 1 KG - GROUP STAGE & KNOCKOUT STAGE
 * ==========================================================
 *
 * File: bracket/sumo1kg_group.php
 * Tema: GreenTech & AI Edition (Dark Cyber Green & Glassmorphism)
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
| KONFIGURASI KATEGORI
|--------------------------------------------------------------------------
*/

$catMeta      = getBracketCategoryByTable($conn, 'sumo_1kg', ['nama' => 'Sumo 1 Kg', 'bracket_key' => 'Sumo 1 Kg']);
$kategori     = $catMeta['bracket_key'];
$tablePeserta = 'sumo_1kg';
$title        = $catMeta['nama'] . ' - Tournament Stage';


/*
|--------------------------------------------------------------------------
| HELPER: DETEKSI KOLOM (babak / stage)
|--------------------------------------------------------------------------
*/

function getKnockoutStageColumn($conn) {
    $check = $conn->query("SHOW COLUMNS FROM knockout_matches LIKE 'babak'");
    if ($check && $check->num_rows > 0) {
        return 'babak';
    }
    return 'stage'; // Fallback jika menggunakan nama kolom 'stage'
}

$stageCol = getKnockoutStageColumn($conn);


/*
|--------------------------------------------------------------------------
| HELPER: CEK STATUS PERTANDINGAN GROUP
|--------------------------------------------------------------------------
*/

function getGroupProgressStatus($conn, $kategori, $groupName) {
    $sql = "SELECT status, score1, score2 FROM group_matches WHERE kategori = ? AND group_name = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return ['started' => false, 'finished' => false];
    }
    
    $stmt->bind_param('ss', $kategori, $groupName);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $totalMatches = 0;
    $finishedMatches = 0;
    $hasStarted = false;
    
    while ($row = $result->fetch_assoc()) {
        $totalMatches++;
        $s1 = (int)$row['score1'];
        $s2 = (int)$row['score2'];
        
        if ($row['status'] === 'Selesai' || $s1 > 0 || $s2 > 0) {
            $hasStarted = true;
        }
        
        if ($row['status'] === 'Selesai') {
            $finishedMatches++;
        }
    }
    $stmt->close();
    
    return [
        'started'  => $hasStarted,
        'finished' => ($totalMatches > 0 && $finishedMatches === $totalMatches)
    ];
}


/*
|--------------------------------------------------------------------------
| FUNCTION KLASEMEN (PENENTUAN MENANG/KALAH OTOMATIS BERDASARKAN SKOR)
|--------------------------------------------------------------------------
*/

function getGroupStanding($conn, $kategori, $groupName) {

    $sql = "
        SELECT
            team1_id,
            team2_id,
            score1,
            score2,
            winner_id,
            status
        FROM group_matches
        WHERE kategori = ?
          AND group_name = ?
        ORDER BY id ASC
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }

    $stmt->bind_param('ss', $kategori, $groupName);
    $stmt->execute();
    $result = $stmt->get_result();

    $standing = [];

    while ($match = $result->fetch_assoc()) {

        $team1 = !empty($match['team1_id']) ? (int) $match['team1_id'] : 0;
        $team2 = !empty($match['team2_id']) ? (int) $match['team2_id'] : 0;

        // Inisialisasi peserta di array standing
        if ($team1 > 0 && !isset($standing[$team1])) {
            $standing[$team1] = [
                'id'            => $team1,
                'main'          => 0,
                'menang'        => 0,
                'kalah'         => 0,
                'poin'          => 0,
                'score_for'     => 0,
                'score_against' => 0,
                'selisih'       => 0
            ];
        }

        if ($team2 > 0 && !isset($standing[$team2])) {
            $standing[$team2] = [
                'id'            => $team2,
                'main'          => 0,
                'menang'        => 0,
                'kalah'         => 0,
                'poin'          => 0,
                'score_for'     => 0,
                'score_against' => 0,
                'selisih'       => 0
            ];
        }

        // Hanya kalkulasi match yang berstatus 'Selesai'
        if ($match['status'] !== 'Selesai' || $team1 <= 0 || $team2 <= 0) {
            continue;
        }

        $score1 = (int) $match['score1'];
        $score2 = (int) $match['score2'];

        // Tambah statistik Main
        $standing[$team1]['main']++;
        $standing[$team2]['main']++;

        // Akumulasi Skor
        $standing[$team1]['score_for']     += $score1;
        $standing[$team1]['score_against'] += $score2;

        $standing[$team2]['score_for']     += $score2;
        $standing[$team2]['score_against'] += $score1;

        // Hitung Menang & Kalah berdasarkan perbandingan skor
        if ($score1 > $score2) {
            $standing[$team1]['menang']++;
            $standing[$team2]['kalah']++;
        } elseif ($score2 > $score1) {
            $standing[$team2]['menang']++;
            $standing[$team1]['kalah']++;
        }
    }

    $stmt->close();

    // Ambil Data Nama & Sekolah Peserta + Hitung Selisih
    foreach ($standing as $participantId => &$participant) {
        $sqlPeserta = "
            SELECT nama_peserta, sekolah
            FROM sumo_1kg
            WHERE id = ?
            LIMIT 1
        ";

        $stmtPeserta = $conn->prepare($sqlPeserta);
        if ($stmtPeserta) {
            $stmtPeserta->bind_param('i', $participantId);
            $stmtPeserta->execute();
            $resultPeserta = $stmtPeserta->get_result();
            $peserta       = $resultPeserta->fetch_assoc();

            $participant['nama_peserta'] = $peserta['nama_peserta'] ?? 'Peserta';
            $participant['sekolah']      = $peserta['sekolah'] ?? '';
            $stmtPeserta->close();
        }

        $participant['poin']    = $participant['score_for'];
        $participant['selisih'] = $participant['score_for'] - $participant['score_against'];
    }

    unset($participant);

    // Urutkan Klasemen: Poin (Total Skor) -> Selisih Skor -> Total Menang -> Nama Peserta
    usort($standing, function ($a, $b) {
        if ($a['poin'] !== $b['poin']) {
            return $b['poin'] <=> $a['poin'];
        }
        if ($a['selisih'] !== $b['selisih']) {
            return $b['selisih'] <=> $a['selisih'];
        }
        if ($a['menang'] !== $b['menang']) {
            return $b['menang'] <=> $a['menang'];
        }
        return strcmp($a['nama_peserta'], $b['nama_peserta']);
    });

    return $standing;
}


/*
|--------------------------------------------------------------------------
| HANDLER PROSES MANUAL TOMBOL PINDAH KE PHASE 2
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'generate_knockout') {
    $standingA = getGroupStanding($conn, $kategori, 'A');
    $standingB = getGroupStanding($conn, $kategori, 'B');

    $winnerA   = $standingA[0]['id'] ?? null;
    $runnerA   = $standingA[1]['id'] ?? null;
    $winnerB   = $standingB[0]['id'] ?? null;
    $runnerB   = $standingB[1]['id'] ?? null;

    // Reset knockout stage kategori ini agar tidak duplikat
    $del = $conn->prepare("DELETE FROM knockout_matches WHERE kategori = ?");
    if ($del) {
        $del->bind_param('s', $kategori);
        $del->execute();
        $del->close();
    }

    // SF 1 (Juara A vs Runner Up B)
    $stmtIns = $conn->prepare("INSERT INTO knockout_matches (kategori, {$stageCol}, team1_id, team2_id, status) VALUES (?, 'Semifinal', ?, ?, 'Belum')");
    $stmtIns->bind_param('sii', $kategori, $winnerA, $runnerB);
    $stmtIns->execute();
    $stmtIns->close();

    // SF 2 (Juara B vs Runner Up A)
    $stmtIns = $conn->prepare("INSERT INTO knockout_matches (kategori, {$stageCol}, team1_id, team2_id, status) VALUES (?, 'Semifinal', ?, ?, 'Belum')");
    $stmtIns->bind_param('sii', $kategori, $winnerB, $runnerA);
    $stmtIns->execute();
    $stmtIns->close();

    // Bronze Match (Perebutan Juara 3)
    $stmtIns = $conn->prepare("INSERT INTO knockout_matches (kategori, {$stageCol}, status) VALUES (?, 'Juara 3', 'Belum')");
    $stmtIns->bind_param('s', $kategori);
    $stmtIns->execute();
    $stmtIns->close();

    // Grand Final
    $stmtIns = $conn->prepare("INSERT INTO knockout_matches (kategori, {$stageCol}, status) VALUES (?, 'Final', 'Belum')");
    $stmtIns->bind_param('s', $kategori);
    $stmtIns->execute();
    $stmtIns->close();

    header("Location: sumo1kg_group.php?status=updated#phase2");
    exit;
}

/*
|--------------------------------------------------------------------------
| HEADER INCLUDES
|--------------------------------------------------------------------------
*/

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';


/*
|--------------------------------------------------------------------------
| QUERY MATCH GROUP
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        gm.*,
        TIME_FORMAT(smt.waktu_mulai, '%H:%i') AS waktu_mulai,
        t1.nama_peserta AS team1,
        t1.sekolah AS sekolah1,
        t2.nama_peserta AS team2,
        t2.sekolah AS sekolah2,
        w.nama_peserta AS winner
    FROM group_matches gm
    LEFT JOIN match_schedule_times smt
        ON smt.source = 'group' AND smt.category_key = gm.kategori AND smt.match_id = gm.id
    LEFT JOIN sumo_1kg t1 ON gm.team1_id = t1.id
    LEFT JOIN sumo_1kg t2 ON gm.team2_id = t2.id
    LEFT JOIN sumo_1kg w  ON gm.winner_id = w.id
    WHERE gm.kategori = ?
    ORDER BY
        gm.group_name ASC,
        gm.id ASC
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die('Query pertandingan gagal: ' . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
}

$stmt->bind_param('s', $kategori);
$stmt->execute();
$result = $stmt->get_result();


/*
|--------------------------------------------------------------------------
| KELOMPOKKAN MATCH BERDASARKAN GROUP
|--------------------------------------------------------------------------
*/

$groups = [];

while ($row = $result->fetch_assoc()) {
    $groupName = $row['group_name'];
    if (!isset($groups[$groupName])) {
        $groups[$groupName] = [];
    }
    $groups[$groupName][] = $row;
}

$stmt->close();


/*
|--------------------------------------------------------------------------
| QUERY AMBIL MATCH KNOCKOUT
|--------------------------------------------------------------------------
*/

$sqlKnockout = "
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
    ORDER BY km.id ASC
";

$stmtK = $conn->prepare($sqlKnockout);
$knockoutMatches = [];

if ($stmtK) {
    $stmtK->bind_param('s', $kategori);
    $stmtK->execute();
    $resK = $stmtK->get_result();
    while ($row = $resK->fetch_assoc()) {
        $stageName = $row[$stageCol] ?? $row['babak'] ?? $row['stage'] ?? 'Lainnya';
        $knockoutMatches[$stageName][] = $row;
    }
    $stmtK->close();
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
        letter-spacing: 0.5px;
        border-top-left-radius: 13px !important;
        border-top-right-radius: 13px !important;
        text-shadow: 0 1px 2px rgba(0,0,0,0.3);
    }

    .card-header-knockout {
        background: linear-gradient(135deg, #0284c7 0%, #38bdf8 100%);
        color: #ffffff;
        font-weight: 700;
        border-top-left-radius: 13px !important;
        border-top-right-radius: 13px !important;
    }

    .card-header-final {
        background: linear-gradient(135deg, #d97706 0%, #f59e0b 100%);
        color: #ffffff;
        font-weight: 700;
        border-top-left-radius: 13px !important;
        border-top-right-radius: 13px !important;
    }

    .tournament-table {
        color: #e2e8f0;
        margin-bottom: 0;
        font-size: 13px;
    }

    .tournament-table thead th {
        background-color: #0b1322 !important;
        color: #38bdf8 !important;
        border-color: #1e293b !important;
        padding: 10px;
        font-size: 12px;
        text-transform: uppercase;
    }

    .tournament-table tbody td {
        background-color: #0f172a !important;
        color: #cbd5e1 !important;
        border-color: #1e293b !important;
        padding: 10px;
    }

    .team-name {
        color: #f8fafc;
        font-weight: 600;
    }

    .team-school {
        color: #94a3b8;
        font-size: 11px;
        margin-top: 2px;
    }

    .score-badge {
        background-color: #080f1d !important;
        color: #38bdf8 !important;
        font-weight: 700;
        border-radius: 6px;
        padding: 4px 6px;
        min-width: 24px;
        display: inline-block;
        text-align: center;
        font-size: 12px;
    }

    .form-control-dark {
        background-color: #162032 !important;
        border: 1px solid #334155 !important;
        color: #f8fafc !important;
        border-radius: 6px;
        width: 48px;
        text-align: center;
        font-weight: 700;
        font-size: 12px;
        padding: 4px;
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
        border-radius: 6px;
        font-size: 12px;
    }

    .btn-greentech-warning {
        background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
        border: none;
        color: #ffffff;
        font-weight: 700;
        border-radius: 6px;
        font-size: 12px;
    }

    .standing-table thead th {
        background: linear-gradient(135deg, #059669 0%, #10b981 100%) !important;
        color: #ffffff !important;
        border-color: #047857 !important;
        font-size: 11px;
        padding: 8px;
    }

    .standing-table tbody td {
        background-color: #0b1322 !important;
        border-color: #1e293b !important;
        font-size: 12px;
        padding: 8px;
    }

    .rank-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 24px;
        height: 24px;
        border-radius: 50%;
        background-color: #1e293b;
        color: #94a3b8;
        font-weight: 700;
        font-size: 11px;
    }

    .rank-1 { background-color: #f59e0b; color: #000; }
    .rank-2 { background-color: #94a3b8; color: #000; }
    .rank-3 { background-color: #b45309; color: #fff; }

    .point-badge {
        background: linear-gradient(135deg, #059669 0%, #10b981 100%);
        color: #ffffff;
        padding: 2px 8px;
        border-radius: 4px;
        font-weight: 800;
        display: inline-block;
        font-size: 11px;
    }

    .qualified-row td {
        background-color: rgba(16, 185, 129, 0.08) !important;
    }

    .knockout-card {
        border-left: 4px solid #38bdf8;
    }

    .final-card {
        border-left: 4px solid #f59e0b;
    }

    /* Penyesuaian Responsif Layar Kecil */
    @media (max-width: 768px) {
        .container-fluid {
            padding-left: 10px !important;
            padding-right: 10px !important;
        }
        h2.fw-bold {
            font-size: 1.25rem;
        }
        h3.fw-bold {
            font-size: 1.1rem;
        }
        .card-body {
            padding: 12px !important;
        }
        .form-control-dark {
            width: 40px !important;
            font-size: 11px;
        }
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
                <i class="fas fa-robot text-success"></i> Sumo 1 Kg - Tournament Stage
            </h2>
            <p class="text-secondary mb-0 small">
                Group Stage & Knockout Stage (Semifinal & Final) • GreenTech & AI Edition
            </p>
        </div>

        <div class="text-success small fw-semibold">
            <i class="fas fa-wand-magic-sparkles me-1"></i> Bagan grup diperbarui otomatis saat peserta ditambahkan.
        </div>
    </div>

    <!-- NOTIFIKASI STATUS -->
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
    <?php elseif (($_GET['status'] ?? '') === 'draw'): ?>
        <div class="alert alert-warning alert-dismissible fade show border-0 shadow">
            Skor seri tidak dapat digunakan untuk menyelesaikan pertandingan Sumo/Knockout.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php elseif (($_GET['status'] ?? '') === 'updated'): ?>
        <div class="alert alert-success alert-dismissible fade show bg-success text-white border-0 shadow">
            <i class="fas fa-check-circle me-1"></i>
            Data pertandingan & Phase 2 berhasil diperbarui!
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
    <?php elseif (($_GET['status'] ?? '') === 'judge_only'): ?>
        <div class="alert alert-warning">Penginputan dan pembaruan skor hanya dapat dilakukan oleh Juri melalui Dashboard Juri.</div>
    <?php elseif (($_GET['status'] ?? '') === 'bracket_unconfirmed'): ?>
        <div class="alert alert-warning">Konfirmasi bagan pada halaman Manajemen Bagan sebelum pertandingan dimulai.</div>
    <?php endif; ?>

    <!-- GROUP STAGE SECTION -->
    <h3 class="fw-bold text-white mb-3"><i class="fas fa-layer-group text-success me-2"></i> Phase 1: Group Stage</h3>

    <?php if (empty($groups)): ?>
        <div class="alert alert-secondary p-4 text-center">
            <i class="fas fa-info-circle fa-2x mb-2 text-info"></i><br>
            Belum ada jadwal pertandingan. Silakan klik tombol <strong>Generate Ulang Group</strong> di atas.
        </div>
    <?php else: ?>
        <?php foreach ($groups as $group => $matches): ?>
            <div class="card card-greentech shadow mb-4">
                <div class="card-header card-header-ai d-flex justify-content-between align-items-center py-3 px-3 px-md-4 flex-wrap gap-2">
                    <h5 class="mb-0 fw-bold fs-6 fs-md-5"><i class="fas fa-users me-2"></i> GROUP <?= htmlspecialchars($group, ENT_QUOTES, 'UTF-8') ?></h5>
                    
                    <span class="badge bg-dark bg-opacity-50 text-white border border-light border-opacity-20 px-2.5 py-1.5">
                        <?= count($matches) ?> Match
                    </span>
                </div>

                <div class="card-body p-3 p-md-4">
                    <div class="table-responsive">
                        <table class="table table-bordered tournament-table align-middle">
                            <thead>
                                <tr>
                                    <th width="40" class="text-center">No</th>
                                    <th>Peserta 1</th>
                                    <th width="100" class="text-center">Score</th>
                                    <th>Peserta 2</th>
                                    <th width="90" class="text-center">Status</th>
                                    <th width="200" class="text-center">Input Hasil</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $no = 1; foreach ($matches as $m): ?>
                                    <tr>
                                        <td class="text-center fw-bold text-white"><?= $no++ ?></td>
                                        <td>
                                            <div class="team-name"><?= htmlspecialchars($m['team1'] ?? 'TBD', ENT_QUOTES, 'UTF-8') ?><?= participantEditAction((int) $m['team1_id'], 'sumo_1kg', 'sumo1kg_group') ?></div>
                                            <?php if (!empty($m['sekolah1'])): ?>
                                                <div class="team-school"><?= htmlspecialchars($m['sekolah1'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-flex align-items-center justify-content-center gap-1">
                                                <span class="score-badge"><?= (int) $m['score1'] ?></span>
                                                <span class="text-muted font-monospace">-</span>
                                                <span class="score-badge"><?= (int) $m['score2'] ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="team-name"><?= htmlspecialchars($m['team2'] ?? 'TBD', ENT_QUOTES, 'UTF-8') ?><?= participantEditAction((int) $m['team2_id'], 'sumo_1kg', 'sumo1kg_group') ?></div>
                                            <?php if (!empty($m['sekolah2'])): ?>
                                                <div class="team-school"><?= htmlspecialchars($m['sekolah2'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?php 
                                                $score1 = (int) $m['score1'];
                                                $score2 = (int) $m['score2'];

                                                if (($m['status'] ?? '') === 'Selesai') {
                                                    if ($score1 > $score2) {
                                                        $winnerName = $m['team1'] ?? 'Peserta 1';
                                                    } elseif ($score2 > $score1) {
                                                        $winnerName = $m['team2'] ?? 'Peserta 2';
                                                    } else {
                                                        $winnerName = 'Seri';
                                                    }
                                                    echo renderMatchStatusBadge('Selesai', $winnerName);
                                                } else {
                                                    echo renderMatchStatusBadge((string) ($m['status'] ?? 'Belum'));
                                                }
                                            ?>
                                        </td>
                                        <td>
                                            <form action="update.php" method="POST" class="d-flex align-items-center justify-content-center gap-1">
                                                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                                <input type="hidden" name="kategori" value="<?= htmlspecialchars($kategori, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="group_name" value="<?= htmlspecialchars($group, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="return_page" value="<?= htmlspecialchars(basename($_SERVER['PHP_SELF']), ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="match_source" value="group">

                                                <input type="time" class="form-control form-control-sm form-control-dark" name="waktu_mulai" value="<?= htmlspecialchars($m['waktu_mulai'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-label="Waktu mulai pertandingan">
                                                <?php if ($canScore): ?>
                                                    <input type="number" class="form-control form-control-sm form-control-dark" name="score1" value="<?= (int) $m['score1'] ?>" min="0" required>
                                                    <span class="text-secondary small fw-bold">VS</span>
                                                    <input type="number" class="form-control form-control-sm form-control-dark" name="score2" value="<?= (int) $m['score2'] ?>" min="0" required>

                                                    <button type="submit" class="btn btn-greentech-success btn-sm px-2 py-1" title="Simpan skor" aria-label="Simpan skor">
                                                        <i class="fas fa-save"></i>
                                                    </button>
                                                    <?php if (($m['status'] ?? 'Belum') !== 'Selesai'): ?>
                                                        <button type="submit" name="finish_match" value="1" class="btn btn-outline-success btn-sm px-2 py-1" title="Selesaikan pertandingan" aria-label="Selesaikan pertandingan" onclick="return confirm('Selesaikan pertandingan ini dengan skor yang tertera?')">
                                                            <i class="fas fa-flag-checkered"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    <?php if (($m['status'] ?? 'Belum') !== 'Selesai'): ?>
                                                        <button type="submit" name="set_live" value="1" class="btn <?= (($m['status'] ?? '') === 'Berlangsung') ? 'btn-warning' : 'btn-outline-warning' ?> btn-sm px-2 py-1" title="Tandai Sedang Berlangsung">
                                                            <i class="fas fa-play"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                <button type="submit" name="save_schedule" value="1" class="btn btn-outline-info btn-sm px-2 py-1" title="Simpan waktu">
                                                    <i class="fas fa-clock"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php 
                    $standing = getGroupStanding($conn, $kategori, $group); 
                    $progress = getGroupProgressStatus($conn, $kategori, $group);
                    $groupHasStarted = $progress['started'];
                    $allGroupMatchesFinished = $progress['finished'];
                    ?>

                    <h5 class="fw-bold text-white mt-4 mb-3 d-flex align-items-center gap-2 fs-6">
                        <i class="fas fa-ranking-star text-warning"></i> Klasemen Group <?= htmlspecialchars($group, ENT_QUOTES, 'UTF-8') ?>
                    </h5>

                    <div class="table-responsive">
                        <table class="table table-bordered standing-table align-middle">
                            <thead>
                                <tr>
                                    <th width="60" class="text-center">Peringkat</th>
                                    <th class="text-start">Peserta</th>
                                    <th width="50" class="text-center">Main</th>
                                    <th width="50" class="text-center">Menang</th>
                                    <th width="50" class="text-center">Kalah</th>
                                    <th width="80" class="text-center">Score</th>
                                    <th width="60" class="text-center">Selisih</th>
                                    <th width="60" class="text-center">Poin</th>
                                    <th width="200" class="text-center">Status / Pindah Phase 2</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $rank = 1; foreach ($standing as $k): $qualified = ($rank <= 2); ?>
                                    <tr class="<?= $qualified ? 'qualified-row' : '' ?>">
                                        <td class="text-center">
                                            <span class="rank-badge <?= ($rank === 1) ? 'rank-1' : (($rank === 2) ? 'rank-2' : (($rank === 3) ? 'rank-3' : '')) ?>">
                                                <?= $rank ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="team-name"><?= htmlspecialchars($k['nama_peserta'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php if (!empty($k['sekolah'])): ?>
                                                <div class="team-school"><?= htmlspecialchars($k['sekolah'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center font-monospace"><?= (int) $k['main'] ?></td>
                                        <td class="text-center font-monospace text-success"><?= (int) $k['menang'] ?></td>
                                        <td class="text-center font-monospace text-danger"><?= (int) $k['kalah'] ?></td>
                                        <td class="text-center font-monospace"><?= (int) $k['score_for'] ?> - <?= (int) $k['score_against'] ?></td>
                                        <td class="text-center font-monospace"><?= ($k['selisih'] > 0 ? '+' : '') . (int) $k['selisih'] ?></td>
                                        <td class="text-center"><span class="point-badge"><?= (int) $k['poin'] ?></span></td>
                                        <td class="text-center">
                                            <div class="d-flex align-items-center justify-content-center gap-1 flex-wrap">
                                                <?php if (!$groupHasStarted): ?>
                                                    <span class="badge bg-secondary bg-opacity-25 text-muted px-2 py-1" style="font-size: 11px;" title="Pertandingan grup belum dimulai">
                                                        <i class="fas fa-lock me-1"></i> Belum Mulai
                                                    </span>
                                                <?php elseif (!$allGroupMatchesFinished): ?>
                                                    <span class="badge bg-warning bg-opacity-25 text-warning px-2 py-1" style="font-size: 11px;" title="Pertandingan grup belum selesai seluruhnya">
                                                        <i class="fas fa-hourglass-half me-1"></i> Babak Grup Berjalan
                                                    </span>
                                                <?php else: ?>
                                                    <?php if ($rank === 1): ?>
                                                        <form action="" method="POST" onsubmit="return confirm('Pindahkan Tim Lolos Group A & B ke Phase 2 (Knockout)?');">
                                                            <input type="hidden" name="action" value="generate_knockout">
                                                            <button type="submit" class="btn btn-warning btn-sm text-dark fw-bold shadow-sm px-2 py-1" style="font-size: 11px;">
                                                                <i class="fas fa-crown me-1"></i> Lolos (Juara)
                                                            </button>
                                                        </form>
                                                    <?php elseif ($rank === 2): ?>
                                                        <form action="" method="POST" onsubmit="return confirm('Pindahkan Tim Lolos Group A & B ke Phase 2 (Knockout)?');">
                                                            <input type="hidden" name="action" value="generate_knockout">
                                                            <button type="submit" class="btn btn-info btn-sm text-white fw-bold shadow-sm px-2 py-1" style="font-size: 11px;">
                                                                <i class="fas fa-check me-1"></i> Lolos (Runner Up)
                                                            </button>
                                                        </form>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary bg-opacity-20 text-secondary px-2 py-1" style="font-size: 11px;">Gagal Lolos</span>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php $rank++; endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <hr class="border-secondary my-5" id="phase2">

    <!-- =========================================================
         PHASE 2: KNOCKOUT STAGE (SEMIFINAL, JUARA 3, FINAL)
    ========================================================== -->
    <h3 class="fw-bold text-white mb-3"><i class="fas fa-trophy text-warning me-2"></i> Phase 2: Knockout Stage</h3>

    <div class="row">
        
        <!-- SEMIFINAL -->
        <div class="col-lg-6 mb-4">
            <div class="card card-greentech knockout-card shadow h-100">
                <div class="card-header card-header-knockout py-3 px-3 px-md-4 d-flex align-items-center justify-content-between">
                    <h5 class="mb-0 fw-bold fs-6 fs-md-5"><i class="fas fa-bolt me-2"></i> Semifinal</h5>
                    <span class="badge bg-dark bg-opacity-50 text-white">Top 4</span>
                </div>
                <div class="card-body p-3 p-md-4">
                    <?php if (isset($knockoutMatches['Semifinal']) && !empty($knockoutMatches['Semifinal'])): ?>
                        <div class="table-responsive">
                            <table class="table table-bordered tournament-table align-middle">
                                <thead>
                                    <tr>
                                        <th width="40" class="text-center">SF</th>
                                        <th>Peserta 1</th>
                                        <th width="90" class="text-center">Score</th>
                                        <th>Peserta 2</th>
                                        <th width="100" class="text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($knockoutMatches['Semifinal'] as $index => $semi): ?>
                                        <tr>
                                            <td class="text-center fw-bold text-info"><?= $index + 1 ?></td>
                                            <td>
                                                <div class="team-name"><?= htmlspecialchars($semi['team1'] ?? ($index === 0 ? 'Juara Group A' : 'Juara Group B'), ENT_QUOTES, 'UTF-8') ?><?= participantEditAction((int) $semi['team1_id'], 'sumo_1kg', 'sumo1kg_group') ?></div>
                                                <?php if (!empty($semi['sekolah1'])): ?>
                                                    <div class="team-school"><?= htmlspecialchars($semi['sekolah1'], ENT_QUOTES, 'UTF-8') ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <div class="d-flex align-items-center justify-content-center gap-1 mb-1">
                                                    <span class="score-badge"><?= (int) $semi['score1'] ?></span>
                                                    <span class="text-muted small">-</span>
                                                    <span class="score-badge"><?= (int) $semi['score2'] ?></span>
                                                </div>
                                                <?= renderMatchStatusBadge((string) ($semi['status'] ?? 'Belum')) ?>
                                            </td>
                                            <td>
                                                <div class="team-name"><?= htmlspecialchars($semi['team2'] ?? ($index === 0 ? 'Runner Up Group B' : 'Runner Up Group A'), ENT_QUOTES, 'UTF-8') ?><?= participantEditAction((int) $semi['team2_id'], 'sumo_1kg', 'sumo1kg_group') ?></div>
                                                <?php if (!empty($semi['sekolah2'])): ?>
                                                    <div class="team-school"><?= htmlspecialchars($semi['sekolah2'], ENT_QUOTES, 'UTF-8') ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <form action="update_knockout.php" method="POST" class="d-flex align-items-center justify-content-center gap-1">
                                                    <input type="hidden" name="id" value="<?= (int) $semi['id'] ?>">
                                                    <input type="hidden" name="return_page" value="<?= htmlspecialchars(basename($_SERVER['PHP_SELF']), ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="time" class="form-control form-control-sm form-control-dark" name="waktu_mulai" value="<?= htmlspecialchars($semi['waktu_mulai'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-label="Waktu mulai pertandingan">
                                                    <?php if ($canScore): ?>
                                                        <input type="number" class="form-control form-control-sm form-control-dark" name="score1" value="<?= (int) $semi['score1'] ?>" min="0" required>
                                                        <input type="number" class="form-control form-control-sm form-control-dark" name="score2" value="<?= (int) $semi['score2'] ?>" min="0" required>
                                                        <button type="submit" class="btn btn-greentech-success btn-sm px-2 py-1" title="Simpan skor" aria-label="Simpan skor">
                                                            <i class="fas fa-save"></i>
                                                        </button>
                                                        <?php if (($semi['status'] ?? 'Belum') !== 'Selesai'): ?>
                                                            <button type="submit" name="finish_match" value="1" class="btn btn-outline-success btn-sm px-2 py-1" title="Selesaikan pertandingan" aria-label="Selesaikan pertandingan" onclick="return confirm('Selesaikan pertandingan ini dengan skor yang tertera?')">
                                                                <i class="fas fa-flag-checkered"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                        <?php if (($semi['status'] ?? 'Belum') !== 'Selesai'): ?>
                                                            <button type="submit" name="set_live" value="1" class="btn <?= (($semi['status'] ?? '') === 'Berlangsung') ? 'btn-warning' : 'btn-outline-warning' ?> btn-sm px-2 py-1" title="Tandai Sedang Berlangsung">
                                                                <i class="fas fa-play"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                    <button type="submit" name="save_schedule" value="1" class="btn btn-outline-info btn-sm px-2 py-1" title="Simpan waktu">
                                                        <i class="fas fa-clock"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-clock fa-2x mb-2 text-secondary"></i>
                            <p class="mb-0 small">Klik tombol <strong>Pindah ke Phase 2</strong> pada tabel Klasemen Group di atas untuk memasukkan tim ke babak ini.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- FINAL & PEREBUTAN JUARA 3 -->
        <div class="col-lg-6 mb-4">
            
            <!-- PEREBUTAN JUARA 3 -->
            <div class="card card-greentech shadow mb-4">
                <div class="card-header bg-secondary text-white fw-bold py-3 px-3 px-md-4 d-flex justify-content-between align-items-center">
                    <span class="mb-0 fs-6 fs-md-5"><i class="fas fa-award text-warning me-2"></i> Perebutan Juara 3</span>
                    <span class="badge bg-dark bg-opacity-50 text-white">Bronze</span>
                </div>
                <div class="card-body p-3">
                    <?php if (isset($knockoutMatches['Juara 3'][0])): $j3 = $knockoutMatches['Juara 3'][0]; ?>
                        <div class="table-responsive">
                            <table class="table table-bordered tournament-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Kalah SF 1</th>
                                        <th width="90" class="text-center">Score</th>
                                        <th>Kalah SF 2</th>
                                        <th width="100" class="text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>
                                            <div class="team-name"><?= htmlspecialchars($j3['team1'] ?? 'Kalah SF 1', ENT_QUOTES, 'UTF-8') ?><?= participantEditAction((int) $j3['team1_id'], 'sumo_1kg', 'sumo1kg_group') ?></div>
                                            <?php if (!empty($j3['sekolah1'])): ?>
                                                <div class="team-school"><?= htmlspecialchars($j3['sekolah1'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-flex align-items-center justify-content-center gap-1 mb-1">
                                                <span class="score-badge"><?= (int) $j3['score1'] ?></span>
                                                <span class="text-muted small">-</span>
                                                <span class="score-badge"><?= (int) $j3['score2'] ?></span>
                                            </div>
                                            <?= renderMatchStatusBadge((string) ($j3['status'] ?? 'Belum')) ?>
                                        </td>
                                        <td>
                                            <div class="team-name"><?= htmlspecialchars($j3['team2'] ?? 'Kalah SF 2', ENT_QUOTES, 'UTF-8') ?><?= participantEditAction((int) $j3['team2_id'], 'sumo_1kg', 'sumo1kg_group') ?></div>
                                            <?php if (!empty($j3['sekolah2'])): ?>
                                                <div class="team-school"><?= htmlspecialchars($j3['sekolah2'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <form action="update_knockout.php" method="POST" class="d-flex align-items-center justify-content-center gap-1">
                                                <input type="hidden" name="id" value="<?= (int) $j3['id'] ?>">
                                                <input type="hidden" name="return_page" value="<?= htmlspecialchars(basename($_SERVER['PHP_SELF']), ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="time" class="form-control form-control-sm form-control-dark" name="waktu_mulai" value="<?= htmlspecialchars($j3['waktu_mulai'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-label="Waktu mulai pertandingan">
                                                <?php if ($canScore): ?>
                                                    <input type="number" class="form-control form-control-sm form-control-dark" name="score1" value="<?= (int) $j3['score1'] ?>" min="0" required>
                                                    <input type="number" class="form-control form-control-sm form-control-dark" name="score2" value="<?= (int) $j3['score2'] ?>" min="0" required>
                                                    <button type="submit" class="btn btn-greentech-success btn-sm px-2 py-1" title="Simpan skor" aria-label="Simpan skor">
                                                        <i class="fas fa-save"></i>
                                                    </button>
                                                    <?php if (($j3['status'] ?? 'Belum') !== 'Selesai'): ?>
                                                        <button type="submit" name="finish_match" value="1" class="btn btn-outline-success btn-sm px-2 py-1" title="Selesaikan pertandingan" aria-label="Selesaikan pertandingan" onclick="return confirm('Selesaikan pertandingan ini dengan skor yang tertera?')">
                                                            <i class="fas fa-flag-checkered"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    <?php if (($j3['status'] ?? 'Belum') !== 'Selesai'): ?>
                                                        <button type="submit" name="set_live" value="1" class="btn <?= (($j3['status'] ?? '') === 'Berlangsung') ? 'btn-warning' : 'btn-outline-warning' ?> btn-sm px-2 py-1" title="Tandai Sedang Berlangsung">
                                                            <i class="fas fa-play"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                <button type="submit" name="save_schedule" value="1" class="btn btn-outline-info btn-sm px-2 py-1" title="Simpan waktu">
                                                    <i class="fas fa-clock"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-muted text-center py-3 mb-0 small">Menunggu pemindahan ke Phase 2.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- GRAND FINAL -->
            <div class="card card-greentech final-card shadow">
                <div class="card-header card-header-final py-3 px-3 px-md-4 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold fs-6 fs-md-5"><i class="fas fa-crown me-2"></i> Grand Final</h5>
                    <span class="badge bg-dark bg-opacity-50 text-warning border border-warning px-2.5 py-1">Gold & Silver</span>
                </div>
                <div class="card-body p-3">
                    <?php if (isset($knockoutMatches['Final'][0])): $fn = $knockoutMatches['Final'][0]; ?>
                        <div class="table-responsive">
                            <table class="table table-bordered tournament-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Pemenang SF 1</th>
                                        <th width="90" class="text-center">Score</th>
                                        <th>Pemenang SF 2</th>
                                        <th width="100" class="text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>
                                            <div class="team-name text-warning fw-bold"><?= htmlspecialchars($fn['team1'] ?? 'Menang SF 1', ENT_QUOTES, 'UTF-8') ?><?= participantEditAction((int) $fn['team1_id'], 'sumo_1kg', 'sumo1kg_group') ?></div>
                                            <?php if (!empty($fn['sekolah1'])): ?>
                                                <div class="team-school"><?= htmlspecialchars($fn['sekolah1'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-flex align-items-center justify-content-center gap-1 mb-1">
                                                <span class="score-badge border border-warning text-warning"><?= (int) $fn['score1'] ?></span>
                                                <span class="text-muted small">-</span>
                                                <span class="score-badge border border-warning text-warning"><?= (int) $fn['score2'] ?></span>
                                            </div>
                                            <?= renderMatchStatusBadge((string) ($fn['status'] ?? 'Belum')) ?>
                                        </td>
                                        <td>
                                            <div class="team-name text-warning fw-bold"><?= htmlspecialchars($fn['team2'] ?? 'Menang SF 2', ENT_QUOTES, 'UTF-8') ?><?= participantEditAction((int) $fn['team2_id'], 'sumo_1kg', 'sumo1kg_group') ?></div>
                                            <?php if (!empty($fn['sekolah2'])): ?>
                                                <div class="team-school"><?= htmlspecialchars($fn['sekolah2'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <form action="update_knockout.php" method="POST" class="d-flex align-items-center justify-content-center gap-1">
                                                <input type="hidden" name="id" value="<?= (int) $fn['id'] ?>">
                                                <input type="hidden" name="return_page" value="<?= htmlspecialchars(basename($_SERVER['PHP_SELF']), ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="time" class="form-control form-control-sm form-control-dark" name="waktu_mulai" value="<?= htmlspecialchars($fn['waktu_mulai'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-label="Waktu mulai pertandingan">
                                                <?php if ($canScore): ?>
                                                    <input type="number" class="form-control form-control-sm form-control-dark" name="score1" value="<?= (int) $fn['score1'] ?>" min="0" required>
                                                    <input type="number" class="form-control form-control-sm form-control-dark" name="score2" value="<?= (int) $fn['score2'] ?>" min="0" required>
                                                    <button type="submit" class="btn btn-greentech-warning btn-sm px-2 py-1" title="Simpan skor" aria-label="Simpan skor">
                                                        <i class="fas fa-save"></i>
                                                    </button>
                                                    <?php if (($fn['status'] ?? 'Belum') !== 'Selesai'): ?>
                                                        <button type="submit" name="finish_match" value="1" class="btn btn-outline-warning btn-sm px-2 py-1" title="Selesaikan pertandingan" aria-label="Selesaikan pertandingan" onclick="return confirm('Selesaikan pertandingan ini dengan skor yang tertera?')">
                                                            <i class="fas fa-flag-checkered"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    <?php if (($fn['status'] ?? 'Belum') !== 'Selesai'): ?>
                                                        <button type="submit" name="set_live" value="1" class="btn <?= (($fn['status'] ?? '') === 'Berlangsung') ? 'btn-warning' : 'btn-outline-warning' ?> btn-sm px-2 py-1" title="Tandai Sedang Berlangsung">
                                                            <i class="fas fa-play"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                <button type="submit" name="save_schedule" value="1" class="btn btn-outline-info btn-sm px-2 py-1" title="Simpan waktu">
                                                    <i class="fas fa-clock"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-muted text-center py-3 mb-0 small">Menunggu pemindahan ke Phase 2.</p>
                    <?php endif; ?>
                </div>
            </div>

        </div>

    </div>

</div>

<?php
include __DIR__ . '/../includes/footer.php';
?>