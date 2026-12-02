<?php
require_once __DIR__ . '/config/database.php';

session_start();
$isAdmin = isset($_SESSION['admin']);

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$slug = isset($_GET['slug']) ? trim($_GET['slug']) : '';

$article = null;
if ($id > 0) {
    if ($isAdmin) {
        $stmt = $conn->prepare("SELECT * FROM articles WHERE id = ? LIMIT 1");
        $stmt->bind_param("i", $id);
    } else {
        $stmt = $conn->prepare("SELECT * FROM articles WHERE id = ? AND status = 'published' LIMIT 1");
        $stmt->bind_param("i", $id);
    }
    $stmt->execute();
    $article = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} elseif ($slug !== '') {
    if ($isAdmin) {
        $stmt = $conn->prepare("SELECT * FROM articles WHERE slug = ? LIMIT 1");
        $stmt->bind_param("s", $slug);
    } else {
        $stmt = $conn->prepare("SELECT * FROM articles WHERE slug = ? AND status = 'published' LIMIT 1");
        $stmt->bind_param("s", $slug);
    }
    $stmt->execute();
    $article = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Tambah view counter jika artikel ditemukan
if ($article) {
    $updView = $conn->prepare("UPDATE articles SET views = views + 1 WHERE id = ?");
    $updView->bind_param("i", $article['id']);
    $updView->execute();
    $updView->close();

    // Ambil artikel terkait / terbaru lainnya
    $otherStmt = $conn->prepare("SELECT id, judul, slug, gambar, kategori, created_at FROM articles WHERE id <> ? AND status = 'published' ORDER BY created_at DESC LIMIT 4");
    $otherStmt->bind_param("i", $article['id']);
    $otherStmt->execute();
    $otherArticles = $otherStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $otherStmt->close();
} else {
    $otherArticles = [];
}

function publicEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#071a33">
    <title><?= $article ? publicEscape($article['judul']) . " | SRC 2026" : "Artikel Tidak Ditemukan | SRC 2026" ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --navy: #071a33;
            --navy-light: #0c3158;
            --blue: #1677c8;
            --gold: #d9a441;
            --gold-light: #f3d58a;
            --green: #16a36a;
            --ink: #142033;
            --muted: #6b778c;
            --paper: #f4f7fb;
            --line: #e2e8f0;
        }

        body {
            min-height: 100vh;
            color: var(--ink);
            background: var(--paper);
            font-family: "Segoe UI", Arial, sans-serif;
            display: flex;
            flex-direction: column;
        }

        .public-header {
            position: sticky;
            z-index: 20;
            top: 0;
            border-bottom: 1px solid rgba(217,164,65,.35);
            background: rgba(7,26,51,.97);
            backdrop-filter: blur(12px);
        }

        .brand-lockup {
            display: flex;
            align-items: center;
            gap: 11px;
            color: #fff;
            text-decoration: none;
            font-weight: 800;
            letter-spacing: .04em;
        }

        .brand-lockup img {
            width: 40px;
            height: 40px;
            object-fit: contain;
        }

        .brand-lockup strong {
            color: var(--gold-light);
        }

        .login-link {
            padding: 9px 16px;
            border: 1px solid rgba(243,213,138,.55);
            border-radius: 999px;
            color: var(--gold-light);
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            transition: .2s ease;
        }

        .login-link:hover {
            color: var(--navy);
            background: var(--gold-light);
        }

        .article-shell {
            max-width: 960px;
            margin: 40px auto 60px;
            padding: 0 16px;
            flex: 1;
        }

        .article-main-card {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 20px;
            box-shadow: 0 12px 35px rgba(7,26,51,.06);
            overflow: hidden;
            padding: clamp(24px, 5vw, 44px);
        }

        .article-meta-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
            font-size: 13px;
            color: var(--muted);
        }

        .article-category-badge {
            background: rgba(22,119,200,.1);
            color: var(--blue);
            border: 1px solid rgba(22,119,200,.2);
            padding: 4px 12px;
            border-radius: 999px;
            font-weight: 750;
            font-size: 12px;
        }

        .article-title {
            color: var(--navy);
            font-size: clamp(24px, 4vw, 36px);
            font-weight: 850;
            line-height: 1.3;
            margin-bottom: 24px;
        }

        .article-featured-img {
            width: 100%;
            max-height: 460px;
            object-fit: cover;
            border-radius: 14px;
            border: 1px solid var(--line);
            margin-bottom: 30px;
        }

        .article-content {
            font-size: 16px;
            line-height: 1.85;
            color: #2c3e50;
        }

        .article-content p {
            margin-bottom: 20px;
        }

        .article-content img {
            max-width: 100%;
            height: auto;
            border-radius: 12px;
            margin: 16px 0;
        }

        .article-content ul, .article-content ol {
            margin-bottom: 20px;
            padding-left: 24px;
        }

        .article-content li {
            margin-bottom: 8px;
        }

        .other-card {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 16px;
            transition: all .2s ease;
            text-decoration: none;
            color: inherit;
            display: flex;
            gap: 14px;
            align-items: center;
            height: 100%;
        }

        .other-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(7,26,51,.08);
            border-color: var(--blue);
            color: var(--blue);
        }

        .other-thumb {
            width: 80px;
            height: 60px;
            object-fit: cover;
            border-radius: 8px;
            flex-shrink: 0;
            background: #edf2f7;
        }

        .other-thumb-placeholder {
            width: 80px;
            height: 60px;
            border-radius: 8px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, rgba(22,119,200,.1), rgba(217,164,65,.15));
            color: var(--blue);
            font-size: 20px;
        }

        .public-footer {
            padding: 24px 0;
            color: rgba(255,255,255,.65);
            background: var(--navy);
            font-size: 12px;
            margin-top: auto;
        }
    </style>
</head>
<body>
    <header class="public-header">
        <div class="container d-flex align-items-center justify-content-between py-3">
            <a class="brand-lockup" href="index.php" aria-label="SRC 2026 Beranda">
                <img src="assets/img/logo.png" alt="Logo SRC 2026">
                <span>SRC <strong>2026</strong></span>
            </a>
            <div class="d-flex align-items-center gap-3">
                <a href="index.php" class="text-white-50 text-decoration-none small d-none d-sm-inline">
                    <i class="fa-solid fa-house me-1"></i>Beranda
                </a>
                <a href="index.php#live-score" class="text-white-50 text-decoration-none small d-none d-sm-inline">
                    <i class="fa-solid fa-tower-broadcast me-1 text-danger"></i>Live Score
                </a>
                <a class="login-link" href="admin/login.php">
                    <i class="fa-solid fa-right-to-bracket me-1"></i>Login
                </a>
            </div>
        </div>
    </header>

    <div class="article-shell">
        <!-- BREADCRUMB -->
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb small">
                <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none text-muted"><i class="fa-solid fa-house me-1"></i>Beranda</a></li>
                <li class="breadcrumb-item"><a href="index.php#artikel" class="text-decoration-none text-muted">Berita &amp; Artikel</a></li>
                <li class="breadcrumb-item active text-truncate" style="max-width: 300px;" aria-current="page"><?= $article ? publicEscape($article['judul']) : 'Tidak Ditemukan' ?></li>
            </ol>
        </nav>

        <?php if ($article): ?>
            <article class="article-main-card">
                <!-- META BAR -->
                <div class="article-meta-bar">
                    <span class="article-category-badge">
                        <i class="fa-solid fa-tag me-1"></i><?= publicEscape($article['kategori'] ?? 'Berita') ?>
                    </span>
                    <span>
                        <i class="fa-regular fa-calendar me-1"></i><?= date('d M Y, H:i', strtotime($article['created_at'])) ?> WIB
                    </span>
                    <span>
                        <i class="fa-solid fa-user-pen me-1"></i><?= publicEscape($article['penulis'] ?? 'Admin') ?>
                    </span>
                    <?php if ((int)$article['views'] > 0): ?>
                        <span>
                            <i class="fa-solid fa-eye me-1"></i><?= number_format((int)$article['views']) ?> kali dibaca
                        </span>
                    <?php endif; ?>
                    <?php if ($article['status'] === 'draft'): ?>
                        <span class="badge bg-warning text-dark">
                            <i class="fa-solid fa-triangle-exclamation me-1"></i>Draft (Hanya Admin)
                        </span>
                    <?php endif; ?>
                </div>

                <!-- TITLE -->
                <h1 class="article-title"><?= publicEscape($article['judul']) ?></h1>

                <!-- FEATURED IMAGE -->
                <?php if (!empty($article['gambar'])): ?>
                    <img src="<?= publicEscape(str_starts_with($article['gambar'], 'http') ? $article['gambar'] : $article['gambar']) ?>" alt="<?= publicEscape($article['judul']) ?>" class="article-featured-img">
                <?php endif; ?>

                <!-- CONTENT -->
                <div class="article-content">
                    <?php
                    $content = $article['konten'];
                    // Jika konten mengandung tag HTML, cetak langsung; jika teks murni, format nl2br
                    if (strip_tags($content) !== $content) {
                        echo $content;
                    } else {
                        echo nl2br(publicEscape($content));
                    }
                    ?>
                </div>

                <!-- FOOTER ACTIONS -->
                <hr class="my-4" style="border-color: var(--line);">
                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center gap-3">
                    <a href="index.php#artikel" class="btn btn-outline-secondary rounded-pill px-4">
                        <i class="fa-solid fa-arrow-left me-2"></i>Kembali ke Beranda
                    </a>
                    <?php if ($isAdmin): ?>
                        <a href="admin/articles.php" class="btn btn-outline-primary rounded-pill px-4">
                            <i class="fa-solid fa-pen-to-square me-2"></i>Edit di Admin Panel
                        </a>
                    <?php endif; ?>
                </div>
            </article>

            <!-- ARTIKEL TERKAIT / TERBARU LAINNYA -->
            <?php if (!empty($otherArticles)): ?>
                <div class="mt-5">
                    <h4 class="fw-bold mb-3" style="color: var(--navy);">
                        <i class="fa-solid fa-newspaper text-primary me-2"></i>Artikel Terbaru Lainnya
                    </h4>
                    <div class="row g-3">
                        <?php foreach ($otherArticles as $oth): ?>
                            <div class="col-12 col-md-6">
                                <a href="artikel.php?id=<?= $oth['id'] ?>" class="other-card">
                                    <?php if (!empty($oth['gambar'])): ?>
                                        <img src="<?= publicEscape(str_starts_with($oth['gambar'], 'http') ? $oth['gambar'] : $oth['gambar']) ?>" alt="" class="other-thumb">
                                    <?php else: ?>
                                        <div class="other-thumb-placeholder">
                                            <i class="fa-solid fa-image"></i>
                                        </div>
                                    <?php endif; ?>
                                    <div class="flex-grow-1 min-width-0">
                                        <span class="badge bg-light text-primary border border-primary-subtle px-2 py-0 mb-1" style="font-size: 10px;">
                                            <?= publicEscape($oth['kategori'] ?? 'Berita') ?>
                                        </span>
                                        <h6 class="fw-bold mb-1 text-truncate" style="color: var(--navy);"><?= publicEscape($oth['judul']) ?></h6>
                                        <small class="text-muted"><i class="fa-regular fa-calendar me-1"></i><?= date('d M Y', strtotime($oth['created_at'])) ?></small>
                                    </div>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

        <?php else: ?>
            <div class="article-main-card text-center py-5">
                <i class="fa-solid fa-newspaper fs-1 text-muted mb-3 d-block"></i>
                <h3 class="fw-bold text-dark mb-2">Artikel Tidak Ditemukan</h3>
                <p class="text-muted mb-4">Artikel yang Anda cari mungkin telah dihapus, berstatus draft, atau URL tidak sesuai.</p>
                <a href="index.php" class="btn btn-primary rounded-pill px-4">
                    <i class="fa-solid fa-house me-1"></i>Kembali ke Beranda
                </a>
            </div>
        <?php endif; ?>
    </div>

    <footer class="public-footer">
        <div class="container d-flex flex-column flex-sm-row justify-content-between gap-2">
            <span>Sukabumi Robotic Competition 2026 · GreenTech &amp; AI Innovation</span>
            <a class="text-white-50 text-decoration-none" href="admin/login.php">Akses Admin &amp; Juri</a>
        </div>
    </footer>
</body>
</html>
