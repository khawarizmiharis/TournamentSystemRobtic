<?php
// ============================================================
// BRACKET / GROUP_VIEW.PHP - HALAMAN GROUP STAGE DINAMIS
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/match_schedule.php';
require_once __DIR__ . '/helper.php';

$slug = trim($_GET['slug'] ?? '');
$config = $slug !== '' ? getKategoriConfig($slug, $conn) : null;

if (!$config) {
    http_response_code(404);
    die('Kategori bagan tidak ditemukan.');
}

$kategori     = (string) ($config['bracket_key'] ?? $config['nama']);
$catName      = (string) $config['nama'];
$tablePeserta = (string) $config['table'];
$mode         = (string) $config['mode'];

ensureBracketParticipantTable($conn, $tablePeserta, $kategori);
startDueScheduledBracketMatches($conn);

// ============================================================
// AKSI POST LOKAL: TAMBAH PESERTA / GENERATE GROUP / HAPUS PESERTA
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $localAction = $_POST['local_action'] ?? '';

    if ($localAction === 'add_participant') {
        $namaPeserta = trim($_POST['nama_peserta'] ?? '');
        $sekolah     = trim($_POST['sekolah'] ?? '');
        if ($namaPeserta !== '') {
            $conn->begin_transaction();
            try {
                assertBracketCanBeRegenerated($conn, $config);
                $stmtAdd = $conn->prepare("INSERT INTO `{$tablePeserta}` (nama_peserta, sekolah, kategori) VALUES (?, ?, ?)");
                $stmtAdd->bind_param("sss", $namaPeserta, $sekolah, $kategori);
                if (!$stmtAdd->execute()) {
                    throw new RuntimeException('Gagal menambahkan peserta: ' . $stmtAdd->error);
                }
                $stmtAdd->close();
                generateAutomaticCategoryBracket($conn, $config);
                $conn->commit();
            } catch (Throwable $e) {
                $conn->rollback();
                throw $e;
            }
        }
        header("Location: group_view.php?slug=" . urlencode($slug) . "&status=participant_added");
        exit;
    }

    if ($localAction === 'delete_participant') {
        $pid = (int) ($_POST['participant_id'] ?? 0);
        if ($pid > 0) {
            $conn->begin_transaction();
            try {
                assertBracketCanBeRegenerated($conn, $config);
                $stmtDel = $conn->prepare("DELETE FROM `{$tablePeserta}` WHERE id = ?");
                $stmtDel->bind_param("i", $pid);
                if (!$stmtDel->execute()) {
                    throw new RuntimeException('Gagal menghapus peserta: ' . $stmtDel->error);
                }
                $stmtDel->close();
                generateAutomaticCategoryBracket($conn, $config);
                $conn->commit();
            } catch (Throwable $e) {
                $conn->rollback();
                throw $e;
            }
        }
        header("Location: group_view.php?slug=" . urlencode($slug) . "&status=participant_deleted");
        exit;
    }

    if ($localAction === 'generate_groups') {
        $conn->begin_transaction();
        try {
            generateAutomaticCategoryBracket($conn, $config);
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }

        header("Location: group_view.php?slug=" . urlencode($slug) . "&status=group_generated");
        exit;
    }

    if ($localAction === 'confirm_bracket') {
        if (confirmBracketPhase($conn, $config, 'group')) {
            header("Location: group_view.php?slug=" . urlencode($slug) . "&status=bracket_confirmed");
        } else {
            header("Location: group_view.php?slug=" . urlencode($slug) . "&status=confirmation_stale");
        }
        exit;
    }
}

$title = $catName . " - Group Stage";
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';

$pesertaList = getPeserta($conn, $tablePeserta);
$bracketState = getBracketPhaseState($conn, $config, 'group');

// Ambil match group
$matchesByGroup = [];
$hasScheduleTable = isBaseTableExists($conn, 'match_schedule_times');
$sqlMatches = $hasScheduleTable
    ? "SELECT gm.*, t1.nama_peserta AS team1, t1.sekolah AS sekolah1, t2.nama_peserta AS team2, t2.sekolah AS sekolah2, TIME_FORMAT(mt.waktu_mulai, '%H:%i') AS waktu_mulai
       FROM group_matches gm
       LEFT JOIN `{$tablePeserta}` t1 ON t1.id = gm.team1_id
       LEFT JOIN `{$tablePeserta}` t2 ON t2.id = gm.team2_id
       LEFT JOIN match_schedule_times mt ON mt.source = 'group' AND mt.category_key = gm.kategori AND mt.match_id = gm.id
       WHERE gm.kategori = ?
       ORDER BY gm.group_name ASC, gm.id ASC"
    : "SELECT gm.*, t1.nama_peserta AS team1, t1.sekolah AS sekolah1, t2.nama_peserta AS team2, t2.sekolah AS sekolah2, '' AS waktu_mulai
       FROM group_matches gm
       LEFT JOIN `{$tablePeserta}` t1 ON t1.id = gm.team1_id
       LEFT JOIN `{$tablePeserta}` t2 ON t2.id = gm.team2_id
       WHERE gm.kategori = ?
       ORDER BY gm.group_name ASC, gm.id ASC";

if (isBaseTableExists($conn, 'group_matches')) {
    $stmtM = $conn->prepare($sqlMatches);
    $stmtM->bind_param("s", $kategori);
    $stmtM->execute();
    $resM = $stmtM->get_result();
    while ($r = $resM->fetch_assoc()) {
        $matchesByGroup[$r['group_name'] ?: 'A'][] = $r;
    }
    $stmtM->close();
}

$groupMatchTotal = 0;
$groupMatchFinished = 0;
$groupMatchLive = 0;
foreach ($matchesByGroup as $groupMatches) {
    foreach ($groupMatches as $groupMatch) {
        $groupMatchTotal++;
        if (($groupMatch['status'] ?? '') === 'Selesai') {
            $groupMatchFinished++;
        } elseif (($groupMatch['status'] ?? '') === 'Berlangsung') {
            $groupMatchLive++;
        }
    }
}
$bracketLocked = bracketPhaseHasStarted($conn, 'group_matches', $kategori)
    || ($mode === 'group_knockout' && bracketPhaseHasStarted($conn, 'knockout_matches', $kategori));

function getDynamicGroupStanding(array $groupMatches): array
{
    $standings = [];
    foreach ($groupMatches as $m) {
        $t1 = (int) $m['team1_id'];
        $t2 = (int) $m['team2_id'];
        foreach ([['id' => $t1, 'name' => $m['team1'] ?? 'TBD'], ['id' => $t2, 'name' => $m['team2'] ?? 'TBD']] as $team) {
            if ($team['id'] > 0 && !isset($standings[$team['id']])) {
                $standings[$team['id']] = ['nama' => $team['name'], 'main' => 0, 'menang' => 0, 'kalah' => 0, 'selisih' => 0, 'poin' => 0];
            }
        }
        if (($m['status'] ?? '') !== 'Selesai' || $t1 <= 0 || $t2 <= 0) {
            continue;
        }
        $s1 = (int) $m['score1'];
        $s2 = (int) $m['score2'];
        $standings[$t1]['main']++;
        $standings[$t2]['main']++;
        $standings[$t1]['selisih'] += ($s1 - $s2);
        $standings[$t2]['selisih'] += ($s2 - $s1);
        if ($s1 > $s2) {
            $standings[$t1]['menang']++;
            $standings[$t1]['poin'] += 3;
            $standings[$t2]['kalah']++;
        } elseif ($s2 > $s1) {
            $standings[$t2]['menang']++;
            $standings[$t2]['poin'] += 3;
            $standings[$t1]['kalah']++;
        } else {
            $standings[$t1]['poin'] += 1;
            $standings[$t2]['poin'] += 1;
        }
    }
    usort($standings, fn($a, $b) => ($b['poin'] <=> $a['poin']) ?: ($b['selisih'] <=> $a['selisih']));
    return $standings;
}
?>

<style>
.bracket-page {
    --bracket-navy: #061a33;
    --bracket-blue: #0b4f8a;
    --bracket-blue-bright: #1677c8;
    --bracket-gold: #d9a441;
    --bracket-bg: #f4f7fb;
    --bracket-border: #dfe6ef;
    color: #142033;
}
body { background: #f4f7fb; color: #142033; }
.bracket-page .form-control,
.bracket-page .form-select {
    background-color: #fff;
    color: #142033;
    border-color: #cdd7e3;
}
.bracket-page .form-control:focus,
.bracket-page .form-select:focus {
    background-color: #fff;
    color: #142033;
    border-color: #1677c8;
    box-shadow: 0 0 0 .2rem rgba(22,119,200,.14);
}
.bracket-page .form-control:disabled,
.bracket-page .form-select:disabled { background-color: #f1f4f8; color: #778499; }
.bracket-page .table {
    --bs-table-bg: #fff;
    --bs-table-color: #142033;
    --bs-table-border-color: #e6edf5;
    --bs-table-striped-bg: #f8fafc;
    --bs-table-striped-color: #142033;
}
.bracket-page .dyn-hero {
    background: linear-gradient(135deg, var(--bracket-navy), var(--bracket-blue));
    color: #fff;
    border-radius: 20px;
    padding: clamp(22px, 3vw, 34px);
    margin-bottom: 24px;
    box-shadow: 0 14px 36px rgba(6,26,51,.14);
}
.bracket-page .dyn-hero h2 { font-size: clamp(1.45rem, 3vw, 2rem); }
.bracket-page .dyn-card {
    background: #fff;
    border: 1px solid var(--bracket-border);
    border-radius: 18px;
    box-shadow: 0 8px 24px rgba(6,26,51,.06);
    overflow: hidden;
}
.bracket-page .dyn-card .card-header {
    background: linear-gradient(180deg, #fff, #f8fafc);
    border-bottom: 1px solid var(--bracket-border);
    font-weight: 700;
    padding: 15px 20px;
}
.bracket-summary {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 22px;
}
.bracket-summary-item {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
    background: #fff;
    border: 1px solid var(--bracket-border);
    border-radius: 15px;
    padding: 15px 17px;
    box-shadow: 0 5px 16px rgba(6,26,51,.04);
}
.bracket-summary-icon {
    width: 40px;
    height: 40px;
    display: grid;
    place-items: center;
    flex: 0 0 auto;
    border-radius: 12px;
    background: #eaf3fb;
    color: var(--bracket-blue-bright);
}
.bracket-summary-value { display: block; color: var(--bracket-navy); font-size: 1.2rem; font-weight: 800; line-height: 1.1; }
.bracket-summary-label { color: #6b778c; font-size: .78rem; }
.bracket-lock-note {
    color: #7a5a14;
    background: #fff7e2;
    border: 1px solid #f1dfad;
    border-radius: 10px;
    padding: 10px 12px;
    font-size: .82rem;
}
.group-grid { align-items: stretch; }
.group-panel { height: 100%; }
.group-panel .card-header { display: flex; justify-content: space-between; align-items: center; gap: 10px; }
.group-heading { display: flex; align-items: center; gap: 11px; }
.group-letter {
    width: 38px;
    height: 38px;
    display: grid;
    place-items: center;
    border-radius: 12px;
    color: #fff;
    background: linear-gradient(135deg, var(--bracket-blue-bright), var(--bracket-blue));
    font-size: 1rem;
    font-weight: 800;
}
.group-body-grid { display: grid; grid-template-columns: minmax(0, 1.3fr) minmax(245px, .9fr); gap: 20px; padding: 18px; }
.bracket-subheading {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 0 12px;
    color: #27364a;
    font-size: .9rem;
    font-weight: 750;
}
.group-match-list { display: grid; gap: 10px; }
.group-match {
    border: 1px solid #e5ebf2;
    border-radius: 13px;
    background: #fff;
    padding: 13px;
    transition: border-color .18s ease, box-shadow .18s ease;
}
.group-match:hover { border-color: #b7cde2; box-shadow: 0 5px 16px rgba(6,26,51,.05); }
.group-match-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 10px; }
.group-match-teams { display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr); align-items: center; gap: 10px; }
.group-team-name { overflow-wrap: anywhere; color: #26364a; font-size: .86rem; font-weight: 700; }
.group-team-name:last-child { text-align: right; }
.group-match-score { min-width: 58px; color: var(--bracket-navy); text-align: center; font-size: 1rem; font-weight: 850; }
.group-match-time { margin-top: 8px; color: #718096; font-size: .77rem; }
.match-edit { border-top: 1px solid #edf1f5; margin-top: 11px; padding-top: 9px; }
.match-edit summary { width: fit-content; color: var(--bracket-blue); cursor: pointer; font-size: .79rem; font-weight: 700; }
.match-edit[open] summary { margin-bottom: 11px; }
.match-edit-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.match-edit-grid label { color: #68778b; font-size: .72rem; font-weight: 700; }
.match-edit-grid .score-fields { display: flex; align-items: center; gap: 7px; }
.group-standings { min-width: 0; border-left: 1px solid #edf1f5; padding-left: 18px; }
.group-standings table { font-size: .8rem; }
.group-standings th { color: #718096; font-size: .69rem; text-transform: uppercase; letter-spacing: .04em; white-space: nowrap; }
.group-standings .standing-leader td { background: #f0f8f3; }
.standing-rank { display: inline-grid; place-items: center; width: 23px; height: 23px; border-radius: 7px; background: #edf2f7; color: #536176; font-size: .72rem; font-weight: 800; }
.standing-leader .standing-rank { background: #d8f0e2; color: #08734a; }
@media (max-width: 991.98px) {
    .group-body-grid { grid-template-columns: 1fr; }
    .group-standings { border-left: 0; border-top: 1px solid #edf1f5; padding: 17px 0 0; }
}
@media (max-width: 575.98px) {
    .bracket-summary { grid-template-columns: 1fr; gap: 8px; }
    .bracket-summary-item { padding: 11px 13px; }
    .bracket-summary-icon { width: 36px; height: 36px; }
    .bracket-page .dyn-hero { border-radius: 15px; }
    .bracket-page .dyn-card .card-header { padding: 13px 15px; }
    .group-body-grid { padding: 14px; }
    .group-match { padding: 11px; }
    .match-edit-grid { grid-template-columns: 1fr; }
}
</style>

<div class="container-fluid px-3 px-md-4 py-4 bracket-page bracket-page--group"
     data-category-name="<?= htmlspecialchars($catName, ENT_QUOTES, 'UTF-8') ?>"
     data-bracket-source="group">
    <div class="dyn-hero d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
        <div>
            <div class="small text-uppercase fw-bold" style="color: #f3d58a; letter-spacing: 1px;">
                <i class="fa-solid fa-object-group me-1"></i> Sistem Group Stage
            </div>
            <h2 class="fw-bold mb-1"><?= htmlspecialchars($catName, ENT_QUOTES, 'UTF-8') ?></h2>
            <p class="mb-0 text-white-50 small">Pantau jadwal dan klasemen setiap grup. Pertandingan akan dimulai otomatis saat waktunya tiba ketika halaman bagan atau live score aktif.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="index.php" class="btn btn-outline-light btn-sm px-3 py-2">
                <i class="fa-solid fa-arrow-left me-1"></i> Kembali ke Bagan
            </a>
            <?php if ($mode === 'group_knockout'): ?>
                <a href="knockout_view.php?slug=<?= urlencode($slug) ?>" class="btn btn-warning btn-sm px-3 py-2 fw-bold">
                    <i class="fa-solid fa-sitemap me-1"></i> Lihat Knockout
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($_GET['status'])): ?>
        <?php
            $st = $_GET['status'];
            $alertMap = [
                'score_saved'         => ['success', 'Skor berhasil disimpan. Pertandingan tetap berstatus Berlangsung.'],
                'match_finished'      => ['success', 'Pertandingan telah diselesaikan dan hasil akhir disimpan.'],
                'draw'                => ['warning', 'Pertandingan Sumo tidak dapat diselesaikan dengan skor seri.'],
                'updated'             => ['success', 'Hasil pertandingan berhasil diperbarui.'],
                'live_updated'        => ['warning', 'Status pertandingan diubah menjadi Sedang Berlangsung & tampil di Live Score!'],
                'schedule_updated'    => ['success', 'Waktu mulai pertandingan berhasil disimpan.'],
                'group_generated'     => ['success', 'Bagan grup berhasil diacak ulang.'],
                'participant_added'   => ['success', 'Peserta berhasil ditambahkan dan bagan diperbarui otomatis.'],
                'participant_deleted' => ['success', 'Peserta dihapus dan bagan diperbarui otomatis.'],
                'bracket_confirmed'   => ['success', 'Bagan grup telah dikonfirmasi dan siap dimulai.'],
                'confirmation_stale'  => ['warning', 'Bagan berubah. Periksa kembali lalu konfirmasi ulang.'],
                'bracket_locked'      => ['danger', 'Bagan tidak dapat diubah karena pertandingan sudah dimulai.'],
                'bracket_unconfirmed' => ['danger', 'Konfirmasi bagan grup sebelum pertandingan dimulai.'],
                'need_participants'   => ['danger',  'Minimal dibutuhkan 2 peserta untuk membuat bagan group.'],
                'invalid_time'        => ['danger',  'Format waktu tidak valid; gunakan HH:MM.'],
            ];
            if (isset($alertMap[$st])):
        ?>
            <div class="alert alert-<?= $alertMap[$st][0] ?> alert-dismissible fade show shadow-sm">
                <?= htmlspecialchars($alertMap[$st][1], ENT_QUOTES, 'UTF-8') ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <div class="bracket-summary" aria-label="Ringkasan bagan grup">
        <div class="bracket-summary-item">
            <span class="bracket-summary-icon"><i class="fa-solid fa-users"></i></span>
            <span><span class="bracket-summary-value"><?= count($pesertaList) ?></span><span class="bracket-summary-label">Peserta terdaftar</span></span>
        </div>
        <div class="bracket-summary-item">
            <span class="bracket-summary-icon"><i class="fa-solid fa-layer-group"></i></span>
            <span><span class="bracket-summary-value"><?= count($matchesByGroup) ?></span><span class="bracket-summary-label">Grup aktif</span></span>
        </div>
        <div class="bracket-summary-item">
            <span class="bracket-summary-icon"><i class="fa-solid fa-flag-checkered"></i></span>
            <span><span class="bracket-summary-value"><?= $groupMatchFinished ?> / <?= $groupMatchTotal ?></span><span class="bracket-summary-label">Pertandingan selesai</span></span>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <!-- Kelola Peserta -->
        <div class="col-lg-5">
            <div class="card dyn-card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="fa-solid fa-users text-primary me-2"></i>Peserta (<?= count($pesertaList) ?>)</span>
                </div>
                <div class="card-body">
                    <form method="POST" class="row g-2 mb-3">
                        <input type="hidden" name="local_action" value="add_participant">
                        <div class="col-sm-5">
                            <input type="text" name="nama_peserta" class="form-control form-control-sm" placeholder="Nama tim / peserta" aria-label="Nama tim atau peserta" required <?= $bracketLocked ? 'disabled' : '' ?>>
                        </div>
                        <div class="col-sm-5">
                            <input type="text" name="sekolah" class="form-control form-control-sm" placeholder="Sekolah / Instansi" aria-label="Sekolah atau instansi" <?= $bracketLocked ? 'disabled' : '' ?>>
                        </div>
                        <div class="col-sm-2 d-grid">
                            <button type="submit" class="btn btn-primary btn-sm" aria-label="Tambah peserta" <?= $bracketLocked ? 'disabled' : '' ?>><i class="fa-solid fa-plus me-1"></i><span class="d-sm-none">Tambah peserta</span></button>
                        </div>
                    </form>
                    <?php if ($bracketLocked): ?>
                        <div class="bracket-lock-note mb-3"><i class="fa-solid fa-lock me-1"></i> Peserta terkunci karena pertandingan sudah dimulai.</div>
                    <?php endif; ?>

                    <?php if (empty($pesertaList)): ?>
                        <p class="text-muted small mb-0">Belum ada peserta pada kategori ini.</p>
                    <?php else: ?>
                        <div class="table-responsive" style="max-height: 220px;">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                    <tr><th>Nama</th><th>Sekolah</th><th width="50"></th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pesertaList as $p): ?>
                                        <tr>
                                            <td class="fw-semibold small"><?= htmlspecialchars($p['nama_peserta'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="text-muted small"><?= htmlspecialchars($p['sekolah'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="text-end">
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Hapus peserta ini?');">
                                                    <input type="hidden" name="local_action" value="delete_participant">
                                                    <input type="hidden" name="participant_id" value="<?= (int) $p['id'] ?>">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" aria-label="Hapus <?= htmlspecialchars($p['nama_peserta'], ENT_QUOTES, 'UTF-8') ?>" <?= $bracketLocked ? 'disabled' : '' ?>><i class="fa-solid fa-trash fa-xs"></i></button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Status Bagan -->
        <div class="col-lg-7">
            <div class="card dyn-card h-100">
                <div class="card-header">
                    <i class="fa-solid fa-wand-magic-sparkles text-warning me-2"></i>Status Bagan Otomatis
                </div>
                <div class="card-body d-flex flex-column justify-content-between">
                    <p class="text-muted small mb-3">Peserta diacak dan dibagi otomatis. Perubahan peserta sebelum laga dimulai akan memperbarui bagan; status laga berubah otomatis sesuai waktu jadwal saat halaman sistem aktif.</p>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <?php if ($bracketState['has_state']): ?>
                            <span class="badge <?= $bracketState['confirmed'] ? 'bg-success' : 'bg-warning text-dark' ?>">
                                <i class="fa-solid <?= $bracketState['confirmed'] ? 'fa-circle-check' : 'fa-eye' ?> me-1"></i>
                                <?= $bracketState['confirmed'] ? 'Bagan dikonfirmasi' : 'Draf — perlu diperiksa' ?>
                            </span>
                            <?php if (!$bracketState['confirmed'] && !empty($matchesByGroup)): ?>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="local_action" value="confirm_bracket">
                                    <button type="submit" class="btn btn-success btn-sm">
                                        <i class="fa-solid fa-check me-1"></i> Periksa &amp; Konfirmasi Bagan
                                    </button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="text-muted small">Bagan akan dibuat otomatis setelah minimal 2 peserta terdaftar.</span>
                        <?php endif; ?>
                        <?php if (!empty($matchesByGroup)): ?>
                            <form method="POST" class="d-inline" onsubmit="return confirm('Acak ulang bagan grup? Tindakan ini hanya tersedia sebelum pertandingan dimulai.');">
                                <input type="hidden" name="local_action" value="generate_groups">
                                <button type="submit" class="btn btn-outline-primary btn-sm" <?= $bracketLocked ? 'disabled' : '' ?>>
                                    <i class="fa-solid fa-shuffle me-1"></i> Acak Ulang
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Daftar Group & Match -->
    <?php if (empty($matchesByGroup)): ?>
        <div class="card dyn-card p-5 text-center">
            <i class="fa-solid fa-table-cells-large fa-2x text-muted mb-2"></i>
            <p class="text-muted mb-0">Belum ada jadwal pertandingan grup. Bagan akan dibuat otomatis setelah minimal 2 peserta ditambahkan.</p>
        </div>
    <?php else: ?>
        <div class="row g-4 group-grid">
        <?php foreach ($matchesByGroup as $gName => $gMatches): ?>
            <?php
                $finishedInGroup = count(array_filter($gMatches, static fn($match) => ($match['status'] ?? '') === 'Selesai'));
                $standings = getDynamicGroupStanding($gMatches);
            ?>
            <div class="col-12">
                <section class="card dyn-card group-panel" aria-label="Group <?= htmlspecialchars($gName, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="card-header">
                        <div class="group-heading">
                            <span class="group-letter"><?= htmlspecialchars($gName, ENT_QUOTES, 'UTF-8') ?></span>
                            <span><span class="d-block">Group <?= htmlspecialchars($gName, ENT_QUOTES, 'UTF-8') ?></span><small class="text-muted fw-normal"><?= count($gMatches) ?> pertandingan</small></span>
                        </div>
                        <span class="badge rounded-pill bg-success-subtle text-success-emphasis"><?= $finishedInGroup ?> / <?= count($gMatches) ?> selesai</span>
                    </div>
                    <div class="group-body-grid">
                        <div>
                            <h3 class="bracket-subheading"><i class="fa-solid fa-calendar-days text-primary"></i> Jadwal pertandingan</h3>
                            <div class="group-match-list">
                                <?php foreach ($gMatches as $matchIndex => $m):
                                    $s1 = (int) $m['score1'];
                                    $s2 = (int) $m['score2'];
                                    $matchStatus = (string) ($m['status'] ?? 'Belum');
                                    $winnerLabel = '';
                                    if ($matchStatus === 'Selesai') {
                                        $winnerLabel = $s1 > $s2 ? ($m['team1'] ?? 'Tim 1') : ($s2 > $s1 ? ($m['team2'] ?? 'Tim 2') : 'Seri');
                                    }
                                ?>
                                    <article class="group-match" data-match-id="<?= (int) $m['id'] ?>" data-match-status="<?= htmlspecialchars($matchStatus, ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="group-match-top">
                                            <span class="small fw-bold text-muted">Pertandingan <?= $matchIndex + 1 ?></span>
                                            <?= renderMatchStatusBadge($matchStatus, $winnerLabel) ?>
                                        </div>
                                        <div class="group-match-teams">
                                            <span class="group-team-name"><?= htmlspecialchars($m['team1'] ?? 'Peserta belum ditentukan', ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="group-match-score"><?= $s1 ?> : <?= $s2 ?></span>
                                            <span class="group-team-name"><?= htmlspecialchars($m['team2'] ?? 'Peserta belum ditentukan', ENT_QUOTES, 'UTF-8') ?></span>
                                        </div>
                                        <?php if (!empty($m['waktu_mulai'])): ?>
                                            <div class="group-match-time"><i class="fa-regular fa-clock me-1"></i><?= htmlspecialchars($m['waktu_mulai'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <?php endif; ?>
                                        <details class="match-edit" <?= $matchStatus === 'Berlangsung' ? 'open' : '' ?>>
                                            <summary>Atur skor &amp; jadwal</summary>
                                            <form action="update.php" method="POST">
                                                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                                <input type="hidden" name="kategori" value="<?= htmlspecialchars($kategori, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="group_name" value="<?= htmlspecialchars($gName, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="return_page" value="group_view.php">
                                                <input type="hidden" name="slug" value="<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="match_source" value="group">
                                                <div class="match-edit-grid">
                                                    <label>Waktu mulai<input type="time" class="form-control form-control-sm mt-1" name="waktu_mulai" value="<?= htmlspecialchars($m['waktu_mulai'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></label>
                                                    <div>
                                                        <label>Skor pertandingan</label>
                                                        <div class="score-fields mt-1">
                                                            <input type="number" class="form-control form-control-sm text-center" name="score1" aria-label="Skor <?= htmlspecialchars($m['team1'] ?? 'peserta pertama', ENT_QUOTES, 'UTF-8') ?>" value="<?= $s1 ?>" min="0" required>
                                                            <span class="fw-bold text-muted">:</span>
                                                            <input type="number" class="form-control form-control-sm text-center" name="score2" aria-label="Skor <?= htmlspecialchars($m['team2'] ?? 'peserta kedua', ENT_QUOTES, 'UTF-8') ?>" value="<?= $s2 ?>" min="0" required>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="d-flex flex-wrap gap-2 mt-3">
                                                    <button type="submit" class="btn btn-success btn-sm"><i class="fa-solid fa-save me-1"></i>Simpan skor</button>
                                                    <?php if ($matchStatus !== 'Selesai'): ?>
                                                        <button type="submit" name="finish_match" value="1" class="btn btn-primary btn-sm" onclick="return confirm('Selesaikan pertandingan ini dengan skor yang tertera?')"><i class="fa-solid fa-flag-checkered me-1"></i>Selesaikan pertandingan</button>
                                                    <?php endif; ?>
                                                    <?php if ($matchStatus !== 'Selesai'): ?>
                                                        <button type="submit" name="set_live" value="1" class="btn <?= $matchStatus === 'Berlangsung' ? 'btn-warning' : 'btn-outline-warning' ?> btn-sm"><i class="fa-solid fa-play me-1"></i>Mulai pertandingan</button>
                                                    <?php endif; ?>
                                                    <button type="submit" name="save_schedule" value="1" class="btn btn-outline-secondary btn-sm"><i class="fa-regular fa-clock me-1"></i>Simpan jadwal</button>
                                                </div>
                                            </form>
                                        </details>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="group-standings">
                            <h3 class="bracket-subheading"><i class="fa-solid fa-ranking-star text-warning"></i> Klasemen sementara</h3>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead>
                                        <tr><th>#</th><th>Peserta</th><th class="text-center">M</th><th class="text-center">W</th><th class="text-center">K</th><th class="text-center">+/-</th><th class="text-center">Poin</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($standings as $idx => $stRow): ?>
                                            <tr class="<?= $idx === 0 && $stRow['main'] > 0 ? 'standing-leader' : '' ?>">
                                                <td><span class="standing-rank"><?= $idx + 1 ?></span></td>
                                                <td class="fw-semibold"><?= htmlspecialchars($stRow['nama'], ENT_QUOTES, 'UTF-8') ?></td>
                                                <td class="text-center"><?= (int) $stRow['main'] ?></td>
                                                <td class="text-center"><?= (int) $stRow['menang'] ?></td>
                                                <td class="text-center"><?= (int) $stRow['kalah'] ?></td>
                                                <td class="text-center"><?= (int) $stRow['selisih'] ?></td>
                                                <td class="text-center fw-bold text-primary"><?= (int) $stRow['poin'] ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="small text-muted mt-2"><span class="fw-bold">M</span> main · <span class="fw-bold">W</span> menang · <span class="fw-bold">K</span> kalah</div>
                        </div>
                    </div>
                </section>
            </div>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script src="../assets/js/bracket-auto-start.js" defer></script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
