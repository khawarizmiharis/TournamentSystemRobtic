<?php
session_start();
require "../config/database.php";

if (isset($_SESSION["admin"])) {
    header("Location: dashboard.php");
    exit;
}

if (isset($_SESSION["judge_id"])) {
    header("Location: ../juri/dashboard.php");
    exit;
}

$error = "";
$selectedRole = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $selectedRole = $_POST["role"] ?? "";
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($selectedRole === "admin") {
        $stmt = $conn->prepare("
            SELECT * FROM admins
            WHERE username = ?
            LIMIT 1
        ");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $account = $stmt->get_result()->fetch_assoc();

        if ($account && password_verify($password, $account["password"])) {
            session_regenerate_id(true);
            $_SESSION["admin"] = $account["id"];
            $_SESSION["admin_name"] = $account["nama"];

            header("Location: dashboard.php");
            exit;
        }

        $error = "Username atau password Admin salah.";
        $stmt->close();
    } elseif ($selectedRole === "juri") {
        $stmt = $conn->prepare("
            SELECT * FROM judges
            WHERE username = ?
            LIMIT 1
        ");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $account = $stmt->get_result()->fetch_assoc();

        if (
            $account &&
            password_verify($password, $account["password"]) &&
            $account["status"] === "aktif"
        ) {
            session_regenerate_id(true);
            $_SESSION["judge_id"] = $account["id"];
            $_SESSION["judge_name"] = $account["nama"];
            $_SESSION["judge_username"] = $account["username"];

            $update = $conn->prepare("
                UPDATE judges
                SET last_login_at = NOW()
                WHERE id = ?
            ");
            $update->bind_param("i", $account["id"]);
            $update->execute();
            $update->close();

            header("Location: ../juri/dashboard.php");
            exit;
        }

        $error = "Akun Juri tidak ditemukan, password salah, atau akun nonaktif.";
        $stmt->close();
    } else {
        $error = "Silakan pilih jenis akun.";
    }
}

$showLoginForm = in_array($selectedRole, ["admin", "juri"], true) && $error !== "";
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#061a33">
    <title>Login | SRC 2026</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/admin-auth.css" rel="stylesheet">
</head>
<body class="auth-page">
    <main class="container auth-container">
        <section class="login-wrapper auth-shell mx-auto">
            <div class="row g-0">
                <aside class="col-lg-5 d-none d-lg-block">
                    <div class="login-banner auth-intro">
                        <div class="login-banner-overlay"></div>
                        <div class="banner-content auth-intro-top">
                            <a class="auth-logo" href="../index.php" aria-label="SRC 2026">
                                <img src="../assets/img/logo.png" alt="Logo SRC 2026">
                            </a>
                            <span class="banner-badge">SUKABUMI ROBOTIC COMPETITION</span>
                            <h1 class="auth-display-title">Satu sistem.<br>Semua kompetisi.</h1>
                            <p class="auth-intro-copy">
                                Kelola turnamen robotika, jadwal pertandingan, dan penilaian dengan lebih mudah.
                            </p>
                        </div>
                        <div class="banner-content auth-intro-footer">
                            <div class="auth-feature">
                                <span class="auth-feature-icon"><i class="fa-solid fa-microchip"></i></span>
                                <div>
                                    <strong>GreenTech &amp; AI Innovation</strong>
                                    <span>Portal resmi panitia dan juri SRC 2026</span>
                                </div>
                            </div>
                            <span class="auth-edition">EDISI 2026 <i class="fa-solid fa-arrow-right-long ms-2"></i></span>
                        </div>
                    </div>
                </aside>

                <div class="col-lg-7">
                    <div class="login-form-side auth-form-side">
                        <div class="auth-mobile-brand d-lg-none">
                            <img src="../assets/img/logo.png" alt="Logo SRC 2026">
                            <span>SRC <strong>2026</strong></span>
                        </div>

                        <div class="auth-heading">
                            <span class="auth-kicker">PORTAL AKSES</span>
                            <h2>Selamat datang</h2>
                            <p>Masuk untuk melanjutkan ke sistem kompetisi.</p>
                        </div>

                        <?php if (!empty($error) && !$showLoginForm): ?>
                            <div class="alert alert-danger auth-alert" role="alert">
                                <i class="fa-solid fa-circle-exclamation me-2"></i>
                                <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
                            </div>
                        <?php endif; ?>

                        <div id="roleSelection" <?= $showLoginForm ? 'hidden' : '' ?>>
                            <p class="auth-step-label">Pilih jenis akun</p>
                            <div class="row g-3">
                                <div class="col-6">
                                    <button type="button" class="role-card admin w-100" data-role="admin">
                                        <span class="role-icon"><i class="fa-solid fa-user-shield"></i></span>
                                        <span class="role-name">Admin</span>
                                        <span class="role-description">Pengelola sistem</span>
                                        <span class="role-arrow"><i class="fa-solid fa-arrow-right"></i></span>
                                    </button>
                                </div>
                                <div class="col-6">
                                    <button type="button" class="role-card juri w-100" data-role="juri">
                                        <span class="role-icon"><i class="fa-solid fa-gavel"></i></span>
                                        <span class="role-name">Juri</span>
                                        <span class="role-description">Penilai kompetisi</span>
                                        <span class="role-arrow"><i class="fa-solid fa-arrow-right"></i></span>
                                    </button>
                                </div>
                            </div>

                        </div>

                        <div id="loginForm" <?= $showLoginForm ? '' : 'hidden' ?>>
                            <button type="button" class="back-btn" id="backToRole">
                                <i class="fa-solid fa-arrow-left me-2"></i>Kembali ke pilihan akun
                            </button>

                            <div class="auth-form-heading">
                                <h3 id="loginTitle"><?= $selectedRole === "juri" ? "Login Juri" : "Login Admin" ?></h3>
                                <p id="loginDescription">Masukkan username dan password Anda.</p>
                            </div>

                            <?php if (!empty($error) && $showLoginForm): ?>
                                <div class="alert alert-danger auth-alert" role="alert">
                                    <i class="fa-solid fa-circle-exclamation me-2"></i>
                                    <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
                                </div>
                            <?php endif; ?>

                            <form method="POST" action="login.php">
                                <input type="hidden" name="role" id="selectedRole" value="<?= htmlspecialchars($selectedRole, ENT_QUOTES, "UTF-8") ?>">

                                <div class="mb-3">
                                    <label for="username" class="form-label">Username</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fa-regular fa-user"></i></span>
                                        <input type="text" id="username" name="username" class="form-control form-control-greentech" placeholder="Masukkan username" value="<?= htmlspecialchars($_POST["username"] ?? "", ENT_QUOTES, "UTF-8") ?>" autocomplete="username" required autofocus>
                                    </div>
                                </div>

                                <div class="mb-4">
                                    <label for="password" class="form-label">Password</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
                                        <input type="password" id="password" name="password" class="form-control form-control-greentech password-field" placeholder="Masukkan password" autocomplete="current-password" required>
                                        <button class="input-group-text password-toggle" type="button" id="togglePassword" aria-label="Tampilkan password" aria-pressed="false">
                                            <i class="fa-regular fa-eye"></i>
                                        </button>
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-neon w-100">
                                    <i class="fa-solid fa-right-to-bracket me-2"></i>Masuk ke sistem
                                </button>
                            </form>
                        </div>

                        <footer class="auth-footer">
                            &copy; 2026 SRC &middot; Sukabumi Robotic Competition
                        </footer>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <script>
        const roleSelection = document.getElementById("roleSelection");
        const loginForm = document.getElementById("loginForm");
        const selectedRole = document.getElementById("selectedRole");
        const loginTitle = document.getElementById("loginTitle");
        const loginDescription = document.getElementById("loginDescription");

        document.querySelectorAll("[data-role]").forEach((button) => {
            button.addEventListener("click", () => {
                const role = button.dataset.role;
                selectedRole.value = role;
                loginTitle.textContent = role === "admin" ? "Login Admin" : "Login Juri";
                loginDescription.textContent = role === "admin"
                    ? "Masukkan username dan password admin Anda."
                    : "Masukkan username dan password juri Anda.";
                roleSelection.hidden = true;
                loginForm.hidden = false;
                document.getElementById("username").focus();
            });
        });

        document.getElementById("backToRole").addEventListener("click", () => {
            selectedRole.value = "";
            loginForm.hidden = true;
            roleSelection.hidden = false;
        });

        document.getElementById("togglePassword").addEventListener("click", (event) => {
            const button = event.currentTarget;
            const password = document.getElementById("password");
            const visible = password.type === "password";
            password.type = visible ? "text" : "password";
            button.setAttribute("aria-pressed", String(visible));
            button.setAttribute("aria-label", visible ? "Sembunyikan password" : "Tampilkan password");
            button.innerHTML = visible
                ? '<i class="fa-regular fa-eye-slash"></i>'
                : '<i class="fa-regular fa-eye"></i>';
        });
    </script>
</body>
</html>
