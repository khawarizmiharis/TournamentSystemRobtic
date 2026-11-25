
<?php

require_once __DIR__ . '/../includes/judge_auth.php';
require_once __DIR__ . '/../config/database.php';

$judgeId = (int) $_SESSION['judge_id'];
$judgeName = $_SESSION['judge_name'] ?? 'Juri';

$initial = strtoupper(substr($judgeName, 0, 1));

?>

<!DOCTYPE html>
<html lang="id">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Dashboard Juri | SRC 2026</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

:root {
    --navy: #061a33;
    --blue: #0b4f8a;
    --green: #16a36a;
    --gold: #d9a441;
    --bg: #f4f7fb;
    --border: #e1e8f0;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: var(--bg);
    font-family: 'Segoe UI', sans-serif;
    color: #142033;
}

/* SIDEBAR */

.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    bottom: 0;
    width: 250px;
    background: linear-gradient(180deg, #061a33, #0b3159);
    color: white;
    padding: 25px 16px;
}

.brand {
    font-size: 20px;
    font-weight: 800;
    padding: 5px 12px 30px;
}

.brand span {
    color: var(--gold);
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
    padding: 13px;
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

/* MAIN */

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
    padding: 30px;
    max-width: 1400px;
    margin: auto;
}

/* WELCOME */

.welcome {
    background: linear-gradient(120deg, #061a33, #0b4f8a);
    color: white;
    padding: 30px;
    border-radius: 18px;
    margin-bottom: 25px;
}

.welcome h2 {
    font-weight: 800;
}

/* CARD */

.stat-card,
.panel {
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

.muted {
    color: #748196;
    font-size: 13px;
}

.empty-state {
    background: #fbfcfe;
    border: 1px dashed #cbd6e2;
    border-radius: 14px;
    text-align: center;
    padding: 35px 20px;
}

.empty-icon {
    width: 55px;
    height: 55px;
    background: #edf3f8;
    color: #58718d;
    display: flex;
    justify-content: center;
    align-items: center;
    border-radius: 16px;
    margin: 0 auto 15px;
    font-size: 22px;
}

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

@media(max-width: 850px) {

    .sidebar {
        width: 75px;
        padding: 20px 8px;
    }

    .brand {
        font-size: 0;
    }

    .brand i {
        font-size: 22px;
    }

    .brand span,
    .menu-title,
    .sidebar a span {
        display: none;
    }

    .sidebar a {
        justify-content: center;
    }

    .main {
        margin-left: 75px;
    }

}

@media(max-width: 520px) {

    .content {
        padding: 15px;
    }

    .topbar {
        padding: 0 15px;
    }

}

</style>

</head>

<body>


<!-- SIDEBAR -->

<aside class="sidebar">

    <div class="brand">

        <i class="fa-solid fa-robot me-2"></i>

        SRC <span>2026</span>

    </div>


    <div class="menu-title">
        JUDGE MENU
    </div>


    <a href="dashboard.php" class="active">

        <i class="fa-solid fa-gauge-high"></i>

        <span>Dashboard</span>

    </a>


    <a href="#penugasan">

        <i class="fa-solid fa-calendar-check"></i>

        <span>Penugasan</span>

    </a>


    <a href="#penilaian">

        <i class="fa-solid fa-clipboard-check"></i>

        <span>Penilaian</span>

    </a>


    <a href="#riwayat">

        <i class="fa-solid fa-clock-rotate-left"></i>

        <span>Riwayat</span>

    </a>


    <div class="menu-title mt-4">
        AKUN
    </div>


    <a href="logout.php">

        <i class="fa-solid fa-right-from-bracket"></i>

        <span>Keluar</span>

    </a>

</aside>



<!-- MAIN CONTENT -->

<main class="main">


    <!-- TOPBAR -->

    <header class="topbar">

        <div>

            <strong>Dashboard Juri</strong>

            <div class="muted">
                Sukabumi Robotic Competition 2026
            </div>

        </div>


        <div class="d-flex align-items-center gap-2">

            <div class="avatar">

                <?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?>

            </div>


            <div>

                <strong class="small">

                    <?= htmlspecialchars($judgeName, ENT_QUOTES, 'UTF-8') ?>

                </strong>

                <div class="muted">
                    Juri
                </div>

            </div>

        </div>

    </header>



    <div class="content">


        <!-- WELCOME -->

        <section class="welcome">

            <small class="text-warning fw-bold">
                JUDGE WORKSPACE - SRC 2026
            </small>

            <h2 class="mt-2">

                Selamat datang,
                <?= htmlspecialchars($judgeName, ENT_QUOTES, 'UTF-8') ?>!

            </h2>

            <p class="text-white-50 mb-0">

                Pantau penugasan dan kelola penilaian
                kompetisi Anda dari satu tempat.

            </p>

        </section>



        <!-- STATISTICS -->

        <div class="row g-3 mb-4">


            <div class="col-md-4">

                <div class="stat-card">

                    <div class="d-flex justify-content-between">

                        <span class="muted">Status Akun</span>

                        <div class="stat-icon">
                            <i class="fa-solid fa-user-check"></i>
                        </div>

                    </div>

                    <div class="stat-number">
                        Aktif
                    </div>

                    <div class="muted">
                        Akun juri dapat digunakan
                    </div>

                </div>

            </div>



            <div class="col-md-4">

                <div class="stat-card">

                    <div class="d-flex justify-content-between">

                        <span class="muted">ID Juri</span>

                        <div class="stat-icon">
                            <i class="fa-solid fa-id-card"></i>
                        </div>

                    </div>

                    <div class="stat-number">
                        #<?= $judgeId ?>
                    </div>

                    <div class="muted">
                        Identitas akun Anda
                    </div>

                </div>

            </div>



            <div class="col-md-4">

                <div class="stat-card">

                    <div class="d-flex justify-content-between">

                        <span class="muted">Penugasan</span>

                        <div class="stat-icon">
                            <i class="fa-solid fa-list-check"></i>
                        </div>

                    </div>

                    <div class="stat-number">
                        0
                    </div>

                    <div class="muted">
                        Menunggu penugasan Admin
                    </div>

                </div>

            </div>


        </div>



        <!-- PENUGASAN -->

        <section class="panel mb-4" id="penugasan">

            <h5 class="fw-bold">
                Penugasan Saya
            </h5>

            <p class="muted">
                Daftar kategori dan pertandingan yang ditugaskan Admin.
            </p>


            <div class="empty-state">

                <div class="empty-icon">

                    <i class="fa-solid fa-calendar-plus"></i>

                </div>

                <h6 class="fw-bold">
                    Belum Ada Penugasan
                </h6>

                <p class="muted mb-0">

                    Admin belum menghubungkan akun Anda
                    dengan kategori atau pertandingan.

                </p>

            </div>

        </section>



        <div class="row g-3">


            <!-- PENILAIAN -->

            <div class="col-lg-6" id="penilaian">

                <section class="panel">

                    <h5 class="fw-bold">
                        Penilaian
                    </h5>

                    <p class="muted">
                        Form penilaian berdasarkan kriteria kategori.
                    </p>

                    <div class="empty-state">

                        <div class="empty-icon">

                            <i class="fa-solid fa-clipboard-list"></i>

                        </div>

                        <strong>
                            Belum Tersedia
                        </strong>

                        <p class="muted mb-0">
                            Menunggu modul penilaian.
                        </p>

                    </div>

                </section>

            </div>



            <!-- RIWAYAT -->

            <div class="col-lg-6" id="riwayat">

                <section class="panel">

                    <h5 class="fw-bold">
                        Riwayat Penilaian
                    </h5>

                    <p class="muted">
                        Hasil penilaian yang pernah dikirim.
                    </p>

                    <div class="empty-state">

                        <div class="empty-icon">

                            <i class="fa-solid fa-clock-rotate-left"></i>

                        </div>

                        <strong>
                            Belum Ada Riwayat
                        </strong>

                        <p class="muted mb-0">
                            Riwayat akan muncul setelah penilaian dilakukan.
                        </p>

                    </div>

                </section>

            </div>


        </div>


    </div>

</main>

</body>
</html>
