
<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// Pastikan hanya admin yang dapat mengakses halaman ini

$message = '';
$messageType = '';

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Proses tambah juri
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        die('Permintaan tidak valid.');
    }

    $nama = trim($_POST['nama'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($nama === '' || $username === '' || $password === '') {
        $message = 'Nama, username, dan password wajib diisi.';
        $messageType = 'danger';

    } elseif (strlen($password) < 8) {
        $message = 'Password minimal 8 karakter.';
        $messageType = 'danger';

    } else {

        $check = $conn->prepare(
            "SELECT id FROM judges WHERE username = ?"
        );

        $check->bind_param("s", $username);
        $check->execute();

        $existing = $check->get_result();

        if ($existing->num_rows > 0) {
            $message = 'Username sudah digunakan.';
            $messageType = 'danger';

        } else {

            $passwordHash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $emailValue = $email !== '' ? $email : null;

            $adminId = (int) ($_SESSION['admin'] ?? 0);

            $stmt = $conn->prepare("
                INSERT INTO judges
                (nama, username, password, email, status, created_by)
                VALUES (?, ?, ?, ?, 'aktif', ?)
            ");

            $stmt->bind_param(
                "ssssi",
                $nama,
                $username,
                $passwordHash,
                $emailValue,
                $adminId
            );

            if ($stmt->execute()) {
                $message = 'Akun juri berhasil dibuat.';
                $messageType = 'success';
            } else {
                $message = 'Gagal membuat akun: ' . $stmt->error;
                $messageType = 'danger';
            }

            $stmt->close();
        }

        $check->close();
    }
}

// Proses ubah status juri
if (isset($_GET['toggle'])) {

    $judgeId = (int) $_GET['toggle'];

    $stmt = $conn->prepare("
        UPDATE judges
        SET status = CASE
            WHEN status = 'aktif' THEN 'nonaktif'
            ELSE 'aktif'
        END
        WHERE id = ?
    ");

    $stmt->bind_param("i", $judgeId);
    $stmt->execute();
    $stmt->close();

    header("Location: judges.php");
    exit;
}

// Ambil daftar juri
$result = $conn->query("
    SELECT id, nama, username, email, status, created_at
    FROM judges
    ORDER BY id DESC
");

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manajemen Juri - SRC 2026</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
        rel="stylesheet"
    >

    <style>
        body {
            min-height: 100vh;
            background:
                radial-gradient(circle at 5% 0%, rgba(22,119,200,.07), transparent 25%),
                radial-gradient(circle at 95% 5%, rgba(217,164,65,.08), transparent 24%),
                #f4f7fb;
            color: #142033;
            font-family: "Segoe UI", Arial, sans-serif;
        }

        .sidebar {
            z-index: 10;
            width: 250px;
            min-height: 100vh;
            background: linear-gradient(165deg, #061a33, #0b3e70);
            color: white;
            position: fixed;
            padding: 26px 18px;
            box-shadow: 8px 0 30px rgba(6,26,51,.10);
        }

        .sidebar::after {
            content: "";
            position: absolute;
            top: 0;
            right: 0;
            width: 3px;
            height: 100%;
            background: linear-gradient(180deg, #f3d58a, rgba(217,164,65,.08));
        }

        .sidebar h4 {
            display: flex;
            align-items: center;
            margin: 0 0 36px;
            color: #fff;
            font-size: 19px;
            font-weight: 800;
            letter-spacing: .3px;
        }

        .sidebar h4 i {
            width: 38px;
            height: 38px;
            display: grid;
            place-items: center;
            border: 1px solid rgba(243,213,138,.35);
            border-radius: 12px;
            background: rgba(255,255,255,.08);
            color: #f3d58a;
        }

        .sidebar a {
            display: flex;
            align-items: center;
            gap: 4px;
            margin-bottom: 7px;
            padding: 12px 14px;
            border: 1px solid transparent;
            border-radius: 10px;
            color: rgba(255,255,255,.73);
            text-decoration: none;
            font-size: 13px;
            font-weight: 650;
            transition: .2s ease;
        }

        .sidebar a:hover,
        .sidebar a.active {
            border-color: rgba(243,213,138,.18);
            background: linear-gradient(100deg, rgba(217,164,65,.17), rgba(22,119,200,.16));
            color: #fff;
        }

        .sidebar a.active {
            box-shadow: inset 3px 0 #e0b750;
        }

        .sidebar a i {
            width: 20px;
            color: #f3d58a;
        }

        .main-content {
            margin-left: 250px;
            max-width: 1540px;
            padding: 38px clamp(22px, 4vw, 58px);
        }

        .page-title {
            margin-bottom: 6px;
            color: #061a33;
            font-size: clamp(24px, 3vw, 30px);
            font-weight: 800;
            letter-spacing: -.5px;
        }

        .main-content > .d-flex p {
            margin-bottom: 0;
            color: #6b778c !important;
            font-size: 13px;
        }

        .content-card {
            overflow: hidden;
            background: #fff;
            border: 1px solid #e3e9f1;
            border-radius: 17px;
            box-shadow: 0 12px 35px rgba(6,26,51,.07);
        }

        .content-card .card-body {
            padding: clamp(18px, 3vw, 28px) !important;
        }

        .content-card h5 {
            color: #061a33;
            font-size: 16px;
        }

        .content-card h5 i {
            color: #b98320;
        }

        .table {
            margin-bottom: 0;
            --bs-table-color: #26364b;
            --bs-table-hover-bg: #f6f9fd;
            --bs-table-hover-color: #142033;
            --bs-table-border-color: #edf0f5;
        }

        .table th {
            padding: 12px 14px;
            background: #f5f7fb;
            color: #52627a;
            font-size: 11px;
            font-weight: 750;
            letter-spacing: .35px;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .table td {
            padding: 13px 14px;
            font-size: 13px;
            vertical-align: middle;
        }

        .table .badge {
            min-width: 72px;
            padding: 6px 9px;
            border-radius: 999px;
            font-size: 10px;
            font-weight: 750;
        }

        .btn-primary {
            padding: 10px 15px;
            border: 0;
            border-radius: 10px;
            background: linear-gradient(135deg, #1677c8, #0b4f8a);
            box-shadow: 0 5px 13px rgba(11,79,138,.17);
            font-size: 12px;
            font-weight: 700;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #0b4f8a, #061a33);
            box-shadow: 0 7px 18px rgba(11,79,138,.23);
        }

        .btn-outline-warning {
            border-radius: 8px;
        }

        .modal-content {
            overflow: hidden;
            border: 1px solid #e3e9f1;
            border-radius: 17px;
            box-shadow: 0 20px 60px rgba(6,26,51,.18);
        }

        .modal-header {
            border-bottom-color: #edf0f5;
            background: #f8fafd;
        }

        .modal-title {
            color: #061a33;
        }

        .modal-title i {
            color: #b98320;
        }

        .modal-footer {
            border-top-color: #edf0f5;
        }

        .form-control {
            min-height: 42px;
            border-color: #dce4ef;
            border-radius: 9px;
            font-size: 13px;
        }

        .form-control:focus {
            border-color: #7eafd7;
            box-shadow: 0 0 0 3px rgba(22,119,200,.11);
        }

        .alert {
            border: 0;
            border-radius: 12px;
        }

        @media(max-width: 768px) {
            .sidebar {
                position: sticky;
                top: 0;
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 6px;
                width: 100%;
                min-height: auto;
                padding: 12px 16px;
            }

            .sidebar::after {
                top: auto;
                bottom: 0;
                width: 100%;
                height: 2px;
            }

            .sidebar h4 {
                width: 100%;
                margin: 0 0 4px;
                font-size: 16px;
            }

            .sidebar h4 i {
                width: 32px;
                height: 32px;
            }

            .sidebar a {
                flex: 1 1 auto;
                justify-content: center;
                margin: 0;
                padding: 9px 10px;
                font-size: 11px;
            }

            .sidebar a.active {
                box-shadow: inset 0 -2px #e0b750;
            }

            .main-content {
                margin-left: 0;
                padding: 25px 16px;
            }

            .main-content > .d-flex {
                align-items: flex-start !important;
                gap: 14px;
            }

            .main-content > .d-flex .btn {
                flex-shrink: 0;
            }
        }

        @media(max-width: 480px) {
            .sidebar a {
                gap: 3px;
                padding: 8px 5px;
                font-size: 10px;
            }

            .main-content > .d-flex {
                flex-direction: column;
            }

            .main-content > .d-flex .btn {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<!-- SIDEBAR -->
<div class="sidebar">

    <h4>
        <i class="fa-solid fa-robot me-2"></i>
        SRC 2026
    </h4>

    <a href="dashboard.php">
        <i class="fa-solid fa-house me-2"></i>
        Dashboard
    </a>

    <a href="judges.php" class="active">
        <i class="fa-solid fa-users me-2"></i>
        Manajemen Juri
    </a>

    <a href="articles.php">
        <i class="fa-solid fa-newspaper me-2"></i>
        Kelola Artikel
    </a>

    <a href="categories.php">
        <i class="fa-solid fa-shapes me-2"></i>
        Kategori Lomba
    </a>

    <a href="logout.php">
        <i class="fa-solid fa-right-from-bracket me-2"></i>
        Logout
    </a>

</div>


<!-- MAIN CONTENT -->
<div class="main-content">

    <div class="d-flex justify-content-between align-items-center mb-4">

        <div>
            <h2 class="page-title">Manajemen Juri</h2>
            <p class="text-muted">
                Kelola akun juri kompetisi SRC 2026.
            </p>
        </div>

        <button
            class="btn btn-primary"
            data-bs-toggle="modal"
            data-bs-target="#modalTambahJuri"
        >
            <i class="fa-solid fa-plus me-2"></i>
            Tambah Juri
        </button>

    </div>


    <!-- NOTIFIKASI -->
    <?php if ($message): ?>

        <div class="alert alert-<?php echo htmlspecialchars($messageType); ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>

    <?php endif; ?>


    <!-- DAFTAR JURI -->
    <div class="card content-card">

        <div class="card-body p-4">

            <h5 class="fw-bold mb-4">
                <i class="fa-solid fa-users me-2"></i>
                Daftar Akun Juri
            </h5>

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Juri</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Status</th>
                            <th>Tanggal Dibuat</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($result && $result->num_rows > 0): ?>

                        <?php $no = 1; ?>

                        <?php while ($judge = $result->fetch_assoc()): ?>

                            <tr>

                                <td><?= $no++; ?></td>

                                <td class="fw-semibold">
                                    <?= htmlspecialchars($judge['nama']); ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($judge['username']); ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($judge['email'] ?? '-'); ?>
                                </td>

                                <td>

                                    <?php if ($judge['status'] === 'aktif'): ?>

                                        <span class="badge bg-success">
                                            Aktif
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-secondary">
                                            Nonaktif
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>
                                    <?= date(
                                        'd-m-Y',
                                        strtotime($judge['created_at'])
                                    ); ?>
                                </td>

                                <td>

                                    <a
                                        href="judges.php?toggle=<?= (int)$judge['id']; ?>"
                                        class="btn btn-sm btn-outline-warning"
                                        onclick="return confirm('Ubah status akun juri ini?')"
                                    >
                                        <i class="fa-solid fa-power-off"></i>
                                    </a>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                Belum ada akun juri.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>


<!-- MODAL TAMBAH JURI -->
<div class="modal fade" id="modalTambahJuri" tabindex="-1">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title fw-bold">
                        <i class="fa-solid fa-user-plus me-2"></i>
                        Tambah Akun Juri
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                    ></button>

                </div>


                <div class="modal-body">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>"
                    >

                    <div class="mb-3">

                        <label class="form-label">
                            Nama Lengkap
                        </label>

                        <input
                            type="text"
                            name="nama"
                            class="form-control"
                            placeholder="Masukkan nama juri"
                            required
                        >

                    </div>


                    <div class="mb-3">

                        <label class="form-label">
                            Username
                        </label>

                        <input
                            type="text"
                            name="username"
                            class="form-control"
                            placeholder="Masukkan username"
                            required
                        >

                    </div>


                    <div class="mb-3">

                        <label class="form-label">
                            Email
                        </label>

                        <input
                            type="email"
                            name="email"
                            class="form-control"
                            placeholder="Masukkan email (opsional)"
                        >

                    </div>


                    <div class="mb-3">

                        <label class="form-label">
                            Password
                        </label>

                        <input
                            type="password"
                            name="password"
                            class="form-control"
                            minlength="8"
                            placeholder="Minimal 8 karakter"
                            required
                        >

                    </div>

                </div>


                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-light"
                        data-bs-dismiss="modal"
                    >
                        Batal
                    </button>

                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-save me-2"></i>
                        Simpan Akun
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
