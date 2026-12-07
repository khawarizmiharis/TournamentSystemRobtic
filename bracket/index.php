<?php
// ============================================================
// BRACKET / INDEX.PHP - MANAJEMEN KATEGORI & DASHBOARD BAGAN
// ============================================================

require "../includes/judge_or_admin_auth.php";
require "../config/database.php";
require_once __DIR__ . "/../includes/match_schedule.php";
require_once __DIR__ . "/helper.php";

$isAdmin = canManageCompetition();
$isJudge = canInputScores();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$messageType = '';

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'created') {
        $message = 'Kategori bagan baru berhasil ditambahkan beserta tabel pesertanya.';
        $messageType = 'success';
    } elseif ($_GET['msg'] === 'updated') {
        $message = 'Kategori bagan berhasil diperbarui dan disinkronkan ke semua bagan & Live Score.';
        $messageType = 'success';
    } elseif ($_GET['msg'] === 'deleted') {
        $message = 'Kategori bagan berhasil dihapus.';
        $messageType = 'success';
    } elseif ($_GET['msg'] === 'bracket_confirmed') {
        $message = 'Bagan pertandingan berhasil dikonfirmasi.';
        $messageType = 'success';
    } elseif ($_GET['msg'] === 'confirmation_stale') {
        $message = 'Bagan berubah atau belum dibuat. Periksa kembali sebelum mengonfirmasi.';
        $messageType = 'warning';
    } elseif ($_GET['msg'] === 'invalid_confirmation') {
        $message = 'Permintaan konfirmasi bagan tidak valid.';
        $messageType = 'danger';
    } elseif ($_GET['msg'] !== '') {
        $message = (string) $_GET['msg'];
        $messageType = 'warning';
    }
}

// ============================================================
// PROSES CRUD KATEGORI BAGAN (POST)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdmin) {
        http_response_code(403);
        die('Hanya Admin yang dapat mengelola kategori bagan.');
    }
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die('Permintaan tidak valid (CSRF token mismatch).');
    }

    $action = $_POST['action'] ?? '';
    $allowedModes = ['group', 'knockout', 'group_knockout'];

    if ($action === 'confirm_bracket') {
        $categorySlug = trim($_POST['category_slug'] ?? '');
        $phase = $_POST['phase'] ?? '';
        $config = getKategoriConfig($categorySlug, $conn);
        $allowedPhases = $config && $config['mode'] === 'group'
            ? ['group']
            : ($config && $config['mode'] === 'group_knockout'
                ? ['group', 'knockout']
                : ['knockout']);
        if (!$config || !in_array($phase, $allowedPhases, true)) {
            header("Location: index.php?msg=invalid_confirmation");
            exit;
        }

        $confirmed = confirmBracketPhase($conn, $config, $phase);
        header("Location: index.php?msg=" . ($confirmed ? 'bracket_confirmed' : 'confirmation_stale'));
        exit;
    }

    // --------------------------------------------------------
    // 1. TAMBAH KATEGORI BAGAN
    // --------------------------------------------------------
    if ($action === 'create') {
        $nama      = trim($_POST['nama'] ?? '');
        $slugInput = trim($_POST['slug'] ?? '');
        $mode      = $_POST['bracket_mode'] ?? 'knockout';
        $icon      = trim($_POST['icon'] ?? 'fa-robot');
        $deskripsi = trim($_POST['deskripsi'] ?? '');

        if (!in_array($mode, $allowedModes, true)) {
            $mode = 'knockout';
        }
        if ($icon === '') {
            $icon = 'fa-robot';
        }

        if ($nama === '') {
            $message = 'Nama kategori wajib diisi.';
            $messageType = 'danger';
        } else {
            $slug = slugifyBracketCategory($slugInput !== '' ? $slugInput : $nama);

            $chk = $conn->prepare("SELECT id FROM categories WHERE slug = ? LIMIT 1");
            $chk->bind_param("s", $slug);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $slug .= '-' . time();
            }
            $chk->close();

            $participantTable = sanitizeParticipantTableName($slug);
            $useBracket = 1;
            $bracketKey = $nama;

            $stmt = $conn->prepare("
                INSERT INTO categories (nama, slug, use_bracket, bracket_mode, participant_table, bracket_key, icon, deskripsi)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("ssisssss", $nama, $slug, $useBracket, $mode, $participantTable, $bracketKey, $icon, $deskripsi);

            if ($stmt->execute()) {
                $stmt->close();
                ensureBracketParticipantTable($conn, $participantTable, $nama);
                header("Location: index.php?msg=created");
                exit;
            } else {
                $message = 'Gagal menambahkan kategori: ' . $conn->error;
                $messageType = 'danger';
                $stmt->close();
            }
        }
    }

    // --------------------------------------------------------
    // 2. EDIT / UPDATE KATEGORI BAGAN
    // --------------------------------------------------------
    if ($action === 'update') {
        $id        = (int) ($_POST['id'] ?? 0);
        $nama      = trim($_POST['nama'] ?? '');
        $slugInput = trim($_POST['slug'] ?? '');
        $mode      = $_POST['bracket_mode'] ?? 'knockout';
        $deskripsi = trim($_POST['deskripsi'] ?? '');

        if (!in_array($mode, $allowedModes, true)) {
            $mode = 'knockout';
        }

        if ($id <= 0 || $nama === '') {
            $message = 'Data kategori tidak valid atau nama kategori masih kosong.';
            $messageType = 'danger';
        } else {
            $getOld = $conn->prepare("SELECT nama, slug, participant_table, bracket_key FROM categories WHERE id = ? AND use_bracket = 1 LIMIT 1");
            $getOld->bind_param("i", $id);
            $getOld->execute();
            $oldCat = $getOld->get_result()->fetch_assoc();
            $getOld->close();

            if (!$oldCat) {
                $message = 'Kategori bagan tidak ditemukan.';
                $messageType = 'danger';
            } else {
                $oldNama          = (string) $oldCat['nama'];
                $oldSlug          = (string) $oldCat['slug'];
                $participantTable = !empty($oldCat['participant_table'])
                    ? (string) $oldCat['participant_table']
                    : sanitizeParticipantTableName($oldSlug);
                $oldKey           = !empty($oldCat['bracket_key']) ? (string) $oldCat['bracket_key'] : $oldNama;

                $slug = slugifyBracketCategory($slugInput !== '' ? $slugInput : $nama);
                if ($slug !== $oldSlug) {
                    $chkSlug = $conn->prepare("SELECT id FROM categories WHERE slug = ? AND id <> ? LIMIT 1");
                    $chkSlug->bind_param("si", $slug, $id);
                    $chkSlug->execute();
                    if ($chkSlug->get_result()->num_rows > 0) {
                        $slug .= '-' . $id;
                    }
                    $chkSlug->close();
                }

                $newKey = $nama;
                $stmt = $conn->prepare("
                    UPDATE categories
                    SET nama = ?, slug = ?, bracket_mode = ?, participant_table = ?, bracket_key = ?, deskripsi = ?
                    WHERE id = ? AND use_bracket = 1
                ");
                $stmt->bind_param("ssssssi", $nama, $slug, $mode, $participantTable, $newKey, $deskripsi, $id);

                if ($stmt->execute()) {
                    $stmt->close();
                    ensureBracketParticipantTable($conn, $participantTable, $nama);
                    if ($oldKey !== $newKey) {
                        syncBracketCategoryReferences($conn, $oldKey, $newKey, $participantTable);
                    }
                    header("Location: index.php?msg=updated");
                    exit;
                } else {
                    $message = 'Gagal memperbarui kategori: ' . $conn->error;
                    $messageType = 'danger';
                    $stmt->close();
                }
            }
        }
    }

    // --------------------------------------------------------
    // 3. HAPUS KATEGORI BAGAN
    // --------------------------------------------------------
    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $getOld = $conn->prepare("SELECT nama, bracket_key FROM categories WHERE id = ? AND use_bracket = 1 LIMIT 1");
            $getOld->bind_param("i", $id);
            $getOld->execute();
            $oldCat = $getOld->get_result()->fetch_assoc();
            $getOld->close();

            if ($oldCat) {
                $keyToDelete = !empty($oldCat['bracket_key']) ? $oldCat['bracket_key'] : $oldCat['nama'];

                foreach (['group_matches', 'knockout_matches'] as $matchTable) {
                    if (isBaseTableExists($conn, $matchTable)) {
                        $delM = $conn->prepare("DELETE FROM `{$matchTable}` WHERE kategori = ?");
                        $delM->bind_param("s", $keyToDelete);
                        $delM->execute();
                        $delM->close();
                    }
                }
                if (isBaseTableExists($conn, 'bracket_category_state')) {
                    $delState = $conn->prepare("DELETE FROM bracket_category_state WHERE category_id = ?");
                    $delState->bind_param("i", $id);
                    $delState->execute();
                    $delState->close();
                }

                $delCat = $conn->prepare("DELETE FROM categories WHERE id = ? AND use_bracket = 1");
                $delCat->bind_param("i", $id);
                $delCat->execute();
                $delCat->close();

                header("Location: index.php?msg=deleted");
                exit;
            }
        }
        $message = 'Kategori tidak valid untuk dihapus.';
        $messageType = 'danger';
    }
}

$title = "Dashboard Bracket";
include "../includes/header.php";
include "../includes/navbar.php";

startDueScheduledBracketMatches($conn);
$categories = getBracketCategories($conn);
foreach ($categories as &$category) {
    $bracketConfig = getKategoriConfig((string) $category['slug'], $conn);
    if ($bracketConfig) {
        if (in_array($bracketConfig['mode'], ['group', 'group_knockout'], true)) {
            $category['group_state'] = getBracketPhaseState($conn, $bracketConfig, 'group');
        }
        if (in_array($bracketConfig['mode'], ['knockout', 'group_knockout'], true)) {
            $category['knockout_state'] = getBracketPhaseState($conn, $bracketConfig, 'knockout');
        }
    }
}
unset($category);

$iconChoices = [
    'fa-robot'         => 'Robot',
    'fa-futbol'        => 'Soccer / Bola',
    'fa-shield-halved' => 'Sumo / Shield',
    'fa-shield'        => 'Basic Shield',
    'fa-trophy'        => 'Trophy',
    'fa-bolt'          => 'Speed / Bolt',
    'fa-microchip'     => 'Microchip / AI',
    'fa-gamepad'       => 'Gamepad / Arena',
];
?>

<style>
/* ============================================================
   BRACKET DASHBOARD — Selaras dengan tema sesi/index.php
   Variabel: --src-navy, --src-blue, --src-gold, dll.
   ============================================================ */
:root {
    --src-navy:   #061a33;
    --src-blue:   #0b4f8a;
    --src-blue2:  #1677c8;
    --src-gold:   #d9a441;
    --src-gold2:  #f3d58a;
    --src-green:  #16a36a;
    --src-bg:     #f4f7fb;
    --src-card:   #ffffff;
    --src-text:   #142033;
    --src-muted:  #6b778c;
    --src-border: #dfe6ef;
    --src-shadow: 0 12px 35px rgba(6,26,51,.08);
}

body {
    background: var(--src-bg);
    color: var(--src-text);
    overflow-x: hidden;
}

.bracket-hero {
    margin-bottom: 22px;
    padding: 24px;
    border: 1px solid var(--src-border);
    border-radius: 16px;
    color: var(--src-text);
    background: #fff;
    box-shadow: 0 4px 14px rgba(6,26,51,.05);
}

.bracket-kicker {
    display: inline-flex;
    gap: 8px;
    align-items: center;
    padding: 4px 9px;
    border: 1px solid #d8e8f6;
    border-radius: 999px;
    background: #f2f7fc;
    color: var(--src-blue);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .06em;
    text-transform: uppercase;
    margin-bottom: 10px;
}

.bracket-hero h2 {
    font-size: clamp(1.4rem, 3vw, 2rem);
    font-weight: 800;
    color: var(--src-navy);
    margin-bottom: 8px;
    line-height: 1.25;
}

.bracket-hero h2 span {
    color: var(--src-blue);
}

.bracket-hero p {
    margin: 0;
    color: var(--src-muted);
    font-size: .9rem;
    max-width: 540px;
}

.bracket-stats {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 18px;
}

.bracket-stat-item {
    display: flex;
    align-items: center;
    gap: 9px;
    background: #f8fafc;
    border: 1px solid var(--src-border);
    border-radius: 10px;
    padding: 9px 12px;
    min-width: 130px;
}

.bracket-stat-item .stat-icon {
    width: 32px; height: 32px;
    border-radius: 8px;
    display: flex; align-items: center; justify-content: center;
    font-size: 13px;
    flex-shrink: 0;
    background: #eaf3fb;
    color: var(--src-blue);
}

.bracket-stat-item .stat-val   { font-size: 17px; font-weight: 750; color: var(--src-navy); line-height: 1; }
.bracket-stat-item .stat-label { font-size: 11px; color: var(--src-muted); }

.section-label {
    font-size: 15px;
    font-weight: 750;
    color: var(--src-navy);
    margin-bottom: 12px;
    display: flex;
    align-items: center;
}

.section-label::after {
    content: '';
    flex: 1;
    height: 1px;
    background: var(--src-border);
}

.card-greentech {
    background: #fff;
    border: 1px solid var(--src-border);
    border-radius: 14px;
    box-shadow: 0 3px 12px rgba(6,26,51,.05);
    transition: border-color .15s ease, box-shadow .15s ease;
    color: var(--src-text);
    height: 100%;
}

.card-greentech:hover {
    border-color: rgba(22,119,200,.3);
    box-shadow: 0 6px 16px rgba(6,26,51,.08);
}

.card-greentech .card-header {
    background: #fff;
    border-bottom: 1px solid var(--src-border);
    padding: 15px 18px;
    border-top-left-radius: 13px;
    border-top-right-radius: 13px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.card-greentech .card-title {
    color: var(--src-navy);
    font-weight: 750;
    letter-spacing: -.01em;
    margin: 0;
    font-size: 15px;
    white-space: normal;
    overflow-wrap: anywhere;
}

.card-greentech .card-body {
    padding: 16px 18px;
}

.category-card .card-header {
    padding: 11px 14px;
}

.category-card .card-title {
    font-size: 14px;
    line-height: 1.3;
}

.category-card .card-body {
    padding: 10px 12px;
}

.category-card-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    margin-top: 5px;
}

.category-card-meta .bracket-badge {
    margin-right: 0;
}

.category-phase-list {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 7px;
}

.category-phase-item {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
    min-width: 0;
    padding: 6px 7px;
    border: 1px solid var(--src-border);
    border-radius: 9px;
    background: #f8fafc;
}

.category-phase-link {
    display: inline-flex;
    align-items: center;
    min-height: 30px;
    padding: 5px 8px;
    border: 1px solid #d8e8f6;
    border-radius: 7px;
    background: #fff;
    color: var(--src-blue);
    font-size: 12px;
    font-weight: 700;
    line-height: 1.2;
    text-decoration: none;
    white-space: nowrap;
}

.category-phase-link:hover {
    border-color: var(--src-blue2);
    background: #f2f7fc;
    color: var(--src-blue);
}

.category-phase-status {
    margin: 0;
    font-size: 10px;
    line-height: 1.25;
}

.category-phase-form {
    margin-left: auto;
}

.category-phase-form .btn {
    padding: 4px 7px;
    font-size: 11px;
    line-height: 1.2;
}

/* ---- Bracket Type Badge ---- */
.bracket-badge {
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .6px;
    text-transform: uppercase;
    padding: 3px 9px;
    border-radius: 20px;
    margin-right: 4px;
    display: inline-block;
}

.badge-group {
    background: rgba(22,119,200,.10);
    color: var(--src-blue);
    border: 1px solid rgba(22,119,200,.20);
}

.badge-knockout {
    background: rgba(217,164,65,.12);
    color: #8a6418;
    border: 1px solid rgba(217,164,65,.28);
}

.badge-participants {
    background: rgba(22,163,106,.10);
    color: #08734a;
    border: 1px solid rgba(22,163,106,.20);
}

/* ---- Card Action Buttons (Edit / Delete) ---- */
.btn-cat-action {
    width: 38px;
    height: 38px;
    padding: 0;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    transition: .2s;
}

.btn-cat-edit {
    width: auto;
    min-width: 54px;
    padding: 0 11px;
    font-size: 12px;
    font-weight: 650;
}

/* ---- Buttons ---- */
.btn-greentech-primary {
    background: linear-gradient(135deg, var(--src-blue2), var(--src-blue));
    border: none;
    color: #fff;
    font-weight: 750;
    border-radius: 10px;
    transition: .2s;
    box-shadow: 0 6px 16px rgba(11,79,138,.16);
    font-size: 13px;
}

.btn-greentech-primary:hover {
    color: #fff;
    transform: translateY(-1px);
    box-shadow: 0 9px 22px rgba(11,79,138,.25);
}

.btn-outline-greentech-primary {
    border: 1px solid var(--src-border);
    color: var(--src-navy);
    background: #fff;
    border-radius: 10px;
    font-weight: 650;
    transition: .2s;
    font-size: 13px;
}

.btn-outline-greentech-primary:hover {
    border-color: var(--src-blue2);
    color: var(--src-blue);
    background: #f3f8fd;
}

.btn-greentech-accent {
    background: var(--src-gold);
    border: none;
    color: var(--src-navy);
    font-weight: 750;
    border-radius: 10px;
    transition: background-color .15s ease;
    box-shadow: none;
    font-size: 13px;
}

.btn-greentech-accent:hover {
    color: var(--src-navy);
    background: #efc35e;
    box-shadow: none;
}

.btn-outline-greentech-accent {
    border: 1px solid rgba(217,164,65,.4);
    color: #a87516;
    background: rgba(217,164,65,.06);
    border-radius: 10px;
    font-weight: 650;
    transition: .2s;
    font-size: 13px;
}

.btn-outline-greentech-accent:hover {
    background: rgba(217,164,65,.13);
    border-color: var(--src-gold);
    color: #7a5a14;
}

.bracket-divider {
    border: none;
    border-top: 1px solid var(--src-border);
    margin: 14px 0;
}

.modal-src {
    border: 1px solid var(--src-border);
    border-radius: 18px;
    overflow: hidden;
    box-shadow: 0 24px 60px rgba(6,26,51,.2);
}

.modal-src .modal-header {
    background: linear-gradient(135deg, var(--src-navy), var(--src-blue));
    color: #fff;
    border-bottom: 0;
}

.modal-src .modal-footer {
    background: #fafbfd;
    border-top: 1px solid var(--src-border);
}

.modal-add-category {
    max-width: 640px;
}

.modal-add-category .modal-src {
    border-radius: 16px;
}

.modal-add-category .modal-header {
    align-items: flex-start;
    padding: 20px 24px;
    background: #fff;
    color: var(--src-navy);
    border-bottom: 1px solid var(--src-border);
}

.modal-add-category .modal-title {
    font-size: 18px;
    font-weight: 750;
}

.modal-add-category .modal-subtitle {
    margin: 4px 0 0;
    color: var(--src-muted);
    font-size: 13px;
}

.modal-add-category .modal-body {
    padding: 22px 24px;
}

.modal-add-category .form-label,
.modal-add-category .bracket-mode-legend {
    color: var(--src-navy);
    font-size: 13px;
    font-weight: 650;
    margin-bottom: 7px;
}

.modal-add-category .form-control,
.modal-add-category .form-select {
    min-height: 42px;
    background-color: #fff;
    color: var(--src-text);
    border-color: #d7e0eb;
    border-radius: 8px;
}

.modal-add-category .form-control:focus,
.modal-add-category .form-select:focus {
    background-color: #fff;
    color: var(--src-text);
    border-color: var(--src-blue2);
    box-shadow: 0 0 0 .2rem rgba(22,119,200,.14);
}

.bracket-mode-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 9px;
}

.bracket-mode-input {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
}

.bracket-mode-card {
    display: flex;
    flex-direction: column;
    gap: 5px;
    height: 100%;
    min-height: 102px;
    padding: 12px;
    border: 1px solid var(--src-border);
    border-radius: 10px;
    background: #fff;
    cursor: pointer;
    transition: border-color .15s ease, background-color .15s ease;
}

.bracket-mode-card strong {
    color: var(--src-navy);
    font-size: 13px;
}

.bracket-mode-card span {
    color: var(--src-muted);
    font-size: 11px;
    line-height: 1.4;
}

.bracket-mode-input:checked + .bracket-mode-card {
    border-color: var(--src-blue2);
    background: #f2f7fc;
    box-shadow: inset 0 0 0 1px var(--src-blue2);
}

.bracket-mode-input:focus-visible + .bracket-mode-card {
    outline: 3px solid rgba(22,119,200,.25);
    outline-offset: 2px;
}

.category-advanced-settings {
    padding-top: 15px;
    border-top: 1px solid var(--src-border);
}

.category-advanced-settings summary {
    width: fit-content;
    color: var(--src-blue);
    font-size: 12px;
    font-weight: 650;
    cursor: pointer;
}

.category-advanced-settings[open] summary {
    margin-bottom: 14px;
}

.category-advanced-settings .form-text {
    color: var(--src-muted);
}

.modal-add-category .modal-footer {
    padding: 14px 24px;
}

.modal-edit-category {
    max-width: 640px;
}

.modal-edit-category .modal-src {
    border-radius: 16px;
}

.modal-edit-category .modal-src .modal-header {
    align-items: flex-start;
    padding: 20px 24px;
    background: #fff;
    color: var(--src-navy);
    border-bottom: 1px solid var(--src-border);
}

.modal-edit-category .modal-title {
    font-size: 18px;
    font-weight: 750;
}

.modal-edit-category .modal-subtitle {
    margin: 4px 0 0;
    color: var(--src-muted);
    font-size: 13px;
}

.modal-edit-category .modal-body {
    padding: 22px 24px;
}

.modal-edit-category .form-label {
    color: var(--src-navy);
    font-size: 13px;
    margin-bottom: 6px;
}

.modal-edit-category .form-control,
.modal-edit-category .form-select {
    min-height: 42px;
    background-color: #fff;
    color: var(--src-text);
    border-color: #d7e0eb;
    border-radius: 8px;
}

.modal-edit-category .form-control:focus,
.modal-edit-category .form-select:focus {
    background-color: #fff;
    color: var(--src-text);
    border-color: var(--src-blue2);
    box-shadow: 0 0 0 .2rem rgba(22,119,200,.14);
}

.modal-edit-category .form-select option {
    background-color: #fff;
    color: var(--src-text);
}

.modal-edit-category textarea.form-control {
    min-height: 88px;
}

.modal-edit-category .modal-src .modal-footer {
    padding: 14px 24px;
}

@media (max-width: 768px) {
    .bracket-hero {
        padding: 20px;
    }

    .bracket-hero .btn-greentech-accent {
        width: 100%;
    }

    .bracket-stats {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .bracket-stat-item {
        min-width: 0;
        padding: 8px;
    }
}

@media (max-width: 480px) {
    .bracket-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .bracket-stat-item:last-child {
        grid-column: 1 / -1;
    }

    .card-greentech .card-header,
    .card-greentech .card-body {
        padding: 14px;
    }
}

@media (max-width: 575.98px) {
    .modal-add-category .modal-header,
    .modal-add-category .modal-body,
    .modal-add-category .modal-footer {
        padding-left: 18px;
        padding-right: 18px;
    }

    .bracket-mode-grid {
        grid-template-columns: 1fr;
        gap: 7px;
    }

    .bracket-mode-card {
        min-height: 0;
    }
}

@media (max-width: 400px) {
    .btn-greentech-primary,
    .btn-outline-greentech-primary,
    .btn-greentech-accent,
    .btn-outline-greentech-accent {
        font-size: 11px;
        padding-left: 6px;
        padding-right: 6px;
    }
}
</style>

<div class="container-fluid px-3 px-md-4 py-4">

    <?php if ($message !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($messageType, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show shadow-sm mb-4" role="alert">
            <i class="fa-solid fa-circle-info me-2"></i>
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- ======================================================
         HERO SECTION
    ====================================================== -->
    <div class="bracket-hero">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
            <div>
                <div class="bracket-kicker">
                    <i class="fa-solid fa-sitemap"></i>
                    ROBOTIC COMPETITION &middot; SISTEM BAGAN
                </div>
                <h2>
                    <?= $isJudge && !$isAdmin ? 'Penilaian <span>Bagan Pertandingan</span>' : 'Dashboard <span>Bracket</span>' ?>
                </h2>
                <p>
                    <?= $isJudge && !$isAdmin
                        ? 'Pilih kategori bagan untuk menginput dan memperbarui skor pertandingan.'
                        : 'Kelola kategori bagan, peserta, konfirmasi, dan pantau hasil (penginputan skor dilakukan oleh Juri).' ?>
                </p>
            </div>
            <?php if ($isAdmin): ?>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-greentech-accent px-4 py-2" data-bs-toggle="modal" data-bs-target="#modalTambahKategori">
                    <i class="fa-solid fa-plus me-1"></i> Tambah Kategori Bagan
                </button>
            </div>
            <?php endif; ?>
        </div>

        <div class="bracket-stats">
            <div class="bracket-stat-item">
                <div class="stat-icon"><i class="fa-solid fa-layer-group"></i></div>
                <div>
                    <div class="stat-val"><?= count($categories) ?></div>
                    <div class="stat-label">Kategori Bagan</div>
                </div>
            </div>
            <?php
                $hasGroup    = count(array_filter($categories, fn($c) => !empty($c['group_url'])));
                $hasKnockout = count(array_filter($categories, fn($c) => !empty($c['knockout_url'])));
            ?>
            <div class="bracket-stat-item">
                <div class="stat-icon"><i class="fa-solid fa-object-group"></i></div>
                <div>
                    <div class="stat-val"><?= $hasGroup ?></div>
                    <div class="stat-label">Sistem Group</div>
                </div>
            </div>
            <div class="bracket-stat-item">
                <div class="stat-icon"><i class="fa-solid fa-bolt"></i></div>
                <div>
                    <div class="stat-val"><?= $hasKnockout ?></div>
                    <div class="stat-label">Sistem Knockout</div>
                </div>
            </div>
        </div>
    </div>

    <!-- ======================================================
         GRID KATEGORI BAGAN
    ====================================================== -->
    <div class="section-label">
        Kategori Pertandingan
    </div>

    <?php if (empty($categories)): ?>
        <div class="card card-greentech p-5 text-center">
            <i class="fa-solid fa-circle-exclamation fa-3x mb-3" style="color: var(--src-muted);"></i>
            <h5 class="fw-bold mb-2">Belum ada kategori bagan</h5>
            <p class="text-muted mb-3">Tambahkan kategori bagan pertama Anda untuk mulai membuat pertandingan.</p>
            <div>
                <button type="button" class="btn btn-greentech-primary px-4 py-2" data-bs-toggle="modal" data-bs-target="#modalTambahKategori">
                    <i class="fa-solid fa-plus me-1"></i> Tambah Kategori
                </button>
            </div>
        </div>
    <?php else: ?>
    <div class="row g-2 g-lg-3">
        <?php foreach ($categories as $item):
            $nama     = htmlspecialchars($item['nama'], ENT_QUOTES, 'UTF-8');
            $hasGrp   = !empty($item['group_url']);
            $hasKo    = !empty($item['knockout_url']);
        ?>
        <div class="col-12 col-xl-6">
            <div class="card card-greentech category-card">
                <!-- Card Header -->
                <div class="card-header">
                    <div class="min-w-0 flex-grow-1">
                        <h5 class="card-title"><?= $nama ?></h5>
                        <div class="category-card-meta">
                            <?php if ($hasGrp): ?>
                                <span class="bracket-badge badge-group">Grup</span>
                            <?php endif; ?>
                            <?php if ($hasKo): ?>
                                <span class="bracket-badge badge-knockout">Knockout</span>
                            <?php endif; ?>
                            <span class="bracket-badge badge-participants"><?= (int) $item['participant_count'] ?> peserta</span>
                        </div>
                    </div>

                    <?php if ($isAdmin): ?>
                    <div class="d-flex align-items-center gap-1 flex-shrink-0">
                        <button type="button"
                                class="btn btn-outline-primary btn-cat-action btn-cat-edit btn-edit-cat"
                                title="Edit Kategori"
                                aria-label="Edit kategori <?= $nama ?>"
                                data-id="<?= (int) $item['id'] ?>"
                                data-nama="<?= htmlspecialchars($item['nama'], ENT_QUOTES, 'UTF-8') ?>"
                                data-slug="<?= htmlspecialchars($item['slug'], ENT_QUOTES, 'UTF-8') ?>"
                                data-mode="<?= htmlspecialchars($item['bracket_mode'], ENT_QUOTES, 'UTF-8') ?>"
                                data-deskripsi="<?= htmlspecialchars($item['deskripsi'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                data-bs-toggle="modal"
                                data-bs-target="#modalEditKategori">
                            Edit
                        </button>
                        <button type="button"
                                class="btn btn-outline-danger btn-cat-action btn-delete-cat"
                                title="Hapus Kategori"
                                aria-label="Hapus kategori <?= $nama ?>"
                                data-id="<?= (int) $item['id'] ?>"
                                data-nama="<?= htmlspecialchars($item['nama'], ENT_QUOTES, 'UTF-8') ?>"
                                data-bs-toggle="modal"
                                data-bs-target="#modalDeleteKategori">
                            <i class="fa-solid fa-trash"></i>
                        </button>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="card-body">
                    <div class="category-phase-list">
                    <?php if ($hasGrp): ?>
                    <?php $groupState = $item['group_state'] ?? ['has_state' => false, 'has_matches' => false, 'confirmed' => false]; ?>
                    <div class="category-phase-item">
                        <a href="<?= htmlspecialchars($item['group_url'], ENT_QUOTES, 'UTF-8') ?>" class="category-phase-link">Bagan Grup</a>
                        <span class="badge category-phase-status <?= $groupState['confirmed'] ? 'bg-success' : 'bg-warning text-dark' ?>"
                              title="<?= $groupState['confirmed'] ? 'Bagan grup dikonfirmasi' : ($groupState['has_matches'] ? 'Draf grup' : 'Menunggu peserta') ?>">
                            <?= $groupState['confirmed'] ? 'Dikonfirmasi' : ($groupState['has_matches'] ? 'Draf' : 'Menunggu peserta') ?>
                        </span>
                        <?php if ($isAdmin && $groupState['has_state'] && $groupState['has_matches'] && !$groupState['confirmed']): ?>
                            <form method="POST" class="category-phase-form">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="confirm_bracket">
                                <input type="hidden" name="category_slug" value="<?= htmlspecialchars($item['slug'], ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="phase" value="group">
                                <button type="submit" class="btn btn-outline-success btn-sm">Konfirmasi</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <?php if ($hasKo): ?>
                    <?php $knockoutState = $item['knockout_state'] ?? ['has_state' => false, 'has_matches' => false, 'confirmed' => false]; ?>
                    <div class="category-phase-item">
                        <a href="<?= htmlspecialchars($item['knockout_url'], ENT_QUOTES, 'UTF-8') ?>" class="category-phase-link">Bagan Knockout</a>
                        <span class="badge category-phase-status <?= $knockoutState['confirmed'] ? 'bg-success' : 'bg-warning text-dark' ?>"
                              title="<?= $knockoutState['confirmed'] ? 'Bagan knockout dikonfirmasi' : ($knockoutState['has_matches'] ? 'Draf knockout' : 'Menunggu fase grup/peserta') ?>">
                            <?= $knockoutState['confirmed'] ? 'Dikonfirmasi' : ($knockoutState['has_matches'] ? 'Draf' : 'Menunggu peserta') ?>
                        </span>
                        <?php if ($isAdmin && $knockoutState['has_state'] && $knockoutState['has_matches'] && !$knockoutState['confirmed']): ?>
                            <form method="POST" class="category-phase-form">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="confirm_bracket">
                                <input type="hidden" name="category_slug" value="<?= htmlspecialchars($item['slug'], ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="phase" value="knockout">
                                <button type="submit" class="btn btn-outline-success btn-sm">Konfirmasi</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

</div>

<!-- ======================================================
     MODAL TAMBAH KATEGORI BAGAN
====================================================== -->
<div class="modal fade" id="modalTambahKategori" tabindex="-1" aria-labelledby="modalTambahKategoriLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-add-category">
        <form method="POST" class="modal-content modal-src">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title mb-0" id="modalTambahKategoriLabel">Tambah Kategori Bagan</h5>
                    <p class="modal-subtitle">Isi nama kategori dan pilih format pertandingannya.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="add-cat-nama" class="form-label">Nama Kategori <span class="text-danger">*</span></label>
                    <input type="text" name="nama" id="add-cat-nama" class="form-control" placeholder="Contoh: Sumo 2 Kg Open" required>
                    <div class="form-text">Nama ini akan digunakan pada daftar pertandingan.</div>
                </div>
                <fieldset class="mb-3">
                    <legend class="bracket-mode-legend">Sistem Bagan</legend>
                    <div class="bracket-mode-grid">
                        <div>
                            <input class="bracket-mode-input" type="radio" name="bracket_mode" id="add-mode-knockout" value="knockout" checked>
                            <label class="bracket-mode-card" for="add-mode-knockout">
                                <strong>Knockout</strong>
                                <span>Peserta yang kalah langsung gugur.</span>
                            </label>
                        </div>
                        <div>
                            <input class="bracket-mode-input" type="radio" name="bracket_mode" id="add-mode-group" value="group">
                            <label class="bracket-mode-card" for="add-mode-group">
                                <strong>Grup</strong>
                                <span>Peserta bertanding di dalam grup.</span>
                            </label>
                        </div>
                        <div>
                            <input class="bracket-mode-input" type="radio" name="bracket_mode" id="add-mode-group-knockout" value="group_knockout">
                            <label class="bracket-mode-card" for="add-mode-group-knockout">
                                <strong>Grup + Knockout</strong>
                                <span>Fase grup dilanjutkan babak gugur.</span>
                            </label>
                        </div>
                    </div>
                </fieldset>
                <details class="category-advanced-settings">
                    <summary>Pengaturan opsional</summary>
                    <div class="mb-3">
                        <label for="add-cat-slug" class="form-label">Slug</label>
                        <input type="text" name="slug" id="add-cat-slug" class="form-control" placeholder="Otomatis dari nama jika dikosongkan">
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="add-cat-icon" class="form-label">Ikon</label>
                            <select name="icon" id="add-cat-icon" class="form-select">
                                <?php foreach ($iconChoices as $val => $label): ?>
                                    <option value="<?= htmlspecialchars($val, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="add-cat-description" class="form-label">Deskripsi Singkat</label>
                            <textarea name="deskripsi" id="add-cat-description" class="form-control" rows="2" placeholder="Opsional"></textarea>
                        </div>
                    </div>
                </details>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-greentech-primary px-4">Simpan Kategori</button>
            </div>
        </form>
    </div>
</div>

<!-- ======================================================
     MODAL EDIT KATEGORI BAGAN
====================================================== -->
<div class="modal fade" id="modalEditKategori" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-edit-category">
        <form method="POST" class="modal-content modal-src">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit-cat-id">
            <input type="hidden" name="slug" id="edit-cat-slug">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title mb-0" id="modalEditKategoriLabel">Edit Kategori Bagan</h5>
                    <p class="modal-subtitle">Perbarui nama, sistem bagan, atau deskripsi kategori.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="edit-cat-nama" class="form-label fw-semibold">Nama Kategori <span class="text-danger">*</span></label>
                    <input type="text" name="nama" id="edit-cat-nama" class="form-control" required>
                    <div class="form-text">Perubahan nama otomatis disinkronkan ke bagan, peserta, dan Live Score.</div>
                </div>
                <div class="mb-3">
                    <label for="edit-cat-mode" class="form-label fw-semibold">Sistem Bagan</label>
                    <select name="bracket_mode" id="edit-cat-mode" class="form-select">
                        <option value="knockout">Knockout Saja</option>
                        <option value="group">Group Saja</option>
                        <option value="group_knockout">Group + Knockout</option>
                    </select>
                </div>
                <div class="mb-0">
                    <label for="edit-cat-deskripsi" class="form-label fw-semibold">Deskripsi Singkat</label>
                    <textarea name="deskripsi" id="edit-cat-deskripsi" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-greentech-primary px-4">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- ======================================================
     MODAL HAPUS KATEGORI BAGAN
====================================================== -->
<div class="modal fade" id="modalDeleteKategori" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content modal-src">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" id="delete-cat-id">
            <div class="modal-header bg-danger">
                <h5 class="modal-title fw-bold">
                    <i class="fa-solid fa-triangle-exclamation me-2"></i>Hapus Kategori Bagan
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="mb-2">Apakah Anda yakin ingin menghapus kategori <strong id="delete-cat-nama"></strong>?</p>
                <p class="text-muted small mb-0">Data pertandingan bagan untuk kategori ini akan ikut dihapus agar tidak tertinggal di Live Score.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-danger px-4">
                    <i class="fa-solid fa-trash me-1"></i> Ya, Hapus
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.querySelectorAll('.btn-edit-cat').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('edit-cat-id').value = this.dataset.id || '';
        document.getElementById('edit-cat-nama').value = this.dataset.nama || '';
        document.getElementById('edit-cat-slug').value = this.dataset.slug || '';
        document.getElementById('edit-cat-mode').value = this.dataset.mode || 'knockout';
        document.getElementById('edit-cat-deskripsi').value = this.dataset.deskripsi || '';
    });
});

document.querySelectorAll('.btn-delete-cat').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('delete-cat-id').value = this.dataset.id || '';
        document.getElementById('delete-cat-nama').textContent = this.dataset.nama || '';
    });
});
</script>

<?php include "../includes/footer.php"; ?>
