<?php

require_once __DIR__ . '/../includes/judge_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../bracket/helper.php';

$judgeId   = (int) $_SESSION['judge_id'];
$judgeName = $_SESSION['judge_name'] ?? 'Juri';
$initial   = strtoupper(substr($judgeName, 0, 1));

// ============================================================
// DATA KATEGORI BAGAN & SESI
// ============================================================
$bracketCategories = getBracketCategories($conn);

$sessionCategories = [];
$resSesi = $conn->query("SELECT id, nama, slug, icon, deskripsi, participant_table FROM categories WHERE use_bracket = 0 ORDER BY id ASC");
if ($resSesi) {
    while ($row = $resSesi->fetch_assoc()) {
        $tbl = !empty($row['participant_table'])
            ? $row['participant_table']
            : sanitizeParticipantTableName($row['slug']);
        $count = 0;
        if (isBaseTableExists($conn, $tbl)) {
            $cRes = $conn->query("SELECT COUNT(*) FROM `{$tbl}`");
            if ($cRes) {
                $count = (int) $cRes->fetch_row()[0];
            }
        }
        $row['participant_count'] = $count;
        $sessionCategories[] = $row;
    }
}

// ============================================================
// STATISTIK PERTANDINGAN BAGAN
// ============================================================
$liveMatchCount = 0;
$finishedMatchCount = 0;

foreach (['group_matches', 'knockout_matches'] as $mTbl) {
    if (isBaseTableExists($conn, $mTbl)) {
        $rLive = $conn->query("SELECT COUNT(*) FROM `{$mTbl}` WHERE status = 'Berlangsung'");
        if ($rLive) {
            $liveMatchCount += (int) $rLive->fetch_row()[0];
        }
        $rFin = $conn->query("SELECT COUNT(*) FROM `{$mTbl}` WHERE status = 'Selesai'");
        if ($rFin) {
            $finishedMatchCount += (int) $rFin->fetch_row()[0];
        }
    }
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard Juri | Robotic Competition</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<style>
:root {
    --navy: #061a33;
    --blue: #0b4f8a;
    --green: #16a36a;
    --gold: #d9a441;
    --bg: #f4f7fb;
    --border: #e1e8f0;
}
* { box-sizing: border-box; }
body {
    margin: 0;
    background: var(--bg);
    font-family: 'Segoe UI', sans-serif;
    color: #142033;
}
.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    bottom: 0;
    width: 250px;
    background: linear-gradient(180deg, #061a33, #0b3159);
    color: white;
    padding: 25px 16px;
    z-index: 1020;
    overflow-y: auto;
}
.brand {
    font-size: 20px;
    font-weight: 800;
    padding: 5px 12px 26px;
}
.menu-title {
    font-size: 10px;
    color: #8ea5bf;
    font-weight: 800;
    letter-spacing: 1.5px;
    padding: 12px;
}
.sidebar a {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 12px 13px;
    color: #c9d7e7;
    text-decoration: none;
    border-radius: 10px;
    margin-bottom: 5px;
    font-size: 14px;
}
.sidebar a:hover,
.sidebar a.active {
    background: #ffffff20;
    color: white;
}
.sidebar a.active {
    border-left: 3px solid var(--gold);
}
.main {
    margin-left: 250px;
    min-height: 100vh;
}
.topbar {
    height: 75px;
    background: white;
    border-bottom: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0 30px;
}
.content {
    padding: 28px 30px;
    max-width: 1400px;
    margin: auto;
}
.welcome {
    background: linear-gradient(120deg, #061a33, #0b4f8a);
    color: white;
    padding: 28px 30px;
    border-radius: 18px;
    margin-bottom: 24px;
}
.welcome h2 { font-weight: 800; }
.stat-card, .panel {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 22px;
    height: 100%;
}
.stat-number {
    font-size: 28px;
    font-weight: 800;
    color: var(--navy);
}
.stat-icon {
    width: 42px;
    height: 42px;
    background: #e8f5ef;
    color: var(--green);
    display: flex;
    justify-content: center;
    align-items: center;
    border-radius: 12px;
}
.muted { color: #748196; font-size: 13px; }
.avatar {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: #e8f5ef;
    color: #087f50;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
}
.judge-cat-card {
    background: #fbfcfe;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 16px;
    height: 100%;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 12px;
    transition: .2s;
}
.judge-cat-card:hover {
    border-color: #9cc4eb;
    box-shadow: 0 10px 24px rgba(6,26,51,.07);
}
@media(max-width: 850px) {
    .sidebar { width: 75px; padding: 20px 8px; }
    .brand { font-size: 0; }
    .menu-title, .sidebar a span { display: none; }
    .sidebar a { justify-content: center; }
    .main { margin-left: 75px; }
}
@media(max-width: 520px) {
    .content { padding: 15px; }
    .topbar { padding: 0 15px; }
}
</style>
</head>
<body>

<aside class="sidebar">
    <div class="brand">Robotic Competition</div>

    <div class="menu-title">MENU JURI</div>
    <a href="dashboard.php" class="active">
        <i class="fa-solid fa-gauge-high"></i>
        <span>Dashboard</span>
    </a>
    <div class="menu-title mt-3">AKSES LANGSUNG</div>
    <a href="../bracket/index.php">
        <i class="fa-solid fa-trophy"></i>
        <span>Semua Bagan</span>
    </a>
    <a href="../sesi/index.php">
        <i class="fa-solid fa-stopwatch"></i>
        <span>Semua Sesi</span>
    </a>

    <div class="menu-title mt-3">AKUN</div>
    <a href="logout.php">
        <i class="fa-solid fa-right-from-bracket"></i>
        <span>Keluar</span>
    </a>
</aside>

<main class="main">
    <header class="topbar">
        <div>
            <strong>Dashboard Juri</strong>
            <div class="muted">Panel Penilaian Sesi &amp; Bagan Pertandingan</div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <div class="avatar"><?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?></div>
            <div>
                <strong class="small"><?= htmlspecialchars($judgeName, ENT_QUOTES, 'UTF-8') ?></strong>
                <div class="muted">Juri Aktif (#<?= $judgeId ?>)</div>
            </div>
        </div>
    </header>

    <div class="content">
        <section class="welcome">
            <small class="text-warning fw-bold">JUDGE WORKSPACE - ROBOTIC COMPETITION</small>
            <h2 class="mt-2">Selamat datang, <?= htmlspecialchars($judgeName, ENT_QUOTES, 'UTF-8') ?>!</h2>
            <p class="text-white-50 mb-0">
                Seluruh penginputan dan pembaruan skor pertandingan berbasis sesi maupun bagan dilakukan melalui Dashboard Juri ini.
            </p>
        </section>

        <!-- STATISTICS -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="d-flex justify-content-between">
                        <span class="muted">Kategori Penilaian</span>
                        <div class="stat-icon"><i class="fa-solid fa-layer-group"></i></div>
                    </div>
                    <div class="stat-number"><?= count($bracketCategories) + count($sessionCategories) ?></div>
                    <div class="muted"><?= count($bracketCategories) ?> Bagan &middot; <?= count($sessionCategories) ?> Sesi</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="d-flex justify-content-between">
                        <span class="muted">Sedang Berlangsung</span>
                        <div class="stat-icon" style="background:#fff7dd;color:#a87516;"><i class="fa-solid fa-bolt"></i></div>
                    </div>
                    <div class="stat-number"><?= $liveMatchCount ?></div>
                    <div class="muted">Pertandingan aktif saat ini</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="d-flex justify-content-between">
                        <span class="muted">Pertandingan Selesai</span>
                        <div class="stat-icon"><i class="fa-solid fa-flag-checkered"></i></div>
                    </div>
                    <div class="stat-number"><?= $finishedMatchCount ?></div>
                    <div class="muted">Hasil tercatat di klasemen &amp; Live Score</div>
                </div>
            </div>
        </div>

        <!-- INPUT SKOR BAGAN -->
        <section class="panel mb-4" id="bagan-scoring">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                <div>
                    <h5 class="fw-bold mb-1"><i class="fa-solid fa-sitemap text-primary me-2"></i>Input Skor Pertandingan Bagan (Bracket)</h5>
                    <p class="muted mb-0">Pilih kategori bagan untuk menginput skor grup, menandai pertandingan berlangsung, dan menyelesaikan babak knockout.</p>
                </div>
                <a href="../bracket/index.php" class="btn btn-outline-primary btn-sm">Buka Semua Bagan</a>
            </div>

            <?php if (empty($bracketCategories)): ?>
                <p class="muted mb-0">Belum ada kategori bagan yang tersedia.</p>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($bracketCategories as $cat): ?>
                        <div class="col-md-6 col-xl-4">
                            <div class="judge-cat-card">
                                <div>
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <strong class="text-dark"><?= htmlspecialchars($cat['nama'], ENT_QUOTES, 'UTF-8') ?></strong>
                                        <span class="badge bg-primary bg-opacity-10 text-primary"><?= (int) $cat['participant_count'] ?> Peserta</span>
                                    </div>
                                    <div class="small text-muted">
                                        Mode: <?= htmlspecialchars(strtoupper(str_replace('_', ' + ', $cat['bracket_mode'])), ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php if (!empty($cat['group_url'])): ?>
                                        <a href="../bracket/<?= htmlspecialchars($cat['group_url'], ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary btn-sm flex-grow-1">
                                            <i class="fa-solid fa-object-group me-1"></i> Input Skor Group
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!empty($cat['knockout_url'])): ?>
                                        <a href="../bracket/<?= htmlspecialchars($cat['knockout_url'], ENT_QUOTES, 'UTF-8') ?>" class="btn btn-warning btn-sm fw-semibold flex-grow-1">
                                            <i class="fa-solid fa-trophy me-1"></i> Input Skor Knockout
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- INPUT SKOR SESI -->
        <section class="panel mb-4" id="sesi-scoring">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                <div>
                    <h5 class="fw-bold mb-1"><i class="fa-solid fa-clipboard-check text-success me-2"></i>Input Skor Pertandingan Berbasis Sesi</h5>
                    <p class="muted mb-0">Pilih kategori sesi untuk mengisi nilai kriteria lomba, skor akhir, dan peringkat peserta.</p>
                </div>
                <a href="../sesi/index.php" class="btn btn-outline-success btn-sm">Buka Semua Sesi</a>
            </div>

            <?php if (empty($sessionCategories)): ?>
                <p class="muted mb-0">Belum ada kategori sesi yang tersedia.</p>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($sessionCategories as $scat): ?>
                        <div class="col-md-6 col-xl-4">
                            <div class="judge-cat-card">
                                <div>
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <strong class="text-dark"><?= htmlspecialchars($scat['nama'], ENT_QUOTES, 'UTF-8') ?></strong>
                                        <span class="badge bg-success bg-opacity-10 text-success"><?= (int) $scat['participant_count'] ?> Peserta</span>
                                    </div>
                                    <div class="small text-muted">
                                        <?= htmlspecialchars($scat['deskripsi'] ?: 'Penilaian berbasis sesi perlombaan', ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                </div>
                                <a href="../sesi/index.php?kategori=<?= urlencode($scat['slug']) ?>" class="btn btn-success btn-sm w-100">
                                    <i class="fa-solid fa-pen-to-square me-1"></i> Buka Penilaian Sesi
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    </div>
</main>

</body>
</html>
