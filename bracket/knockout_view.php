<?php
// ============================================================
// BRACKET / KNOCKOUT_VIEW.PHP - HALAMAN KNOCKOUT DINAMIS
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
$hasScheduleTable = isBaseTableExists($conn, 'match_schedule_times');
$sqlKo = $hasScheduleTable
    ? "SELECT km.*, t1.nama_peserta AS team1, t2.nama_peserta AS team2, TIME_FORMAT(mt.waktu_mulai, '%H:%i') AS waktu_mulai
       FROM knockout_matches km
       LEFT JOIN `{$tablePeserta}` t1 ON t1.id = km.team1_id
       LEFT JOIN `{$tablePeserta}` t2 ON t2.id = km.team2_id
       LEFT JOIN match_schedule_times mt ON mt.source = 'knockout' AND mt.category_key = km.kategori AND mt.match_id = km.id
       WHERE km.kategori = ?
       ORDER BY km.round_no ASC, km.match_no ASC, km.id ASC"
    : "SELECT km.*, t1.nama_peserta AS team1, t2.nama_peserta AS team2, '' AS waktu_mulai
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
.round-nav {
    display: flex;
    align-items: center;
    gap: 8px;
    overflow-x: auto;
    padding: 2px 2px 12px;
    scrollbar-width: thin;
}
.round-nav a {
    flex: 0 0 auto;
    border: 1px solid #dfe6ef;
    border-radius: 999px;
    background: #fff;
    color: #34445a;
    padding: 8px 13px;
    font-size: .8rem;
    font-weight: 700;
    text-decoration: none;
}
.round-nav a:hover, .round-nav a:focus-visible { background: #eaf3fb; border-color: #b7cde2; color: #0b4f8a; }
.knockout-scroll {
    overflow-x: auto;
    overscroll-behavior-x: contain;
    border: 1px solid #dfe6ef;
    border-radius: 18px;
    background: linear-gradient(180deg, #f9fbfd, #f3f6fa);
    padding: 18px;
    scrollbar-width: thin;
}
.knockout-board { display: flex; align-items: stretch; gap: 16px; min-width: max-content; }
.knockout-round {
    width: min(310px, calc(100vw - 72px));
    scroll-margin-top: 20px;
}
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
    border-radius: 15px;
    padding: 14px;
    box-shadow: 0 6px 18px rgba(6,26,51,.05);
}
.ko-match-card.has-winner { border-color: #c8e6d3; }
.ko-match-meta { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 10px; }
.ko-match-no { color: #718096; font-size: .75rem; font-weight: 750; }
.ko-team-row {
    min-height: 42px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    background: #f8fafc;
    border: 1px solid #e6edf5;
    border-radius: 10px;
    padding: 8px 11px;
    color: #34445a;
    font-size: .84rem;
}
.ko-team-row + .ko-team-row { margin-top: 7px; }
.ko-team-name { min-width: 0; overflow-wrap: anywhere; font-weight: 650; }
.ko-team-waiting { color: #8793a3; font-style: italic; font-weight: 500; }
.ko-team-bye { background: #fffaeb; border-color: #f3e5b7; color: #8a6418; }
.ko-team-winner {
    background: rgba(22,163,106,.08);
    border-color: rgba(22,163,106,.35);
    font-weight: 700;
}
.ko-team-row .badge { min-width: 28px; color: #fff; background: var(--bracket-blue) !important; }
.ko-team-winner .badge { background: #168253 !important; }
.ko-match-time { margin-top: 9px; color: #718096; font-size: .75rem; }
.ko-match-edit { border-top: 1px solid #edf1f5; margin-top: 11px; padding-top: 9px; }
.ko-match-edit summary { width: fit-content; color: var(--bracket-blue); cursor: pointer; font-size: .79rem; font-weight: 700; }
.ko-match-edit[open] summary { margin-bottom: 10px; }
.ko-score-label { color: #68778b; font-size: .72rem; font-weight: 700; }
.ko-score-fields { display: flex; align-items: center; gap: 8px; }
.ko-score-fields input { max-width: 90px; }
.knockout-hint { display: flex; align-items: center; gap: 8px; color: #68778b; font-size: .79rem; }
@media (max-width: 575.98px) {
    .bracket-summary { grid-template-columns: 1fr; gap: 8px; }
    .bracket-summary-item { padding: 11px 13px; }
    .bracket-summary-icon { width: 36px; height: 36px; }
    .bracket-page .dyn-hero { border-radius: 15px; }
    .bracket-page .dyn-card .card-header { padding: 13px 15px; }
    .knockout-scroll { padding: 12px; margin-right: -6px; margin-left: -6px; }
    .knockout-round { width: min(290px, calc(100vw - 54px)); }
}
</style>

<div class="container-fluid px-3 px-md-4 py-4 bracket-page bracket-page--knockout"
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
        <nav class="round-nav" aria-label="Lompat ke babak">
            <?php foreach (array_keys($rounds) as $roundIndex => $roundLabel): ?>
                <a href="#round-<?= $roundIndex + 1 ?>"><?= htmlspecialchars($roundLabel, ENT_QUOTES, 'UTF-8') ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="knockout-hint mb-2"><i class="fa-solid fa-arrow-left-long"></i><span>Geser ke samping untuk melihat babak berikutnya.</span><i class="fa-solid fa-arrow-right-long"></i></div>
        <div class="knockout-scroll" role="region" aria-label="Bagan pertandingan knockout" tabindex="0">
            <div class="knockout-board">
                <?php $roundIndex = 0; foreach ($rounds as $roundLabel => $roundMatches): $roundIndex++; ?>
                    <section class="knockout-round" id="round-<?= $roundIndex + 1 ?>" aria-label="<?= htmlspecialchars($roundLabel, ENT_QUOTES, 'UTF-8') ?>">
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
                                    <?php if (!empty($m['waktu_mulai'])): ?>
                                        <div class="ko-match-time"><i class="fa-regular fa-clock me-1"></i><?= htmlspecialchars($m['waktu_mulai'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php endif; ?>
                                    <?php if ($team1Present && $team2Present): ?>
                                        <details class="ko-match-edit" <?= $matchStatus === 'Berlangsung' ? 'open' : '' ?>>
                                            <summary>Atur skor &amp; jadwal</summary>
                                            <form action="update.php" method="POST">
                                                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                                <input type="hidden" name="kategori" value="<?= htmlspecialchars($kategori, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="return_page" value="knockout_view.php">
                                                <input type="hidden" name="slug" value="<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="match_source" value="knockout">
                                                <label class="ko-score-label mb-1">Waktu mulai</label>
                                                <input type="time" name="waktu_mulai" class="form-control form-control-sm mb-3" value="<?= htmlspecialchars($m['waktu_mulai'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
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
                                                    <button type="submit" name="save_schedule" value="1" class="btn btn-outline-secondary btn-sm"><i class="fa-regular fa-clock me-1"></i>Simpan jadwal</button>
                                                </div>
                                            </form>
                                        </details>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<script src="../assets/js/bracket-auto-start.js" defer></script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
