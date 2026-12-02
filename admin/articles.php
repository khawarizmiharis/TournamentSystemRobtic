<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

// Pastikan direktori upload ada
$uploadDir = __DIR__ . '/../assets/uploads/articles/';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

// Helper slugify
function slugify(string $text): string
{
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = trim($text, '-');
    $text = preg_replace('~-+~', '-', $text);
    $text = strtolower($text);
    return empty($text) ? 'artikel-' . time() : $text;
}

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$messageType = '';

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'created') {
        $message = 'Artikel berhasil ditambahkan dan disimpan.';
        $messageType = 'success';
    } elseif ($_GET['msg'] === 'updated') {
        $message = 'Artikel berhasil diperbarui.';
        $messageType = 'success';
    } elseif ($_GET['msg'] === 'deleted') {
        $message = 'Artikel berhasil dihapus.';
        $messageType = 'success';
    } elseif ($_GET['msg'] === 'status_changed') {
        $message = 'Status publikasi artikel berhasil diubah.';
        $messageType = 'success';
    }
}

// ============================================================
// PROSES FORM (POST)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die('Permintaan tidak valid (CSRF token mismatch).');
    }

    $action = $_POST['action'] ?? '';

    // --------------------------------------------------------
    // 1. TAMBAH ARTIKEL
    // --------------------------------------------------------
    if ($action === 'create') {
        $judul     = trim($_POST['judul'] ?? '');
        $kategori  = trim($_POST['kategori'] ?? 'Berita');
        $ringkasan = trim($_POST['ringkasan'] ?? '');
        $konten    = trim($_POST['konten'] ?? '');
        $status    = in_array($_POST['status'] ?? '', ['published', 'draft'], true) ? $_POST['status'] : 'published';
        $penulis   = trim($_POST['penulis'] ?? ($_SESSION['admin_name'] ?? 'Admin'));
        $gambarUrl = trim($_POST['gambar_url'] ?? '');

        if ($judul === '' || $konten === '') {
            $message = 'Judul dan konten artikel wajib diisi.';
            $messageType = 'danger';
        } else {
            $slug = slugify($judul);
            
            // Cek keunikan slug
            $checkSlug = $conn->prepare("SELECT id FROM articles WHERE slug = ?");
            $checkSlug->bind_param("s", $slug);
            $checkSlug->execute();
            if ($checkSlug->get_result()->num_rows > 0) {
                $slug .= '-' . time();
            }
            $checkSlug->close();

            // Jika ringkasan kosong, ambil cuplikan dari konten
            if ($ringkasan === '') {
                $plain = strip_tags($konten);
                $ringkasan = mb_substr($plain, 0, 160) . (mb_strlen($plain) > 160 ? '...' : '');
            }

            // Handle upload gambar
            $gambarPath = null;
            if (!empty($_FILES['gambar']['name']) && $_FILES['gambar']['error'] === UPLOAD_ERR_OK) {
                $fileTmp   = $_FILES['gambar']['tmp_name'];
                $fileName  = $_FILES['gambar']['name'];
                $fileSize  = $_FILES['gambar']['size'];
                $fileExt   = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                $allowed   = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

                if (in_array($fileExt, $allowed, true) && $fileSize <= 5 * 1024 * 1024) {
                    $newFileName = 'art_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $fileExt;
                    $destPath    = $uploadDir . $newFileName;
                    if (move_uploaded_file($fileTmp, $destPath)) {
                        $gambarPath = 'assets/uploads/articles/' . $newFileName;
                    }
                }
            } elseif ($gambarUrl !== '') {
                $gambarPath = $gambarUrl;
            }

            $stmt = $conn->prepare("INSERT INTO articles (judul, slug, ringkasan, konten, gambar, kategori, penulis, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssssss", $judul, $slug, $ringkasan, $konten, $gambarPath, $kategori, $penulis, $status);
            if ($stmt->execute()) {
                $stmt->close();
                header("Location: articles.php?msg=created");
                exit;
            } else {
                $message = 'Gagal menyimpan artikel: ' . $conn->error;
                $messageType = 'danger';
            }
            $stmt->close();
        }
    }

    // --------------------------------------------------------
    // 2. EDIT ARTIKEL
    // --------------------------------------------------------
    if ($action === 'update') {
        $id        = (int)($_POST['id'] ?? 0);
        $judul     = trim($_POST['judul'] ?? '');
        $kategori  = trim($_POST['kategori'] ?? 'Berita');
        $ringkasan = trim($_POST['ringkasan'] ?? '');
        $konten    = trim($_POST['konten'] ?? '');
        $status    = in_array($_POST['status'] ?? '', ['published', 'draft'], true) ? $_POST['status'] : 'published';
        $penulis   = trim($_POST['penulis'] ?? ($_SESSION['admin_name'] ?? 'Admin'));
        $gambarUrl = trim($_POST['gambar_url'] ?? '');
        $hapusImg  = !empty($_POST['hapus_gambar']);

        if ($id <= 0 || $judul === '' || $konten === '') {
            $message = 'Data artikel tidak valid atau belum lengkap.';
            $messageType = 'danger';
        } else {
            // Ambil data artikel lama
            $getOld = $conn->prepare("SELECT gambar, slug FROM articles WHERE id = ?");
            $getOld->bind_param("i", $id);
            $getOld->execute();
            $oldArt = $getOld->get_result()->fetch_assoc();
            $getOld->close();

            if (!$oldArt) {
                die("Artikel tidak ditemukan.");
            }

            $gambarPath = $oldArt['gambar'];

            // Jika pilih hapus gambar lama
            if ($hapusImg && $gambarPath && str_starts_with($gambarPath, 'assets/uploads/articles/')) {
                $oldFile = __DIR__ . '/../' . $gambarPath;
                if (file_exists($oldFile)) {
                    @unlink($oldFile);
                }
                $gambarPath = null;
            }

            // Jika ada upload gambar baru
            if (!empty($_FILES['gambar']['name']) && $_FILES['gambar']['error'] === UPLOAD_ERR_OK) {
                $fileTmp   = $_FILES['gambar']['tmp_name'];
                $fileName  = $_FILES['gambar']['name'];
                $fileSize  = $_FILES['gambar']['size'];
                $fileExt   = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                $allowed   = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

                if (in_array($fileExt, $allowed, true) && $fileSize <= 5 * 1024 * 1024) {
                    // Hapus gambar lama jika ada
                    if ($gambarPath && str_starts_with($gambarPath, 'assets/uploads/articles/')) {
                        $oldFile = __DIR__ . '/../' . $gambarPath;
                        if (file_exists($oldFile)) {
                            @unlink($oldFile);
                        }
                    }
                    $newFileName = 'art_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $fileExt;
                    $destPath    = $uploadDir . $newFileName;
                    if (move_uploaded_file($fileTmp, $destPath)) {
                        $gambarPath = 'assets/uploads/articles/' . $newFileName;
                    }
                }
            } elseif ($gambarUrl !== '') {
                $gambarPath = $gambarUrl;
            }

            if ($ringkasan === '') {
                $plain = strip_tags($konten);
                $ringkasan = mb_substr($plain, 0, 160) . (mb_strlen($plain) > 160 ? '...' : '');
            }

            $stmt = $conn->prepare("UPDATE articles SET judul = ?, ringkasan = ?, konten = ?, gambar = ?, kategori = ?, penulis = ?, status = ? WHERE id = ?");
            $stmt->bind_param("sssssssi", $judul, $ringkasan, $konten, $gambarPath, $kategori, $penulis, $status, $id);
            if ($stmt->execute()) {
                $stmt->close();
                header("Location: articles.php?msg=updated");
                exit;
            } else {
                $message = 'Gagal memperbarui artikel: ' . $conn->error;
                $messageType = 'danger';
            }
            $stmt->close();
        }
    }

    // --------------------------------------------------------
    // 3. HAPUS ARTIKEL
    // --------------------------------------------------------
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmtOld = $conn->prepare("SELECT gambar FROM articles WHERE id = ?");
            $stmtOld->bind_param("i", $id);
            $stmtOld->execute();
            $rowOld = $stmtOld->get_result()->fetch_assoc();
            $stmtOld->close();

            if ($rowOld && $rowOld['gambar'] && str_starts_with($rowOld['gambar'], 'assets/uploads/articles/')) {
                $filePath = __DIR__ . '/../' . $rowOld['gambar'];
                if (file_exists($filePath)) {
                    @unlink($filePath);
                }
            }

            $delStmt = $conn->prepare("DELETE FROM articles WHERE id = ?");
            $delStmt->bind_param("i", $id);
            $delStmt->execute();
            $delStmt->close();

            header("Location: articles.php?msg=deleted");
            exit;
        }
    }

    // --------------------------------------------------------
    // 4. TOGGLE STATUS PUBLIKASI
    // --------------------------------------------------------
    if ($action === 'toggle_status') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $chk = $conn->prepare("SELECT status FROM articles WHERE id = ?");
            $chk->bind_param("i", $id);
            $chk->execute();
            $curr = $chk->get_result()->fetch_assoc();
            $chk->close();

            if ($curr) {
                $newStatus = ($curr['status'] === 'published') ? 'draft' : 'published';
                $upd = $conn->prepare("UPDATE articles SET status = ? WHERE id = ?");
                $upd->bind_param("si", $newStatus, $id);
                $upd->execute();
                $upd->close();
                header("Location: articles.php?msg=status_changed");
                exit;
            }
        }
    }
}

// ============================================================
// QUERY DATA ARTIKEL
// ============================================================
$filterKategori = trim($_GET['kategori'] ?? '');
$filterStatus   = trim($_GET['status'] ?? '');
$searchQuery    = trim($_GET['q'] ?? '');

$sql = "SELECT * FROM articles WHERE 1=1";
$params = [];
$types  = "";

if ($filterKategori !== '') {
    $sql .= " AND kategori = ?";
    $params[] = $filterKategori;
    $types   .= "s";
}

if ($filterStatus !== '') {
    $sql .= " AND status = ?";
    $params[] = $filterStatus;
    $types   .= "s";
}

if ($searchQuery !== '') {
    $sql .= " AND (judul LIKE ? OR ringkasan LIKE ? OR penulis LIKE ?)";
    $like = "%" . $searchQuery . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types   .= "sss";
}

$sql .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$articles = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Statistik
$statTotal     = $conn->query("SELECT COUNT(*) AS c FROM articles")->fetch_assoc()['c'] ?? 0;
$statPublished = $conn->query("SELECT COUNT(*) AS c FROM articles WHERE status = 'published'")->fetch_assoc()['c'] ?? 0;
$statDraft     = $conn->query("SELECT COUNT(*) AS c FROM articles WHERE status = 'draft'")->fetch_assoc()['c'] ?? 0;

$title = "Kelola Artikel & Berita | SRC 2026";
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
    padding-left: 260px;
}

@media (max-width: 991.98px) {
    body {
        padding-left: 0;
    }
}

.admin-shell {
    padding: 30px 24px;
    max-width: 1400px;
    margin: 0 auto;
}

.card-greentech {
    background: #fff;
    border: 1px solid var(--src-border);
    border-radius: 18px;
    box-shadow: var(--src-shadow);
    margin-bottom: 24px;
    overflow: hidden;
}

.card-greentech .card-header {
    background: linear-gradient(180deg, #fff, #f8fafc);
    border-bottom: 1px solid var(--src-border);
    padding: 18px 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
}

.btn-greentech-primary {
    background: linear-gradient(135deg, var(--src-blue-light), var(--src-blue));
    border: none;
    color: #fff;
    font-weight: 700;
    padding: 9px 18px;
    border-radius: 10px;
    transition: all .2s ease;
    box-shadow: 0 4px 14px rgba(22,119,200,.25);
}

.btn-greentech-primary:hover {
    color: #fff;
    transform: translateY(-2px);
    box-shadow: 0 7px 20px rgba(22,119,200,.35);
}

.btn-greentech-gold {
    background: linear-gradient(135deg, var(--src-gold), #b38222);
    border: none;
    color: #fff;
    font-weight: 700;
    padding: 9px 18px;
    border-radius: 10px;
    transition: all .2s ease;
}

.btn-greentech-gold:hover {
    color: #fff;
    transform: translateY(-2px);
}

.table-articles th {
    background: var(--src-navy);
    color: #fff;
    font-size: 12px;
    letter-spacing: .05em;
    text-transform: uppercase;
    padding: 14px 16px;
    border: none;
    white-space: nowrap;
}

.table-articles td {
    padding: 14px 16px;
    vertical-align: middle;
    border-bottom: 1px solid var(--src-border);
    background: #fff;
    font-size: 13px;
}

.table-articles tr:hover td {
    background: #f8fafc;
}

.article-thumb {
    width: 68px;
    height: 48px;
    object-fit: cover;
    border-radius: 8px;
    border: 1px solid var(--src-border);
    background: #edf2f7;
}

.article-thumb-placeholder {
    width: 68px;
    height: 48px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, rgba(22,119,200,.12), rgba(217,164,65,.15));
    color: var(--src-blue);
    font-size: 18px;
}

.badge-published {
    background: #d1fae5;
    color: #065f46;
    border: 1px solid rgba(16,185,129,.3);
    padding: 5px 10px;
    border-radius: 999px;
    font-weight: 700;
    font-size: 11px;
}

.badge-draft {
    background: #f1f5f9;
    color: #475569;
    border: 1px solid #cbd5e1;
    padding: 5px 10px;
    border-radius: 999px;
    font-weight: 700;
    font-size: 11px;
}

.stat-pill {
    padding: 14px 18px;
    border-radius: 14px;
    background: #fff;
    border: 1px solid var(--src-border);
    box-shadow: 0 4px 15px rgba(6,26,51,.04);
    display: flex;
    align-items: center;
    gap: 14px;
}

.stat-pill-icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}

.stat-pill-blue .stat-pill-icon { background: #e0f2fe; color: #0284c7; }
.stat-pill-green .stat-pill-icon { background: #dcfce7; color: #16a34a; }
.stat-pill-gray .stat-pill-icon { background: #f1f5f9; color: #64748b; }
</style>

<?php include "../includes/navbar.php"; ?>

<div class="admin-shell">
    <!-- FLASH MESSAGE -->
    <?php if ($message !== ""): ?>
        <div class="alert alert-<?= htmlspecialchars($messageType) ?> alert-dismissible fade show shadow-sm" role="alert">
            <i class="fa-solid <?= $messageType === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?> me-2"></i>
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    <?php endif; ?>

    <!-- HEADER TITLE & ACTION BUTTON -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
        <div>
            <h2 class="fw-bold mb-1" style="color: var(--src-navy);">
                <i class="fa-solid fa-newspaper text-primary me-2"></i>Kelola Artikel &amp; Berita
            </h2>
            <p class="text-muted mb-0">Publikasikan informasi, tips kompetisi, dan pengumuman untuk tampil di beranda website SRC 2026.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="../index.php#artikel" target="_blank" class="btn btn-outline-secondary rounded-pill px-3 py-2 fw-bold text-nowrap">
                <i class="fa-solid fa-arrow-up-right-from-square me-1"></i>Lihat di Beranda
            </a>
            <button type="button" class="btn btn-greentech-primary rounded-pill text-nowrap" data-bs-toggle="modal" data-bs-target="#modalTambahArtikel">
                <i class="fa-solid fa-plus me-1"></i>Tulis Artikel Baru
            </button>
        </div>
    </div>

    <!-- STATISTIK KARTU -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-4">
            <div class="stat-pill stat-pill-blue">
                <div class="stat-pill-icon"><i class="fa-solid fa-folder-open"></i></div>
                <div>
                    <strong class="d-block fs-4 text-dark"><?= $statTotal ?></strong>
                    <small class="text-muted">Total Seluruh Artikel</small>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-4">
            <div class="stat-pill stat-pill-green">
                <div class="stat-pill-icon"><i class="fa-solid fa-earth-americas"></i></div>
                <div>
                    <strong class="d-block fs-4 text-dark"><?= $statPublished ?></strong>
                    <small class="text-muted">Tayang di Halaman Awal</small>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-4">
            <div class="stat-pill stat-pill-gray">
                <div class="stat-pill-icon"><i class="fa-solid fa-file-pen"></i></div>
                <div>
                    <strong class="d-block fs-4 text-dark"><?= $statDraft ?></strong>
                    <small class="text-muted">Draft / Belum Tayang</small>
                </div>
            </div>
        </div>
    </div>

    <!-- CARD TABEL & FILTER -->
    <div class="card card-greentech">
        <div class="card-header">
            <form method="GET" class="d-flex flex-wrap align-items-center gap-2 w-100">
                <div class="flex-grow-1" style="min-width: 200px;">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white border-end-0"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                        <input type="text" name="q" value="<?= htmlspecialchars($searchQuery) ?>" class="form-control border-start-0" placeholder="Cari judul atau isi artikel...">
                    </div>
                </div>
                <div style="min-width: 150px;">
                    <select name="kategori" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">Semua Kategori</option>
                        <option value="Berita" <?= $filterKategori === 'Berita' ? 'selected' : '' ?>>Berita</option>
                        <option value="Kompetisi" <?= $filterKategori === 'Kompetisi' ? 'selected' : '' ?>>Kompetisi</option>
                        <option value="Pengumuman" <?= $filterKategori === 'Pengumuman' ? 'selected' : '' ?>>Pengumuman</option>
                        <option value="Tips & Trik" <?= $filterKategori === 'Tips & Trik' ? 'selected' : '' ?>>Tips &amp; Trik</option>
                        <option value="Inovasi" <?= $filterKategori === 'Inovasi' ? 'selected' : '' ?>>Inovasi</option>
                    </select>
                </div>
                <div style="min-width: 140px;">
                    <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">Semua Status</option>
                        <option value="published" <?= $filterStatus === 'published' ? 'selected' : '' ?>>Dipublikasikan</option>
                        <option value="draft" <?= $filterStatus === 'draft' ? 'selected' : '' ?>>Draft</option>
                    </select>
                </div>
                <div>
                    <button type="submit" class="btn btn-sm btn-primary px-3">Filter</button>
                    <?php if ($filterKategori !== '' || $filterStatus !== '' || $searchQuery !== ''): ?>
                        <a href="articles.php" class="btn btn-sm btn-outline-secondary">Reset</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-articles align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th style="width: 90px;">Sampul</th>
                        <th>Judul &amp; Ringkasan</th>
                        <th>Kategori</th>
                        <th>Penulis</th>
                        <th>Status Beranda</th>
                        <th>Tanggal</th>
                        <th class="text-center" style="width: 130px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($articles) > 0): ?>
                        <?php foreach ($articles as $index => $art): ?>
                            <tr>
                                <td class="text-muted fw-bold"><?= $index + 1 ?></td>
                                <td>
                                    <?php if (!empty($art['gambar'])): ?>
                                        <img src="<?= htmlspecialchars(str_starts_with($art['gambar'], 'http') ? $art['gambar'] : '../' . $art['gambar']) ?>" alt="" class="article-thumb">
                                    <?php else: ?>
                                        <div class="article-thumb-placeholder">
                                            <i class="fa-solid fa-image"></i>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong class="d-block text-dark mb-1" style="font-size: 14px;">
                                        <?= htmlspecialchars($art['judul']) ?>
                                    </strong>
                                    <small class="text-muted d-block text-truncate" style="max-width: 480px;">
                                        <?= htmlspecialchars($art['ringkasan'] ?? '') ?>
                                    </small>
                                </td>
                                <td>
                                    <span class="badge bg-light text-primary border border-primary-subtle px-2 py-1">
                                        <?= htmlspecialchars($art['kategori'] ?? 'Berita') ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="text-dark small"><i class="fa-solid fa-user-pen me-1 text-muted"></i><?= htmlspecialchars($art['penulis'] ?? 'Admin') ?></span>
                                </td>
                                <td>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="id" value="<?= $art['id'] ?>">
                                        <?php if ($art['status'] === 'published'): ?>
                                            <button type="submit" class="badge badge-published border-0" title="Klik untuk ubah menjadi draft">
                                                <i class="fa-solid fa-check-circle me-1"></i>Tayang
                                            </button>
                                        <?php else: ?>
                                            <button type="submit" class="badge badge-draft border-0" title="Klik untuk publikasikan ke beranda">
                                                <i class="fa-solid fa-eye-slash me-1"></i>Draft
                                            </button>
                                        <?php endif; ?>
                                    </form>
                                </td>
                                <td>
                                    <small class="text-muted">
                                        <?= date('d M Y', strtotime($art['created_at'])) ?>
                                    </small>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <a href="../artikel.php?id=<?= $art['id'] ?>" target="_blank" class="btn btn-outline-info" title="Lihat Artikel">
                                            <i class="fa-solid fa-eye"></i>
                                        </a>
                                        <button type="button" class="btn btn-outline-primary btn-edit-art" 
                                            data-id="<?= $art['id'] ?>"
                                            data-judul="<?= htmlspecialchars($art['judul'], ENT_QUOTES) ?>"
                                            data-kategori="<?= htmlspecialchars($art['kategori'], ENT_QUOTES) ?>"
                                            data-ringkasan="<?= htmlspecialchars($art['ringkasan'] ?? '', ENT_QUOTES) ?>"
                                            data-konten="<?= htmlspecialchars($art['konten'], ENT_QUOTES) ?>"
                                            data-penulis="<?= htmlspecialchars($art['penulis'] ?? '', ENT_QUOTES) ?>"
                                            data-status="<?= $art['status'] ?>"
                                            data-gambar="<?= htmlspecialchars($art['gambar'] ?? '', ENT_QUOTES) ?>"
                                            title="Edit Artikel">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                        </button>
                                        <button type="button" class="btn btn-outline-danger btn-delete-art" 
                                            data-id="<?= $art['id'] ?>" 
                                            data-judul="<?= htmlspecialchars($art['judul'], ENT_QUOTES) ?>"
                                            title="Hapus Artikel">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="fa-regular fa-newspaper fs-2 mb-2 d-block text-secondary"></i>
                                Belum ada artikel yang cocok dengan filter atau belum ada artikel yang dibuat.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ============================================================
     MODAL TAMBAH ARTIKEL
============================================================ -->
<div class="modal fade" id="modalTambahArtikel" tabindex="-1" aria-labelledby="modalTambahArtikelLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 18px;">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="action" value="create">
                
                <div class="modal-header border-bottom py-3 px-4" style="background: linear-gradient(135deg, var(--src-navy), #0b3e70); color: #fff;">
                    <h5 class="modal-title fw-bold" id="modalTambahArtikelLabel">
                        <i class="fa-solid fa-plus-circle me-2 text-warning"></i>Tambah Artikel Baru
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Judul Artikel <span class="text-danger">*</span></label>
                        <input type="text" name="judul" class="form-control" placeholder="Contoh: Jadwal Babak Final Robot Soccer Junior SRC 2026" required>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Kategori Artikel</label>
                            <select name="kategori" class="form-select">
                                <option value="Berita">Berita</option>
                                <option value="Kompetisi">Kompetisi</option>
                                <option value="Pengumuman">Pengumuman</option>
                                <option value="Tips & Trik">Tips &amp; Trik</option>
                                <option value="Inovasi">Inovasi</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Status Publikasi</label>
                            <select name="status" class="form-select">
                                <option value="published">Langsung Tayang di Beranda</option>
                                <option value="draft">Simpan sebagai Draft</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Penulis</label>
                        <input type="text" name="penulis" class="form-control" value="<?= htmlspecialchars($_SESSION['admin_name'] ?? 'Admin') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Gambar Sampul (Thumbnail)</label>
                        <input type="file" name="gambar" class="form-control mb-2" accept="image/png, image/jpeg, image/webp, image/gif">
                        <small class="text-muted d-block">Format JPG, PNG, WEBP, atau GIF (Maks. 5 MB). Atau gunakan URL gambar di bawah:</small>
                        <input type="url" name="gambar_url" class="form-control form-control-sm mt-1" placeholder="https://example.com/gambar-robot.jpg (Opsional jika tidak upload file)">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Ringkasan Singkat (Excerpt)</label>
                        <textarea name="ringkasan" class="form-control" rows="2" placeholder="Ringkasan singkat yang akan tampil di kartu artikel pada beranda (opsional, jika dikosongkan akan otomatis diambil dari konten)."></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Isi / Konten Artikel Lengkap <span class="text-danger">*</span></label>
                        <textarea name="konten" class="form-control" rows="8" placeholder="Tuliskan berita atau artikel lengkap di sini. Anda dapat menggunakan teks biasa maupun format HTML sederhana..." required></textarea>
                    </div>
                </div>

                <div class="modal-footer border-top px-4 py-3 bg-light">
                    <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-greentech-primary rounded-pill px-4">
                        <i class="fa-solid fa-save me-1"></i>Simpan Artikel
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============================================================
     MODAL EDIT ARTIKEL
============================================================ -->
<div class="modal fade" id="modalEditArtikel" tabindex="-1" aria-labelledby="modalEditArtikelLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 18px;">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="edit_id">
                
                <div class="modal-header border-bottom py-3 px-4" style="background: linear-gradient(135deg, var(--src-navy), #0b3e70); color: #fff;">
                    <h5 class="modal-title fw-bold" id="modalEditArtikelLabel">
                        <i class="fa-solid fa-pen-to-square me-2 text-warning"></i>Edit Artikel
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Judul Artikel <span class="text-danger">*</span></label>
                        <input type="text" name="judul" id="edit_judul" class="form-control" required>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Kategori Artikel</label>
                            <select name="kategori" id="edit_kategori" class="form-select">
                                <option value="Berita">Berita</option>
                                <option value="Kompetisi">Kompetisi</option>
                                <option value="Pengumuman">Pengumuman</option>
                                <option value="Tips & Trik">Tips &amp; Trik</option>
                                <option value="Inovasi">Inovasi</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Status Publikasi</label>
                            <select name="status" id="edit_status" class="form-select">
                                <option value="published">Tayang di Beranda (Published)</option>
                                <option value="draft">Draft (Disembunyikan)</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Penulis</label>
                        <input type="text" name="penulis" id="edit_penulis" class="form-control">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Gambar Sampul Saat Ini</label>
                        <div id="edit_current_img_container" class="mb-2"></div>
                        <input type="file" name="gambar" class="form-control mb-1" accept="image/png, image/jpeg, image/webp, image/gif">
                        <small class="text-muted d-block">Pilih file baru jika ingin mengganti sampul. Maksimal 5 MB.</small>
                        <input type="url" name="gambar_url" id="edit_gambar_url" class="form-control form-control-sm mt-1" placeholder="Atau masukkan URL gambar">
                        <div class="form-check mt-2" id="box_hapus_gambar">
                            <input class="form-check-input" type="checkbox" name="hapus_gambar" value="1" id="edit_hapus_gambar">
                            <label class="form-check-label text-danger small" for="edit_hapus_gambar">
                                Hapus gambar sampul saat ini
                            </label>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Ringkasan Singkat (Excerpt)</label>
                        <textarea name="ringkasan" id="edit_ringkasan" class="form-control" rows="2"></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Isi / Konten Artikel Lengkap <span class="text-danger">*</span></label>
                        <textarea name="konten" id="edit_konten" class="form-control" rows="8" required></textarea>
                    </div>
                </div>

                <div class="modal-footer border-top px-4 py-3 bg-light">
                    <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-greentech-primary rounded-pill px-4">
                        <i class="fa-solid fa-save me-1"></i>Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============================================================
     MODAL HAPUS ARTIKEL
============================================================ -->
<div class="modal fade" id="modalHapusArtikel" tabindex="-1" aria-labelledby="modalHapusArtikelLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 16px;">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" id="delete_id">

                <div class="modal-body p-4 text-center">
                    <div class="mb-3 text-danger">
                        <i class="fa-solid fa-triangle-exclamation fs-1"></i>
                    </div>
                    <h5 class="fw-bold mb-2">Konfirmasi Hapus Artikel</h5>
                    <p class="text-muted mb-3">Apakah Anda yakin ingin menghapus artikel berikut secara permanen?</p>
                    <div class="p-3 bg-light rounded text-dark fw-bold mb-3" id="delete_judul"></div>
                    <small class="text-danger">Tindakan ini tidak dapat dibatalkan dan artikel akan hilang dari beranda website.</small>
                </div>

                <div class="modal-footer border-0 justify-content-center pb-4">
                    <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger rounded-pill px-4">
                        <i class="fa-solid fa-trash me-1"></i>Hapus Permanen
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function () {
    // Tombol Edit
    const editBtns = document.querySelectorAll(".btn-edit-art");
    const modalEdit = new bootstrap.Modal(document.getElementById("modalEditArtikel"));

    editBtns.forEach(btn => {
        btn.addEventListener("click", function () {
            document.getElementById("edit_id").value = this.dataset.id;
            document.getElementById("edit_judul").value = this.dataset.judul;
            document.getElementById("edit_kategori").value = this.dataset.kategori;
            document.getElementById("edit_ringkasan").value = this.dataset.ringkasan;
            document.getElementById("edit_konten").value = this.dataset.konten;
            document.getElementById("edit_penulis").value = this.dataset.penulis;
            document.getElementById("edit_status").value = this.dataset.status;

            const currentImg = this.dataset.gambar;
            const imgContainer = document.getElementById("edit_current_img_container");
            const boxHapus = document.getElementById("box_hapus_gambar");
            const chkHapus = document.getElementById("edit_hapus_gambar");
            chkHapus.checked = false;

            if (currentImg && currentImg !== "") {
                const src = currentImg.startsWith("http") ? currentImg : "../" + currentImg;
                imgContainer.innerHTML = `<img src="${src}" alt="Sampul" style="max-height: 120px; border-radius: 8px; border: 1px solid #dfe6ef;" class="d-block mb-1">`;
                boxHapus.style.display = "block";
            } else {
                imgContainer.innerHTML = '<span class="text-muted small fst-italic">Belum ada gambar sampul</span>';
                boxHapus.style.display = "none";
            }

            modalEdit.show();
        });
    });

    // Tombol Hapus
    const deleteBtns = document.querySelectorAll(".btn-delete-art");
    const modalDelete = new bootstrap.Modal(document.getElementById("modalHapusArtikel"));

    deleteBtns.forEach(btn => {
        btn.addEventListener("click", function () {
            document.getElementById("delete_id").value = this.dataset.id;
            document.getElementById("delete_judul").textContent = this.dataset.judul;
            modalDelete.show();
        });
    });
});
</script>

<?php include "../includes/footer.php"; ?>
