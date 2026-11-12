<?php
// ==========================================
// NAVBAR TOURNAMENT - GREENTECH & AI SRC 2026
// File: includes/navbar.php
// ==========================================

$currentPage   = basename($_SERVER['PHP_SELF']);
$currentFolder = basename(dirname($_SERVER['PHP_SELF']));
?>

<!-- FontAwesome CDN for Icons -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<nav class="navbar navbar-expand-lg sticky-top navbar-greentech">
    <div class="container-fluid px-4">

        <!-- BRAND & LOGO -->
        <a class="navbar-brand d-flex align-items-center" href="../admin/dashboard.php">
    <div class="brand-icon-wrapper me-3">
        <!-- Mengganti ikon font-awesome dengan gambar logo -->
        <img src="../assets/img/logo.png" alt="Logo SRC 2026" class="brand-logo" style="max-height: 40px; width: auto;">
    </div>
    <div class="brand-text">
        <span class="brand-title">SRC <span class="text-accent">2026</span></span>
        <span class="brand-subtitle"><i class="fa-solid fa-leaf text-success me-1"></i>GreenTech & AI Competition</span>
    </div>
</a>

        <!-- MOBILE TOGGLER -->
        <button class="navbar-toggler custom-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSRC2026" aria-controls="navbarSRC2026" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"><i class="fa-solid fa-bars text-accent fs-4"></i></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarSRC2026">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-4">

                <!-- DASHBOARD -->
                <li class="nav-item">
                    <a class="nav-link <?= ($currentFolder == 'admin') ? 'active' : '' ?>" href="../admin/dashboard.php">
                        <i class="fa-solid fa-chart-line me-2 nav-icon"></i>Dashboard
                    </a>
                </li>

                <!-- PESERTA -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= ($currentFolder == 'peserta') ? 'active' : '' ?>" href="#" id="pesertaDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fa-solid fa-users-gear me-2 nav-icon"></i>Peserta
                    </a>
                    <ul class="dropdown-menu dropdown-menu-dark custom-dropdown" aria-labelledby="pesertaDropdown">
                        <li>
                            <a class="dropdown-item dropdown-header-item" href="../peserta/index.php">
                                <i class="fa-solid fa-list-check me-2"></i>Semua Peserta
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        
                        <!-- KATEGORI PESERTA -->
                
                        <li><a class="dropdown-item" href="../peserta/index.php?kategori=fastbuilding-sd"><i class="fa-solid fa-cubes me-2 text-accent"></i>Fast Building SD</a></li>
                        <li><a class="dropdown-item" href="../peserta/index.php?kategori=fastbuilding-tk"><i class="fa-solid fa-cubes me-2 text-accent"></i>Fast Building TK</a></li>
                        <li><a class="dropdown-item" href="../peserta/index.php?kategori=line-follower"><i class="fa-solid fa-route me-2 text-accent"></i>Line Follower | 12-18 Tahun</a></li>
                        <li><a class="dropdown-item" href="../peserta/index.php?kategori=innovative-challenge"><i class="fa-solid fa-lightbulb me-2 text-accent"></i>Innovative Challenge</a></li>
                        <li><a class="dropdown-item" href="../peserta/index.php?kategori=creative-innovation-sd"><i class="fa-solid fa-brain me-2 text-accent"></i>Creative Innovation SD/MI</a></li>
                        <li><a class="dropdown-item" href="../peserta/index.php?kategori=creative-innovation-smp"><i class="fa-solid fa-brain me-2 text-accent"></i>Creative Innovation SMP</a></li>
                        <li><a class="dropdown-item" href="../peserta/index.php?kategori=creative-innovation-sma"><i class="fa-solid fa-brain me-2 text-accent"></i>Creative Innovation SMA/MA</a></li>
                        <li><a class="dropdown-item" href="../peserta/index.php?kategori=robot-soccer-open-senior"><i class="fa-solid fa-futbol me-2 text-accent"></i>Robot Soccer Open Senior</a></li>
                        <li><a class="dropdown-item" href="../peserta/index.php?kategori=robot-soccer-junior"><i class="fa-solid fa-futbol me-2 text-accent"></i>Robot Soccer Junior SD/MI</a></li>
                        <li><a class="dropdown-item" href="../peserta/index.php?kategori=sumo-1kg"><i class="fa-solid fa-hand-fist me-2 text-accent"></i>Sumo 1 Kg</a></li>
                        <li><a class="dropdown-item" href="../peserta/index.php?kategori=sumo-basic"><i class="fa-solid fa-hand-fist me-2 text-accent"></i>Sumo Basic</a></li>
                        <li><a class="dropdown-item" href="../peserta/index.php?kategori=coding-scratch-sd"><i class="fa-solid fa-code me-2 text-accent"></i>Coding Scratch SD</a></li>
                    </ul>
                </li>

                <!-- SESI -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= ($currentFolder == 'sesi') ? 'active' : '' ?>" href="#" id="sesiDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fa-solid fa-clock-rotate-left me-2 nav-icon"></i>Sesi
                    </a>
                    <ul class="dropdown-menu dropdown-menu-dark custom-dropdown" aria-labelledby="sesiDropdown">
                        <li>
                            <a class="dropdown-item dropdown-header-item" href="../sesi/index.php">
                                <i class="fa-solid fa-calendar-days me-2"></i>Semua Sesi
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        
                        <!-- KATEGORI SESI -->
                        <li><a class="dropdown-item" href="../sesi/index.php?kategori=fastbuilding-sd"><i class="fa-solid fa-cubes me-2 text-accent"></i>Fast Building SD</a></li>
                        <li><a class="dropdown-item" href="../sesi/index.php?kategori=fastbuilding-tk"><i class="fa-solid fa-cubes me-2 text-accent"></i>Fast Building TK</a></li>
                        <li><a class="dropdown-item" href="../sesi/index.php?kategori=line-follower"><i class="fa-solid fa-route me-2 text-accent"></i>Line Follower | 12-18 Tahun</a></li>
                        <li><a class="dropdown-item" href="../sesi/index.php?kategori=innovative-challenge"><i class="fa-solid fa-lightbulb me-2 text-accent"></i>Innovative Challenge</a></li>
                        <li><a class="dropdown-item" href="../sesi/index.php?kategori=creative-innovation-sd"><i class="fa-solid fa-brain me-2 text-accent"></i>Creative Innovation SD/MI</a></li>
                        <li><a class="dropdown-item" href="../sesi/index.php?kategori=creative-innovation-smp"><i class="fa-solid fa-brain me-2 text-accent"></i>Creative Innovation SMP</a></li>
                        <li><a class="dropdown-item" href="../sesi/index.php?kategori=creative-innovation-sma"><i class="fa-solid fa-brain me-2 text-accent"></i>Creative Innovation SMA/MA</a></li>
                        <li><a class="dropdown-item" href="../sesi/index.php?kategori=robot-soccer-open-senior"><i class="fa-solid fa-futbol me-2 text-accent"></i>Robot Soccer Open Senior</a></li>
                        <li><a class="dropdown-item" href="../sesi/index.php?kategori=robot-soccer-junior"><i class="fa-solid fa-futbol me-2 text-accent"></i>Robot Soccer Junior SD/MI</a></li>
                        <li><a class="dropdown-item" href="../sesi/index.php?kategori=sumo-1kg"><i class="fa-solid fa-hand-fist me-2 text-accent"></i>Sumo 1 Kg</a></li>
                        <li><a class="dropdown-item" href="../sesi/index.php?kategori=sumo-basic"><i class="fa-solid fa-hand-fist me-2 text-accent"></i>Sumo Basic</a></li>
                        <li><a class="dropdown-item" href="../sesi/index.php?kategori=coding-scratch-sd"><i class="fa-solid fa-code me-2 text-accent"></i>Coding Scratch SD</a></li>
                    </ul>
                </li>

                <!-- BAGAN (BRACKET) -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= ($currentFolder == 'bracket') ? 'active' : '' ?>" href="#" id="baganDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fa-solid fa-sitemap me-2 nav-icon"></i>Bagan
                    </a>
                    <ul class="dropdown-menu dropdown-menu-dark custom-dropdown" aria-labelledby="baganDropdown">
                        <li>
                            <a class="dropdown-item dropdown-header-item" href="../bracket/index.php">
                                <i class="fa-solid fa-diagram-project me-2"></i>Semua Bagan
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        
                        <!-- KATEGORI BAGAN -->
                        <li><a class="dropdown-item" href="../bracket/sumobasic_group.php?kategori=Sumo Basic"><i class="fa-solid fa-hand-fist me-2 text-accent"></i>Sumo Basic</a></li>
                        <li><a class="dropdown-item" href="../bracket/sumo1kg_group.php?kategori=Sumo 1 Kg"><i class="fa-solid fa-hand-fist me-2 text-accent"></i>Sumo 1 Kg</a></li>
                        <li><a class="dropdown-item" href="../bracket/soccerjunior.php"><i class="fa-solid fa-futbol me-2 text-accent"></i>Robot Soccer Junior SD/MI</a></li>
                        <li><a class="dropdown-item" href="../bracket/soccersenior.php"><i class="fa-solid fa-futbol me-2 text-accent"></i>Robot Soccer Open Senior</a></li>
                        
                    </ul>
                </li>
                
            </ul>
        
            <!-- SYSTEM STATUS & USER PROFILE -->
            <div class="d-flex align-items-center gap-3 mt-3 mt-lg-0 border-top border-lg-0 pt-3 pt-lg-0" style="border-color:rgba(255,255,255,.12) !important;">
                
                <!-- AI System Pulse Status Indicator -->
                

                <!-- Admin Profile Card -->
                <div class="user-card d-flex align-items-center px-3 py-1 rounded-pill">
                    <div class="user-avatar me-2">
                        <i class="fa-solid fa-user-astronaut text-accent"></i>
                    </div>
                    <div class="user-info text-start me-3">
                        <span class="d-block small text-muted lh-1" style="font-size: 10px;">OPERATOR</span>
                        <strong class="text-light fs-7">
                            <?= htmlspecialchars($_SESSION["admin_name"] ?? "Admin") ?>
                        </strong>
                    </div>
                </div>

                <!-- Logout Button -->
                <a href="../admin/logout.php" class="btn btn-logout rounded-pill px-3 py-2" onclick="return confirm('Apakah Anda yakin ingin logout dari sistem SRC 2026?')">
                    <i class="fa-solid fa-power-off me-1"></i> <span class="d-lg-none d-xl-inline">Logout</span>
                </a>

            </div>
        </div>
    </div>
</nav>

<!-- STYLES GREENTECH & AI -->
<style>
:root {
    --src-navy: #061a33;
    --src-blue: #0b4f8a;
    --src-blue-light: #1677c8;
    --src-gold: #d9a441;
    --src-gold-light: #f2d27d;
    --src-green: #16a36a;
    --src-white: #ffffff;
    --src-muted: #aab7c8;
    --src-border: rgba(255,255,255,.12);
}

/* ===============================
   SRC 2026 ELEGANT NAVBAR
   =============================== */
.navbar-greentech {
    position: relative;
    background:
        linear-gradient(110deg, rgba(6,26,51,.98), rgba(11,79,138,.96)) !important;
    border-bottom: 1px solid rgba(217,164,65,.35);
    box-shadow: 0 8px 30px rgba(6,26,51,.22);
    padding-top: 9px;
    padding-bottom: 9px;
    transition: .3s ease;
}

.navbar-greentech::after {
    content: "";
    position: absolute;
    left: 0;
    right: 0;
    bottom: -1px;
    height: 2px;
    background: linear-gradient(90deg,
        transparent,
        var(--src-gold),
        var(--src-blue-light),
        var(--src-green),
        transparent);
    opacity: .85;
}

.navbar-greentech .container-fluid {
    position: relative;
    z-index: 2;
}

/* Brand */
.navbar-brand {
    min-width: 225px;
    text-decoration: none;
}

.brand-icon-wrapper {
    width: 45px;
    height: 45px;
    flex: 0 0 45px;
    padding: 5px;
    background: rgba(255,255,255,.10);
    border: 1px solid rgba(217,164,65,.65);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow:
        0 5px 18px rgba(0,0,0,.18),
        0 0 0 3px rgba(217,164,65,.06);
}

.brand-logo {
    max-height: 34px !important;
    width: auto;
    object-fit: contain;
}

.brand-title {
    font-weight: 850;
    font-size: 21px;
    letter-spacing: .8px;
    color: var(--src-white);
    display: block;
    line-height: 1;
}

.brand-title .text-accent {
    color: var(--src-gold-light) !important;
    text-shadow: none;
}

.brand-subtitle {
    font-size: 9.5px;
    color: rgba(255,255,255,.68);
    letter-spacing: .35px;
    font-weight: 550;
    display: block;
    margin-top: 5px;
}

.brand-subtitle .text-success {
    color: #6fe0ad !important;
}

/* Main navigation */
.navbar-greentech .navbar-nav {
    gap: 3px;
}

.navbar-greentech .nav-link {
    position: relative;
    color: rgba(255,255,255,.80) !important;
    font-weight: 650;
    font-size: 13px;
    padding: 9px 13px !important;
    border-radius: 10px;
    display: flex;
    align-items: center;
    transition: .2s ease;
}

.navbar-greentech .nav-icon {
    color: #a9c7e4;
    transition: .2s ease;
}

.navbar-greentech .nav-link:hover {
    color: #fff !important;
    background: rgba(255,255,255,.08);
}

.navbar-greentech .nav-link:hover .nav-icon {
    color: var(--src-gold-light);
    transform: translateY(-1px);
}

.navbar-greentech .nav-link.active {
    color: #fff !important;
    background: linear-gradient(135deg,
        rgba(217,164,65,.20),
        rgba(22,119,200,.22));
    border: 1px solid rgba(217,164,65,.30);
    box-shadow: inset 0 0 0 1px rgba(255,255,255,.03);
}

.navbar-greentech .nav-link.active .nav-icon {
    color: var(--src-gold-light);
}

/* Dropdown */
.custom-dropdown {
    background: rgba(6,26,51,.98) !important;
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border: 1px solid rgba(217,164,65,.25) !important;
    border-radius: 14px !important;
    box-shadow: 0 18px 45px rgba(0,0,0,.30) !important;
    min-width: 290px;
    max-height: 480px;
    overflow-y: auto;
    padding: 8px;
}

.dropdown-header-item {
    font-weight: 750 !important;
    color: #fff !important;
    background: linear-gradient(135deg,
        rgba(217,164,65,.16),
        rgba(22,119,200,.12));
    border: 1px solid rgba(255,255,255,.07);
    border-radius: 9px;
}

.custom-dropdown .dropdown-item {
    color: rgba(255,255,255,.78);
    font-size: 12.5px;
    font-weight: 520;
    padding: 8px 11px;
    border-radius: 8px;
    transition: .18s ease;
    white-space: normal;
}

.custom-dropdown .dropdown-item i {
    width: 18px;
    text-align: center;
}

.custom-dropdown .dropdown-item:hover {
    background: linear-gradient(90deg,
        rgba(22,119,200,.22),
        rgba(217,164,65,.10)) !important;
    color: #fff !important;
    transform: translateX(3px);
}

.custom-dropdown .text-accent {
    color: var(--src-gold-light) !important;
    text-shadow: none;
}

.custom-dropdown .dropdown-divider {
    border-color: rgba(255,255,255,.10);
}

.custom-dropdown::-webkit-scrollbar {
    width: 5px;
}

.custom-dropdown::-webkit-scrollbar-track {
    background: transparent;
}

.custom-dropdown::-webkit-scrollbar-thumb {
    background: rgba(217,164,65,.55);
    border-radius: 10px;
}

/* Operator */
.user-card {
    background: rgba(255,255,255,.07) !important;
    border: 1px solid rgba(255,255,255,.12) !important;
    box-shadow: inset 0 1px 0 rgba(255,255,255,.04);
}

.user-avatar {
    width: 30px;
    height: 30px;
    background: linear-gradient(135deg,
        rgba(217,164,65,.18),
        rgba(22,119,200,.18));
    border: 1px solid rgba(217,164,65,.25);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
}

.user-avatar .text-accent {
    color: var(--src-gold-light) !important;
    text-shadow: none;
}

.user-info .text-muted {
    color: rgba(255,255,255,.50) !important;
}

.user-info strong {
    color: #fff !important;
}

/* Logout */
.btn-logout {
    background: rgba(255,255,255,.06);
    border: 1px solid rgba(255,110,110,.35);
    color: #ffb0b0;
    font-size: 12px;
    font-weight: 700;
    transition: .2s ease;
}

.btn-logout:hover {
    background: #d84a4a;
    color: #fff;
    border-color: #d84a4a;
    box-shadow: 0 7px 20px rgba(216,74,74,.25);
}

/* Mobile toggler */
.custom-toggler {
    border: 1px solid rgba(217,164,65,.35);
    background: rgba(255,255,255,.05);
    border-radius: 9px;
    padding: 5px 9px;
}

.custom-toggler:hover {
    background: rgba(255,255,255,.10);
}

.custom-toggler .text-accent {
    color: var(--src-gold-light) !important;
    text-shadow: none;
}

/* Remove old green glow variables/effects visually */
.navbar-greentech .text-success {
    color: #6fe0ad !important;
}

@media (max-width: 991.98px) {
    .navbar-greentech .navbar-collapse {
        margin-top: 10px;
        padding-top: 10px;
        border-top: 1px solid rgba(255,255,255,.10);
    }

    .navbar-greentech .navbar-nav {
        gap: 2px;
    }

    .navbar-greentech .nav-link {
        padding: 10px 12px !important;
    }

    .custom-dropdown {
        min-width: 100%;
        max-height: 310px;
        box-shadow: none !important;
        margin-top: 3px;
    }

    .navbar-brand {
        min-width: 0;
    }
}

@media (max-width: 575.98px) {
    .brand-icon-wrapper {
        width: 40px;
        height: 40px;
        flex-basis: 40px;
    }

    .brand-logo {
        max-height: 30px !important;
    }

    .brand-title {
        font-size: 18px;
    }

    .brand-subtitle {
        font-size: 8px;
    }
}
</style>