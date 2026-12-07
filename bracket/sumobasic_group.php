<?php
/**
 * ==========================================================
 * SUMO BASIC - GROUP STAGE (GREENTECH & AI EDITION)
 * ==========================================================
 *
 * File:
 * bracket/sumobasic_group.php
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

$catMeta = getBracketCategoryByTable($conn, 'sumo_basic', ['nama' => 'Sumo Basic', 'bracket_key' => 'Sumo Basic']);
$kategori = $catMeta['bracket_key'];
$title = $catMeta['nama'] . ' - Group Stage';

/*
|--------------------------------------------------------------------------
| HEADER
|--------------------------------------------------------------------------
*/

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';

/*
|--------------------------------------------------------------------------
| QUERY GROUP MATCHES (GROUP A, B, C, D, DST)
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT 
        gm.*,
        TIME_FORMAT(smt.waktu_mulai, '%H:%i') AS waktu_mulai,
        t1.nama_peserta AS team1,
        t1.sekolah AS sekolah1,
        t2.nama_peserta AS team2,
        t2.sekolah AS sekolah2
    FROM group_matches gm
    LEFT JOIN match_schedule_times smt
        ON smt.source = 'group' AND smt.category_key = gm.kategori AND smt.match_id = gm.id
    LEFT JOIN sumo_basic t1 ON gm.team1_id = t1.id
    LEFT JOIN sumo_basic t2 ON gm.team2_id = t2.id
    WHERE gm.kategori = ?
    ORDER BY gm.group_name ASC, gm.id ASC
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die('Query group matches gagal: ' . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
}

$stmt->bind_param('s', $kategori);
$stmt->execute();
$res = $stmt->get_result();

$groups = [];
while ($r = $res->fetch_assoc()) {
    $groups[$r['group_name']][] = $r;
}
$stmt->close();
?>

<?php if (($_GET['status'] ?? '') === 'score_saved'): ?>
    <div class="container-fluid px-3 px-md-4 pt-3">
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-save me-1"></i>
            Skor berhasil disimpan. Pertandingan tetap berstatus Berlangsung.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    </div>
<?php elseif (($_GET['status'] ?? '') === 'match_finished'): ?>
    <div class="container-fluid px-3 px-md-4 pt-3">
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-1"></i>
            Pertandingan selesai dan hasil akhir berhasil disimpan.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    </div>
<?php elseif (($_GET['status'] ?? '') === 'updated'): ?>
    <div class="container-fluid px-3 px-md-4 pt-3">
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-1"></i>
            Skor pertandingan berhasil disimpan dan tampil di Live Score!
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    </div>
<?php elseif (($_GET['status'] ?? '') === 'draw'): ?>
    <div class="container-fluid px-3 px-md-4 pt-3">
        <div class="alert alert-warning alert-dismissible fade show">
            <i class="fas fa-exclamation-triangle me-1"></i>
            Pertandingan Sumo tidak boleh seri. Silakan masukkan skor yang berbeda untuk menentukan pemenang.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    </div>
<?php elseif (($_GET['status'] ?? '') === 'schedule_updated'): ?>
    <div class="container-fluid px-3 px-md-4 pt-3">
        <div class="alert alert-success alert-dismissible fade show">
            Waktu mulai pertandingan berhasil disimpan.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    </div>
<?php elseif (($_GET['status'] ?? '') === 'live_updated'): ?>
    <div class="container-fluid px-3 px-md-4 pt-3">
        <div class="alert alert-warning alert-dismissible fade show">
            <i class="fas fa-broadcast-tower me-1"></i>
            Status pertandingan berhasil diubah menjadi <strong>Sedang Berlangsung</strong> dan tampil di Live Score!
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    </div>
<?php elseif (($_GET['status'] ?? '') === 'bracket_unconfirmed'): ?>
    <div class="container-fluid px-3 px-md-4 pt-3">
        <div class="alert alert-warning alert-dismissible fade show">
            Konfirmasi bagan pada halaman Manajemen Bagan sebelum pertandingan dimulai.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    </div>
<?php elseif (($_GET['status'] ?? '') === 'invalid_time'): ?>
    <div class="container-fluid px-3 px-md-4 pt-3">
        <div class="alert alert-danger">Format waktu mulai tidak valid; gunakan HH:MM.</div>
    </div>
<?php endif; ?>

<!-- CSS CYBERPUNK GREENTECH (RESPONSIVE ENHANCED) -->
<style>
    body {
        background-color: #061219 !important;
        color: #e2e8f0;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        overflow-x: hidden;
    }

    .group-card {
        background: #0b1926;
        border: 1px solid #133043 !important;
        border-radius: 12px;
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.5);
        overflow: hidden;
    }

    .group-header {
        background: #00b074;
        color: #ffffff;
        padding: 12px 20px;
        font-size: 16px;
        font-weight: 800;
        letter-spacing: 0.5px;
        text-transform: uppercase;
    }

    .badge-matches {
        background: rgba(0, 0, 0, 0.25);
        color: #ffffff;
        border: 1px solid rgba(255, 255, 255, 0.3);
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
    }

    .table-cyber {
        --bs-table-bg: transparent;
        --bs-table-color: #e2e8f0;
        border-color: #133043;
    }

    .table-cyber th {
        background-color: #07131e !important;
        color: #38bdf8;
        font-weight: 700;
        text-transform: uppercase;
        font-size: 11px;
        letter-spacing: 0.5px;
        border-bottom: 1px solid #133043 !important;
        border-right: 1px solid #133043 !important;
        padding: 10px;
        white-space: nowrap;
    }

    .table-cyber td {
        border-color: #133043 !important;
        border-right: 1px solid #133043 !important;
        padding: 10px;
        vertical-align: middle;
    }

    .table-cyber th:last-child,
    .table-cyber td:last-child {
        border-right: none !important;
    }

    .table-klasemen th {
        background-color: #00b074 !important;
        color: #ffffff;
    }

    .score-box {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #06111a;
        color: #38bdf8;
        width: 30px;
        height: 30px;
        border-radius: 6px;
        font-weight: 800;
        border: 1px solid #133043;
        font-size: 13px;
    }

    .badge-rank-1 {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: #f59e0b;
        color: #000;
        font-weight: 800;
        font-size: 12px;
    }

    .badge-rank-2 {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: #94a3b8;
        color: #000;
        font-weight: 800;
        font-size: 12px;
    }

    .badge-rank-other {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: #1e293b;
        color: #94a3b8;
        font-weight: 700;
        font-size: 12px;
    }

    .badge-poin-box {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #00b074;
        color: #ffffff;
        font-weight: 800;
        padding: 4px 10px;
        border-radius: 6px;
        font-size: 12px;
    }

    .form-control-dark {
        background-color: #06111a !important;
        border: 1px solid #133043 !important;
        color: #f8fafc !important;
        border-radius: 6px;
        text-align: center;
        font-weight: 700;
        font-size: 12px;
        width: 45px;
        padding: 4px;
    }

    .form-control-dark:focus {
        border-color: #00b074 !important;
        box-shadow: 0 0 0 0.25rem rgba(0, 176, 116, 0.25) !important;
    }

    .btn-simpan-cyber {
        background: #00b074;
        border: none;
        color: #ffffff;
        font-weight: 700;
        border-radius: 6px;
        padding: 5px 10px;
        font-size: 12px;
        white-space: nowrap;
    }

    .btn-simpan-cyber:hover {
        background: #009663;
        color: #ffffff;
    }

    .btn-greentech-warning {
        background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
        border: none;
        color: #ffffff;
        font-weight: 700;
        border-radius: 8px;
    }

    .btn-greentech-warning:hover {
        background: linear-gradient(135deg, #d97706 100%, #b45309 100%);
        color: #ffffff;
    }

    /* Penyesuaian khusus layar mobile */
    @media (max-width: 768px) {
        .container-fluid {
            padding-left: 10px !important;
            padding-right: 10px !important;
        }
        h2.fw-bold {
            font-size: 1.25rem;
        }
        p.text-secondary {
            font-size: 0.85rem;
        }
        .group-header {
            font-size: 14px;
            padding: 10px 14px;
        }
        .card-body {
            padding: 12px !important;
        }
    }
</style>

<div class="container-fluid py-4 px-3 px-md-4">

    <!-- HEADER PAGE -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
        <div>
            <h2 class="fw-bold mb-1 text-white d-flex align-items-center gap-2">
                <i class="fas fa-layer-group text-success"></i> Sumo Basic - Group Stage
            </h2>
            <p class="text-secondary mb-0">
                Sistem pertandingan Babak Grup (Group A, B, C, D) • GreenTech & AI Edition
            </p>
        </div>
    </div>

    <!-- ================= GROUP STAGE (A, B, C, D, DST) ================= -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h4 class="fw-bold text-success m-0 fs-5"><i class="fas fa-users me-2"></i> Daftar Grup & Pertandingan</h4>
        <div class="text-success small fw-semibold">
            <i class="fas fa-wand-magic-sparkles me-1"></i> Bagan grup diperbarui otomatis saat peserta ditambahkan.
        </div>
    </div>

    <?php if (empty($groups)): ?>
        <div class="alert alert-dark border-secondary p-4 text-center text-secondary mb-5">
            <i class="fas fa-info-circle fa-2x mb-2 text-info"></i><br>
            Belum ada pertandingan grup untuk <strong>Sumo Basic</strong>. Silakan klik tombol <strong>Generate Ulang Group</strong> di atas.
        </div>
    <?php endif; ?>

    <?php foreach ($groups as $group => $matches): ?>
        <div class="card group-card mb-4">
            <div class="group-header d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center gap-2 text-truncate">
                    <i class="fas fa-users"></i> GROUP <?= htmlspecialchars($group, ENT_QUOTES, 'UTF-8') ?>
                </div>
                <span class="badge-matches flex-shrink-0">
                    <?= count($matches) ?> Match
                </span>
            </div>

            <div class="card-body p-3 p-md-4">
                <div class="table-responsive mb-4">
                    <table class="table table-cyber align-middle mb-0 text-center">
                        <thead>
                            <tr>
                                <th width="50">NO</th>
                                <th class="text-start">PESERTA 1</th>
                                <th width="120">SCORE</th>
                                <th class="text-start">PESERTA 2</th>
                                <th width="120">STATUS</th>
                                <th width="240">INPUT HASIL</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; foreach ($matches as $m): ?>
                                <tr>
                                    <td class="fw-bold text-white"><?= $no++ ?></td>
                                    
                                    <td class="text-start">
                                        <div class="fw-bold text-white text-truncate" style="max-width: 160px;">
                                            <?= htmlspecialchars($m['team1'] ?? 'TBD', ENT_QUOTES, 'UTF-8') ?>
                                            <?= participantEditAction((int) $m['team1_id'], 'sumo_basic', 'sumobasic_group') ?>
                                        </div>
                                        <?php if (!empty($m['sekolah1'])): ?>
                                            <div class="small text-secondary text-truncate" style="max-width: 160px;"><?= htmlspecialchars($m['sekolah1'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <div class="d-flex justify-content-center align-items-center gap-1">
                                            <span class="score-box"><?= (int)$m['score1'] ?></span>
                                            <span class="score-box"><?= (int)$m['score2'] ?></span>
                                        </div>
                                    </td>

                                    <td class="text-start">
                                        <div class="fw-bold text-white text-truncate" style="max-width: 160px;">
                                            <?= htmlspecialchars($m['team2'] ?? 'TBD', ENT_QUOTES, 'UTF-8') ?>
                                            <?= participantEditAction((int) $m['team2_id'], 'sumo_basic', 'sumobasic_group') ?>
                                        </div>
                                        <?php if (!empty($m['sekolah2'])): ?>
                                            <div class="small text-secondary text-truncate" style="max-width: 160px;"><?= htmlspecialchars($m['sekolah2'], ENT_QUOTES, 'UTF-8') ?></div>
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
                                        <form action="update.php" method="post" class="d-flex justify-content-center align-items-center gap-1">
                                            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                                            <input type="hidden" name="kategori" value="<?= htmlspecialchars($kategori, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="return_page" value="sumobasic_group.php">
                                            <input type="hidden" name="match_source" value="group">

                                            <input type="time" name="waktu_mulai" class="form-control form-control-sm form-control-dark" value="<?= htmlspecialchars($m['waktu_mulai'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-label="Waktu mulai pertandingan">
                                            <?php if ($canScore): ?>
                                                <input type="number" name="score1" class="form-control form-control-sm form-control-dark" value="<?= (int)$m['score1'] ?>" min="0" required>
                                                <span class="text-secondary small fw-bold">VS</span>
                                                <input type="number" name="score2" class="form-control form-control-sm form-control-dark" value="<?= (int)$m['score2'] ?>" min="0" required>
                                                
                                                <button type="submit" class="btn btn-simpan-cyber btn-sm d-flex align-items-center gap-1" title="Simpan skor">
                                                    <i class="fas fa-save"></i> <span class="d-none d-sm-inline">Simpan</span>
                                                </button>
                                                <?php if (($m['status'] ?? 'Belum') !== 'Selesai'): ?>
                                                    <button type="submit" name="finish_match" value="1" class="btn btn-outline-success btn-sm" title="Selesaikan pertandingan" aria-label="Selesaikan pertandingan" onclick="return confirm('Selesaikan pertandingan ini dengan skor yang tertera?')">
                                                        <i class="fas fa-flag-checkered"></i>
                                                    </button>
                                                <?php endif; ?>
                                                <?php if (($m['status'] ?? 'Belum') !== 'Selesai'): ?>
                                                    <button type="submit" name="set_live" value="1" class="btn <?= (($m['status'] ?? '') === 'Berlangsung') ? 'btn-warning' : 'btn-outline-warning' ?> btn-sm" title="Tandai Sedang Berlangsung">
                                                        <i class="fas fa-play"></i>
                                                    </button>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <button type="submit" name="save_schedule" value="1" class="btn btn-outline-info btn-sm" title="Simpan waktu">
                                                <i class="fas fa-clock"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- KLASEMEN GRUP -->
                <?php
                $stmtKlasemen = $conn->prepare("
                    SELECT 
                        sb.id,
                        sb.nama_peserta,
                        sb.sekolah,
                        SUM(CASE WHEN gm.status = 'Selesai' AND gm.winner_id = sb.id THEN 3 ELSE 0 END) AS poin,
                        SUM(CASE WHEN gm.status = 'Selesai' AND (gm.team1_id = sb.id OR gm.team2_id = sb.id) THEN 1 ELSE 0 END) AS main,
                        SUM(CASE WHEN gm.status = 'Selesai' AND gm.winner_id = sb.id THEN 1 ELSE 0 END) AS menang,
                        SUM(CASE WHEN (gm.team1_id = sb.id OR gm.team2_id = sb.id) AND gm.status = 'Selesai' AND (gm.winner_id IS NULL OR gm.winner_id <> sb.id) THEN 1 ELSE 0 END) AS kalah,
                        SUM(CASE WHEN gm.status = 'Selesai' AND gm.team1_id = sb.id THEN gm.score1 WHEN gm.status = 'Selesai' AND gm.team2_id = sb.id THEN gm.score2 ELSE 0 END) AS score_masuk,
                        SUM(CASE WHEN gm.status = 'Selesai' AND gm.team1_id = sb.id THEN gm.score2 WHEN gm.status = 'Selesai' AND gm.team2_id = sb.id THEN gm.score1 ELSE 0 END) AS score_kemasukan
                    FROM sumo_basic sb
                    LEFT JOIN group_matches gm 
                        ON (gm.team1_id = sb.id OR gm.team2_id = sb.id)
                        AND gm.kategori = ?
                        AND gm.group_name = ?
                    GROUP BY sb.id, sb.nama_peserta, sb.sekolah
                    HAVING main > 0
                    ORDER BY 
                        poin DESC, 
                        menang DESC, 
                        (score_masuk - score_kemasukan) DESC,
                        sb.nama_peserta ASC
                ");

                if ($stmtKlasemen) {
                    $stmtKlasemen->bind_param('ss', $kategori, $group);
                    $stmtKlasemen->execute();
                    $klasemen = $stmtKlasemen->get_result();
                } else {
                    $klasemen = false;
                }
                ?>

                <h5 class="fw-bold text-white mt-4 mb-3 d-flex align-items-center gap-2 fs-6">
                    <i class="fas fa-chart-bar text-warning"></i> Klasemen Group <?= htmlspecialchars($group, ENT_QUOTES, 'UTF-8') ?>
                </h5>

                <div class="table-responsive">
                    <table class="table table-cyber table-klasemen align-middle mb-0 text-center">
                        <thead>
                            <tr>
                                <th width="70">Peringkat</th>
                                <th class="text-start">Peserta</th>
                                <th width="60">Main</th>
                                <th width="70">Menang</th>
                                <th width="60">Kalah</th>
                                <th width="90">Score</th>
                                <th width="70">Selisih</th>
                                <th width="70">Poin</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($klasemen && $klasemen->num_rows > 0): ?>
                                <?php $rank = 1; while ($k = $klasemen->fetch_assoc()): ?>
                                    <?php 
                                        $selisih = (int)$k['score_masuk'] - (int)$k['score_kemasukan'];
                                        $badgeClass = ($rank == 1) ? 'badge-rank-1' : (($rank == 2) ? 'badge-rank-2' : 'badge-rank-other');
                                    ?>
                                    <tr>
                                        <td>
                                            <span class="<?= $badgeClass ?>"><?= $rank ?></span>
                                        </td>
                                        <td class="text-start">
                                            <div class="fw-bold text-white text-truncate" style="max-width: 180px;"><?= htmlspecialchars($k['nama_peserta'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php if (!empty($k['sekolah'])): ?>
                                                <div class="small text-secondary text-truncate" style="max-width: 180px;"><?= htmlspecialchars($k['sekolah'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="fw-bold"><?= (int)$k['main'] ?></td>
                                        <td class="fw-bold text-success"><?= (int)$k['menang'] ?></td>
                                        <td class="fw-bold text-danger"><?= (int)$k['kalah'] ?></td>
                                        <td class="fw-bold text-white"><?= (int)$k['score_masuk'] ?> - <?= (int)$k['score_kemasukan'] ?></td>
                                        <td class="fw-bold"><?= $selisih ?></td>
                                        <td>
                                            <span class="badge-poin-box"><?= (int)$k['poin'] ?></span>
                                        </td>
                                    </tr>
                                    <?php $rank++; ?>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center text-secondary py-3">Belum ada data klasemen.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($stmtKlasemen) { $stmtKlasemen->close(); } ?>
            </div>
        </div>
    <?php endforeach; ?>

</div>

<?php
include __DIR__ . '/../includes/footer.php';
?>