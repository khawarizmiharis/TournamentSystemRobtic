<?php
// ============================================================
// BRACKET / KNOCKOUT_VIEW.PHP - HALAMAN KNOCKOUT DINAMIS
// ============================================================

require_once __DIR__ . '/../includes/judge_or_admin_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/match_schedule.php';
require_once __DIR__ . '/helper.php';

$canScore = canInputScores();
$isAdmin  = canManageCompetition();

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdmin) {
        http_response_code(403);
        die('Hanya Admin yang dapat mengelola peserta.');
    }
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
        header("Location: knockout_view.php?slug=" . urlencode($slug) . "&status=participant_added");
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
        header("Location: knockout_view.php?slug=" . urlencode($slug) . "&status=participant_deleted");
        exit;
    }

    if ($localAction === 'confirm_bracket') {
        if (confirmBracketPhase($conn, $config, 'knockout')) {
            header("Location: knockout_view.php?slug=" . urlencode($slug) . "&status=bracket_confirmed");
        } else {
            header("Location: knockout_view.php?slug=" . urlencode($slug) . "&status=confirmation_stale");
        }
        exit;
    }
}

$title = $catName . " - Knockout";
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';

$pesertaList = getPeserta($conn, $tablePeserta);
$bracketState = getBracketPhaseState($conn, $config, 'knockout');

$rounds = [];
$sqlKo = "SELECT km.*, t1.nama_peserta AS team1, t2.nama_peserta AS team2
          FROM knockout_matches km
          LEFT JOIN `{$tablePeserta}` t1 ON t1.id = km.team1_id
          LEFT JOIN `{$tablePeserta}` t2 ON t2.id = km.team2_id
          WHERE km.kategori = ?
          ORDER BY km.round_no ASC, km.match_no ASC, km.id ASC";

if (isBaseTableExists($conn, 'knockout_matches')) {
    $stmtK = $conn->prepare($sqlKo);
    $stmtK->bind_param("s", $kategori);
    $stmtK->execute();
    $resK = $stmtK->get_result();
    while ($r = $resK->fetch_assoc()) {
        $label = !empty($r['babak']) ? $r['babak'] : (!empty($r['stage']) ? $r['stage'] : ('Babak ' . ($r['round_no'] ?? 1)));
        $rounds[$label][] = $r;
    }
    $stmtK->close();
}

$knockoutMatchTotal = 0;
$knockoutMatchFinished = 0;
$knockoutMatchLive = 0;
foreach ($rounds as $roundMatches) {
    foreach ($roundMatches as $roundMatch) {
        $knockoutMatchTotal++;
        if (($roundMatch['status'] ?? '') === 'Selesai') {
            $knockoutMatchFinished++;
        } elseif (($roundMatch['status'] ?? '') === 'Berlangsung') {
            $knockoutMatchLive++;
        }
    }
}
$bracketLocked = bracketPhaseHasStarted($conn, 'knockout_matches', $kategori)
    || ($mode === 'group_knockout' && bracketPhaseHasStarted($conn, 'group_matches', $kategori));
$lastRoundMatches = $rounds ? end($rounds) : [];
$championName = null;
if (count($lastRoundMatches) === 1) {
    $finalMatch = $lastRoundMatches[0];
    if (!empty($finalMatch['winner_id'])) {
        if ((int) $finalMatch['winner_id'] === (int) ($finalMatch['team1_id'] ?? 0)) {
            $championName = $finalMatch['team1'] ?? null;
        } elseif ((int) $finalMatch['winner_id'] === (int) ($finalMatch['team2_id'] ?? 0)) {
            $championName = $finalMatch['team2'] ?? null;
        }
    }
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
.participant-list { display: flex; flex-wrap: wrap; gap: 8px; }
.participant-chip {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    max-width: 100%;
    background: #f5f8fb;
    border: 1px solid #e3eaf1;
    border-radius: 999px;
    color: #34445a;
    padding: 7px 10px 7px 13px;
    font-size: .82rem;
}
.participant-chip-name { overflow-wrap: anywhere; }
.participant-chip form { display: inline-flex; margin: 0; }
.participant-chip .btn { flex: 0 0 auto; }
.knockout-board-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin: 30px 0 14px;
}
.knockout-board-eyebrow {
    color: #0b6d64;
    font-size: .72rem;
    font-weight: 800;
    letter-spacing: .1em;
    text-transform: uppercase;
}
.knockout-board-title { margin: 2px 0 0; color: #142033; font-size: 1.15rem; font-weight: 800; }
.knockout-mode-switch {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px;
    border: 1px solid #dfe6ef;
    border-radius: 999px;
    background: #eaf0f3;
}
.knockout-mode-switch button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: #526174;
    padding: 8px 14px;
    font-size: .82rem;
    font-weight: 700;
    white-space: nowrap;
}
.knockout-mode-switch button[aria-selected="true"] {
    background: #00685f;
    color: #fff;
    box-shadow: 0 2px 6px rgba(6, 26, 51, .12);
}
.knockout-mode-switch button:focus-visible,
.knockout-round-tabs button:focus-visible { outline: 3px solid rgba(0,104,95,.3); outline-offset: 2px; }
.knockout-round-tabs {
    display: none;
    align-items: center;
    gap: 5px;
    margin-bottom: 12px;
    padding: 4px;
    overflow-x: auto;
    border: 1px solid #dfe6ef;
    border-radius: 999px;
    background: #eaf0f3;
    scrollbar-width: thin;
}
.knockout-round-tabs button {
    flex: 0 0 auto;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: #526174;
    padding: 8px 12px;
    font-size: .76rem;
    font-weight: 700;
    white-space: nowrap;
}
.knockout-round-tabs button[aria-selected="true"] { background: #fff; color: #142033; box-shadow: 0 1px 4px rgba(6,26,51,.1); }
.knockout-scroll {
    overflow-x: auto;
    overscroll-behavior-x: contain;
    border: 1px solid #dfe6ef;
    border-radius: 16px;
    background: #f0f5f2;
    padding: 20px;
    scrollbar-width: thin;
}
.knockout-board { display: flex; align-items: stretch; gap: 0; min-width: max-content; }
.knockout-round {
    display: flex;
    flex: 0 0 285px;
    flex-direction: column;
    width: 285px;
    scroll-margin-top: 20px;
}
.knockout-connector {
    display: flex;
    flex: 0 0 44px;
    align-items: stretch;
    padding-top: 64px;
}
.knockout-connector svg { display: block; width: 100%; height: 100%; min-height: 180px; overflow: visible; }
.knockout-connector path { fill: none; stroke: #b9c9c5; stroke-width: 1.5; vector-effect: non-scaling-stroke; }
.knockout-round-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    min-height: 50px;
    margin-bottom: 12px;
    border-bottom: 1px solid #dfe6ef;
    padding: 0 3px 11px;
}
.knockout-round-heading h3 { margin: 0; color: #12243a; font-size: .96rem; font-weight: 800; }
.knockout-round-heading small { display: block; margin-top: 3px; color: #718096; font-size: .72rem; }
.knockout-round-matches { display: grid; align-content: start; gap: 13px; }
.ko-match-card {
    position: relative;
    background: #fff;
    border: 1px solid #dfe6ef;
    border-radius: 12px;
    padding: 13px;
    box-shadow: 0 3px 12px rgba(6,26,51,.045);
}
.ko-match-card.has-winner { border-color: #b6dcd3; }
.ko-match-meta { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 10px; }
.ko-match-no { color: #718096; font-size: .75rem; font-weight: 750; }
.ko-team-row {
    min-height: 42px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    background: #eef2f0;
    border: 1px solid transparent;
    border-radius: 8px;
    padding: 8px 10px;
    color: #34445a;
    font-size: .84rem;
}
.ko-team-row + .ko-team-row { margin-top: 7px; }
.ko-team-name { min-width: 0; overflow-wrap: anywhere; font-weight: 650; }
.ko-team-waiting { color: #8793a3; font-style: italic; font-weight: 500; }
.ko-team-bye { background: #fff6dd; border-color: #f3e5b7; color: #8a6418; }
.ko-team-winner {
    background: #c2ebe3;
    border-color: #99cfc4;
    color: #00201d;
    font-weight: 700;
}
.ko-team-row .badge { min-width: 28px; color: #fff; background: var(--bracket-blue) !important; }
.ko-team-winner .badge { background: #00685f !important; }
.ko-match-edit { border-top: 1px solid #edf1f5; margin-top: 11px; padding-top: 9px; }
.bracket-page--knockout[data-mode="view"] .ko-match-edit { display: none; }
.ko-match-edit summary { width: fit-content; color: var(--bracket-blue); cursor: pointer; font-size: .79rem; font-weight: 700; }
.ko-match-edit[open] summary { margin-bottom: 10px; }
.ko-score-label { color: #68778b; font-size: .72rem; font-weight: 700; }
.ko-score-fields { display: flex; align-items: center; gap: 8px; }
.ko-score-fields input { max-width: 90px; }
.knockout-hint { display: flex; align-items: center; gap: 8px; color: #68778b; font-size: .79rem; }
.knockout-champion {
    display: flex;
    flex: 0 0 250px;
    flex-direction: column;
    justify-content: center;
    width: 250px;
    padding-left: 12px;
}
.knockout-champion-card {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 9px;
    padding: 22px 16px;
    border: 1px solid #dfe6ef;
    border-radius: 14px;
    background: #e6f4f0;
    color: #174940;
    text-align: center;
}
.knockout-champion-card.is-pending { background: #fff; color: #657386; }
.knockout-champion-icon {
    display: grid;
    width: 46px;
    height: 46px;
    place-items: center;
    border-radius: 50%;
    background: #00685f;
    color: #fff;
    font-size: 1.2rem;
}
.knockout-champion-card.is-pending .knockout-champion-icon { background: #e4e9e7; color: #697573; }
.knockout-champion-name { margin: 0; color: inherit; font-size: 1.1rem; font-weight: 800; overflow-wrap: anywhere; }
.knockout-legend {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px 20px;
    margin-top: 14px;
    padding: 14px 2px 2px;
    border-top: 1px solid #dfe6ef;
    color: #68778b;
    font-size: .78rem;
}
.knockout-legend-items { display: flex; flex-wrap: wrap; gap: 14px 20px; }
.knockout-legend-item { display: inline-flex; align-items: center; gap: 7px; }
.knockout-legend-swatch { width: 11px; height: 11px; border: 1px solid #dfe6ef; border-radius: 3px; background: #eef2f0; }
.knockout-legend-swatch.is-winner { border-color: #99cfc4; background: #c2ebe3; }
.knockout-legend-swatch.is-live { border-color: #f3d48b; background: #fff1c7; }
@media (max-width: 575.98px) {
    .bracket-summary { grid-template-columns: 1fr; gap: 8px; }
    .bracket-summary-item { padding: 11px 13px; }
    .bracket-summary-icon { width: 36px; height: 36px; }
    .bracket-page .dyn-hero { border-radius: 15px; }
    .bracket-page .dyn-card .card-header { padding: 13px 15px; }
}
@media (max-width: 767.98px) {
    .knockout-board-toolbar { align-items: stretch; flex-direction: column; margin-top: 24px; }
    .knockout-mode-switch { width: 100%; }
    .knockout-mode-switch button { flex: 1 1 0; padding-right: 9px; padding-left: 9px; }
    .knockout-round-tabs { display: flex; }
    .knockout-scroll { padding: 12px; }
    .knockout-board { width: 100%; min-width: 0; }
    .knockout-round,
    .knockout-champion { display: none; flex: 0 0 100%; width: 100%; padding-left: 0; }
    .knockout-round.is-active,
    .knockout-champion.is-active { display: flex; }
    .knockout-connector { display: none; }
    .knockout-hint { display: none; }
    .knockout-legend { align-items: flex-start; flex-direction: column; }
}
</style>

<div class="container-fluid px-3 px-md-4 py-4 bracket-page bracket-page--knockout"
     data-mode="view"
     data-category-name="<?= htmlspecialchars($catName, ENT_QUOTES, 'UTF-8') ?>"
     data-bracket-source="knockout">
    <div class="dyn-hero d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
        <div>
            <div class="small text-uppercase fw-bold" style="color: #f3d58a; letter-spacing: 1px;">
                <i class="fa-solid fa-sitemap me-1"></i> Sistem Knockout
            </div>
            <h2 class="fw-bold mb-1"><?= htmlspecialchars($catName, ENT_QUOTES, 'UTF-8') ?></h2>
            <p class="mb-0 text-white-50 small">Ikuti setiap babak dan catat hasil dengan cepat. Pertandingan akan dimulai otomatis saat waktunya tiba ketika halaman bagan atau live score aktif.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="index.php" class="btn btn-outline-light btn-sm px-3 py-2">
                <i class="fa-solid fa-arrow-left me-1"></i> Kembali ke Bagan
            </a>
            <?php if ($mode === 'group_knockout'): ?>
                <a href="group_view.php?slug=<?= urlencode($slug) ?>" class="btn btn-light btn-sm px-3 py-2 fw-semibold">
                    <i class="fa-solid fa-object-group me-1"></i> Lihat Group Stage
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
                'updated'             => ['success', 'Hasil pertandingan berhasil diperbarui.'],
                'live_updated'        => ['warning', 'Status pertandingan diubah menjadi Sedang Berlangsung & tampil di Live Score!'],
                'schedule_updated'    => ['success', 'Waktu mulai pertandingan berhasil disimpan.'],
                'generated'           => ['success', 'Bracket knockout berhasil digenerate.'],
                'knockout_generated'  => ['success', 'Bracket knockout dari Phase 2 berhasil dibuat.'],
                'participant_added'   => ['success', 'Peserta berhasil ditambahkan.'],
                'participant_deleted' => ['success', 'Peserta berhasil dihapus.'],
                'bracket_confirmed'   => ['success', 'Bagan knockout telah dikonfirmasi dan siap dimulai.'],
                'confirmation_stale'  => ['warning', 'Bagan berubah. Periksa kembali lalu konfirmasi ulang.'],
                'bracket_unconfirmed' => ['danger', 'Konfirmasi bagan knockout sebelum pertandingan dimulai.'],
                'draw'                => ['warning', 'Skor knockout tidak boleh seri.'],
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

    <div class="bracket-summary" aria-label="Ringkasan bagan knockout">
        <div class="bracket-summary-item">
            <span class="bracket-summary-icon"><i class="fa-solid fa-users"></i></span>
            <span><span class="bracket-summary-value"><?= count($pesertaList) ?></span><span class="bracket-summary-label">Peserta terdaftar</span></span>
        </div>
        <div class="bracket-summary-item">
            <span class="bracket-summary-icon"><i class="fa-solid fa-trophy"></i></span>
            <span><span class="bracket-summary-value"><?= count($rounds) ?></span><span class="bracket-summary-label">Babak pertandingan</span></span>
        </div>
        <div class="bracket-summary-item">
            <span class="bracket-summary-icon"><i class="fa-solid fa-flag-checkered"></i></span>
            <span><span class="bracket-summary-value"><?= $knockoutMatchFinished ?> / <?= $knockoutMatchTotal ?></span><span class="bracket-summary-label">Pertandingan selesai</span></span>
        </div>
    </div>

    <div class="alert <?= $bracketState['confirmed'] ? 'alert-success' : 'alert-warning' ?> d-flex flex-wrap justify-content-between align-items-center gap-2" role="status">
        <span>
            <i class="fa-solid <?= $bracketState['confirmed'] ? 'fa-circle-check' : 'fa-triangle-exclamation' ?> me-1"></i>
            <?php if (!$bracketState['has_state']): ?>
                Tambahkan minimal 2 peserta untuk membuat bagan secara otomatis.
            <?php elseif ($bracketState['confirmed']): ?>
                Bagan knockout sudah dikonfirmasi.
            <?php else: ?>
                Bagan knockout adalah draf. Periksa susunan peserta sebelum memulai pertandingan.
            <?php endif; ?>
        </span>
        <?php if ($bracketState['has_state'] && !$bracketState['confirmed'] && !empty($rounds)): ?>
            <form method="POST" class="m-0">
                <input type="hidden" name="local_action" value="confirm_bracket">
                <button type="submit" class="btn btn-success btn-sm fw-bold">
                    <i class="fa-solid fa-check me-1"></i> Periksa &amp; Konfirmasi Bagan
                </button>
            </form>
        <?php endif; ?>
    </div>

    <!-- Kelola Peserta -->
    <div class="card dyn-card mb-4" id="kelola-peserta">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="fa-solid fa-users text-primary me-2"></i>Kelola peserta <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis ms-1"><?= count($pesertaList) ?></span></span>
        </div>
        <div class="card-body">
            <form method="POST" class="row g-2 mb-3">
                <input type="hidden" name="local_action" value="add_participant">
                <div class="col-md-5">
                    <input type="text" name="nama_peserta" class="form-control" placeholder="Nama tim / peserta" aria-label="Nama tim atau peserta" required <?= $bracketLocked ? 'disabled' : '' ?>>
                </div>
                <div class="col-md-5">
                    <input type="text" name="sekolah" class="form-control" placeholder="Sekolah / Instansi" aria-label="Sekolah atau instansi" <?= $bracketLocked ? 'disabled' : '' ?>>
                </div>
                <div class="col-md-2 d-grid">
                    <button type="submit" class="btn btn-primary" <?= $bracketLocked ? 'disabled' : '' ?>><i class="fa-solid fa-plus me-1"></i> Tambah</button>
                </div>
            </form>
            <?php if ($bracketLocked): ?>
                <div class="bracket-lock-note mb-3"><i class="fa-solid fa-lock me-1"></i> Peserta terkunci karena pertandingan sudah dimulai.</div>
            <?php endif; ?>
            <?php if (!empty($pesertaList)): ?>
                <div class="participant-list">
                    <?php foreach ($pesertaList as $p): ?>
                        <div class="participant-chip">
                            <span class="participant-chip-name"><?= htmlspecialchars($p['nama_peserta'], ENT_QUOTES, 'UTF-8') ?></span>
                            <form method="POST" onsubmit="return confirm('Hapus peserta ini?');">
                                <input type="hidden" name="local_action" value="delete_participant">
                                <input type="hidden" name="participant_id" value="<?= (int) $p['id'] ?>">
                                <button type="submit" class="btn btn-link text-danger p-0 border-0" style="line-height:1;" aria-label="Hapus <?= htmlspecialchars($p['nama_peserta'], ENT_QUOTES, 'UTF-8') ?>" <?= $bracketLocked ? 'disabled' : '' ?>><i class="fa-solid fa-xmark"></i></button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-0">Belum ada peserta. Bagan knockout akan dibuat otomatis setelah minimal 2 peserta ditambahkan.</p>
            <?php endif; ?>
        </div>
    </div>

    <?php if (empty($rounds)): ?>
        <div class="card dyn-card p-5 text-center">
            <i class="fa-solid fa-sitemap fa-2x text-muted mb-2"></i>
            <h3 class="h5 fw-bold">Bagan knockout belum tersedia</h3>
            <p class="text-muted mb-3">Tambahkan minimal 2 peserta pada kategori ini. Sistem akan menyusun babak dan posisi peserta secara otomatis.</p>
            <a href="#kelola-peserta" class="btn btn-primary btn-sm mx-auto"><i class="fa-solid fa-user-plus me-1"></i> Kelola peserta</a>
        </div>
    <?php else: ?>
        <div class="knockout-board-toolbar">
            <div>
                <div class="knockout-board-eyebrow">Bagan pertandingan</div>
                <h3 class="knockout-board-title">Alur menuju final</h3>
            </div>
            <div class="knockout-mode-switch" role="tablist" aria-label="Mode tampilan bagan">
                <button type="button" role="tab" data-mode="view" aria-selected="true" aria-controls="knockout-board" onclick="setKnockoutMode('view')">
                    <i class="fa-regular fa-eye" aria-hidden="true"></i> Lihat Bagan
                </button>
                <?php if ($canScore): ?>
                    <button type="button" role="tab" data-mode="edit" aria-selected="false" aria-controls="knockout-board" onclick="setKnockoutMode('edit')">
                        <i class="fa-regular fa-pen-to-square" aria-hidden="true"></i> Kelola Skor
                    </button>
                <?php endif; ?>
            </div>
        </div>
        <nav class="knockout-round-tabs" role="tablist" aria-label="Babak turnamen">
            <?php $roundIndex = 0; foreach ($rounds as $roundLabel => $roundMatches): $roundIndex++; ?>
                <button type="button" role="tab" data-round-tab="<?= $roundIndex ?>" aria-controls="round-<?= $roundIndex ?>" aria-selected="<?= $roundIndex === 1 ? 'true' : 'false' ?>" onclick="setKnockoutRound('<?= $roundIndex ?>')">
                    <?= htmlspecialchars($roundLabel, ENT_QUOTES, 'UTF-8') ?>
                </button>
            <?php endforeach; ?>
            <button type="button" role="tab" data-round-tab="champion" aria-controls="round-champion" aria-selected="false" onclick="setKnockoutRound('champion')">Juara</button>
        </nav>
        <div class="knockout-hint mb-2"><i class="fa-solid fa-arrow-left-long" aria-hidden="true"></i><span>Geser ke samping untuk melihat babak berikutnya.</span><i class="fa-solid fa-arrow-right-long" aria-hidden="true"></i></div>
        <div class="knockout-scroll" role="region" aria-label="Bagan pertandingan knockout" tabindex="0">
            <div class="knockout-board" id="knockout-board">
                <?php $roundIndex = 0; foreach ($rounds as $roundLabel => $roundMatches): $roundIndex++; ?>
                    <?php if ($roundIndex > 1): ?>
                        <div class="knockout-connector" aria-hidden="true">
                            <svg viewBox="0 0 44 100" preserveAspectRatio="none"><path d="M 0 50 H 10 V 27 H 44 M 10 73 H 44"></path></svg>
                        </div>
                    <?php endif; ?>
                    <section class="knockout-round <?= $roundIndex === 1 ? 'is-active' : '' ?>" id="round-<?= $roundIndex ?>" data-round-panel="<?= $roundIndex ?>" role="tabpanel" tabindex="0" aria-label="<?= htmlspecialchars($roundLabel, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="knockout-round-heading">
                            <div><h3><?= htmlspecialchars($roundLabel, ENT_QUOTES, 'UTF-8') ?></h3><small><?= count($roundMatches) ?> pertandingan</small></div>
                            <i class="fa-solid fa-trophy text-warning" aria-hidden="true"></i>
                        </div>
                        <div class="knockout-round-matches">
                            <?php foreach ($roundMatches as $m):
                                $team1Present = !empty($m['team1_id']);
                                $team2Present = !empty($m['team2_id']);
                                $hasBye = $team1Present !== $team2Present;
                                $team1Winner = !empty($m['winner_id']) && (int) $m['winner_id'] === (int) $m['team1_id'];
                                $team2Winner = !empty($m['winner_id']) && (int) $m['winner_id'] === (int) $m['team2_id'];
                                $matchHasWinner = $team1Winner || $team2Winner;
                                $matchStatus = (string) ($m['status'] ?? 'Belum');
                                $roundNo = (int) ($m['round_no'] ?? 1);
                            ?>
                                <article class="ko-match-card <?= $matchHasWinner ? 'has-winner' : '' ?>" data-match-id="<?= (int) $m['id'] ?>" data-match-status="<?= htmlspecialchars($matchStatus, ENT_QUOTES, 'UTF-8') ?>">
                                    <div class="ko-match-meta">
                                        <span class="ko-match-no">Match <?= (int) ($m['match_no'] ?? $m['id']) ?></span>
                                        <?php if ($hasBye): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis">BYE · Lolos otomatis</span>
                                        <?php else: ?>
                                            <?= renderMatchStatusBadge($matchStatus) ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="ko-team-row <?= $team1Winner ? 'ko-team-winner' : '' ?> <?= !$team1Present && $hasBye ? 'ko-team-bye' : '' ?>">
                                        <span class="ko-team-name <?= !$team1Present ? 'ko-team-waiting' : '' ?>">
                                            <?= $team1Present ? htmlspecialchars($m['team1'] ?? 'Peserta', ENT_QUOTES, 'UTF-8') : ($hasBye ? 'BYE' : ($roundNo > 1 ? 'Menunggu pemenang' : 'Peserta belum ditentukan')) ?>
                                        </span>
                                        <?php if ($team1Present && $team2Present): ?><span class="badge"><?= (int) $m['score1'] ?></span><?php endif; ?>
                                    </div>
                                    <div class="ko-team-row <?= $team2Winner ? 'ko-team-winner' : '' ?> <?= !$team2Present && $hasBye ? 'ko-team-bye' : '' ?>">
                                        <span class="ko-team-name <?= !$team2Present ? 'ko-team-waiting' : '' ?>">
                                            <?= $team2Present ? htmlspecialchars($m['team2'] ?? 'Peserta', ENT_QUOTES, 'UTF-8') : ($hasBye ? 'BYE' : ($roundNo > 1 ? 'Menunggu pemenang' : 'Peserta belum ditentukan')) ?>
                                        </span>
                                        <?php if ($team1Present && $team2Present): ?><span class="badge"><?= (int) $m['score2'] ?></span><?php endif; ?>
                                    </div>
                                    <?php if ($canScore && $team1Present && $team2Present): ?>
                                        <details class="ko-match-edit" <?= $matchStatus === 'Berlangsung' ? 'open' : '' ?>>
                                            <summary>Atur skor</summary>
                                            <form action="update.php" method="POST">
                                                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                                <input type="hidden" name="kategori" value="<?= htmlspecialchars($kategori, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="return_page" value="knockout_view.php">
                                                <input type="hidden" name="slug" value="<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="match_source" value="knockout">
                                                <span class="ko-score-label d-block mb-1">Skor pertandingan</span>
                                                <div class="ko-score-fields">
                                                    <input type="number" name="score1" aria-label="Skor <?= htmlspecialchars($m['team1'] ?? 'peserta pertama', ENT_QUOTES, 'UTF-8') ?>" class="form-control form-control-sm text-center" value="<?= (int) $m['score1'] ?>" min="0" required>
                                                    <span class="fw-bold text-muted">:</span>
                                                    <input type="number" name="score2" aria-label="Skor <?= htmlspecialchars($m['team2'] ?? 'peserta kedua', ENT_QUOTES, 'UTF-8') ?>" class="form-control form-control-sm text-center" value="<?= (int) $m['score2'] ?>" min="0" required>
                                                </div>
                                                <div class="d-grid gap-2 mt-3">
                                                    <button type="submit" class="btn btn-success btn-sm"><i class="fa-solid fa-save me-1"></i>Simpan skor</button>
                                                    <?php if ($matchStatus !== 'Selesai'): ?>
                                                        <button type="submit" name="finish_match" value="1" class="btn btn-primary btn-sm" onclick="return confirm('Selesaikan pertandingan ini dengan skor yang tertera?')"><i class="fa-solid fa-flag-checkered me-1"></i>Selesaikan pertandingan</button>
                                                    <?php endif; ?>
                                                    <?php if ($matchStatus !== 'Selesai'): ?>
                                                        <button type="submit" name="set_live" value="1" class="btn <?= $matchStatus === 'Berlangsung' ? 'btn-warning' : 'btn-outline-warning' ?> btn-sm"><i class="fa-solid fa-play me-1"></i>Mulai pertandingan</button>
                                                    <?php endif; ?>
                                                </div>
                                            </form>
                                        </details>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
                <div class="knockout-connector" aria-hidden="true">
                    <svg viewBox="0 0 44 100" preserveAspectRatio="none"><path d="M 0 50 H 44"></path></svg>
                </div>
                <section class="knockout-champion" id="round-champion" data-round-panel="champion" role="tabpanel" tabindex="0" aria-label="Juara turnamen">
                    <div class="knockout-round-heading">
                        <div><h3>Juara</h3><small>Peringkat 1</small></div>
                        <i class="fa-solid fa-trophy text-warning" aria-hidden="true"></i>
                    </div>
                    <article class="knockout-champion-card <?= $championName === null ? 'is-pending' : '' ?>">
                        <span class="knockout-champion-icon"><i class="fa-solid fa-trophy" aria-hidden="true"></i></span>
                        <span class="small fw-bold"><?= $championName === null ? 'Juara 1 · Menunggu Final' : 'Juara 1 · ' . htmlspecialchars($catName, ENT_QUOTES, 'UTF-8') ?></span>
                        <h4 class="knockout-champion-name"><?= $championName === null ? 'Belum Ditentukan' : htmlspecialchars($championName, ENT_QUOTES, 'UTF-8') ?></h4>
                        <span class="small"><?= $championName === null ? 'Pemenang laga terakhir akan tampil di sini.' : 'Pemenang pertandingan final' ?></span>
                    </article>
                </section>
            </div>
        </div>
        <footer class="knockout-legend">
            <div class="knockout-legend-items">
                <span class="knockout-legend-item"><span class="knockout-legend-swatch is-winner" aria-hidden="true"></span>Pemenang lolos</span>
                <span class="knockout-legend-item"><span class="knockout-legend-swatch is-live" aria-hidden="true"></span>Sedang bertanding</span>
                <span class="knockout-legend-item"><span class="knockout-legend-swatch" aria-hidden="true"></span>Terjadwal / menunggu</span>
            </div>
            <span>Pemenang setiap pertandingan mengisi babak berikutnya.</span>
        </footer>
    <?php endif; ?>
</div>

<script>
function setKnockoutMode(mode) {
    const bracket = document.querySelector('.bracket-page--knockout');
    if (!bracket || (mode !== 'view' && mode !== 'edit') || (mode === 'edit' && !bracket.querySelector('.knockout-mode-switch [data-mode="edit"]'))) return;
    bracket.dataset.mode = mode;
    bracket.querySelectorAll('.knockout-mode-switch [role="tab"]').forEach(button => {
        button.setAttribute('aria-selected', button.dataset.mode === mode ? 'true' : 'false');
    });
}

function setKnockoutRound(round) {
    const bracket = document.querySelector('.bracket-page--knockout');
    if (!bracket) return;
    bracket.querySelectorAll('[data-round-panel]').forEach(panel => {
        panel.classList.toggle('is-active', panel.dataset.roundPanel === round);
    });
    bracket.querySelectorAll('[data-round-tab]').forEach(tab => {
        tab.setAttribute('aria-selected', tab.dataset.roundTab === round ? 'true' : 'false');
    });
}
</script>
<script src="../assets/js/bracket-auto-start.js" defer></script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
