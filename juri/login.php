
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// Jika sudah login, arahkan ke dashboard
if (!empty($_SESSION['judge_id'])) {
    header("Location: dashboard.php");
    exit;
}

$error = '';

if (empty($_SESSION['judge_login_csrf'])) {
    $_SESSION['judge_login_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['judge_login_csrf'], $token)) {

        $error = "Sesi tidak valid. Silakan muat ulang halaman.";

    } elseif ($username === '' || $password === '') {

        $error = "Username dan password wajib diisi.";

    } else {

        $stmt = $conn->prepare("
            SELECT id, nama, username, password, status
            FROM judges
            WHERE username = ?
            LIMIT 1
        ");

        $stmt->bind_param("s", $username);
        $stmt->execute();

        $judge = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (
            $judge &&
            $judge['status'] === 'aktif' &&
            password_verify($password, $judge['password'])
        ) {

            session_regenerate_id(true);

            $_SESSION['judge_id'] = (int) $judge['id'];
            $_SESSION['judge_name'] = $judge['nama'];
            $_SESSION['judge_username'] = $judge['username'];

            $update = $conn->prepare("
                UPDATE judges
                SET last_login_at = NOW()
                WHERE id = ?
            ");

            $update->bind_param("i", $judge['id']);
            $update->execute();
            $update->close();

            unset($_SESSION['judge_login_csrf']);

            header("Location: dashboard.php");
            exit;

        } else {

            $error = "Username atau password salah, atau akun tidak aktif.";

        }
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login Juri | SRC 2026</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            background: #f4f7fb;
            font-family: 'Segoe UI', sans-serif;
            padding: 20px;
        }

        .login-container {
            width: 950px;
            max-width: 100%;
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: white;
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 15px 45px rgba(0,0,0,.12);
        }

        .login-banner {
            background: linear-gradient(145deg, #061a33, #0b4f8a);
            color: white;
            padding: 50px 40px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 530px;
        }

        .login-banner h1 {
            font-size: 38px;
            font-weight: 800;
            line-height: 1.2;
        }

        .login-banner p {
            color: #d5e3f1;
        }

        .gold {
            color: #f3d58a;
        }

        .login-form {
            padding: 50px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .icon-box {
            width: 55px;
            height: 55px;
            background: #e8f5ef;
            color: #138454;
            border-radius: 15px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 23px;
            margin-bottom: 22px;
        }

        .form-control {
            padding: 12px;
            border-radius: 10px;
        }

        .form-control:focus {
            border-color: #16a36a;
            box-shadow: 0 0 0 3px #16a36a20;
        }

        .btn-login {
            background: #087f50;
            color: white;
            padding: 12px;
            border: none;
            border-radius: 10px;
            font-weight: 700;
        }

        .btn-login:hover {
            background: #066b43;
            color: white;
        }

        @media(max-width: 700px) {

            .login-container {
                grid-template-columns: 1fr;
            }

            .login-banner {
                min-height: 250px;
                padding: 30px;
            }

            .login-banner h1 {
                font-size: 28px;
            }

            .login-form {
                padding: 30px;
            }

        }

    </style>

</head>

<body>

<div class="login-container">

    <div class="login-banner">

        <div class="fw-bold">
            <i class="fa-solid fa-robot me-2"></i>
            SRC <span class="gold">2026</span>
        </div>

        <div>

            <small class="gold fw-bold">
                JUDGE WORKSPACE
            </small>

            <h1 class="mt-3">
                Berikan Penilaian Terbaik Untuk Setiap Kompetisi.
            </h1>

            <p class="mt-3">
                Ruang kerja juri untuk mengelola penugasan
                dan proses penilaian perlombaan.
            </p>

        </div>

        <small class="text-white-50">
            GreenTech & AI - Autonomous Robots
        </small>

    </div>


    <div class="login-form">

        <div class="icon-box">
            <i class="fa-solid fa-user-check"></i>
        </div>

        <small class="text-success fw-bold">
            PORTAL JURI
        </small>

        <h2 class="fw-bold mt-2">
            Masuk ke Akun
        </h2>

        <p class="text-secondary mb-4">
            Gunakan username dan password yang diberikan administrator.
        </p>


        <?php if ($error): ?>

            <div class="alert alert-danger">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>

        <?php endif; ?>


        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['judge_login_csrf'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <div class="mb-3">

                <label class="form-label fw-semibold">
                    Username
                </label>

                <input
                    type="text"
                    name="username"
                    class="form-control"
                    placeholder="Masukkan username"
                    autocomplete="username"
                    required
                >

            </div>


            <div class="mb-4">

                <label class="form-label fw-semibold">
                    Password
                </label>

                <input
                    type="password"
                    name="password"
                    class="form-control"
                    placeholder="Masukkan password"
                    autocomplete="current-password"
                    required
                >

            </div>


            <button type="submit" class="btn btn-login w-100">

                <i class="fa-solid fa-right-to-bracket me-2"></i>

                Masuk sebagai Juri

            </button>

        </form>


        <div class="text-center mt-4">

            <a href="../admin/login.php"
            class="text-decoration-none text-secondary small">

                Kembali ke Login Admin

            </a>

        </div>

    </div>

</div>

</body>
</html>
