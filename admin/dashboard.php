<?php

require "../includes/auth.php";
require "../config/database.php";

$title = "Dashboard";

// ==========================================================
// DAFTAR TABEL KATEGORI
// ==========================================================

$kategori = [
    "fast_building_sd",
    "fast_building_tk",
    "line_follower",
    "innovative_challenge",
    "creative_innovation_sd",
    "creative_innovation_smp",
    "creative_innovation_sma",
    "coding_scratch_sd",
    "sumo_1kg",
    "sumo_basic",
    "robot_soccer_junior",
    "robot_soccer_open_senior"
];

// ==========================================================
// TOTAL PESERTA
// ==========================================================

$totalPeserta = 0;

foreach ($kategori as $tbl){
    $q = $conn->query("SELECT COUNT(*) jumlah FROM $tbl");
    if($q){
        $totalPeserta += $q->fetch_assoc()['jumlah'];
    }
}

// ==========================================================
// TOTAL SESI
// ==========================================================

$q = $conn->query("
SELECT COUNT(DISTINCT sesi_pertandingan) jumlah
FROM (
    SELECT sesi_pertandingan FROM fast_building_sd
    UNION ALL
    SELECT sesi_pertandingan FROM fast_building_tk
    UNION ALL
    SELECT sesi_pertandingan FROM line_follower
    UNION ALL
    SELECT sesi_pertandingan FROM innovative_challenge
    UNION ALL
    SELECT sesi_pertandingan FROM creative_innovation_sd
    UNION ALL
    SELECT sesi_pertandingan FROM creative_innovation_smp
    UNION ALL
    SELECT sesi_pertandingan FROM creative_innovation_sma
    UNION ALL
    SELECT sesi_pertandingan FROM coding_scratch_sd
    UNION ALL
    SELECT sesi_pertandingan FROM sumo_1kg
    UNION ALL
    SELECT sesi_pertandingan FROM sumo_basic
    UNION ALL
    SELECT sesi_pertandingan FROM robot_soccer_junior
    UNION ALL
    SELECT sesi_pertandingan FROM robot_soccer_open_senior
) x
WHERE sesi_pertandingan IS NOT NULL
AND sesi_pertandingan<>''
");

$totalSesi = $q->fetch_assoc()['jumlah'];

// ==========================================================
// TOTAL PERTANDINGAN (Hanya Sumo & Soccer)
// ==========================================================

$pertandingan = 0;

foreach([
    "sumo_1kg",
    "sumo_basic",
    "robot_soccer_junior",
    "robot_soccer_open_senior"
] as $tbl){
    $q=$conn->query("SELECT COUNT(*) jumlah FROM $tbl");
    $pertandingan += ceil($q->fetch_assoc()['jumlah']/2);
}

// ==========================================================
// TOTAL PERTANDINGAN SELESAI
// ==========================================================

$selesai=0;

foreach([
    "sumo_1kg",
    "sumo_basic",
    "robot_soccer_junior",
    "robot_soccer_open_senior"
] as $tbl){
    $q=$conn->query("
    SELECT COUNT(*) jumlah
    FROM $tbl
    WHERE hasil_tanding IS NOT NULL
    AND hasil_tanding<>''
    ");
    $selesai += $q->fetch_assoc()['jumlah'];
}

$selesai = ceil($selesai/2);

include "../includes/header.php";
include "../includes/navbar.php";

?>
<style>
:root {
    --src-navy: #061a33;
    --src-blue: #0b4f8a;
    --src-blue-light: #1677c8;
    --src-gold: #d9a441;
    --src-gold-light: #f3d58a;
    --src-green: #16a36a;
    --src-bg: #f4f7fb;
    --src-card: #ffffff;
    --src-text: #142033;
    --src-muted: #6b778c;
    --src-border: #dfe6ef;
    --src-shadow: 0 12px 35px rgba(6,26,51,.08);
}

body {
    background:
        radial-gradient(circle at 5% 0%, rgba(22,119,200,.08), transparent 25%),
        radial-gradient(circle at 95% 5%, rgba(217,164,65,.09), transparent 24%),
        var(--src-bg);
    color: var(--src-text);
    overflow-x: hidden;
}

/* HERO */
.dashboard-header {
    position: relative;
    overflow: hidden;
    background:
        linear-gradient(135deg, rgba(6,26,51,.98), rgba(11,79,138,.94)),
        url('../img/bg-login.jpg') center/cover no-repeat;
    border: 1px solid rgba(217,164,65,.30);
    border-radius: 24px;
    padding: 30px 18px;
    color: #fff;
    margin-bottom: 26px;
    box-shadow: 0 18px 45px rgba(6,26,51,.16);
}

.dashboard-header::before {
    content: "";
    position: absolute;
    width: 360px;
    height: 360px;
    right: -110px;
    top: -180px;
    border: 48px solid rgba(217,164,65,.10);
    border-radius: 50%;
}

.dashboard-header::after {
    content: "";
    position: absolute;
    width: 220px;
    height: 220px;
    left: -110px;
    bottom: -150px;
    border: 32px solid rgba(22,163,106,.10);
    border-radius: 50%;
}

.header-bg-overlay {
    position: absolute;
    inset: 0;
    background: linear-gradient(135deg, rgba(6,26,51,.84), rgba(11,79,138,.78));
    backdrop-filter: blur(2px);
    z-index: 0;
}

.dashboard-header .position-relative {
    z-index: 2;
}

.dashboard-date {
    color: rgba(255,255,255,.68) !important;
    font-weight: 600;
}

.logo-wrapper {
    position: relative;
    display: inline-block;
}

.logo-wrapper::after {
    content: "";
    position: absolute;
    inset: 15%;
    background: rgba(217,164,65,.25);
    filter: blur(35px);
    border-radius: 50%;
    z-index: -1;
}

.dashboard-logo {
    max-height: 120px;
    width: auto;
    object-fit: contain;
    filter: drop-shadow(0 7px 18px rgba(0,0,0,.35));
    transition: transform .3s ease;
}

.dashboard-logo:hover {
    transform: scale(1.035);
}

.dashboard-title {
    font-size: clamp(24px, 4vw, 36px);
    font-weight: 850;
    margin-bottom: 8px;
    letter-spacing: -.02em;
    color: #fff;
}

.dashboard-title span {
    color: var(--src-gold-light);
    text-shadow: none;
}

.dashboard-subtitle {
    color: rgba(255,255,255,.70);
    font-size: clamp(13px, 1.5vw, 15px);
    line-height: 1.6;
}

.dashboard-user {
    background: rgba(255,255,255,.08) !important;
    border: 1px solid rgba(255,255,255,.14);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.05);
}

.dashboard-avatar {
    width: 38px !important;
    height: 38px !important;
    background: linear-gradient(135deg, var(--src-gold), #b98320) !important;
    color: #fff !important;
    box-shadow: 0 5px 16px rgba(217,164,65,.24);
}

/* METRIC CARDS */
.dashboard-card {
    position: relative;
    overflow: hidden;
    background: var(--src-card);
    border: 1px solid var(--src-border);
    border-radius: 18px;
    transition: all .25s ease;
    height: 100%;
    box-shadow: var(--src-shadow);
}

.dashboard-card::after {
    content: "";
    position: absolute;
    width: 90px;
    height: 90px;
    right: -35px;
    top: -35px;
    border-radius: 50%;
    border: 16px solid rgba(22,119,200,.06);
}

.dashboard-card:hover {
    transform: translateY(-4px);
    border-color: rgba(22,119,200,.28);
    box-shadow: 0 18px 38px rgba(6,26,51,.12);
}

.dashboard-card .card-body {
    position: relative;
    z-index: 2;
    padding: 22px 18px;
}

.icon-circle {
    width: 60px;
    height: 60px;
    border-radius: 16px;
    display: flex;
    justify-content: center;
    align-items: center;
    margin: 0 auto 15px;
    font-size: 25px;
    background: linear-gradient(135deg, rgba(22,119,200,.10), rgba(217,164,65,.10));
    color: var(--src-blue);
    border: 1px solid rgba(22,119,200,.16);
}

.card-title-dashboard {
    color: var(--src-muted);
    text-transform: uppercase;
    font-size: 11px;
    letter-spacing: 1px;
    margin-bottom: 6px;
    font-weight: 750;
}

.card-value {
    font-size: clamp(29px, 4vw, 40px);
    font-weight: 850;
    color: var(--src-navy);
}

.card-footer-mini {
    margin-top: 8px;
    font-size: 11px;
    color: var(--src-muted);
}

/* COMMON CARDS */
.card-greentech {
    background: rgba(255,255,255,.96);
    border: 1px solid var(--src-border);
    color: var(--src-text);
    border-radius: 18px;
    box-shadow: var(--src-shadow);
}

.card-greentech .card-header {
    background: linear-gradient(180deg, #fff, #f8fafc);
    border-bottom: 1px solid var(--src-border);
    color: var(--src-navy);
    font-weight: 750;
    padding: 15px 20px;
    border-radius: 18px 18px 0 0;
}

.card-greentech .card-header h5 {
    color: var(--src-navy);
    font-size: 15px;
}

/* BUTTONS */
.btn-greentech-primary {
    background: linear-gradient(135deg, var(--src-blue-light), var(--src-blue));
    border: none;
    color: #fff;
    font-weight: 750;
    border-radius: 10px;
    transition: .2s ease;
    box-shadow: 0 6px 16px rgba(11,79,138,.16);
}

.btn-greentech-primary:hover {
    color: #fff;
    transform: translateY(-1px);
    box-shadow: 0 9px 22px rgba(11,79,138,.25);
}

.btn-greentech-accent {
    background: linear-gradient(135deg, var(--src-gold), #b98320);
    border: none;
    color: #fff;
    font-weight: 750;
    border-radius: 10px;
    transition: .2s ease;
    box-shadow: 0 6px 16px rgba(217,164,65,.18);
}

.btn-greentech-accent:hover {
    color: #fff;
    transform: translateY(-1px);
    box-shadow: 0 9px 22px rgba(217,164,65,.26);
}

/* CATEGORY */
.category-box {
    background: #fff;
    border: 1px solid var(--src-border);
    border-radius: 12px;
    padding: 13px 10px;
    text-align: center;
    color: var(--src-text);
    font-size: 12px;
    font-weight: 650;
    transition: .2s ease;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 52px;
}

.category-box:hover {
    border-color: rgba(22,119,200,.35);
    background: #f5f9fd;
    color: var(--src-blue);
    transform: translateY(-2px);
    box-shadow: 0 7px 18px rgba(6,26,51,.07);
}

.bg-dark-transparent {
    background: rgba(255,255,255,.08);
}

/* RESPONSIVE */
@media (min-width: 768px) {
    .dashboard-header {
        padding: 42px;
    }

    .dashboard-logo {
        max-height: 175px;
    }
}

@media (max-width: 767.98px) {
    .dashboard-header {
        border-radius: 18px;
        padding: 25px 15px;
    }

    .dashboard-title {
        font-size: 24px;
    }

    .dashboard-card .card-body {
        padding: 18px 12px;
    }

    .icon-circle {
        width: 54px;
        height: 54px;
        font-size: 22px;
    }

    .card-value {
        font-size: 29px;
    }
}
</style>

<div class="container-fluid px-3 px-md-4 py-4">

   <div class="dashboard-header text-center my-2">
    <!-- Background Layer & Glow Effect -->
    <div class="header-bg-overlay"></div>
    
    <div class="position-relative z-1">
        <!-- Tanggal di Pojok Kanan Atas -->
        <div class="dashboard-date text-end opacity-75 d-none d-md-block">
            <?= date('l') ?><br>
            <?= date('d F Y') ?>
        </div>

        <!-- Logo SRC di Tengah -->
        <div class="mb-3 d-flex justify-content-center">
            <div class="logo-wrapper">
                <img src="../assets/img/logo.png" alt="SRC 2026 Logo" class="dashboard-logo img-fluid">
            </div>
        </div>

        <!-- Judul & Subtitle -->
        <h1 class="dashboard-title fw-bold mb-2">
            🏆 SRC <span>2026 Tournament Management</span>
        </h1>
        <p class="dashboard-subtitle mx-auto mb-3" style="max-width: 600px;">
            Smart Dashboard Sukabumi Robotic Competition 2026 untuk mengelola peserta, sesi pertandingan, bracket, dan hasil kompetisi robot secara terintegrasi.
        </p>

        <!-- Status User Logged In -->
        <div class="dashboard-user d-inline-flex align-items-center gap-2 px-3 py-2 rounded-pill bg-dark-transparent">
            <div class="dashboard-avatar rounded-circle d-flex align-items-center justify-content-center fw-bold text-dark" style="width: 36px; height: 36px; font-size: 15px; background-color: var(--neon-green);">
                <?= strtoupper(substr($_SESSION['admin_name'] ?? 'A', 0, 1)); ?>
            </div>
            <div class="text-start">
                <div style="font-size:11px; color:var(--muted);">Logged in as</div>
                <div style="font-size:14px; font-weight:700; color:#fff; line-height: 1.1;">
                    <?= htmlspecialchars($_SESSION['admin_name'] ?? 'Administrator'); ?>
                </div>
            </div>
        </div>
    </div>
</div>

    <!-- METRICS SECTION -->
    <div class="row g-3 g-md-4">
        <div class="col-6 col-lg-3">
            <div class="dashboard-card">
                <div class="card-body text-center">
                    <div class="icon-circle">👥</div>
                    <div class="card-title-dashboard">Total Peserta</div>
                    <div class="card-value"><?= number_format($totalPeserta) ?></div>
                    <div class="card-footer-mini">Seluruh Kategori</div>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="dashboard-card">
                <div class="card-body text-center">
                    <div class="icon-circle">📋</div>
                    <div class="card-title-dashboard">Total Sesi</div>
                    <div class="card-value"><?= number_format($totalSesi) ?></div>
                    <div class="card-footer-mini">Jadwal Pertandingan</div>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="dashboard-card">
                <div class="card-body text-center">
                    <div class="icon-circle" style="width: 55px; height: 55px; border-radius: 50%; display: flex; justify-content: center; align-items: center; margin: 0 auto 15px auto; font-size: 24px; background: rgba(0, 255, 136, 0.1); color: var(--neon-green); border: 1px solid rgba(0, 255, 136, 0.2);">🏆</div>
                    <div class="card-title-dashboard">Total Bracket</div>
                    <div class="card-value"><?= number_format($pertandingan) ?></div>
                    <div class="card-footer-mini">Knockout Match</div>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="dashboard-card">
                <div class="card-body text-center">
                    <div class="icon-circle">✅</div>
                    <div class="card-title-dashboard">Match Selesai</div>
                    <div class="card-value"><?= number_format($selesai) ?></div>
                    <div class="card-footer-mini">Pertandingan Selesai</div>
                </div>
            </div>
        </div>
    </div>

    <!-- QUICK MENU SECTION -->
    <div class="card card-greentech shadow mt-4">
        <div class="card-header">
            <h5 class="mb-0">⚡ Menu Cepat</h5>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <a href="../peserta/index.php" class="btn btn-greentech-accent w-100 py-2.5">
                        👥 Kelola Peserta
                    </a>
                </div>
                <div class="col-12 col-md-4">
                    <a href="../sesi/index.php" class="btn btn-greentech-primary w-100 py-2.5">
                        📋 Kelola Sesi
                    </a>
                </div>
                <div class="col-12 col-md-4">
                    <a href="../bracket/index.php" class="btn btn-greentech-accent w-100 py-2.5">
                        🏆 Kelola Bracket
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- CATEGORIES SECTION -->
    <div class="card card-greentech shadow mt-4 mb-4">
        <div class="card-header">
            <h5 class="mb-0">🤖 Kategori Tournament</h5>
        </div>
        <div class="card-body">
            <div class="row g-2 g-md-3">
                <?php
                $kategoriList = [
                    "Fast Building SD",
                    "Fast Building TK",
                    "Line Follower",
                    "Innovative Challenge",
                    "Creative Innovation SD",
                    "Creative Innovation SMP",
                    "Creative Innovation SMA",
                    "Coding Scratch SD",
                    "Sumo 1 Kg",
                    "Sumo Basic",
                    "Robot Soccer Junior",
                    "Robot Soccer Senior"
                ];

                foreach($kategoriList as $kat){
                    echo "
                    <div class='col-6 col-md-4 col-lg-3'>
                        <div class='category-box'>
                            $kat
                        </div>
                    </div>
                    ";
                }
                ?>
            </div>
        </div>
    </div>

</div>

<?php include "../includes/footer.php"; ?>