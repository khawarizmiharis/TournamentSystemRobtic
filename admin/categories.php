<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../bracket/helper.php';

// Helper slugify
function slugifyCategory(string $text): string
{
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = trim($text, '-');
    $text = preg_replace('~-+~', '-', $text);
    $text = strtolower($text);
    return empty($text) ? 'kategori-' . time() : $text;
}

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$messageType = '';

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'created') {
        $message = 'Kategori baru berhasil ditambahkan ke dalam sistem.';
        $messageType = 'success';
    } elseif ($_GET['msg'] === 'updated') {
        $message = 'Kategori pertandingan berhasil diperbarui beserta data terkait.';
        $messageType = 'success';
    } elseif ($_GET['msg'] === 'deleted') {
        $message = 'Kategori berhasil dihapus.';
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
    // 1. TAMBAH KATEGORI
    // --------------------------------------------------------
    if ($action === 'create') {
        $nama       = trim($_POST['nama'] ?? '');
        $useBracket = isset($_POST['use_bracket']) && $_POST['use_bracket'] === '1' ? 1 : 0;
        $icon       = trim($_POST['icon'] ?? 'fa-robot');
        $deskripsi  = trim($_POST['deskripsi'] ?? '');

        if ($nama === '') {
            $message = 'Nama kategori wajib diisi.';
            $messageType = 'danger';
        } else {
            $slug = slugifyCategory($nama);

            // Cek apakah slug sudah terdaftar
            $chk = $conn->prepare("SELECT id FROM categories WHERE slug = ?");
            $chk->bind_param("s", $slug);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $slug .= '-' . time();
            }
            $chk->close();

            $bracketMode = $useBracket ? 'knockout' : 'none';
            $participantTable = $useBracket ? sanitizeParticipantTableName($slug) : null;
            $bracketKey = $useBracket ? $nama : null;
            $stmt = $conn->prepare("INSERT INTO categories (nama, slug, use_bracket, bracket_mode, participant_table, bracket_key, icon, deskripsi) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssisssss", $nama, $slug, $useBracket, $bracketMode, $participantTable, $bracketKey, $icon, $deskripsi);
            if ($stmt->execute()) {
                $stmt->close();
                if ($useBracket && $participantTable) {
                    ensureBracketParticipantTable($conn, $participantTable, $nama);
                }
                header("Location: categories.php?msg=created");
                exit;
            } else {
                $message = 'Gagal menambahkan kategori: ' . $conn->error;
                $messageType = 'danger';
            }
            $stmt->close();
        }
    }

    // --------------------------------------------------------
    // 2. EDIT / UBAH KATEGORI
    // --------------------------------------------------------
    if ($action === 'update') {
        $id         = (int)($_POST['id'] ?? 0);
        $nama       = trim($_POST['nama'] ?? '');
        $useBracket = isset($_POST['use_bracket']) && $_POST['use_bracket'] === '1' ? 1 : 0;
        $icon       = trim($_POST['icon'] ?? 'fa-robot');
        $deskripsi  = trim($_POST['deskripsi'] ?? '');
        $syncAll    = !empty($_POST['sync_participants']);

        if ($id <= 0 || $nama === '') {
            $message = 'Data kategori tidak valid atau nama kategori masih kosong.';
            $messageType = 'danger';
        } else {
            // Ambil data kategori lama
            $getOld = $conn->prepare("SELECT nama, slug, bracket_mode, participant_table, bracket_key FROM categories WHERE id = ?");
            $getOld->bind_param("i", $id);
            $getOld->execute();
            $oldCat = $getOld->get_result()->fetch_assoc();
            $getOld->close();

            if (!$oldCat) {
                die("Kategori tidak ditemukan.");
            }

            $oldNama = $oldCat['nama'];
            $oldSlug = $oldCat['slug'];
            $slug = $oldSlug;

            // Update tabel categories
            $bracketMode = $useBracket
                ? ((!empty($oldCat['bracket_mode']) && $oldCat['bracket_mode'] !== 'none') ? $oldCat['bracket_mode'] : 'knockout')
                : 'none';
            $participantTable = $useBracket
                ? (!empty($oldCat['participant_table']) ? $oldCat['participant_table'] : sanitizeParticipantTableName($slug))
                : ($oldCat['participant_table'] ?? null);
            $oldBracketKey = !empty($oldCat['bracket_key']) ? $oldCat['bracket_key'] : $oldNama;
            $newBracketKey = $useBracket ? $nama : ($oldCat['bracket_key'] ?? null);

            $stmt = $conn->prepare("UPDATE categories SET nama = ?, slug = ?, use_bracket = ?, bracket_mode = ?, participant_table = ?, bracket_key = ?, icon = ?, deskripsi = ? WHERE id = ?");
            $stmt->bind_param("ssisssssi", $nama, $slug, $useBracket, $bracketMode, $participantTable, $newBracketKey, $icon, $deskripsi, $id);

            if ($stmt->execute()) {
                $stmt->close();
                if ($useBracket && !empty($participantTable)) {
                    ensureBracketParticipantTable($conn, $participantTable, $nama);
                    if ($oldBracketKey !== $nama) {
                        syncBracketCategoryReferences($conn, $oldBracketKey, $nama, $participantTable);
                    }
                }

                // Sinkronisasi data ke tabel-tabel peserta dan pertandingan terkait jika nama berubah dan sync diaktifkan
                // Catatan: peserta_all adalah SQL VIEW (UNION ALL), sehingga update dilakukan ke tabel-tabel sumbernya (BASE TABLE)
                if ($syncAll && $oldNama !== $nama) {
                    $targetTables = [
                        'fast_building_sd',
                        'fast_building_tk',
                        'line_follower',
                        'creative_innovation_sd',
                        'creative_innovation_smp',
                        'creative_innovation_sma',
                        'robot_soccer_open_senior',
                        'robot_soccer_junior',
                        'sumo_1kg',
                        'sumo_basic',
                        'coding_scratch_sd',
                        'innovative_challenge',
                        'group_matches',
                        'knockout_matches',
                        'sesi_soccer_junior',
                        'sesi_soccer_senior',
                        'sesi_sumo_1kg',
                        'sesi_sumo_basic'
                    ];

                    $tableOld = str_replace('-', '_', $oldSlug);
                    $tableNew = str_replace('-', '_', $slug);
                    if (!in_array($tableOld, $targetTables, true)) {
                        $targetTables[] = $tableOld;
                    }
                    if (!in_array($tableNew, $targetTables, true)) {
                        $targetTables[] = $tableNew;
                    }

                    $dbNameRes = $conn->query("SELECT DATABASE()");
                    $currentDb = $dbNameRes ? $dbNameRes->fetch_row()[0] : 'tournament_db';

                    foreach ($targetTables as $tbl) {
                        // Pastikan tabel ada dan merupakan BASE TABLE (bukan VIEW)
                        $checkBase = $conn->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE' AND Tables_in_{$currentDb} = '{$tbl}'");
                        if ($checkBase && $checkBase->num_rows > 0) {
                            $checkCol = $conn->query("SHOW COLUMNS FROM `{$tbl}` LIKE 'kategori'");
                            if ($checkCol && $checkCol->num_rows > 0) {
                                $stmtSync = $conn->prepare("UPDATE `{$tbl}` SET `kategori` = ? WHERE `kategori` = ?");
                                if ($stmtSync) {
                                    $stmtSync->bind_param("ss", $nama, $oldNama);
                                    $stmtSync->execute();
                                    $stmtSync->close();
                                }
                            }
                        }
                    }
                }

                header("Location: categories.php?msg=updated");
                exit;
            } else {
                $message = 'Gagal memperbarui kategori: ' . $conn->error;
                $messageType = 'danger';
            }
            $stmt->close();
        }
    }

    // --------------------------------------------------------
    // 3. HAPUS KATEGORI
    // --------------------------------------------------------
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $delStmt = $conn->prepare("DELETE FROM categories WHERE id = ?");
            $delStmt->bind_param("i", $id);
            $delStmt->execute();
            $delStmt->close();

            header("Location: categories.php?msg=deleted");
            exit;
        }
    }
}

// ============================================================
// QUERY DAFTAR KATEGORI & JUMLAH PESERTA
// ============================================================
$catList = [];
$catRes = $conn->query("SELECT * FROM categories ORDER BY id ASC");
$totalPesertaAll = 0;
$totalBracket = 0;
$totalSesi = 0;

if ($catRes) {
    while ($row = $catRes->fetch_assoc()) {
        $cSlug = $row['slug'];
        $cNama = $row['nama'];

        // Hitung peserta dari peserta_all
        $cntStmt = $conn->prepare("SELECT COUNT(*) AS total FROM peserta_all WHERE category_slug = ? OR kategori = ?");
        $cntStmt->bind_param("ss", $cSlug, $cNama);
        $cntStmt->execute();
        $cntRes = $cntStmt->get_result()->fetch_assoc();
        $cntStmt->close();

        $row['total_peserta'] = (int)($cntRes['total'] ?? 0);
        $totalPesertaAll += $row['total_peserta'];

        if ((int)$row['use_bracket'] === 1) {
            $totalBracket++;
        } else {
            $totalSesi++;
        }

        $catList[] = $row;
    }
}
$totalKategori = count($catList);

$title = "Kelola Kategori Pertandingan | SRC 2026";
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --src-navy: #071a33;
            --src-blue: #0b3e70;
            --src-blue-light: #1677c8;
            --src-gold: #d9a441;
            --src-gold-light: #f3d58a;
            --src-green: #16a36a;
            --src-bg: #f4f7fb;
            --src-card: #ffffff;
            --src-border: #e2e8f0;
            --src-text: #142033;
            --src-muted: #64748b;
            --src-shadow: 0 4px 20px rgba(7, 26, 51, 0.06);
        }

        body {
            background-color: var(--src-bg);
            color: var(--src-text);
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            min-height: 100vh;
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

        .table-categories th {
            background: var(--src-navy);
            color: #fff;
            font-size: 12px;
            letter-spacing: .05em;
            text-transform: uppercase;
            padding: 14px 16px;
            border: none;
            white-space: nowrap;
        }

        .table-categories td {
            padding: 14px 16px;
            vertical-align: middle;
            border-bottom: 1px solid var(--src-border);
            background: #fff;
            font-size: 13px;
        }

        .table-categories tr:hover td {
            background-color: #f8fbff;
        }

        .badge-format-bracket {
            background-color: #e0f2fe;
            color: #0369a1;
            border: 1px solid #bae6fd;
            font-weight: 600;
            padding: 5px 10px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 12px;
        }

        .badge-format-session {
            background-color: #dcfce7;
            color: #15803d;
            border: 1px solid #bbf7d0;
            font-weight: 600;
            padding: 5px 10px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 12px;
        }

        .stat-pill {
            background: #fff;
            border: 1px solid var(--src-border);
            border-radius: 14px;
            padding: 16px;
            display: flex;
            align-items: center;
            gap: 14px;
            box-shadow: 0 2px 10px rgba(7,26,51,.04);
            height: 100%;
        }

        .stat-pill-icon {
            width: 46px;
            height: 46px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            flex-shrink: 0;
        }

        .stat-pill-blue .stat-pill-icon { background: #e0f2fe; color: #0284c7; }
        .stat-pill-purple .stat-pill-icon { background: #f3e8ff; color: #7e22ce; }
        .stat-pill-green .stat-pill-icon { background: #dcfce7; color: #16a34a; }
        .stat-pill-gold .stat-pill-icon { background: #fef3c7; color: #d97706; }
    </style>
</head>
<body>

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
            <div class="small text-muted mb-1"><i class="fa-solid fa-shapes text-warning me-1"></i> Pengaturan Kompetisi</div>
            <h2 class="fw-bold mb-1" style="color: var(--src-navy);">
                <i class="fa-solid fa-robot text-primary me-2"></i>Kelola Kategori Pertandingan
            </h2>
            <p class="text-muted mb-0">Kelola nama dan format tanding untuk kategori kompetisi SRC 2026.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="dashboard.php" class="btn btn-outline-secondary rounded-pill px-3 py-2 fw-bold text-nowrap">
                <i class="fa-solid fa-house me-1"></i>Dashboard
            </a>
            <button type="button" class="btn btn-greentech-primary rounded-pill text-nowrap" data-bs-toggle="modal" data-bs-target="#modalTambahKategori">
                <i class="fa-solid fa-plus me-1"></i>Tambah Kategori Baru
            </button>
        </div>
    </div>

    <!-- STATISTIK KARTU -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="stat-pill stat-pill-blue">
                <div class="stat-pill-icon"><i class="fa-solid fa-layer-group"></i></div>
                <div>
                    <strong class="d-block fs-4 text-dark"><?= $totalKategori ?></strong>
                    <span class="text-muted small">Total Kategori</span>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-pill stat-pill-purple">
                <div class="stat-pill-icon"><i class="fa-solid fa-sitemap"></i></div>
                <div>
                    <strong class="d-block fs-4 text-dark"><?= $totalBracket ?></strong>
                    <span class="text-muted small">Sistem Bagan</span>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-pill stat-pill-green">
                <div class="stat-pill-icon"><i class="fa-solid fa-stopwatch"></i></div>
                <div>
                    <strong class="d-block fs-4 text-dark"><?= $totalSesi ?></strong>
                    <span class="text-muted small">Sistem Sesi</span>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-pill stat-pill-gold">
                <div class="stat-pill-icon"><i class="fa-solid fa-users"></i></div>
                <div>
                    <strong class="d-block fs-4 text-dark"><?= number_format($totalPesertaAll) ?></strong>
                    <span class="text-muted small">Total Peserta Terdaftar</span>
                </div>
            </div>
        </div>
    </div>

    <!-- KARTU TABEL KATEGORI -->
    <div class="card-greentech">
        <div class="card-header">
            <div class="d-flex align-items-center gap-2">
                <i class="fa-solid fa-list-check text-primary"></i>
                <h5 class="mb-0 fw-bold">Daftar Kategori Perlombaan</h5>
                <span class="badge bg-secondary rounded-pill"><?= $totalKategori ?></span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <div class="input-group input-group-sm" style="width: 260px;">
                    <span class="input-group-text bg-white border-end-0"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                    <input type="text" id="filterInput" class="form-control border-start-0" placeholder="Cari nama kategori...">
                </div>
                <select id="filterFormat" class="form-select form-select-sm" style="width: 170px;">
                    <option value="all">Semua Format</option>
                    <option value="bracket">Sistem Bagan</option>
                    <option value="session">Sistem Sesi</option>
                </select>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-categories align-middle mb-0" id="categoriesTable">
                <thead>
                    <tr>
                        <th style="width: 50px;" class="text-center">No.</th>
                        <th>Kategori</th>
                        <th>Format Tanding</th>
                        <th class="text-center">Peserta</th>
                        <th style="width: 140px;" class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($catList)): ?>
                        <?php $no = 1; foreach ($catList as $c): ?>
                            <?php 
                            $isBracket = (int)$c['use_bracket'] === 1;
                            $iconClass = !empty($c['icon']) ? $c['icon'] : 'fa-robot';
                            ?>
                            <tr class="category-row" 
                                data-name="<?= strtolower(htmlspecialchars($c['nama'])) ?>" 
                                data-slug="<?= strtolower(htmlspecialchars($c['slug'])) ?>" 
                                data-format="<?= $isBracket ? 'bracket' : 'session' ?>">
                                <td class="text-center fw-bold text-muted"><?= $no++ ?></td>
                                <td>
                                    <div>
                                        <strong class="d-block text-dark fw-bold fs-6 category-title"><?= htmlspecialchars($c['nama']) ?></strong>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($isBracket): ?>
                                        <span class="badge-format-bracket">
                                            <i class="fa-solid fa-sitemap"></i> Sistem Bagan (Bracket)
                                        </span>
                                    <?php else: ?>
                                        <span class="badge-format-session">
                                            <i class="fa-solid fa-stopwatch"></i> Sistem Sesi Penilaian
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <a href="../peserta/index.php?kategori=<?= urlencode($c['slug']) ?>" class="badge rounded-pill bg-light text-primary border text-decoration-none px-3 py-2 fw-bold" title="Lihat daftar peserta kategori ini">
                                        <i class="fa-solid fa-users me-1"></i><?= $c['total_peserta'] ?>
                                    </a>
                                </td>
                                <td class="text-center">
                                    <div class="d-inline-flex gap-1">
                                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 btn-edit-category" 
                                            data-id="<?= $c['id'] ?>"
                                            data-nama="<?= htmlspecialchars($c['nama'], ENT_QUOTES) ?>"
                                            data-use-bracket="<?= (int)$c['use_bracket'] ?>"
                                            data-icon="<?= htmlspecialchars($iconClass, ENT_QUOTES) ?>"
                                            data-deskripsi="<?= htmlspecialchars($c['deskripsi'] ?? '', ENT_QUOTES) ?>"
                                            data-peserta="<?= $c['total_peserta'] ?>">
                                            <i class="fa-solid fa-pen-to-square me-1"></i>Ubah
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2 btn-delete-category"
                                            data-id="<?= $c['id'] ?>"
                                            data-nama="<?= htmlspecialchars($c['nama'], ENT_QUOTES) ?>"
                                            data-peserta="<?= $c['total_peserta'] ?>">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="fa-solid fa-robot fs-1 mb-2 d-block opacity-50"></i>
                                Belum ada kategori yang terdaftar.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ============================================================
MODAL TAMBAH KATEGORI
============================================================ -->
<div class="modal fade" id="modalTambahKategori" tabindex="-1" aria-labelledby="modalTambahKategoriLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
            <div class="modal-header text-white" style="background: linear-gradient(135deg, var(--src-navy), var(--src-blue));">
                <h5 class="modal-title fw-bold" id="modalTambahKategoriLabel">
                    <i class="fa-solid fa-plus-circle me-2"></i>Tambah Kategori Pertandingan
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form action="categories.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="action" value="create">

                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-bold">Nama Kategori <span class="text-danger">*</span></label>
                            <input type="text" name="nama" id="createNama" class="form-control" placeholder="Contoh: Robot Soccer Junior Tingkat SD/MI" required>
                            <small class="text-muted">Nama resmi kategori lomba yang akan tampil di halaman utama, bagan, dan sertifikat.</small>
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label fw-bold">Format Sistem Pertandingan <span class="text-danger">*</span></label>
                            <select name="use_bracket" class="form-select" required>
                                <option value="0">Sistem Sesi Penilaian (Juri &amp; Waktu/Ketepatan)</option>
                                <option value="1">Sistem Bagan / Bracket (Turnamen Eliminasi &amp; Grup)</option>
                            </select>
                            <small class="text-muted">Tentukan apakah kategori ini menggunakan bagan eliminasi atau sesi penilaian.</small>
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label fw-bold">Ikon FontAwesome</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light" id="createIconPreview"><i class="fa-solid fa-robot"></i></span>
                                <select name="icon_preset" id="createIconPreset" class="form-select">
                                    <option value="fa-robot">Robot (fa-robot)</option>
                                    <option value="fa-futbol">Sepak Bola (fa-futbol)</option>
                                    <option value="fa-shield-halved">Sumo / Tarung (fa-shield-halved)</option>
                                    <option value="fa-shield">Perisai (fa-shield)</option>
                                    <option value="fa-cubes">Cubes / Rakit (fa-cubes)</option>
                                    <option value="fa-cube">Cube (fa-cube)</option>
                                    <option value="fa-route">Line Follower (fa-route)</option>
                                    <option value="fa-code">Coding / Scratch (fa-code)</option>
                                    <option value="fa-lightbulb">Inovasi / Ide (fa-lightbulb)</option>
                                    <option value="fa-microchip">Microchip / IoT (fa-microchip)</option>
                                    <option value="fa-brain">AI / Brain (fa-brain)</option>
                                    <option value="fa-trophy">Trophy (fa-trophy)</option>
                                    <option value="custom">Ketik Sendiri...</option>
                                </select>
                            </div>
                            <input type="text" name="icon" id="createIconInput" class="form-control mt-2 font-monospace d-none" value="fa-robot" placeholder="fa-solid fa-...">
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-bold">Deskripsi / Keterangan Kategori</label>
                            <textarea name="deskripsi" class="form-control" rows="3" placeholder="Jelaskan secara singkat mengenai kategori perlombaan, kriteria peserta, atau fokus kompetisi ini..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light p-3">
                    <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-greentech-primary rounded-pill px-4">
                        <i class="fa-solid fa-check me-1"></i>Simpan Kategori Baru
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============================================================
MODAL EDIT KATEGORI
============================================================ -->
<div class="modal fade" id="modalEditKategori" tabindex="-1" aria-labelledby="modalEditKategoriLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
            <div class="modal-header text-white" style="background: linear-gradient(135deg, var(--src-navy), var(--src-blue));">
                <h5 class="modal-title fw-bold" id="modalEditKategoriLabel">
                    <i class="fa-solid fa-pen-to-square me-2"></i>Ubah Kategori Pertandingan
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form action="categories.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="editId">

                <div class="modal-body p-4">
                    <div class="alert alert-info py-2 px-3 small rounded-3 mb-3 d-flex align-items-center gap-2">
                        <i class="fa-solid fa-circle-info fs-5"></i>
                        <div>
                            Jika Anda mengubah <strong>Nama Kategori</strong>, sistem akan secara otomatis menyinkronkan nama kategori di seluruh data peserta dan pertandingan yang sudah terdaftar.
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-bold">Nama Kategori <span class="text-danger">*</span></label>
                            <input type="text" name="nama" id="editNama" class="form-control" required>
                            <small class="text-muted">Nama kategori yang akan ditampilkan ke publik dan di sistem.</small>
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label fw-bold">Format Sistem Pertandingan <span class="text-danger">*</span></label>
                            <select name="use_bracket" id="editUseBracket" class="form-select" required>
                                <option value="0">Sistem Sesi Penilaian (Juri &amp; Waktu/Ketepatan)</option>
                                <option value="1">Sistem Bagan / Bracket (Turnamen Eliminasi &amp; Grup)</option>
                            </select>
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label fw-bold">Ikon FontAwesome</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light" id="editIconPreview"><i class="fa-solid fa-robot"></i></span>
                                <input type="text" name="icon" id="editIconInput" class="form-control font-monospace" placeholder="fa-robot">
                            </div>
                            <small class="text-muted">Nama class FontAwesome (misal: <code>fa-futbol</code>, <code>fa-shield-halved</code>, <code>fa-route</code>, <code>fa-lightbulb</code>).</small>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-bold">Deskripsi / Keterangan Kategori</label>
                            <textarea name="deskripsi" id="editDeskripsi" class="form-control" rows="3"></textarea>
                        </div>

                        <div class="col-12">
                            <div class="form-check form-switch mt-2">
                                <input class="form-check-input" type="checkbox" name="sync_participants" id="syncParticipantsCheck" value="1" checked>
                                <label class="form-check-label fw-bold" for="syncParticipantsCheck">
                                    Sinkronkan perubahan nama ke semua data peserta &amp; jadwal pertandingan (<span id="editPesertaCount">0</span> peserta terkait)
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light p-3">
                    <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-greentech-primary rounded-pill px-4">
                        <i class="fa-solid fa-floppy-disk me-1"></i>Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============================================================
MODAL HAPUS KATEGORI
============================================================ -->
<div class="modal fade" id="modalHapusKategori" tabindex="-1" aria-labelledby="modalHapusKategoriLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold" id="modalHapusKategoriLabel">
                    <i class="fa-solid fa-triangle-exclamation me-2"></i>Konfirmasi Hapus Kategori
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form action="categories.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" id="deleteId">

                <div class="modal-body p-4 text-center">
                    <i class="fa-solid fa-circle-exclamation text-danger display-4 mb-3 d-block"></i>
                    <p class="fs-6 mb-2">Apakah Anda yakin ingin menghapus kategori pertandingan ini?</p>
                    <h5 class="fw-bold text-danger mb-3" id="deleteNama"></h5>
                    <div class="alert alert-warning small text-start mb-0" id="deleteWarningPeserta">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i> Perhatian: Menghapus kategori dapat berdampak pada referensi bagan atau sesi yang terkait.
                    </div>
                </div>
                <div class="modal-footer bg-light p-3 justify-content-center">
                    <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger rounded-pill px-4">
                        <i class="fa-solid fa-trash me-1"></i>Ya, Hapus Kategori
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener("DOMContentLoaded", function() {
    const editModal = new bootstrap.Modal(document.getElementById("modalEditKategori"));
    const deleteModal = new bootstrap.Modal(document.getElementById("modalHapusKategori"));

    // Filter & Search
    const filterInput = document.getElementById("filterInput");
    const filterFormat = document.getElementById("filterFormat");
    const rows = document.querySelectorAll(".category-row");

    function applyCategoryFilter() {
        const query = (filterInput.value || "").toLowerCase().trim();
        const format = filterFormat.value;

        rows.forEach(row => {
            const name = row.getAttribute("data-name") || "";
            const slug = row.getAttribute("data-slug") || "";
            const rowFormat = row.getAttribute("data-format") || "";

            const matchQuery = query === "" || name.includes(query) || slug.includes(query);
            const matchFormat = format === "all" || rowFormat === format;

            if (matchQuery && matchFormat) {
                row.style.display = "";
            } else {
                row.style.display = "none";
            }
        });
    }

    if (filterInput) filterInput.addEventListener("input", applyCategoryFilter);
    if (filterFormat) filterFormat.addEventListener("change", applyCategoryFilter);

    // Modal Edit Button Listener
    document.querySelectorAll(".btn-edit-category").forEach(button => {
        button.addEventListener("click", function() {
            const id = this.getAttribute("data-id");
            const nama = this.getAttribute("data-nama");
            const useBracket = this.getAttribute("data-use-bracket");
            const icon = this.getAttribute("data-icon") || "fa-robot";
            const deskripsi = this.getAttribute("data-deskripsi") || "";
            const peserta = this.getAttribute("data-peserta") || "0";

            document.getElementById("editId").value = id;
            document.getElementById("editNama").value = nama;
            document.getElementById("editUseBracket").value = useBracket;
            document.getElementById("editIconInput").value = icon;
            document.getElementById("editDeskripsi").value = deskripsi;
            document.getElementById("editPesertaCount").textContent = peserta;

            const iconPreview = document.getElementById("editIconPreview");
            iconPreview.innerHTML = `<i class="fa-solid ${icon}"></i>`;

            editModal.show();
        });
    });

    // Update icon preview dynamically in edit modal
    const editIconInput = document.getElementById("editIconInput");
    if (editIconInput) {
        editIconInput.addEventListener("input", function() {
            const iconClass = this.value.trim() || "fa-robot";
            document.getElementById("editIconPreview").innerHTML = `<i class="fa-solid ${iconClass}"></i>`;
        });
    }

    // Modal Delete Button Listener
    document.querySelectorAll(".btn-delete-category").forEach(button => {
        button.addEventListener("click", function() {
            const id = this.getAttribute("data-id");
            const nama = this.getAttribute("data-nama");
            const peserta = Number(this.getAttribute("data-peserta") || 0);

            document.getElementById("deleteId").value = id;
            document.getElementById("deleteNama").textContent = nama;

            const warning = document.getElementById("deleteWarningPeserta");
            if (peserta > 0) {
                warning.innerHTML = `<i class="fa-solid fa-triangle-exclamation me-1"></i> <strong>Peringatan Keras:</strong> Kategori ini memiliki <strong>${peserta} peserta terdaftar</strong>. Menghapusnya dapat membuat peserta kehilangan kategori!`;
                warning.className = "alert alert-danger small text-start mb-0";
            } else {
                warning.innerHTML = `<i class="fa-solid fa-circle-check me-1"></i> Tidak ada peserta yang terdaftar pada kategori ini.`;
                warning.className = "alert alert-warning small text-start mb-0";
            }

            deleteModal.show();
        });
    });

    // Create Modal Preset Icon Handling
    const createIconPreset = document.getElementById("createIconPreset");
    const createIconInput = document.getElementById("createIconInput");
    const createIconPreview = document.getElementById("createIconPreview");

    if (createIconPreset) {
        createIconPreset.addEventListener("change", function() {
            if (this.value === "custom") {
                createIconInput.classList.remove("d-none");
                createIconInput.focus();
            } else {
                createIconInput.classList.add("d-none");
                createIconInput.value = this.value;
                createIconPreview.innerHTML = `<i class="fa-solid ${this.value}"></i>`;
            }
        });
    }

    if (createIconInput) {
        createIconInput.addEventListener("input", function() {
            const icon = this.value.trim() || "fa-robot";
            createIconPreview.innerHTML = `<i class="fa-solid ${icon}"></i>`;
        });
    }
});
</script>
</body>
</html>
