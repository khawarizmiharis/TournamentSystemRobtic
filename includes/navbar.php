<?php
$currentPage = basename($_SERVER["PHP_SELF"]);
$currentFolder = basename(dirname($_SERVER["PHP_SELF"]));
$isLombaPage = in_array($currentFolder, ["sesi", "bracket"], true);
$isJudgeOnly = !isset($_SESSION["admin"]) && isset($_SESSION["judge_id"]);
?>

<aside class="app-sidebar" aria-label="Navigasi utama">
    <?php if ($isJudgeOnly): ?>
        <a class="app-sidebar-brand" href="../juri/dashboard.php">
            <span class="app-sidebar-label">Robotic Competition</span>
        </a>

        <nav class="app-sidebar-nav">
            <a class="<?= $currentFolder === "juri" && $currentPage === "dashboard.php" ? "active" : "" ?>" href="../juri/dashboard.php">
                <i class="fa-solid fa-gauge-high" aria-hidden="true"></i><span class="app-sidebar-label">Dashboard Juri</span>
            </a>
            <a class="<?= $currentFolder === "sesi" ? "active" : "" ?>" href="../sesi/index.php">
                <i class="fa-solid fa-clipboard-check" aria-hidden="true"></i><span class="app-sidebar-label">Input Skor Sesi</span>
            </a>
            <a class="<?= $currentFolder === "bracket" ? "active" : "" ?>" href="../bracket/index.php">
                <i class="fa-solid fa-sitemap" aria-hidden="true"></i><span class="app-sidebar-label">Input Skor Bagan</span>
            </a>
        </nav>

        <div class="app-sidebar-user">
            <i class="fa-solid fa-gavel" aria-hidden="true"></i>
            <span class="app-sidebar-label"><?= htmlspecialchars($_SESSION["judge_name"] ?? "Juri", ENT_QUOTES, "UTF-8") ?></span>
        </div>
        <a class="app-sidebar-logout" href="../juri/logout.php" onclick="return confirm('Apakah Anda yakin ingin keluar dari akun Juri?')">
            <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i><span class="app-sidebar-label">Logout</span>
        </a>
    <?php else: ?>
        <a class="app-sidebar-brand" href="../admin/dashboard.php">
            <span class="app-sidebar-label">Robotic Competition</span>
        </a>

        <nav class="app-sidebar-nav">
            <a class="<?= $currentFolder === "admin" && $currentPage === "dashboard.php" ? "active" : "" ?>" href="../admin/dashboard.php">
                <i class="fa-solid fa-house" aria-hidden="true"></i><span class="app-sidebar-label">Dashboard</span>
            </a>
            <a class="<?= $currentFolder === "admin" && $currentPage === "judges.php" ? "active" : "" ?>" href="../admin/judges.php">
                <i class="fa-solid fa-users-gear" aria-hidden="true"></i><span class="app-sidebar-label">Manajemen Juri</span>
            </a>
            <a class="<?= $currentFolder === "peserta" ? "active" : "" ?>" href="../peserta/index.php">
                <i class="fa-solid fa-users" aria-hidden="true"></i><span class="app-sidebar-label">Peserta</span>
            </a>
            <a class="<?= $currentFolder === "admin" && $currentPage === "categories.php" ? "active" : "" ?>" href="../admin/categories.php">
                <i class="fa-solid fa-shapes" aria-hidden="true"></i><span class="app-sidebar-label">Kategori Lomba</span>
            </a>

            <details class="app-sidebar-group" <?= $isLombaPage ? "open" : "" ?>>
                <summary>
                    <i class="fa-solid fa-trophy" aria-hidden="true"></i>
                    <span class="app-sidebar-label">Manajemen Lomba</span>
                    <i class="fa-solid fa-chevron-down app-sidebar-chevron" aria-hidden="true"></i>
                </summary>
                <div class="app-sidebar-submenu">
                    <a class="<?= $currentFolder === "sesi" ? "active" : "" ?>" href="../sesi/index.php">
                        <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><span class="app-sidebar-label">Sesi</span>
                    </a>
                    <a class="<?= $currentFolder === "bracket" ? "active" : "" ?>" href="../bracket/index.php">
                        <i class="fa-solid fa-sitemap" aria-hidden="true"></i><span class="app-sidebar-label">Bagan</span>
                    </a>
                </div>
            </details>
        </nav>

        <div class="app-sidebar-user">
            <i class="fa-solid fa-user-astronaut" aria-hidden="true"></i>
            <span class="app-sidebar-label"><?= htmlspecialchars($_SESSION["admin_name"] ?? "Admin", ENT_QUOTES, "UTF-8") ?></span>
        </div>
        <a class="app-sidebar-logout" href="../admin/logout.php" onclick="return confirm('Apakah Anda yakin ingin logout dari sistem Robotic Competition?')">
            <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i><span class="app-sidebar-label">Logout</span>
        </a>
    <?php endif; ?>
</aside>

<style>
body {
    padding-left: 260px;
}

.app-sidebar {
    position: fixed;
    z-index: 1030;
    inset: 0 auto 0 0;
    display: flex;
    flex-direction: column;
    width: 260px;
    padding: 22px 16px;
    overflow-y: auto;
    color: #fff;
    background: linear-gradient(165deg, #061a33, #0b3e70);
    box-shadow: 8px 0 30px rgba(6,26,51,.12);
}

.app-sidebar::after {
    position: absolute;
    top: 0;
    right: 0;
    width: 3px;
    height: 100%;
    background: linear-gradient(180deg, #f3d58a, rgba(217,164,65,.08));
    content: "";
}

.app-sidebar-brand {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 30px;
    padding: 4px 8px;
    color: #fff;
    text-decoration: none;
    font-size: 19px;
    font-weight: 800;
}

.app-sidebar-nav {
    display: grid;
    gap: 6px;
}

.app-sidebar-nav > a,
.app-sidebar-group summary,
.app-sidebar-submenu a,
.app-sidebar-logout {
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: 42px;
    padding: 10px 12px;
    border: 1px solid transparent;
    border-radius: 10px;
    color: rgba(255,255,255,.76);
    text-decoration: none;
    font-size: 13px;
    font-weight: 650;
    transition: background .2s ease, color .2s ease, border-color .2s ease;
}

.app-sidebar-nav > a:hover,
.app-sidebar-nav > a.active,
.app-sidebar-group summary:hover,
.app-sidebar-submenu a:hover,
.app-sidebar-submenu a.active,
.app-sidebar-logout:hover {
    border-color: rgba(243,213,138,.18);
    background: linear-gradient(100deg, rgba(217,164,65,.17), rgba(22,119,200,.16));
    color: #fff;
}

.app-sidebar-nav a.active,
.app-sidebar-submenu a.active {
    box-shadow: inset 3px 0 #e0b750;
}

.app-sidebar-nav i,
.app-sidebar-logout i,
.app-sidebar-user i {
    width: 20px;
    color: #f3d58a;
    text-align: center;
}

.app-sidebar-group summary {
    cursor: pointer;
    list-style: none;
}

.app-sidebar-group summary::-webkit-details-marker {
    display: none;
}

.app-sidebar-group summary::marker {
    content: "";
}

.app-sidebar-chevron {
    margin-left: auto;
    transition: transform .2s ease;
}

.app-sidebar-group[open] .app-sidebar-chevron {
    transform: rotate(180deg);
}

.app-sidebar-submenu {
    display: grid;
    gap: 4px;
    margin: 4px 0 4px 14px;
    padding-left: 10px;
    border-left: 1px solid rgba(243,213,138,.25);
}

.app-sidebar-submenu a {
    min-height: 38px;
    padding: 8px 10px;
    font-size: 12px;
}

.app-sidebar-user {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-top: auto;
    padding: 18px 10px 12px;
    color: rgba(255,255,255,.72);
    font-size: 12px;
    overflow-wrap: anywhere;
}

.app-sidebar-logout {
    border-color: rgba(255,110,110,.25);
    color: #ffb0b0;
}

@media (max-width: 850px) {
    body {
        padding-left: 75px;
    }

    .app-sidebar {
        width: 75px;
        padding: 20px 8px;
    }

    .app-sidebar-brand {
        display: none;
    }

    .app-sidebar-nav > a,
    .app-sidebar-group summary,
    .app-sidebar-submenu a,
    .app-sidebar-logout {
        justify-content: center;
        gap: 0;
        padding: 12px 8px;
    }

    .app-sidebar-label {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }

    .app-sidebar-group .app-sidebar-chevron {
        display: none;
    }

    .app-sidebar-submenu {
        margin: 4px 0;
        padding-left: 0;
        border-left: 0;
    }

    .app-sidebar-user {
        display: none;
    }

    .app-sidebar-logout {
        margin-top: auto;
    }
}
</style>
