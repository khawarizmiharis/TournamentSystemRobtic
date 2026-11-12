<?php
session_start();
require "../config/database.php";

// Jika admin sudah login, arahkan ke dashboard
if (isset($_SESSION['admin'])) {
    header("Location: dashboard.php");
    exit;
}

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Ambil data dari form
    $nama = trim($_POST["nama"] ?? "");
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    // =========================
    // VALIDASI FORM
    // =========================

    if (
        empty($nama) ||
        empty($username) ||
        empty($password) ||
        empty($confirm_password)
    ) {

        $error = "Semua kolom wajib diisi.";

    } elseif (strlen($username) < 4) {

        $error = "Username minimal 4 karakter.";

    } elseif (strlen($password) < 6) {

        $error = "Password minimal 6 karakter.";

    } elseif ($password !== $confirm_password) {

        $error = "Konfirmasi password tidak sama.";

    } else {

        // =========================
        // CEK USERNAME
        // =========================

        $stmt = $conn->prepare("
            SELECT id
            FROM admins
            WHERE username = ?
            LIMIT 1
        ");

        $stmt->bind_param("s", $username);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows > 0) {

            $error = "Username sudah digunakan. Silakan gunakan username lain.";

        } else {

            // =========================
            // HASH PASSWORD
            // =========================

            $password_hash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // =========================
            // SIMPAN ADMIN
            // =========================

            $stmt = $conn->prepare("
                INSERT INTO admins
                (
                    nama,
                    username,
                    password
                )
                VALUES (?, ?, ?)
            ");

            $stmt->bind_param(
                "sss",
                $nama,
                $username,
                $password_hash
            );

            if ($stmt->execute()) {

                // Register berhasil
                $_SESSION["register_success"] =
                    "Registrasi berhasil. Silakan login menggunakan akun Anda.";

                header("Location: login.php");
                exit;

            } else {

                $error = "Registrasi gagal. Silakan coba kembali.";

            }

        }

    }

}
?>

<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Register Admin | SRC 2026</title>

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        :root {
            --bg-color: #051310;
            --card-bg: #0c231c;
            --border-color: #1a4d3e;
            --neon-green: #00ff88;
            --neon-cyan: #00e5ff;
            --text-color: #f0fdf4;
            --text-muted: #80b3a2;
        }

        body {
            background-color: var(--bg-color);
            color: var(--text-color);
            font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background-image: 
                radial-gradient(circle at 10% 20%, rgba(0, 255, 136, 0.05) 0%, transparent 40%),
                radial-gradient(circle at 90% 80%, rgba(0, 229, 255, 0.05) 0%, transparent 40%);
            margin: 0;
            padding: 30px 0;
        }

        .login-wrapper {
            width: 100%;
            max-width: 1000px;
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 24px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.6);
            overflow: hidden;
        }

        /* Sisi Kiri: Gambar Banner */
        .login-banner {
            background: linear-gradient(135deg, rgba(5, 19, 16, 0.75), rgba(0, 255, 136, 0.2)),
                        url('https://images.unsplash.com/photo-1485827404703-89b55fcc595e?q=80&w=1000&auto=format&fit=crop') center/cover no-repeat;
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 40px;
            height: 100%;
            min-height: 580px;
        }

        .login-banner-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: radial-gradient(circle at top left, rgba(0, 255, 136, 0.2), rgba(5, 19, 16, 0.85));
            z-index: 1;
        }

        .banner-content {
            position: relative;
            z-index: 2;
        }

        .banner-badge {
            display: inline-block;
            padding: 6px 14px;
            background: rgba(0, 255, 136, 0.15);
            border: 1px solid var(--neon-green);
            color: var(--neon-green);
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1px;
            margin-bottom: 15px;
        }

        /* Sisi Kanan: Form Register */
        .login-form-side {
            padding: 40px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .brand-icon {
            width: 50px;
            height: 50px;
            background: rgba(0, 255, 136, 0.1);
            border: 1px solid rgba(0, 255, 136, 0.3);
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--neon-green);
            font-size: 20px;
            box-shadow: 0 0 15px rgba(0, 255, 136, 0.15);
        }

        .form-label {
            color: var(--text-muted);
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .input-group-text {
            background: rgba(0, 0, 0, 0.35);
            border: 1px solid var(--border-color);
            border-right: none;
            color: var(--text-muted);
            border-top-left-radius: 10px;
            border-bottom-left-radius: 10px;
        }

        .form-control-greentech {
            background: rgba(0, 0, 0, 0.35);
            border: 1px solid var(--border-color);
            border-left: none;
            color: #fff;
            padding: 10px 14px;
            border-top-right-radius: 10px;
            border-bottom-right-radius: 10px;
            font-size: 14px;
        }

        .form-control-greentech:focus {
            background: rgba(0, 0, 0, 0.5);
            border-color: var(--neon-green);
            color: #fff;
            box-shadow: none;
        }

        .input-group:focus-within .input-group-text {
            border-color: var(--neon-green);
            color: var(--neon-green);
        }

        .btn-neon {
            background: var(--neon-green);
            color: #04140f;
            font-weight: 700;
            padding: 12px;
            border-radius: 10px;
            border: none;
            letter-spacing: 0.5px;
            transition: all 0.3s ease;
        }

        .btn-neon:hover {
            color: #04140f;
            box-shadow: 0 0 20px rgba(0, 255, 136, 0.4);
            transform: translateY(-2px);
        }

        .btn-outline-neon {
            border: 1px solid var(--border-color);
            color: var(--text-muted);
            background: transparent;
            padding: 10px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
            font-size: 14px;
        }

        .btn-outline-neon:hover {
            border-color: var(--neon-green);
            color: var(--neon-green);
            background: rgba(0, 255, 136, 0.05);
        }

        .divider {
            display: flex;
            align-items: center;
            text-align: center;
            color: var(--text-muted);
            font-size: 12px;
            font-weight: 600;
            margin: 16px 0;
        }

        .divider::before,
        .divider::after {
            content: '';
            flex: 1;
            border-bottom: 1px solid var(--border-color);
        }

        .divider span {
            padding: 0 10px;
        }

        .alert-custom {
            background: rgba(255, 75, 75, 0.15);
            border: 1px solid rgba(255, 75, 75, 0.3);
            color: #ff6b6b;
            border-radius: 10px;
            font-size: 13px;
        }

        .field-hint {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 4px;
            display: block;
        }
    </style>
</head>

<body>

    <div class="container px-3">
        <div class="login-wrapper mx-auto">
            <div class="row g-0">

                <!-- Sisi Kiri: Gambar Banner (Tampil di Layar Besar) -->
                <div class="col-lg-6 d-none d-lg-block">
                    <div class="login-banner">
                        <div class="login-banner-overlay"></div>
                        
                        <!-- Banner Header -->
                        <div class="banner-content">
                            <span class="banner-badge">NEW ADMIN REGISTRATION</span>
                            <h2 class="fw-bold text-white display-6 mb-2">SRC 2026</h2>
                            <p class="text-light opacity-75">
                                Bergabunglah sebagai Panitia / Admin Sistem Turnamen
                            </p>
                        </div>

                        <!-- Banner Footer Info -->
                        <div class="banner-content">
                            <div class="p-3 rounded-3" style="background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.1); backdrop-filter: blur(5px);">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="fs-3 text-warning"><i class="fas fa-user-shield"></i></div>
                                    <div>
                                        <div class="fw-bold text-white small">Akses Terkontrol</div>
                                        <div class="text-muted small" style="color: var(--text-muted) !important; font-size: 11px;">
                                            Pastikan mengisi data dengan teliti untuk mengelola sesi dan rekap nilai peserta.
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- Sisi Kanan: Form Register -->
                <div class="col-lg-6">
                    <div class="login-form-side">

                        <!-- Header Form -->
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="brand-icon">
                                <i class="fas fa-user-plus"></i>
                            </div>
                            <div>
                                <h4 class="fw-bold text-white mb-0">Registrasi Admin</h4>
                                <p class="small mb-0" style="color: var(--text-muted);">
                                    Buat akun panitia SRC 2026
                                </p>
                            </div>
                        </div>

                        <!-- Alert Error -->
                        <?php if (!empty($error)): ?>
                            <div class="alert alert-custom d-flex align-items-center mb-3 p-2 px-3" role="alert">
                                <i class="fas fa-circle-exclamation me-2"></i>
                                <div><?= htmlspecialchars($error) ?></div>
                            </div>
                        <?php endif; ?>

                        <!-- Form Register -->
                        <form method="POST">
                            <!-- Nama Lengkap -->
                            <div class="mb-2">
                                <label for="nama" class="form-label">Nama Lengkap</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-id-card"></i></span>
                                    <input type="text" id="nama" name="nama" class="form-control form-control-greentech" placeholder="Masukkan nama lengkap" value="<?= htmlspecialchars($_POST["nama"] ?? "") ?>" required>
                                </div>
                            </div>

                            <!-- Username -->
                            <div class="mb-2">
                                <label for="username" class="form-label">Username</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-user"></i></span>
                                    <input type="text" id="username" name="username" class="form-control form-control-greentech" placeholder="Buat username" value="<?= htmlspecialchars($_POST["username"] ?? "") ?>" autocomplete="username" required>
                                </div>
                                <span class="field-hint"><i class="fas fa-info-circle me-1"></i>Minimal 4 karakter.</span>
                            </div>

                            <!-- Password -->
                            <div class="mb-2">
                                <label for="password" class="form-label">Password</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-key"></i></span>
                                    <input type="password" id="password" name="password" class="form-control form-control-greentech" placeholder="Buat password" autocomplete="new-password" required>
                                </div>
                                <span class="field-hint"><i class="fas fa-info-circle me-1"></i>Minimal 6 karakter.</span>
                            </div>

                            <!-- Konfirmasi Password -->
                            <div class="mb-3">
                                <label for="confirm_password" class="form-label">Konfirmasi Password</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                    <input type="password" id="confirm_password" name="confirm_password" class="form-control form-control-greentech" placeholder="Ulangi password" autocomplete="new-password" required>
                                </div>
                            </div>

                            <!-- Tombol Register -->
                            <div class="d-grid mb-2">
                                <button type="submit" class="btn btn-neon">
                                    <i class="fas fa-check-circle me-2"></i> DAFTAR ADMIN
                                </button>
                            </div>
                        </form>

                        <!-- Pemisah -->
                        <div class="divider">
                            <span>ATAU</span>
                        </div>

                        <!-- Kembali ke Login -->
                        <div class="d-grid">
                            <a href="login.php" class="btn btn-outline-neon text-decoration-none text-center">
                                <i class="fas fa-arrow-left me-1"></i> KEMBALI KE LOGIN
                            </a>
                        </div>

                    </div>
                </div>

            </div>
        </div>
    </div>

</body>

</html>