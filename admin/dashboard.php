<?php
require "../includes/auth.php";
require "../config/database.php";

// Proses pembuatan akun juri
$pesanJuri = "";
$tipePesanJuri = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["buat_akun_juri"])) {

    $nama = trim($_POST["nama_juri"] ?? "");
    $username = trim($_POST["username_juri"] ?? "");
    $email = trim($_POST["email_juri"] ?? "");
    $password = $_POST["password_juri"] ?? "";

    if ($nama === "" || $username === "" || $password === "") {

        $pesanJuri = "Nama, username, dan password wajib diisi.";
        $tipePesanJuri = "danger";

    } elseif (strlen($password) < 8) {

        $pesanJuri = "Password minimal 8 karakter.";
        $tipePesanJuri = "danger";

    } else {

        $check = $conn->prepare("
            SELECT id FROM judges WHERE username = ?
        ");

        $check->bind_param("s", $username);
        $check->execute();

        $existing = $check->get_result();

        if ($existing->num_rows > 0) {

            $pesanJuri = "Username sudah digunakan.";
            $tipePesanJuri = "danger";

        } else {

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $emailValue = $email !== "" ? $email : null;
            $adminId = (int) $_SESSION["admin"];

            $insert = $conn->prepare("
                INSERT INTO judges
                (nama, username, password, email, status, created_by)
                VALUES (?, ?, ?, ?, 'aktif', ?)
            ");

            $insert->bind_param(
                "ssssi",
                $nama,
                $username,
                $hash,
                $emailValue,
                $adminId
            );

            if ($insert->execute()) {
                $pesanJuri = "Akun juri berhasil dibuat.";
                $tipePesanJuri = "success";
            } else {
                $pesanJuri = "Gagal membuat akun juri.";
                $tipePesanJuri = "danger";
            }

            $insert->close();
        }

        $check->close();
    }
}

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

.admin-sidebar {
    position: fixed;
    z-index: 10;
    top: 0;
    bottom: 0;
    width: 250px;
    padding: 26px 18px;
    overflow-y: auto;
    color: #fff;
    background: linear-gradient(165deg, #061a33, #0b3e70);
    box-shadow: 8px 0 30px rgba(6,26,51,.10);
}

.admin-sidebar::after {
    position: absolute;
    top: 0;
    right: 0;
    width: 3px;
    height: 100%;
    background: linear-gradient(180deg, #f3d58a, rgba(217,164,65,.08));
    content: "";
}

.admin-sidebar-title {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0 0 36px;
    color: #fff;
    font-size: 19px;
    font-weight: 800;
}

.admin-sidebar-title i {
    width: 38px;
    height: 38px;
    display: grid;
    place-items: center;
    border: 1px solid rgba(243,213,138,.35);
    border-radius: 12px;
    background: rgba(255,255,255,.08);
    color: #f3d58a;
}

.admin-sidebar-nav {
    display: grid;
    gap: 7px;
}

.admin-sidebar-nav a,
.admin-sidebar-group summary {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 14px;
    border: 1px solid transparent;
    border-radius: 10px;
    color: rgba(255,255,255,.73);
    text-decoration: none;
    font-size: 13px;
    font-weight: 650;
    transition: .2s ease;
    cursor: pointer;
    list-style: none;
}

.admin-sidebar-group summary::-webkit-details-marker {
    display: none;
}

.admin-sidebar-group summary::marker {
    content: "";
}

.admin-sidebar-nav a:hover,
.admin-sidebar-nav a.active,
.admin-sidebar-group summary:hover {
    border-color: rgba(243,213,138,.18);
    background: linear-gradient(100deg, rgba(217,164,65,.17), rgba(22,119,200,.16));
    color: #fff;
}

.admin-sidebar-nav a.active,
.admin-sidebar-group[open] summary {
    box-shadow: inset 3px 0 #e0b750;
}

.admin-sidebar-nav a i,
.admin-sidebar-group summary i {
    width: 20px;
    color: #f3d58a;
    text-align: center;
}

.admin-sidebar-group .submenu-indicator {
    margin-left: auto;
    transition: transform .2s ease;
}

.admin-sidebar-group[open] .submenu-indicator {
    transform: rotate(180deg);
}

.admin-sidebar-submenu {
    display: grid;
    gap: 4px;
    margin: 4px 0 4px 14px;
    padding-left: 10px;
    border-left: 1px solid rgba(243,213,138,.25);
}

.admin-sidebar-submenu a {
    padding: 9px 10px;
    font-size: 12px;
}

.admin-main {
    display: flex;
    flex-direction: column;
    min-height: 100vh;
    margin-left: 250px;
}

/* HERO */
.dashboard-header {
    position: relative;
    overflow: hidden;
    background: linear-gradient(120deg, #061a33 0%, #0b4f8a 68%, #1677c8 100%);
    border: 1px solid rgba(217,164,65,.30);
    border-radius: 24px;
    padding: 30px;
    color: #fff;
    margin-bottom: 28px;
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

.dashboard-shell {
    max-width: 1480px;
    margin: 0 auto;
    width: 100%;
}

.dashboard-hero-content {
    position: relative;
    z-index: 2;
}

.dashboard-hero-logo {
    width: 82px;
    height: 82px;
    padding: 10px;
    object-fit: contain;
    border: 1px solid rgba(255,255,255,.18);
    border-radius: 20px;
    background: rgba(255,255,255,.10);
    box-shadow: 0 10px 24px rgba(0,0,0,.15);
}

.dashboard-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: var(--src-gold-light);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .12em;
    text-transform: uppercase;
}

.dashboard-heading {
    margin: 8px 0;
    color: #fff;
    font-size: clamp(24px, 3vw, 34px);
    font-weight: 800;
    letter-spacing: -.03em;
}

.dashboard-heading span {
    color: var(--src-gold-light);
}

.dashboard-date-card {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    padding: 10px 14px;
    color: rgba(255,255,255,.85);
    background: rgba(255,255,255,.09);
    border: 1px solid rgba(255,255,255,.14);
    border-radius: 12px;
    font-size: 13px;
    font-weight: 650;
}

.dashboard-date-card i {
    color: var(--src-gold-light);
}

.dashboard-subtitle {
    color: rgba(255,255,255,.70);
    font-size: clamp(13px, 1.5vw, 15px);
    line-height: 1.6;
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

.icon-circle.icon-gold {
    color: #a87516;
    background: linear-gradient(135deg, rgba(217,164,65,.16), rgba(243,213,138,.20));
    border-color: rgba(217,164,65,.28);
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

.dashboard-section-title {
    display: flex;
    align-items: center;
    gap: 10px;
}

.dashboard-section-title i {
    color: var(--src-blue-light);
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

/* RESPONSIVE */
@media (min-width: 768px) {
    .dashboard-header {
        padding: 42px;
    }
}

@media (max-width: 767.98px) {
    .admin-sidebar {
        position: sticky;
        top: 0;
        bottom: auto;
        display: block;
        width: 100%;
        padding: 12px 16px;
    }

    .admin-sidebar::after {
        top: auto;
        bottom: 0;
        width: 100%;
        height: 2px;
    }

    .admin-sidebar-title {
        margin: 0 0 8px;
        font-size: 16px;
    }

    .admin-sidebar-title i {
        width: 32px;
        height: 32px;
    }

    .admin-sidebar-nav {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }

    .admin-sidebar-nav a {
        flex: 1 1 auto;
        justify-content: center;
        padding: 9px 10px;
        font-size: 11px;
    }

    .admin-sidebar-nav a.active {
        box-shadow: inset 0 -2px #e0b750;
    }

    .admin-main {
        margin-left: 0;
    }

    .dashboard-header {
        border-radius: 18px;
        padding: 22px 18px;
    }

    .dashboard-hero-logo {
        width: 64px;
        height: 64px;
        border-radius: 16px;
    }

    .dashboard-date-card {
        font-size: 12px;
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

@media (prefers-reduced-motion: reduce) {
    .dashboard-card,
    .category-box {
        transition: none;
    }
}
</style>

<aside class="admin-sidebar" aria-label="Navigasi admin">
    <h2 class="admin-sidebar-title">
        <i class="fa-solid fa-robot" aria-hidden="true"></i>
        SRC 2026
    </h2>
    <nav class="admin-sidebar-nav">
        <a href="dashboard.php" class="active" aria-current="page">
            <i class="fa-solid fa-house" aria-hidden="true"></i>Dashboard
        </a>
        <a href="judges.php">
            <i class="fa-solid fa-users-gear" aria-hidden="true"></i>Manajemen Juri
        </a>
        <a href="../peserta/index.php">
            <i class="fa-solid fa-users" aria-hidden="true"></i>Peserta
        </a>
        <a href="articles.php">
            <i class="fa-solid fa-newspaper" aria-hidden="true"></i>Kelola Artikel
        </a>
        <a href="categories.php">
            <i class="fa-solid fa-shapes" aria-hidden="true"></i>Kategori Lomba
        </a>
        <details class="admin-sidebar-group">
            <summary>
                <i class="fa-solid fa-trophy" aria-hidden="true"></i>
                <span>Manajemen Lomba</span>
                <i class="fa-solid fa-chevron-down submenu-indicator" aria-hidden="true"></i>
            </summary>
            <div class="admin-sidebar-submenu">
                <a href="../sesi/index.php">
                    <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>Sesi
                </a>
                <a href="../bracket/index.php">
                    <i class="fa-solid fa-sitemap" aria-hidden="true"></i>Bagan
                </a>
            </div>
        </details>
        <a href="logout.php">
            <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>Logout
        </a>
    </nav>
</aside>

<main class="admin-main">
<div class="container-fluid px-3 px-md-4 py-4 dashboard-shell">
    <?php if ($pesanJuri !== ""): ?>
        <div class="alert alert-<?= htmlspecialchars($tipePesanJuri) ?> alert-dismissible fade show shadow-sm" role="alert">
            <?= htmlspecialchars($pesanJuri) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    <?php endif; ?>

    <section class="dashboard-header" aria-labelledby="dashboard-heading">
        <div class="row align-items-center g-4 dashboard-hero-content">
            <div class="col-auto d-none d-sm-block">
                <img src="../assets/img/logo.png" alt="Logo SRC 2026" class="dashboard-hero-logo">
            </div>
            <div class="col">
                <div class="dashboard-eyebrow">
                    <i class="fa-solid fa-trophy" aria-hidden="true"></i>
                     Robotic Competition Management
                </div>
                <h1 class="dashboard-heading" id="dashboard-heading">
                    Selamat datang, <span><?= htmlspecialchars($_SESSION["admin_name"] ?? "Admin") ?></span>
                </h1>
                <p class="dashboard-subtitle mb-0">
                    Pengelolaan Management System perlombaan.
                </p>
            </div>
            <div class="col-12 col-md-auto">
                <div class="dashboard-date-card">
                    <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                    <span><?= htmlspecialchars(date('d/m/Y')) ?></span>
                </div>
            </div>
        </div>
    </section>

    <!-- METRICS SECTION -->
    <div class="row g-3 g-md-4">
        <div class="col-6 col-lg-3">
            <div class="dashboard-card">
                <div class="card-body text-center">
                    <div class="icon-circle"><i class="fa-solid fa-users" aria-hidden="true"></i></div>
                    <div class="card-title-dashboard">Total Peserta</div>
                    <div class="card-value"><?= number_format($totalPeserta) ?></div>
                    <div class="card-footer-mini">Seluruh Kategori</div>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="dashboard-card">
                <div class="card-body text-center">
                    <div class="icon-circle"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i></div>
                    <div class="card-title-dashboard">Total Sesi</div>
                    <div class="card-value"><?= number_format($totalSesi) ?></div>
                    <div class="card-footer-mini">Jadwal Pertandingan</div>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="dashboard-card">
                <div class="card-body text-center">
                    <div class="icon-circle icon-gold"><i class="fa-solid fa-trophy" aria-hidden="true"></i></div>
                    <div class="card-title-dashboard">Total Bracket</div>
                    <div class="card-value"><?= number_format($pertandingan) ?></div>
                    <div class="card-footer-mini">Knockout Match</div>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="dashboard-card">
                <div class="card-body text-center">
                    <div class="icon-circle"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></div>
                    <div class="card-title-dashboard">Match Selesai</div>
                    <div class="card-value"><?= number_format($selesai) ?></div>
                    <div class="card-footer-mini">Pertandingan Selesai</div>
                </div>
            </div>
        </div>
    </div>

    <!-- CATEGORIES SECTION -->
    <div class="card card-greentech shadow mt-4 mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0 dashboard-section-title"><i class="fa-solid fa-robot" aria-hidden="true"></i> Kategori Turnamen</h5>
            <a href="categories.php" class="btn btn-sm btn-greentech-primary rounded-pill px-3">
                <i class="fa-solid fa-pen-to-square me-1"></i>Kelola Kategori
            </a>
        </div>
        <div class="card-body">
            <div class="row g-2 g-md-3">
                <?php
                $catDashboardQuery = $conn->query("SELECT id, nama, slug, use_bracket, icon FROM categories ORDER BY id ASC");
                if ($catDashboardQuery && $catDashboardQuery->num_rows > 0) {
                    while ($c = $catDashboardQuery->fetch_assoc()) {
                        $cIcon = !empty($c['icon']) ? $c['icon'] : 'fa-robot';
                        $cBadge = (int)$c['use_bracket'] === 1 ? 'Bagan' : 'Sesi';
                        $badgeClass = (int)$c['use_bracket'] === 1 ? 'bg-primary' : 'bg-success';
                        echo "
                        <div class='col-6 col-md-4 col-lg-3'>
                            <a href='categories.php' class='text-decoration-none'>
                                <div class='category-box d-flex align-items-center justify-content-between p-3 h-100'>
                                    <div class='d-flex align-items-center gap-2'>
                                        <i class='fa-solid " . htmlspecialchars($cIcon) . " text-primary'></i>
                                        <span class='text-dark fw-bold'>" . htmlspecialchars($c['nama']) . "</span>
                                    </div>
                                    <span class='badge {$badgeClass} rounded-pill' style='font-size:10px;'>{$cBadge}</span>
                                </div>
                            </a>
                        </div>
                        ";
                    }
                } else {
                    echo "<div class='col-12 text-muted py-3 text-center'>Belum ada kategori lomba.</div>";
                }
                ?>
            </div>
        </div>
    </div>

</div>

<?php include "../includes/footer.php"; ?>
</main>