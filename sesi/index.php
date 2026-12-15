<?php
// ============================================================
// SESI / INDEX.PHP - GREENTECH & AI COMPETITION THEME
// ============================================================

require "../includes/judge_or_admin_auth.php";
require "../config/database.php";
require_once "../bracket/helper.php";
require_once "../includes/match_schedule.php";
require_once "../includes/session_scheduler.php";

$canScore = canInputScores();
$isAdmin  = canManageCompetition();

$title = "Sesi Pertandingan";
$kategori = $_GET['kategori'] ?? '';

// ============================================================
// KATEGORI LEGACY DENGAN FORMAT PENILAIAN KHUSUS
// ============================================================
$legacyKategoriMap = [
    'fastbuilding-sd' => [
        'table' => 'fast_building_sd',
        'type'  => 'fastbuilding'
    ],
    'fastbuilding-tk' => [
        'table' => 'fast_building_tk',
        'type'  => 'fastbuilding'
    ],
    'line-follower' => [
        'table' => 'line_follower',
        'type'  => 'line_follower'
    ],
    'innovative-challenge' => [
        'table' => 'innovative_challenge',
        'type'  => 'innovative'
    ],
    'creative-innovation-sd' => [
        'table' => 'creative_innovation_sd',
        'type'  => 'creative'
    ],
    'creative-innovation-smp' => [
        'table' => 'creative_innovation_smp',
        'type'  => 'creative'
    ],
    'creative-innovation-sma' => [
        'table' => 'creative_innovation_sma',
        'type'  => 'creative_sma'
    ],
    'coding-scratch-sd' => [
        'table' => 'coding_scratch_sd',
        'type'  => 'coding_scratch'
    ],
    'sumo-1kg' => [
        'table' => 'sumo_1kg',
        'type'  => 'match'
    ],
    'sumo-basic' => [
        'table' => 'sumo_basic',
        'type'  => 'match'
    ],
    'robot-soccer-junior' => [
        'table' => 'robot_soccer_junior',
        'type'  => 'match'
    ],
    'robot-soccer-open-senior' => [
        'table' => 'robot_soccer_open_senior',
        'type'  => 'match'
    ]
];

// Halaman sesi hanya memuat kategori resmi dengan format penilaian.
$kategoriMap = [];
$categoryResult = $conn->query("
    SELECT nama, slug, participant_table
    FROM categories
    WHERE use_bracket = 0
    ORDER BY id ASC
");

if (!$categoryResult) {
    http_response_code(500);
    die('Gagal memuat kategori sesi: ' . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
}

while ($category = $categoryResult->fetch_assoc()) {
    $slug = trim((string) ($category['slug'] ?? ''));
    $nama = trim((string) ($category['nama'] ?? ''));
    if ($slug === '' || $nama === '') {
        continue;
    }

    $legacy = $legacyKategoriMap[$slug] ?? null;
    $table = $legacy['table'] ?? trim((string) ($category['participant_table'] ?? ''));
    if ($table === '') {
        $table = sanitizeParticipantTableName($slug);
    }
    $type = $legacy['type'] ?? 'generic';

    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        http_response_code(500);
        die('Nama tabel peserta kategori tidak valid.');
    }

    if ($type === 'generic' && !isBaseTableExists($conn, $table)
        && !ensureBracketParticipantTable($conn, $table, $nama)) {
        http_response_code(500);
        die('Gagal menyiapkan tabel peserta dan sesi: ' . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
    }

    if (!isBaseTableExists($conn, $table)) {
        http_response_code(500);
        die('Tabel peserta untuk kategori ' . htmlspecialchars($nama, ENT_QUOTES, 'UTF-8') . ' tidak tersedia.');
    }

    $kategoriMap[$slug] = [
        'table' => $table,
        'nama'  => $nama,
        'type'  => $type
    ];
}

// ============================================================
// VALIDASI KATEGORI
// ============================================================
if ($kategori !== '' && !isset($kategoriMap[$kategori])) {
    http_response_code(404);
    die("Kategori sesi tidak ditemukan.");
}

// ============================================================
// PROSES UPDATE DATA (POST)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $kategori !== '') {
    $dataKategori = $kategoriMap[$kategori];
    $table        = $dataKategori['table'];
    $type         = $dataKategori['type'];
    $action       = $_POST['action'] ?? '';
    $judgeId      = isset($_SESSION['judge_id']) ? (int) $_SESSION['judge_id'] : null;
    $assessmentStatus = ($_POST['assessment_status'] ?? 'draft') === 'completed' ? 'completed' : 'draft';

    if ($action === 'auto_randomize_schedule') {
        if (!$isAdmin) {
            http_response_code(403);
            exit('Hanya Admin yang dapat mengatur jadwal sesi.');
        }
        $startTime     = trim($_POST['start_time'] ?? '08:00');
        $slotMinutes   = (int) ($_POST['slot_duration_minutes'] ?? 15);
        $breakMinutes  = (int) ($_POST['break_minutes'] ?? 5);
        $maxPerSession = (int) ($_POST['max_per_session'] ?? ($type === 'match' ? 2 : 4));

        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $startTime)) {
            $startTime = '08:00';
        }

        saveSessionScheduleConfig($conn, $table, $kategori, $startTime, $slotMinutes, $breakMinutes, $maxPerSession);
        $summary = randomizeAndScheduleCategorySessions($conn, $table, $kategori, $type === 'match', [
            'start_time'            => $startTime,
            'slot_duration_minutes' => max(1, $slotMinutes),
            'break_minutes'         => max(0, $breakMinutes),
            'max_per_session'       => $type === 'match' ? 2 : max(1, $maxPerSession),
        ]);

        header(
            'Location: index.php?kategori=' . urlencode($kategori)
            . '&status=auto_scheduled'
            . '&total=' . (int) $summary['total']
            . '&sessions=' . (int) $summary['sessions']
        );
        exit;
    }

    $id           = (int)($_POST['id'] ?? 0);
    $waktuMulai   = trim($_POST['waktu_mulai'] ?? '');
    if ($waktuMulai !== '' && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $waktuMulai)) {
        http_response_code(400);
        exit("Format waktu harus HH:MM.");
    }

    // Semua aksi penginputan & pembaruan skor hanya untuk Juri
    $scoringActions = [
        'update_fastbuilding',
        'update_line_follower',
        'update_innovative',
        'update_creative',
        'update_coding_scratch',
        'update_generic_assessment',
        'update_match',
    ];
    if (in_array($action, $scoringActions, true) && !$canScore) {
        header("Location: index.php?kategori=" . urlencode($kategori) . "&status=judge_only");
        exit;
    }

    // --------------------------------------------------------
    // UPDATE FAST BUILDING (Hanya Kecepatan & Ketepatan)
    // --------------------------------------------------------
    if ($action === 'update_fastbuilding' && $id > 0) {
        $sesi      = trim($_POST['sesi_pertandingan'] ?? '');
        $kecepatan = (float)($_POST['kecepatan'] ?? 0);
        $ketepatan = (float)($_POST['ketepatan'] ?? 0);

        $skorAkhir = ($kecepatan + $ketepatan) / 2;

        $stmt = $conn->prepare(
            "UPDATE {$table} 
             SET sesi_pertandingan = ?, kecepatan = ?, ketepatan = ?, skor_akhir = ? 
             WHERE id = ?"
        );
        $stmt->bind_param("sdddi", $sesi, $kecepatan, $ketepatan, $skorAkhir, $id);
        $stmt->execute();
        saveMatchStartTime($conn, "session", $table, $id, $waktuMulai);
        syncAssessmentScore($conn, $table, $kategori, $id, $judgeId, $skorAkhir, $sesi, $assessmentStatus, [$kecepatan, $ketepatan]);

        header("Location: index.php?kategori=" . urlencode($kategori) . "&status=updated");
        exit;
    }

    // --------------------------------------------------------
    // UPDATE LINE FOLLOWER
    // --------------------------------------------------------
    if ($action === 'update_line_follower' && $id > 0) {
        $sesi          = trim($_POST['sesi_pertandingan'] ?? '');
        $waktuTercepat = (float)($_POST['waktu_tercepat'] ?? 0);
        $jumlahPoin    = (float)($_POST['jumlah_poin'] ?? 0);
        $skorAkhir     = $jumlahPoin;

        $stmt = $conn->prepare(
            "UPDATE {$table} 
             SET sesi_pertandingan = ?, waktu_tercepat = ?, jumlah_poin = ?, skor_akhir = ? 
             WHERE id = ?"
        );
        $stmt->bind_param("sdddi", $sesi, $waktuTercepat, $jumlahPoin, $skorAkhir, $id);
        $stmt->execute();
        saveMatchStartTime($conn, "session", $table, $id, $waktuMulai);
        syncAssessmentScore($conn, $table, $kategori, $id, $judgeId, $skorAkhir, $sesi, $assessmentStatus, [$waktuTercepat, $jumlahPoin]);

        header("Location: index.php?kategori=" . urlencode($kategori) . "&status=updated");
        exit;
    }

    // --------------------------------------------------------
    // UPDATE INNOVATIVE CHALLENGE
    // --------------------------------------------------------
    if ($action === 'update_innovative' && $id > 0) {
        $sesi                 = trim($_POST['sesi_pertandingan'] ?? '');
        $ketepatanWiring      = (float)($_POST['ketepatan_wiring'] ?? 0);
        $inovatif             = (float)($_POST['inovatif'] ?? 0);
        $kecepatanProgramming = (float)($_POST['kecepatan_programming'] ?? 0);
        $ketepatanProgramming = (float)($_POST['ketepatan_programming'] ?? 0);
        $demoPresentasi       = (float)($_POST['demo_presentasi'] ?? 0);

        $skorAkhir = ($ketepatanWiring * 0.20) + ($inovatif * 0.25) + ($kecepatanProgramming * 0.15) + ($ketepatanProgramming * 0.15) + ($demoPresentasi * 0.25);

        $stmt = $conn->prepare(
            "UPDATE {$table} 
             SET sesi_pertandingan = ?, ketepatan_wiring = ?, inovatif = ?, kecepatan_programming = ?, ketepatan_programming = ?, demo_presentasi = ?, skor_akhir = ? 
             WHERE id = ?"
        );
        $stmt->bind_param("sddddddi", $sesi, $ketepatanWiring, $inovatif, $kecepatanProgramming, $ketepatanProgramming, $demoPresentasi, $skorAkhir, $id);
        $stmt->execute();
        saveMatchStartTime($conn, "session", $table, $id, $waktuMulai);
        syncAssessmentScore($conn, $table, $kategori, $id, $judgeId, $skorAkhir, $sesi, $assessmentStatus, [$ketepatanWiring, $inovatif, $kecepatanProgramming]);

        header("Location: index.php?kategori=" . urlencode($kategori) . "&status=updated");
        exit;
    }

    // --------------------------------------------------------
    // UPDATE CREATIVE INNOVATION
    // --------------------------------------------------------
    if ($action === 'update_creative' && $id > 0) {
        $sesi         = trim($_POST['sesi_pertandingan'] ?? '');
        $orisinalitas = (float)($_POST['orisinalitas'] ?? 0);
        $aplikatif    = (float)($_POST['aplikatif'] ?? 0);
        $inovasi      = (float)($_POST['inovasi'] ?? 0);
        $presentasi   = (float)($_POST['presentasi'] ?? 0);

        $skorAkhir = ($orisinalitas * 0.25) + ($aplikatif * 0.25) + ($inovasi * 0.20) + ($presentasi * 0.30);

        if ($type === 'creative_sma') {
            $tema = trim($_POST['tema'] ?? '');
            $stmt = $conn->prepare(
                "UPDATE {$table} 
                 SET sesi_pertandingan = ?, tema = ?, orisinalitas = ?, aplikatif = ?, inovasi = ?, presentasi = ?, skor_akhir = ? 
                 WHERE id = ?"
            );
            $stmt->bind_param("ssdddddi", $sesi, $tema, $orisinalitas, $aplikatif, $inovasi, $presentasi, $skorAkhir, $id);
        } else {
            $stmt = $conn->prepare(
                "UPDATE {$table} 
                 SET sesi_pertandingan = ?, orisinalitas = ?, aplikatif = ?, inovasi = ?, presentasi = ?, skor_akhir = ? 
                 WHERE id = ?"
            );
            $stmt->bind_param("sdddddi", $sesi, $orisinalitas, $aplikatif, $inovasi, $presentasi, $skorAkhir, $id);
        }

        $stmt->execute();
        saveMatchStartTime($conn, "session", $table, $id, $waktuMulai);
        syncAssessmentScore($conn, $table, $kategori, $id, $judgeId, $skorAkhir, $sesi, $assessmentStatus, [$orisinalitas, $aplikatif, $inovasi]);

        header("Location: index.php?kategori=" . urlencode($kategori) . "&status=updated");
        exit;
    }

    // --------------------------------------------------------
    // UPDATE CODING SCRATCH SD
    // --------------------------------------------------------
    if ($action === 'update_coding_scratch' && $id > 0) {
        $sesi                  = trim($_POST['sesi_pertandingan'] ?? '');
        $kreativitasInovasi   = (float)($_POST['kreativitas_inovasi'] ?? 0);
        $penguasaanMateri     = (float)($_POST['penguasaan_materi'] ?? 0);
        $kesesuaianTema       = (float)($_POST['kesesuaian_tema'] ?? 0);
        $pemahamanProject     = (float)($_POST['pemahaman_project'] ?? 0);
        $demonstrasiPresentasi = (float)($_POST['demonstrasi_presentasi'] ?? 0);

        $skorAkhir = ($kreativitasInovasi * 0.20) + ($penguasaanMateri * 0.15) + ($kesesuaianTema * 0.15) + ($pemahamanProject * 0.35) + ($demonstrasiPresentasi * 0.15);

        $stmt = $conn->prepare(
            "UPDATE {$table} 
             SET sesi_pertandingan = ?, kreativitas_inovasi = ?, penguasaan_materi = ?, kesesuaian_tema = ?, pemahaman_project = ?, demonstrasi_presentasi = ?, skor_akhir = ? 
             WHERE id = ?"
        );
        $stmt->bind_param("sddddddi", $sesi, $kreativitasInovasi, $penguasaanMateri, $kesesuaianTema, $pemahamanProject, $demonstrasiPresentasi, $skorAkhir, $id);
        $stmt->execute();
        saveMatchStartTime($conn, "session", $table, $id, $waktuMulai);
        syncAssessmentScore($conn, $table, $kategori, $id, $judgeId, $skorAkhir, $sesi, $assessmentStatus, [$kreativitasInovasi, $penguasaanMateri, $kesesuaianTema]);

        header("Location: index.php?kategori=" . urlencode($kategori) . "&status=updated");
        exit;
    }

    // --------------------------------------------------------
    // UPDATE PENILAIAN UMUM UNTUK KATEGORI SESI BARU
    // --------------------------------------------------------
    if ($action === 'update_generic_assessment' && $id > 0) {
        $sesi = trim($_POST['sesi_pertandingan'] ?? '');
        $skorAkhir = (float) ($_POST['skor_akhir'] ?? 0);
        $catatan = trim($_POST['catatan'] ?? '');
        $skorAkhir = max(0, min(100, $skorAkhir));

        if (!isBaseTableExists($conn, $table)) {
            http_response_code(500);
            exit('Tabel peserta kategori tidak tersedia.');
        }
        $hasScoreColumn = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE 'skor_akhir'");
        if (!$hasScoreColumn || $hasScoreColumn->num_rows === 0) {
            $conn->query("ALTER TABLE `{$table}` ADD COLUMN `skor_akhir` decimal(10,2) NOT NULL DEFAULT 0.00 AFTER `sesi_pertandingan`");
        }

        $stmt = $conn->prepare("UPDATE `{$table}` SET `sesi_pertandingan` = ?, `skor_akhir` = ? WHERE `id` = ?");
        $stmt->bind_param("sdi", $sesi, $skorAkhir, $id);
        $stmt->execute();
        $stmt->close();
        saveMatchStartTime($conn, "session", $table, $id, $waktuMulai);
        syncAssessmentScore($conn, $table, $kategori, $id, $judgeId, $skorAkhir, $sesi, $assessmentStatus, [0, 0, 0], $catatan);

        header("Location: index.php?kategori=" . urlencode($kategori) . "&status=updated");
        exit;
    }

    // --------------------------------------------------------
    // UPDATE MATCH SUMO / SOCCER
    // --------------------------------------------------------
    if ($action === 'update_match' && $id > 0) {
        $lawanId      = !empty($_POST['lawan_id']) ? (int)$_POST['lawan_id'] : null;
        $sesi         = trim($_POST['sesi_pertandingan'] ?? '');
        $skorPeserta  = (int)($_POST['skor_peserta'] ?? 0);
        $skorLawan    = (int)($_POST['skor_lawan'] ?? 0);

        if ($skorPeserta === 0 && $skorLawan === 0) {
            $hasilTanding = 'Belum Bertanding';
        } elseif ($skorPeserta > $skorLawan) {
            $hasilTanding = 'Menang';
        } elseif ($skorPeserta < $skorLawan) {
            $hasilTanding = 'Kalah';
        } else {
            $hasilTanding = 'Seri';
        }

        $stmt = $conn->prepare(
            "UPDATE {$table} 
             SET lawan_id = ?, sesi_pertandingan = ?, skor_peserta = ?, skor_lawan = ?, hasil_tanding = ? 
             WHERE id = ?"
        );
        $stmt->bind_param("isiisi", $lawanId, $sesi, $skorPeserta, $skorLawan, $hasilTanding, $id);
        $stmt->execute();
        $stmt->close();

        if ($lawanId !== null && $lawanId > 0) {
            $lawanHasil = $hasilTanding;
            if ($hasilTanding === 'Menang') {
                $lawanHasil = 'Kalah';
            } elseif ($hasilTanding === 'Kalah') {
                $lawanHasil = 'Menang';
            }

            $stmtLawan = $conn->prepare(
                "UPDATE {$table} 
                 SET lawan_id = ?, sesi_pertandingan = ?, skor_peserta = ?, skor_lawan = ?, hasil_tanding = ? 
                 WHERE id = ?"
            );
            $stmtLawan->bind_param("isiisi", $id, $sesi, $skorLawan, $skorPeserta, $lawanHasil, $lawanId);
            $stmtLawan->execute();
            $stmtLawan->close();
        }

        $scheduleMatchId = $lawanId > 0 ? min($id, $lawanId) : $id;
        saveMatchStartTime($conn, "session", $table, $scheduleMatchId, $waktuMulai);

        header("Location: index.php?kategori=" . urlencode($kategori) . "&status=updated");
        exit;
    }
}

// ============================================================
// HEADER & NAVBAR
// ============================================================
include "../includes/header.php";
include "../includes/navbar.php";
?>

<style>
:root{
 --src-navy:#061a33;--src-blue:#0b4f8a;--src-blue2:#1677c8;
 --src-gold:#d9a441;--src-gold2:#f3d58a;--src-green:#16a36a;
 --src-bg:#f4f7fb;--src-card:#fff;--src-text:#142033;--src-muted:#6b778c;
 --src-border:#dfe6ef;--src-shadow:0 12px 35px rgba(6,26,51,.08);
}
body{background:var(--src-bg);color:var(--src-text);}
.card-greentech{background:rgba(255,255,255,.97);border:1px solid var(--src-border);border-radius:18px;box-shadow:var(--src-shadow);transition:.22s;color:var(--src-text);}
.card-greentech-hover:hover{transform:translateY(-4px);border-color:rgba(22,119,200,.3);box-shadow:0 18px 38px rgba(6,26,51,.12);}
.card-greentech .card-header{background:linear-gradient(180deg,#fff,#f8fafc);border-bottom:1px solid var(--src-border);padding:17px 22px;color:var(--src-navy);}
.table-greentech{--bs-table-bg:#fff;--bs-table-color:var(--src-text);--bs-table-border-color:var(--src-border);--bs-table-striped-bg:#f8fafc;--bs-table-striped-color:var(--src-text);--bs-table-hover-bg:#f2f8fd;--bs-table-hover-color:var(--src-text);color:var(--src-text);border-color:var(--src-border);white-space:nowrap;}
.table-greentech thead th{background:var(--src-navy);color:#fff;border-bottom:0;font-weight:750;text-transform:uppercase;font-size:11px;letter-spacing:.06em;padding:13px 12px;}
.table-greentech tbody tr{border-bottom:1px solid var(--src-border);transition:.18s;background:#fff;color:var(--src-text);}
.table-greentech tbody tr:nth-child(even)>*{background:#f8fafc;}
.table-greentech tbody tr:hover>*{background:#f2f8fd;}
.badge-score{background:rgba(22,163,106,.1);color:#08734a;border:1px solid rgba(22,163,106,.2);font-weight:750;padding:6px 11px;border-radius:999px;font-size:12px;}
.badge-vs{background:rgba(217,164,65,.12);color:#8a6418;border:1px solid rgba(217,164,65,.3);font-weight:750;padding:5px 10px;border-radius:999px;}
.badge-match-score{background:rgba(22,119,200,.1);color:var(--src-blue);border:1px solid rgba(22,119,200,.2);font-weight:750;padding:6px 11px;border-radius:999px;}
.btn-greentech-accent{background:linear-gradient(135deg,var(--src-gold),#b98320);border:none;color:#fff;font-weight:750;border-radius:10px;transition:.2s;box-shadow:0 6px 16px rgba(217,164,65,.18);}
.btn-greentech-accent:hover{color:#fff;transform:translateY(-1px);box-shadow:0 9px 22px rgba(217,164,65,.27);}
.btn-greentech-primary{background:linear-gradient(135deg,var(--src-blue2),var(--src-blue));border:none;color:#fff;font-weight:750;border-radius:10px;transition:.2s;box-shadow:0 6px 16px rgba(11,79,138,.16);}
.btn-greentech-primary:hover{color:#fff;transform:translateY(-1px);box-shadow:0 9px 22px rgba(11,79,138,.25);}
.btn-outline-greentech{border:1px solid var(--src-border);color:var(--src-navy);background:#fff;border-radius:10px;font-weight:650;transition:.2s;}
.btn-outline-greentech:hover{border-color:var(--src-blue2);color:var(--src-blue);background:#f3f8fd;}
.action-buttons-group{display:flex;flex-wrap:wrap;gap:7px;}
.modal-greentech{background:#fff;border:1px solid var(--src-border);color:var(--src-text);border-radius:18px;box-shadow:0 25px 70px rgba(6,26,51,.2);}
.modal-greentech .modal-header{background:linear-gradient(135deg,var(--src-navy),var(--src-blue));border:0;color:#fff;border-radius:18px 18px 0 0;}
.modal-greentech .modal-footer{border-top:1px solid var(--src-border);background:#fafbfd;border-radius:0 0 18px 18px;}
.form-control-greentech,.form-select-greentech{background:#fff;border:1px solid #d7e0eb;color:var(--src-text);border-radius:10px;min-height:42px;}
.form-control-greentech:focus,.form-select-greentech:focus{background:#fff;border-color:var(--src-blue2);color:var(--src-text);box-shadow:0 0 0 3px rgba(22,119,200,.1);}
.form-select-greentech option{background:#fff;color:var(--src-text);}
.text-muted-greentech{color:var(--src-muted)!important;}
.form-label{color:var(--src-text);font-weight:650;}
.sesi-hero{margin-bottom:24px;padding:24px 26px;border:1px solid var(--src-border);border-radius:16px;background:#fff;box-shadow:0 5px 18px rgba(6,26,51,.05);}
.sesi-kicker{display:inline-flex;gap:8px;align-items:center;color:var(--src-blue);font-size:11px;font-weight:750;letter-spacing:.06em;text-transform:uppercase;}
.sesi-hero h2{margin:8px 0 5px;color:var(--src-navy);font-weight:750;font-size:clamp(1.35rem,2.5vw,1.8rem);}
.sesi-hero p{margin:0;color:var(--src-muted);font-size:.92rem;}
.session-back-link{display:inline-flex;align-items:center;gap:6px;margin-bottom:12px;color:var(--src-blue);font-size:.88rem;font-weight:650;text-decoration:none;}
.session-back-link:hover{color:var(--src-navy);text-decoration:underline;}
.sesi-card-title{color:var(--src-navy)!important;}
.sesi-category{color:var(--src-blue);font-size:10px;letter-spacing:.08em;}
.session-category-card{border:1px solid var(--src-border);box-shadow:0 4px 14px rgba(6,26,51,.04);}
.session-category-card .card-body{gap:20px;}
.session-category-card h5{color:var(--src-navy)!important;line-height:1.4;}
.category-section-heading{margin-bottom:16px;}
.category-section-heading h3{margin:0 0 4px;color:var(--src-navy);font-size:1.05rem;font-weight:700;}
.category-section-heading p{margin:0;color:var(--src-muted);font-size:.9rem;}
.session-toolbar{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:20px;padding:16px 18px;border:1px solid var(--src-border);border-radius:14px;background:#fff;}
.session-toolbar-heading{min-width:160px;}
.session-toolbar-heading h3{margin:0;color:var(--src-navy);font-size:1rem;font-weight:700;}
.session-toolbar-heading p{margin:3px 0 0;color:var(--src-muted);font-size:.82rem;}
.session-table-search{position:relative;flex:0 1 320px;min-width:220px;}
.session-table-search .fa-magnifying-glass{position:absolute;top:50%;left:14px;z-index:2;color:var(--src-muted);transform:translateY(-50%);}
.session-table-search input{padding-left:38px;}
.table-responsive{border-radius:0 0 18px 18px;}
.pagination .page-link{border-color:var(--src-border);color:var(--src-navy);background:#fff;border-radius:8px;margin:0 2px;}
.pagination .page-item.active .page-link{background:var(--src-blue);border-color:var(--src-blue);color:#fff;}
.pagination .page-item.disabled .page-link{color:#9aa6b2;background:#f8fafc;border-color:#e7edf3;cursor:not-allowed;}
@media(max-width:768px){.sesi-hero{padding:20px 18px}.action-buttons-group .btn{flex:1 1 auto;font-size:12px;padding:7px 10px}.table-greentech{min-width:850px;}}

/* HASIL SUMO / SOCCER */
.match-result-cell {
    min-width: 150px;
}
.match-result-status {
    display: inline-flex;
    align-items: center;
    max-width: 180px;
    white-space: normal;
    line-height: 1.25;
    padding: 7px 10px;
    border-radius: 999px;
    font-weight: 800;
}
.match-result-status.not-started {
    color: #64748b;
    background: #f1f5f9;
    border: 1px solid #cbd5e1;
}
.match-result-status.winner-p1,
.match-result-status.winner-p2 {
    color: #0f6b48;
    background: #eaf8f1;
    border: 1px solid #b9e5d0;
}
.match-result-status.draw {
    color: #7a5a14;
    background: #fff7dd;
    border: 1px solid #ead48b;
}

/* INLINE NILAI SEMUA KATEGORI */
.inline-score-input,
.inline-result-input {
    color:#111827 !important;
    -webkit-text-fill-color:#111827;
    background:#fff !important;
    border:1px solid #cbd5e1 !important;
    border-radius:9px;
    font-weight:700;
    min-width:78px;
}
.inline-score-input:focus,
.inline-result-input:focus {
    color:#111827 !important;
    -webkit-text-fill-color:#111827;
    border-color:var(--src-blue2) !important;
    box-shadow:0 0 0 3px rgba(22,119,200,.10);
}
.match-score-input { width:72px; min-width:60px; text-align:center; }
.inline-result-input { min-width:130px; }
.btn-save-inline { min-width:38px; height:34px; border-radius:9px; }
.btn-save-inline.is-saving { opacity:.65; pointer-events:none; }
.btn-save-inline.is-saved { background:linear-gradient(135deg,var(--src-green),#08734a); }

/* TOMBOL SIMPAN NILAI - FAST BUILDING */
.btn-save-fast-inline {
    min-width: 38px;
    height: 34px;
    padding: 5px 9px;
    border-radius: 9px;
}
.btn-save-fast-inline.is-saving {
    opacity: .65;
    pointer-events: none;
}
.btn-save-fast-inline.is-saved {
    background: linear-gradient(135deg, var(--src-green), #08734a);
}

/* PERINGKAT OTOMATIS - FAST BUILDING */
.badge-rank {
    min-width: 42px;
    padding: 7px 10px;
    border-radius: 999px;
    background: #eef3f8;
    color: var(--src-navy);
    border: 1px solid #d6e0ea;
    font-weight: 800;
}
.badge-rank.rank-1 {
    background: linear-gradient(135deg, #f3d58a, #d9a441);
    color: #fff;
    border-color: #d9a441;
}
.badge-rank.rank-2 {
    background: #e5ebf2;
    color: #344054;
    border-color: #cbd5e1;
}
.badge-rank.rank-3 {
    background: #ead3b9;
    color: #704214;
    border-color: #d8b28b;
}

/* AUTOSAVE NILAI FAST BUILDING */
.inline-score-input.is-saving {
    border-color: var(--src-gold) !important;
    box-shadow: 0 0 0 3px rgba(217,164,65,.10);
}
.inline-score-input.is-saved {
    border-color: var(--src-green) !important;
    background: #f0fff8 !important;
}
.inline-score-input.is-error {
    border-color: #dc3545 !important;
    background: #fff5f5 !important;
}

/* INLINE SCORE EDIT - FAST BUILDING */
.inline-score-input{
    width:88px;
    min-width:78px;
    text-align:center;
    font-weight:700;
    color:#111827 !important;
    -webkit-text-fill-color:#111827;
    background:#ffffff;
    border:1px solid #cbd5e1;
    border-radius:9px;
    padding:6px 7px;
}
.inline-score-input:not([readonly]){
    color:#111827 !important;
    -webkit-text-fill-color:#111827;
    background:#fffdf5;
    border-color:var(--src-gold);
    box-shadow:0 0 0 3px rgba(217,164,65,.10);
}
.inline-score-input:focus{
    color:#111827 !important;
    -webkit-text-fill-color:#111827;
    border-color:var(--src-blue2);
    box-shadow:0 0 0 3px rgba(22,119,200,.10);
    outline:none;
}
.btn-inline-edit-fast.is-editing{
    background:linear-gradient(135deg,var(--src-green),#08734a);
    box-shadow:0 6px 16px rgba(22,163,106,.20);
}
</style>

<div class="container-fluid px-3 px-md-4 py-4">

    <?php if ($kategori === ''): ?>

        <!-- ======================================================
             SEMUA KATEGORI (GRID VIEW)
        ======================================================= -->
        <div class="sesi-hero">
            <div class="sesi-kicker"><i class="fas fa-stopwatch"></i> Pengelolaan kompetisi</div>
            <h2>Sesi Pertandingan</h2>
            <p>Atur jadwal, penilaian, dan hasil pertandingan berdasarkan kategori lomba.</p>
        </div>

        <div class="category-section-heading">
            <h3>Pilih kategori lomba</h3>
            <p>Pilih kategori untuk melihat detail sesi dan mengelola penilaian.</p>
        </div>

        <div class="row g-3">
            <?php if (!empty($kategoriMap)): ?>
                <?php foreach ($kategoriMap as $slug => $item): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="card card-greentech card-greentech-hover session-category-card h-100">
                            <div class="card-body d-flex flex-column justify-content-between p-4">
                                <div>
                                    <div class="text-muted-greentech small text-uppercase fw-bold mb-1">
                                        Kategori <?= $item['type'] === 'generic' ? 'PENILAIAN UMUM' : htmlspecialchars(str_replace('_', ' ', strtoupper($item['type']))) ?>
                                    </div>
                                    <h5 class="fw-bold mb-3">
                                        <?= htmlspecialchars($item['nama']) ?>
                                    </h5>
                                </div>
                                <div>
                                    <a href="index.php?kategori=<?= urlencode($slug) ?>" class="btn btn-greentech-primary w-100">
                                        <i class="fas fa-stopwatch me-1"></i> Kelola Sesi
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-12">
                    <div class="card card-greentech">
                        <div class="card-body text-center text-muted-greentech py-5">
                            Belum ada kategori dengan format sesi penilaian.
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

    <?php else: ?>

        <?php
        $dataKategori  = $kategoriMap[$kategori];
        $table         = $dataKategori['table'];
        $type          = $dataKategori['type'];
        $judulKategori = $dataKategori['nama'];

        // AMBIL DATA
        $query = $conn->query("SELECT * FROM {$table} ORDER BY id ASC");

        if (!$query) {
            die("<div class='alert alert-danger bg-dark text-danger border-danger'>" . htmlspecialchars($conn->error) . "</div>");
        }

        $rows = [];
        while ($row = $query->fetch_assoc()) {
            $rows[] = $row;
        }
        $assessmentStatuses = [];
        ensureAssessmentScoreSchema($conn);
        $assessmentResult = $conn->prepare("
            SELECT participant_id, status
            FROM assessment_scores
            WHERE category_table = ?
        ");
        $assessmentResult->bind_param("s", $table);
        $assessmentResult->execute();
        $assessmentRows = $assessmentResult->get_result();
        while ($assessmentRow = $assessmentRows->fetch_assoc()) {
            $assessmentStatuses[(int) $assessmentRow['participant_id']] = $assessmentRow['status'];
        }
        $assessmentResult->close();
        $scheduleTimes  = getMatchStartTimes($conn, "session", $table);
        $scheduleConfig = getSessionScheduleConfig($conn, $table, $kategori);
        ?>

        <!-- HEADER KATEGORI & ACTION BUTTONS -->
        <div class="sesi-hero">
            <a href="index.php" class="session-back-link">
                <i class="fas fa-arrow-left"></i>
                Semua Sesi
            </a>
            <div class="sesi-kicker"><i class="fas fa-stopwatch"></i> Sesi dan penilaian</div>
            <h2><?= htmlspecialchars($judulKategori) ?></h2>
            <p><?= $type === 'generic' ? 'Lihat peserta, pembagian sesi, dan waktu mulai pertandingan.' : 'Kelola jadwal sesi, penilaian, dan hasil pertandingan.' ?></p>
        </div>

        <div class="session-toolbar">
            <div class="session-toolbar-heading">
                <h3>Aksi sesi</h3>
                <p>Jadwal, data, dan ekspor hasil</p>
            </div>
            <div class="action-buttons-group d-flex flex-wrap gap-2">

                <?php if ($isAdmin): ?>
                <!-- ACAK & JADWALKAN SESI OTOMATIS -->
                <button
                    type="button"
                    class="btn btn-greentech-accent"
                    data-bs-toggle="modal"
                    data-bs-target="#modalAutoSchedule"
                    title="Acak urutan peserta & buat sesi beserta jadwal waktu otomatis">
                    <i class="fas fa-shuffle me-1"></i>
                    Acak &amp; Jadwalkan Sesi
                </button>

                <!-- IMPORT -->
                <button
                    type="button"
                    class="btn btn-src-import"
                    data-bs-toggle="modal"
                    data-bs-target="#modalImportExcel"
                    title="Import Data Excel">
                    <i class="fas fa-file-import me-1"></i>
                    Import
                </button>
                <?php endif; ?>

                <!-- EXPORT EXCEL -->
                <a
                    href="helpers/export_excel.php?kategori=<?= urlencode($kategori) ?>"
                    class="btn btn-src-excel"
                    title="Export ke Excel">
                    <i class="fas fa-file-excel me-1"></i>
                    Excel
                </a>

                <!-- EXPORT PDF -->
                <a
                    href="helpers/export_pdf.php?kategori=<?= urlencode($kategori) ?>"
                    class="btn btn-src-pdf"
                    target="_blank"
                    title="Export ke PDF">
                    <i class="fas fa-file-pdf me-1"></i>
                    PDF
                </a>

            </div>
        </div>

        <!-- NOTIFIKASI -->
        <?php if (($_GET['status'] ?? '') === 'updated'): ?>
            <div class="alert alert-success bg-dark text-success border-success alert-dismissible fade show">
                ✅ Data sesi & penilaian berhasil diperbarui.
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
            </div>
        <?php elseif (($_GET['status'] ?? '') === 'participant_updated'): ?>
            <div class="alert alert-success alert-dismissible fade show">
                Data peserta berhasil diperbarui.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php elseif (($_GET['status'] ?? '') === 'auto_scheduled'): ?>
            <div class="alert alert-success alert-dismissible fade show shadow-sm">
                <i class="fas fa-shuffle me-2"></i>
                <strong>Pembagian &amp; Penjadwalan Otomatis Selesai!</strong>
                <?= (int) ($_GET['total'] ?? 0) ?> peserta telah diacak dan dibagi ke dalam
                <strong><?= (int) ($_GET['sessions'] ?? 0) ?> sesi</strong> beserta jadwal waktunya secara otomatis.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php elseif (($_GET['status'] ?? '') === 'judge_only'): ?>
            <div class="alert alert-warning alert-dismissible fade show shadow-sm">
                <i class="fas fa-gavel me-2"></i>
                Penginputan dan pembaruan skor pertandingan hanya dapat dilakukan oleh <strong>Juri</strong> melalui Dashboard Juri.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!$canScore): ?>
            <div class="alert alert-info border-0 shadow-sm mb-3">
                <i class="fas fa-eye me-2"></i>
                <strong>Mode Pemantauan Admin:</strong> Anda dapat mengelola jadwal sesi, peserta, dan memantau hasil. Penginputan skor dilakukan oleh Juri melalui Dashboard Juri.
            </div>
        <?php endif; ?>

        <!-- TABEL UTAMA -->
        <div class="card card-greentech mb-4">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-3">
                <h5 class="mb-0 fw-bold fs-6">
                    <i class="fas fa-list-check me-2 text-primary"></i>
                    <?= $type === 'generic' ? 'Daftar Peserta dan Sesi' : 'Daftar Sesi dan Penilaian' ?>
                </h5>
                <div class="session-table-search">
                    <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
                    <input type="text" id="tableSearch" class="form-control form-control-greentech form-control-sm" placeholder="Cari peserta atau sekolah" aria-label="Cari peserta atau sekolah">
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">

                    <?php if ($type === 'fastbuilding'): ?>
                        <table class="table table-greentech align-middle mb-0" id="dataTable">
                            <thead>
                                <tr>
                                    <th class="ps-4" style="width:60px;">No</th>
                                    <th>Nama Peserta</th>
                                    <th>Sekolah</th>
                                    <th>Sesi / Waktu</th>
                                    <th>Kecepatan</th>
                                    <th>Ketepatan</th>
                                    <th class="text-center" style="width:90px;">Simpan</th>
                                    <th>Skor Akhir</th>
                                    <th>Status</th>
                                    <th class="pe-4 text-center" style="width:90px;">Peringkat</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (count($rows) > 0): ?>
                                <?php foreach ($rows as $index => $row): ?>
                                    <tr data-sesi="<?= htmlspecialchars($row['sesi_pertandingan'] ?? '', ENT_QUOTES) ?>">
                                        <td class="ps-4 row-number"><?= $index + 1 ?></td>
                                        <td><strong class="sesi-card-title"><?= htmlspecialchars($row['nama_peserta']) ?></strong></td>
                                        <td><?= htmlspecialchars($row['sekolah']) ?></td>
                                        <td>
                                            <?= htmlspecialchars($row['sesi_pertandingan'] ?? '-') ?>
                                            <input type="time" class="form-control form-control-sm inline-score-input mt-1"
                                                data-field="waktu_mulai" value="<?= htmlspecialchars($scheduleTimes[(int) $row['id']] ?? '', ENT_QUOTES) ?>"
                                                aria-label="Waktu mulai pertandingan">
                                        </td>
                                        <td>
                                            <input type="number" class="form-control form-control-sm inline-score-input"
                                                data-field="kecepatan" value="<?= htmlspecialchars((string)($row['kecepatan'] ?? 0), ENT_QUOTES) ?>"
                                                min="0" max="100" step="0.01" data-id="<?= $row['id'] ?>">
                                        </td>
                                        <td>
                                            <input type="number" class="form-control form-control-sm inline-score-input"
                                                data-field="ketepatan" value="<?= htmlspecialchars((string)($row['ketepatan'] ?? 0), ENT_QUOTES) ?>"
                                                min="0" max="100" step="0.01" data-id="<?= $row['id'] ?>">
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-greentech-accent btn-sm btn-save-inline"
                                                data-action="update_fastbuilding" data-id="<?= $row['id'] ?>" title="Simpan">
                                                <i class="fas fa-save"></i>
                                            </button>
                                        </td>
                                        <td><span class="badge badge-score inline-skor-akhir"><?= number_format((float)($row['skor_akhir'] ?? 0), 2) ?></span></td>
                                        <td>
                                            <select class="form-select form-select-sm inline-score-input" data-field="assessment_status" aria-label="Status penilaian">
                                                <option value="draft" <?= ($assessmentStatuses[(int)$row['id']] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft</option>
                                                <option value="completed" <?= ($assessmentStatuses[(int)$row['id']] ?? 'draft') === 'completed' ? 'selected' : '' ?>>Selesai</option>
                                            </select>
                                        </td>
                                        <td class="pe-4 text-center"><span class="badge badge-rank">-</span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr class="no-data"><td colspan="10" class="text-center py-5 text-muted-greentech">Belum ada data peserta di kategori ini.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>

                    <?php elseif ($type === 'line_follower'): ?>
                        <table class="table table-greentech align-middle mb-0" id="dataTable">
                            <thead><tr>
                                <th class="ps-4" style="width:60px;">No</th><th>Nama Peserta</th><th>Sekolah</th><th>Sesi / Waktu</th>
                                <th>Waktu Tercepat</th><th>Jumlah Poin</th><th class="text-center" style="width:90px;">Simpan</th>
                                <th>Skor Akhir</th><th>Status</th><th class="pe-4 text-center" style="width:90px;">Peringkat</th>
                            </tr></thead>
                            <tbody>
                            <?php if (count($rows) > 0): ?>
                                <?php foreach ($rows as $index => $row): ?>
                                    <tr data-sesi="<?= htmlspecialchars($row['sesi_pertandingan'] ?? '', ENT_QUOTES) ?>">
                                        <td class="ps-4 row-number"><?= $index + 1 ?></td>
                                        <td><strong class="sesi-card-title"><?= htmlspecialchars($row['nama_peserta']) ?></strong></td>
                                        <td><?= htmlspecialchars($row['sekolah']) ?></td>
                                        <td><?= htmlspecialchars($row['sesi_pertandingan'] ?? '-') ?><input type="time" class="form-control form-control-sm inline-score-input mt-1" data-field="waktu_mulai" value="<?= htmlspecialchars($scheduleTimes[(int) $row['id']] ?? '', ENT_QUOTES) ?>" aria-label="Waktu mulai pertandingan"></td>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="waktu_tercepat" value="<?= htmlspecialchars((string)($row['waktu_tercepat'] ?? 0), ENT_QUOTES) ?>" min="0" step="0.01" data-id="<?= $row['id'] ?>"></td>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="jumlah_poin" value="<?= htmlspecialchars((string)($row['jumlah_poin'] ?? 0), ENT_QUOTES) ?>" min="0" step="0.01" data-id="<?= $row['id'] ?>"></td>
                                        <td class="text-center"><button type="button" class="btn btn-greentech-accent btn-sm btn-save-inline" data-action="update_line_follower" data-id="<?= $row['id'] ?>"><i class="fas fa-save"></i></button></td>
                                        <td><span class="badge badge-score inline-skor-akhir"><?= number_format((float)($row['skor_akhir'] ?? 0), 2) ?></span></td>
                                        <td><select class="form-select form-select-sm inline-score-input" data-field="assessment_status"><option value="draft" <?= ($assessmentStatuses[(int)$row['id']] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft</option><option value="completed" <?= ($assessmentStatuses[(int)$row['id']] ?? 'draft') === 'completed' ? 'selected' : '' ?>>Selesai</option></select></td>
                                        <td class="pe-4 text-center"><span class="badge badge-rank">-</span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr class="no-data"><td colspan="9" class="text-center py-5 text-muted-greentech">Belum ada data peserta di kategori ini.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>

                    <?php elseif ($type === 'innovative'): ?>
                        <table class="table table-greentech align-middle mb-0" id="dataTable">
                            <thead><tr>
                                <th class="ps-4" style="width:50px;">No</th><th>Nama Peserta</th><th>Sekolah</th><th>Sesi / Waktu</th>
                                <th>Wiring<br><small>20%</small></th><th>Inovatif<br><small>25%</small></th><th>Kec. Prog<br><small>15%</small></th>
                                <th>Ket. Prog<br><small>15%</small></th><th>Demo<br><small>25%</small></th>
                                <th class="text-center" style="width:90px;">Simpan</th><th>Skor Akhir</th><th>Status</th><th class="pe-4 text-center">Peringkat</th>
                            </tr></thead>
                            <tbody>
                            <?php if (count($rows) > 0): ?>
                                <?php foreach ($rows as $index => $row): ?>
                                    <tr data-sesi="<?= htmlspecialchars($row['sesi_pertandingan'] ?? '', ENT_QUOTES) ?>">
                                        <td class="ps-4 row-number"><?= $index + 1 ?></td>
                                        <td><strong class="sesi-card-title"><?= htmlspecialchars($row['nama_peserta']) ?></strong></td>
                                        <td><?= htmlspecialchars($row['sekolah']) ?></td>
                                        <td><?= htmlspecialchars($row['sesi_pertandingan'] ?? '-') ?><input type="time" class="form-control form-control-sm inline-score-input mt-1" data-field="waktu_mulai" value="<?= htmlspecialchars($scheduleTimes[(int) $row['id']] ?? '', ENT_QUOTES) ?>" aria-label="Waktu mulai pertandingan"></td>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="ketepatan_wiring" value="<?= $row['ketepatan_wiring'] ?? 0 ?>" min="0" max="100" step="0.01"></td>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="inovatif" value="<?= $row['inovatif'] ?? 0 ?>" min="0" max="100" step="0.01"></td>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="kecepatan_programming" value="<?= $row['kecepatan_programming'] ?? 0 ?>" min="0" max="100" step="0.01"></td>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="ketepatan_programming" value="<?= $row['ketepatan_programming'] ?? 0 ?>" min="0" max="100" step="0.01"></td>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="demo_presentasi" value="<?= $row['demo_presentasi'] ?? 0 ?>" min="0" max="100" step="0.01"></td>
                                        <td class="text-center"><button type="button" class="btn btn-greentech-accent btn-sm btn-save-inline" data-action="update_innovative" data-id="<?= $row['id'] ?>"><i class="fas fa-save"></i></button></td>
                                        <td><span class="badge badge-score inline-skor-akhir"><?= number_format((float)($row['skor_akhir'] ?? 0), 2) ?></span></td>
                                        <td><select class="form-select form-select-sm inline-score-input" data-field="assessment_status"><option value="draft" <?= ($assessmentStatuses[(int)$row['id']] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft</option><option value="completed" <?= ($assessmentStatuses[(int)$row['id']] ?? 'draft') === 'completed' ? 'selected' : '' ?>>Selesai</option></select></td>
                                        <td class="pe-4 text-center"><span class="badge badge-rank">-</span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr class="no-data"><td colspan="12" class="text-center py-5 text-muted-greentech">Belum ada data peserta di kategori ini.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>

                    <?php elseif ($type === 'creative' || $type === 'creative_sma'): ?>
                        <table class="table table-greentech align-middle mb-0" id="dataTable">
                            <thead><tr>
                                <th class="ps-4" style="width:50px;">No</th><th>Nama Peserta</th><th>Sekolah</th><th>Sesi / Waktu</th>
                                <?php if ($type === 'creative_sma'): ?><th>Tema</th><?php endif; ?>
                                <th>Orisinalitas<br><small>25%</small></th><th>Aplikatif<br><small>25%</small></th>
                                <th>Inovasi<br><small>20%</small></th><th>Presentasi<br><small>30%</small></th>
                                <th class="text-center" style="width:90px;">Simpan</th><th>Skor Akhir</th><th>Status</th><th class="pe-4 text-center">Peringkat</th>
                            </tr></thead>
                            <tbody>
                            <?php if (count($rows) > 0): ?>
                                <?php foreach ($rows as $index => $row): ?>
                                    <tr data-sesi="<?= htmlspecialchars($row['sesi_pertandingan'] ?? '', ENT_QUOTES) ?>">
                                        <td class="ps-4 row-number"><?= $index + 1 ?></td>
                                        <td><strong class="sesi-card-title"><?= htmlspecialchars($row['nama_peserta']) ?></strong></td>
                                        <td><?= htmlspecialchars($row['sekolah']) ?></td>
                                        <td><?= htmlspecialchars($row['sesi_pertandingan'] ?? '-') ?><input type="time" class="form-control form-control-sm inline-score-input mt-1" data-field="waktu_mulai" value="<?= htmlspecialchars($scheduleTimes[(int) $row['id']] ?? '', ENT_QUOTES) ?>" aria-label="Waktu mulai pertandingan"></td>
                                        <?php if ($type === 'creative_sma'): ?><td><?= htmlspecialchars($row['tema'] ?? '-') ?></td><?php endif; ?>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="orisinalitas" value="<?= $row['orisinalitas'] ?? 0 ?>" min="0" max="100" step="0.01"></td>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="aplikatif" value="<?= $row['aplikatif'] ?? 0 ?>" min="0" max="100" step="0.01"></td>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="inovasi" value="<?= $row['inovasi'] ?? 0 ?>" min="0" max="100" step="0.01"></td>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="presentasi" value="<?= $row['presentasi'] ?? 0 ?>" min="0" max="100" step="0.01"></td>
                                        <td class="text-center"><button type="button" class="btn btn-greentech-accent btn-sm btn-save-inline" data-action="update_creative" data-id="<?= $row['id'] ?>"><i class="fas fa-save"></i></button></td>
                                        <td><span class="badge badge-score inline-skor-akhir"><?= number_format((float)($row['skor_akhir'] ?? 0), 2) ?></span></td>
                                        <td><select class="form-select form-select-sm inline-score-input" data-field="assessment_status"><option value="draft" <?= ($assessmentStatuses[(int)$row['id']] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft</option><option value="completed" <?= ($assessmentStatuses[(int)$row['id']] ?? 'draft') === 'completed' ? 'selected' : '' ?>>Selesai</option></select></td>
                                        <td class="pe-4 text-center"><span class="badge badge-rank">-</span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr class="no-data"><td colspan="<?= $type === 'creative_sma' ? 12 : 11 ?>" class="text-center py-5 text-muted-greentech">Belum ada data peserta di kategori ini.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>

                    <?php elseif ($type === 'coding_scratch'): ?>
                        <table class="table table-greentech align-middle mb-0" id="dataTable">
                            <thead><tr>
                                <th class="ps-4" style="width:50px;">No</th><th>Nama Peserta</th><th>Sekolah</th><th>Sesi / Waktu</th>
                                <th>Kreativitas<br><small>20%</small></th><th>Materi<br><small>15%</small></th><th>Tema<br><small>15%</small></th>
                                <th>Project<br><small>35%</small></th><th>Presentasi<br><small>15%</small></th>
                                <th class="text-center" style="width:90px;">Simpan</th><th>Skor Akhir</th><th>Status</th><th class="pe-4 text-center">Peringkat</th>
                            </tr></thead>
                            <tbody>
                            <?php if (count($rows) > 0): ?>
                                <?php foreach ($rows as $index => $row): ?>
                                    <tr data-sesi="<?= htmlspecialchars($row['sesi_pertandingan'] ?? '', ENT_QUOTES) ?>">
                                        <td class="ps-4 row-number"><?= $index + 1 ?></td>
                                        <td><strong class="sesi-card-title"><?= htmlspecialchars($row['nama_peserta']) ?></strong></td>
                                        <td><?= htmlspecialchars($row['sekolah']) ?></td>
                                        <td><?= htmlspecialchars($row['sesi_pertandingan'] ?? '-') ?><input type="time" class="form-control form-control-sm inline-score-input mt-1" data-field="waktu_mulai" value="<?= htmlspecialchars($scheduleTimes[(int) $row['id']] ?? '', ENT_QUOTES) ?>" aria-label="Waktu mulai pertandingan"></td>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="kreativitas_inovasi" value="<?= $row['kreativitas_inovasi'] ?? 0 ?>" min="0" max="100" step="0.01"></td>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="penguasaan_materi" value="<?= $row['penguasaan_materi'] ?? 0 ?>" min="0" max="100" step="0.01"></td>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="kesesuaian_tema" value="<?= $row['kesesuaian_tema'] ?? 0 ?>" min="0" max="100" step="0.01"></td>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="pemahaman_project" value="<?= $row['pemahaman_project'] ?? 0 ?>" min="0" max="100" step="0.01"></td>
                                        <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="demonstrasi_presentasi" value="<?= $row['demonstrasi_presentasi'] ?? 0 ?>" min="0" max="100" step="0.01"></td>
                                        <td class="text-center"><button type="button" class="btn btn-greentech-accent btn-sm btn-save-inline" data-action="update_coding_scratch" data-id="<?= $row['id'] ?>"><i class="fas fa-save"></i></button></td>
                                        <td><span class="badge badge-score inline-skor-akhir"><?= number_format((float)($row['skor_akhir'] ?? 0), 2) ?></span></td>
                                        <td><select class="form-select form-select-sm inline-score-input" data-field="assessment_status"><option value="draft" <?= ($assessmentStatuses[(int)$row['id']] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft</option><option value="completed" <?= ($assessmentStatuses[(int)$row['id']] ?? 'draft') === 'completed' ? 'selected' : '' ?>>Selesai</option></select></td>
                                        <td class="pe-4 text-center"><span class="badge badge-rank">-</span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr class="no-data"><td colspan="12" class="text-center py-5 text-muted-greentech">Belum ada data peserta di kategori ini.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>

                    <?php elseif ($type === 'match'): ?>
                        <table class="table table-greentech align-middle mb-0" id="dataTable">
                            <thead><tr>
                                <th class="ps-4" style="width:60px;">Match</th>
                                <th>Peserta 1</th><th>Sekolah</th><th class="text-center">VS</th>
                                <th>Peserta 2</th><th>Sekolah</th><th>Sesi / Waktu</th><th>Skor</th><th>Hasil</th>
                                <th class="text-center" style="width:90px;">Simpan</th><th class="pe-4 text-center">Peringkat</th>
                            </tr></thead>
                            <tbody>
                            <?php if (count($rows) > 0): ?>
                                <?php
                                $nomorMatch = 1;
                                for ($i = 0; $i < count($rows); $i += 2):
                                    $peserta1 = $rows[$i];
                                    $peserta2 = $rows[$i + 1] ?? null;
                                ?>
                                    <tr data-sesi="<?= htmlspecialchars($peserta1['sesi_pertandingan'] ?? '', ENT_QUOTES) ?>">
                                        <td class="ps-4 row-number">#<?= $nomorMatch++ ?></td>
                                        <td><strong class="sesi-card-title"><?= htmlspecialchars($peserta1['nama_peserta']) ?></strong></td>
                                        <td><?= htmlspecialchars($peserta1['sekolah']) ?></td>
                                        <td class="text-center"><?php if ($peserta2): ?><span class="badge badge-vs">VS</span><?php else: ?><span class="badge bg-secondary">BYE</span><?php endif; ?></td>
                                        <td><?= $peserta2 ? '<strong class="sesi-card-title">' . htmlspecialchars($peserta2['nama_peserta']) . '</strong>' : '-' ?></td>
                                        <td><?= $peserta2 ? htmlspecialchars($peserta2['sekolah']) : '-' ?></td>
                                        <td>
                                            <?= htmlspecialchars($peserta1['sesi_pertandingan'] ?? '-') ?>
                                            <?php $scheduleId = $peserta2 ? min((int) $peserta1['id'], (int) $peserta2['id']) : (int) $peserta1['id']; ?>
                                            <input type="time" class="form-control form-control-sm inline-score-input mt-1"
                                                data-field="waktu_mulai" value="<?= htmlspecialchars($scheduleTimes[$scheduleId] ?? '', ENT_QUOTES) ?>"
                                                aria-label="Waktu mulai pertandingan">
                                        </td>
                                        <td>
                                            <?php if ($peserta2): ?>
                                                <div class="d-flex align-items-center gap-1">
                                                    <input type="number" min="0" step="1" class="form-control form-control-sm inline-score-input match-score-input" data-field="skor_peserta" value="<?= (int)($peserta1['skor_peserta'] ?? 0) ?>">
                                                    <span class="fw-bold">-</span>
                                                    <input type="number" min="0" step="1" class="form-control form-control-sm inline-score-input match-score-input" data-field="skor_lawan" value="<?= (int)($peserta1['skor_lawan'] ?? 0) ?>">
                                                </div>
                                            <?php else: ?>-<?php endif; ?>
                                        </td>
                                        <td class="match-result-cell">
                                            <?php if ($peserta2): ?>
                                                <?php
                                                    $skor1 = (int)($peserta1['skor_peserta'] ?? 0);
                                                    $skor2 = (int)($peserta1['skor_lawan'] ?? 0);

                                                    $statusAwal = trim((string)($peserta1['hasil_tanding'] ?? ''));

                                                    if ($statusAwal === '' || $statusAwal === 'Belum Bertanding' || ($skor1 === 0 && $skor2 === 0)) {
                                                        $hasilTampil = 'Belum Bertanding';
                                                        $hasilClass = 'not-started';
                                                    } elseif ($skor1 > $skor2) {
                                                        $hasilTampil = 'Menang';
                                                        $hasilClass = 'winner-p1';
                                                    } elseif ($skor2 > $skor1) {
                                                        $hasilTampil = 'Menang';
                                                        $hasilClass = 'winner-p2';
                                                    } else {
                                                        $hasilTampil = 'Seri';
                                                        $hasilClass = 'draw';
                                                    }
                                                ?>
                                                <span class="badge match-winner <?= $hasilClass ?>">
                                                    <?php if ($hasilClass === 'winner-p1' || $hasilClass === 'winner-p2'): ?>
                                                        <i class="fas fa-trophy me-1"></i>
                                                    <?php elseif ($hasilClass === 'not-started'): ?>
                                                        <i class="fas fa-clock me-1"></i>
                                                    <?php endif; ?>
                                                    <?= htmlspecialchars($hasilTampil) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">BYE</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($peserta2): ?>
                                                <button type="button" class="btn btn-greentech-accent btn-sm btn-save-inline"
                                                    data-action="update_match" data-id="<?= $peserta1['id'] ?>"
                                                    data-lawan-id="<?= $peserta2['id'] ?>"><i class="fas fa-save"></i></button>
                                            <?php endif; ?>
                                        </td>
                                        <td class="pe-4 text-center"><span class="badge badge-rank">-</span></td>
                                    </tr>
                                <?php endfor; ?>
                            <?php else: ?>
                                <tr class="no-data"><td colspan="11" class="text-center py-5 text-muted-greentech">Belum ada pertandingan di kategori ini.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <table class="table table-greentech align-middle mb-0" id="dataTable">
                            <thead>
                                <tr>
                                    <th class="ps-4" style="width:60px;">No</th>
                                    <th>Nama Peserta</th>
                                    <th>Sekolah</th>
                                    <th>Sesi Pertandingan</th>
                                    <th>Waktu Mulai</th>
                                    <th>Nilai Akhir</th>
                                    <th>Status</th>
                                    <th class="pe-4 text-center">Simpan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($rows) > 0): ?>
                                    <?php foreach ($rows as $index => $row): ?>
                                        <tr data-sesi="<?= htmlspecialchars($row['sesi_pertandingan'] ?? '', ENT_QUOTES) ?>">
                                            <td class="ps-4 row-number"><?= $index + 1 ?></td>
                                            <td><strong class="sesi-card-title"><?= htmlspecialchars($row['nama_peserta']) ?></strong></td>
                                            <td><?= htmlspecialchars($row['sekolah']) ?></td>
                                            <td><?= htmlspecialchars($row['sesi_pertandingan'] ?: 'Belum dijadwalkan') ?></td>
                                            <td><input type="time" class="form-control form-control-sm inline-score-input" data-field="waktu_mulai" value="<?= htmlspecialchars($scheduleTimes[(int) $row['id']] ?? '', ENT_QUOTES) ?>"></td>
                                            <td><input type="number" class="form-control form-control-sm inline-score-input" data-field="skor_akhir" value="<?= htmlspecialchars((string)($row['skor_akhir'] ?? 0), ENT_QUOTES) ?>" min="0" max="100" step="0.01"></td>
                                            <td><select class="form-select form-select-sm inline-score-input" data-field="assessment_status"><option value="draft" <?= ($assessmentStatuses[(int)$row['id']] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft</option><option value="completed" <?= ($assessmentStatuses[(int)$row['id']] ?? 'draft') === 'completed' ? 'selected' : '' ?>>Selesai</option></select></td>
                                            <td class="pe-4 text-center"><button type="button" class="btn btn-greentech-accent btn-sm btn-save-inline" data-action="update_generic_assessment" data-id="<?= $row['id'] ?>"><i class="fas fa-save"></i></button></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr class="no-data">
                                        <td colspan="5" class="text-center py-5 text-muted-greentech">Belum ada peserta pada kategori ini.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>

                </div>
            </div>
            <!-- PAGINATION FOOTER -->
            <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
                <div class="text-muted-greentech small" id="tableInfo">Memuat daftar peserta...</div>
                <nav>
                    <ul class="pagination pagination-sm mb-0" id="tablePagination">
                        <!-- Rendered via JS -->
                    </ul>
                </nav>
            </div>
        </div>

        <!-- MODALS (Fast Building, Line, Innovative, Creative, Coding, Match) -->
        <?php if ($type === 'fastbuilding'): ?>
            <div class="modal fade" id="modalFast" tabindex="-1">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content modal-greentech">
                        <form method="POST">
                            <div class="modal-header">
                                <h5 class="modal-title fw-bold">⚙️ Penilaian Fast Building</h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <input type="hidden" name="action" value="update_fastbuilding">
                                <input type="hidden" name="id" id="fast_id">

                                <div class="mb-3">
                                    <label class="form-label text-muted-greentech">Nama Peserta</label>
                                    <input type="text" id="fast_nama" class="form-control form-control-greentech" readonly>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Sesi Pertandingan</label>
                                    <input type="text" name="sesi_pertandingan" id="fast_sesi" class="form-control form-control-greentech">
                                </div>
                                <div class="row g-3 mb-2">
                                    <div class="col-md-6">
                                        <label class="form-label">Kecepatan (0-100)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="kecepatan" id="fast_kecepatan" class="form-control form-control-greentech" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Ketepatan (0-100)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="ketepatan" id="fast_ketepatan" class="form-control form-control-greentech" required>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-greentech" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-greentech-accent">Simpan Penilaian</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($type === 'line_follower'): ?>
            <div class="modal fade" id="modalLine" tabindex="-1">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content modal-greentech">
                        <form method="POST">
                            <div class="modal-header">
                                <h5 class="modal-title fw-bold">🏎️ Penilaian Line Follower</h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <input type="hidden" name="action" value="update_line_follower">
                                <input type="hidden" name="id" id="line_id">

                                <div class="mb-3">
                                    <label class="form-label text-muted-greentech">Nama Peserta</label>
                                    <input type="text" id="line_nama" class="form-control form-control-greentech" readonly>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Sesi Pertandingan</label>
                                    <input type="text" name="sesi_pertandingan" id="line_sesi" class="form-control form-control-greentech">
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Waktu Tercepat (Detik)</label>
                                        <input type="number" step="0.01" min="0" name="waktu_tercepat" id="line_waktu" class="form-control form-control-greentech">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Jumlah Poin</label>
                                        <input type="number" step="0.01" min="0" name="jumlah_poin" id="line_poin" class="form-control form-control-greentech">
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-greentech" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-greentech-accent">Simpan Penilaian</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($type === 'innovative'): ?>
            <div class="modal fade" id="modalInnovative" tabindex="-1">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content modal-greentech">
                        <form method="POST">
                            <div class="modal-header">
                                <h5 class="modal-title fw-bold">💡 Penilaian Innovative Challenge</h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <input type="hidden" name="action" value="update_innovative">
                                <input type="hidden" name="id" id="innovative_id">

                                <div class="mb-3">
                                    <label class="form-label text-muted-greentech">Nama Peserta</label>
                                    <input type="text" id="innovative_nama" class="form-control form-control-greentech" readonly>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Sesi Pertandingan</label>
                                    <input type="text" name="sesi_pertandingan" id="innovative_sesi" class="form-control form-control-greentech">
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Ketepatan Wiring (20%)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="ketepatan_wiring" id="innovative_wiring" class="form-control form-control-greentech">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Inovatif (25%)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="inovatif" id="innovative_inovatif" class="form-control form-control-greentech">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Kecepatan Programming (15%)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="kecepatan_programming" id="innovative_kecepatan_programming" class="form-control form-control-greentech">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Ketepatan Programming (15%)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="ketepatan_programming" id="innovative_ketepatan_programming" class="form-control form-control-greentech">
                                    </div>
                                    <div class="col-md-12">
                                        <label class="form-label">Demo Robot / Presentasi (25%)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="demo_presentasi" id="innovative_demo" class="form-control form-control-greentech">
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-greentech" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-greentech-accent">Simpan Penilaian</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($type === 'creative' || $type === 'creative_sma'): ?>
            <div class="modal fade" id="modalCreative" tabindex="-1">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content modal-greentech">
                        <form method="POST">
                            <div class="modal-header">
                                <h5 class="modal-title fw-bold">🎨 Penilaian Creative Innovation</h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <input type="hidden" name="action" value="update_creative">
                                <input type="hidden" name="id" id="creative_id">

                                <div class="mb-3">
                                    <label class="form-label text-muted-greentech">Nama Peserta</label>
                                    <input type="text" id="creative_nama" class="form-control form-control-greentech" readonly>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Sesi Pertandingan</label>
                                    <input type="text" name="sesi_pertandingan" id="creative_sesi" class="form-control form-control-greentech">
                                </div>

                                <?php if ($type === 'creative_sma'): ?>
                                    <div class="mb-3">
                                        <label class="form-label">Tema Project</label>
                                        <input type="text" name="tema" id="creative_tema" class="form-control form-control-greentech">
                                    </div>
                                <?php endif; ?>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Orisinalitas (25%)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="orisinalitas" id="creative_orisinalitas" class="form-control form-control-greentech">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Aplikatif (25%)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="aplikatif" id="creative_aplikatif" class="form-control form-control-greentech">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Inovasi (20%)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="inovasi" id="creative_inovasi" class="form-control form-control-greentech">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Presentasi (30%)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="presentasi" id="creative_presentasi" class="form-control form-control-greentech">
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-greentech" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-greentech-accent">Simpan Penilaian</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($type === 'coding_scratch'): ?>
            <div class="modal fade" id="modalCoding" tabindex="-1">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content modal-greentech">
                        <form method="POST">
                            <div class="modal-header">
                                <h5 class="modal-title fw-bold">💻 Penilaian Coding Scratch SD</h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <input type="hidden" name="action" value="update_coding_scratch">
                                <input type="hidden" name="id" id="coding_id">

                                <div class="mb-3">
                                    <label class="form-label text-muted-greentech">Nama Peserta</label>
                                    <input type="text" id="coding_nama" class="form-control form-control-greentech" readonly>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Sesi Pertandingan</label>
                                    <input type="text" name="sesi_pertandingan" id="coding_sesi" class="form-control form-control-greentech">
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Kreativitas & Inovasi (20%)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="kreativitas_inovasi" id="coding_kreativitas" class="form-control form-control-greentech">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Penguasaan Materi (15%)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="penguasaan_materi" id="coding_penguasaan" class="form-control form-control-greentech">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Kesesuaian Tema (15%)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="kesesuaian_tema" id="coding_tema" class="form-control form-control-greentech">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Pemahaman Project (35%)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="pemahaman_project" id="coding_pemahaman" class="form-control form-control-greentech">
                                    </div>
                                    <div class="col-md-12">
                                        <label class="form-label">Demonstrasi / Presentasi (15%)</label>
                                        <input type="number" step="0.01" min="0" max="100" name="demonstrasi_presentasi" id="coding_demonstrasi" class="form-control form-control-greentech">
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-greentech" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-greentech-accent">Simpan Penilaian</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($type === 'match'): ?>
            <div class="modal fade" id="modalMatch" tabindex="-1">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content modal-greentech">
                        <form method="POST">
                            <div class="modal-header">
                                <h5 class="modal-title fw-bold">🥊 Edit Hasil Pertandingan</h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <input type="hidden" name="action" value="update_match">
                                <input type="hidden" name="id" id="match_id">
                                <input type="hidden" name="lawan_id" id="match_lawan_id">

                                <div class="row align-items-center mb-3">
                                    <div class="col-md-5">
                                        <label class="form-label text-muted-greentech">Peserta 1</label>
                                        <input type="text" id="match_peserta1" class="form-control form-control-greentech" readonly>
                                    </div>
                                    <div class="col-md-2 text-center pt-3">
                                        <span class="badge badge-vs fs-5">VS</span>
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label text-muted-greentech">Peserta 2</label>
                                        <input type="text" id="match_peserta2" class="form-control form-control-greentech" readonly>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Sesi Pertandingan</label>
                                    <input type="text" name="sesi_pertandingan" id="match_sesi" class="form-control form-control-greentech">
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Skor Peserta 1</label>
                                        <input type="number" min="0" name="skor_peserta" id="match_skor1" class="form-control form-control-greentech">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Skor Peserta 2</label>
                                        <input type="number" min="0" name="skor_lawan" id="match_skor2" class="form-control form-control-greentech">
                                    </div>
                                </div>

                                <div class="mt-3">
                                    <label class="form-label">Hasil Pertandingan</label>
                                    <select name="hasil_tanding" id="match_hasil" class="form-select form-select-greentech">
                                        <option value="">Belum Bertanding</option>
                                        <option value="Peserta 1 Menang">Peserta 1 Menang</option>
                                        <option value="Peserta 2 Menang">Peserta 2 Menang</option>
                                        <option value="Seri">Seri</option>
                                    </select>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-greentech" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-greentech-accent">Simpan Hasil</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    <?php endif; ?>

</div>

<!-- ======================================================
     MODAL IMPORT EXCEL
======================================================= -->
<?php if ($kategori !== ''): ?>
    <!-- ======================================================
         MODAL ACAK & JADWALKAN SESI OTOMATIS
    ======================================================= -->
    <div class="modal fade" id="modalAutoSchedule" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content modal-greentech">
                <form method="POST">
                    <input type="hidden" name="action" value="auto_randomize_schedule">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold">
                            <i class="fas fa-shuffle me-2"></i>Acak &amp; Jadwalkan Sesi Otomatis
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted-greentech mb-3">
                            Sistem akan <strong>mengacak urutan peserta</strong> pada kategori
                            <strong><?= htmlspecialchars($judulKategori) ?></strong>, membagi ke dalam sesi secara otomatis,
                            dan menentukan waktu perlombaan untuk masing-masing peserta/pertandingan.
                        </p>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Jam Mulai Perlombaan</label>
                                <input type="time" name="start_time" class="form-control form-control-greentech" value="<?= htmlspecialchars($scheduleConfig['start_time'], ENT_QUOTES) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Durasi per Slot (Menit)</label>
                                <input type="number" min="1" max="240" name="slot_duration_minutes" class="form-control form-control-greentech" value="<?= (int) $scheduleConfig['slot_duration_minutes'] ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Jeda Antar Slot (Menit)</label>
                                <input type="number" min="0" max="120" name="break_minutes" class="form-control form-control-greentech" value="<?= (int) $scheduleConfig['break_minutes'] ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><?= $type === 'match' ? 'Peserta per Sesi (1v1)' : 'Maks. Peserta per Sesi' ?></label>
                                <?php if ($type === 'match'): ?>
                                    <input type="number" class="form-control form-control-greentech" value="2" readonly>
                                    <input type="hidden" name="max_per_session" value="2">
                                <?php else: ?>
                                    <input type="number" min="1" max="100" name="max_per_session" class="form-control form-control-greentech" value="<?= (int) $scheduleConfig['max_per_session'] ?>" required>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-greentech" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-greentech-accent">
                            <i class="fas fa-shuffle me-1"></i> Acak &amp; Buat Jadwal Otomatis
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalImportExcel" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content modal-greentech">
                <form action="import_excel.php?kategori=<?= urlencode($kategori) ?>" method="POST" enctype="multipart/form-data">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold"><i class="fas fa-file-import me-2"></i>Import Data Sesi & Nilai</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted-greentech small mb-3">
                            Upload file Excel (.xlsx / .xls) untuk memperbarui data sesi & nilai kategori <strong><?= htmlspecialchars($judulKategori) ?></strong>.
                        </p>
                        <div class="mb-3">
                            <label class="form-label">Pilih File Excel</label>
                            <input type="file" name="excel_file" class="form-control form-control-greentech" accept=".xlsx, .xls" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-greentech" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-greentech-primary"><i class="fas fa-upload me-1"></i> Upload & Import</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>
<style>
    /* =========================================================
   SESSION ACTION TOOLBAR
   ========================================================= */


/* =========================================================
   ACTION BUTTONS
   ========================================================= */

.action-buttons-group {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 8px;
}

.action-buttons-group .btn {
    min-height: 40px;
    padding: 8px 14px;

    border-radius: 10px;

    font-size: 12px;
    font-weight: 700;

    display: inline-flex;
    align-items: center;
    justify-content: center;

    white-space: nowrap;

    transition: all .2s ease;
}


/* IMPORT */

.btn-src-import {
    color: #fff;
    border: none;

    background: linear-gradient(
        135deg,
        var(--src-blue2),
        var(--src-blue)
    );

    box-shadow:
        0 5px 14px rgba(11,79,138,.16);
}

.btn-src-import:hover {
    color: #fff;

    transform: translateY(-2px);

    box-shadow:
        0 8px 20px rgba(11,79,138,.25);
}


/* EXCEL */

.btn-src-excel {
    color: #16875b;
    background: #fff;

    border: 1px solid rgba(22,163,106,.30);
}

.btn-src-excel:hover {
    color: #fff;

    background: var(--src-green);

    border-color: var(--src-green);

    transform: translateY(-2px);

    box-shadow:
        0 7px 18px rgba(22,163,106,.20);
}


/* PDF */

.btn-src-pdf {
    color: #c94b4b;
    background: #fff;

    border: 1px solid rgba(201,75,75,.28);
}

.btn-src-pdf:hover {
    color: #fff;

    background: #c94b4b;

    border-color: #c94b4b;

    transform: translateY(-2px);

    box-shadow:
        0 7px 18px rgba(201,75,75,.20);
}


/* =========================================================
   MOBILE
   ========================================================= */

@media (max-width: 991.98px) {

    .session-toolbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .action-buttons-group {
        width: 100%;
        justify-content: flex-start;
    }

}


@media (max-width: 576px) {

    .action-buttons-group {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        width: 100%;
    }

    .action-buttons-group .btn {
        width: 100%;
        min-width: 0;
        white-space: normal;
    }

}
</style>
<!-- ============================================================
     JAVASCRIPT ALL MODALS, SEARCH & PAGINATION
============================================================= -->
<script>
    document.addEventListener('DOMContentLoaded', function () {

        // --- CLIENT-SIDE SEARCH & PAGINATION ---
        const searchInput = document.getElementById('tableSearch');
        const table = document.getElementById('dataTable');
        
        if (table) {
            const tbody = table.querySelector('tbody');
            const rows = Array.from(tbody.querySelectorAll('tr:not(.no-data)'));
            const paginationEl = document.getElementById('tablePagination');
            const infoEl = document.getElementById('tableInfo');
            
            let currentPage = 1;
            const rowsPerPage = 10;
            let filteredRows = [...rows];

            function renderTable() {
                rows.forEach(r => r.style.display = 'none');

                const totalRows = filteredRows.length;
                const totalPages = Math.ceil(totalRows / rowsPerPage) || 1;
                paginationEl.closest('nav').hidden = totalPages <= 1;

                if (currentPage > totalPages) currentPage = totalPages;
                if (currentPage < 1) currentPage = 1;

                const start = (currentPage - 1) * rowsPerPage;
                const end = start + rowsPerPage;
                const currentRows = filteredRows.slice(start, end);

                currentRows.forEach(r => r.style.display = '');

                if (totalRows === 0) {
                    infoEl.textContent = 'Menampilkan 0 peserta';
                } else {
                    infoEl.textContent = `Menampilkan ${start + 1} sampai ${Math.min(end, totalRows)} dari ${totalRows} peserta`;
                }

                let paginationHtml = '';
                paginationHtml += `<li class="page-item ${currentPage === 1 ? 'disabled' : ''}">
                    <a class="page-link" href="#" data-page="${currentPage - 1}">Sebelumnya</a>
                </li>`;

                for (let i = 1; i <= totalPages; i++) {
                    if (i === 1 || i === totalPages || (i >= currentPage - 1 && i <= currentPage + 1)) {
                        paginationHtml += `<li class="page-item ${i === currentPage ? 'active' : ''}">
                            <a class="page-link" href="#" data-page="${i}">${i}</a>
                        </li>`;
                    } else if (i === currentPage - 2 || i === currentPage + 2) {
                        paginationHtml += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
                    }
                }

                paginationHtml += `<li class="page-item ${currentPage === totalPages || totalPages === 0 ? 'disabled' : ''}">
                    <a class="page-link" href="#" data-page="${currentPage + 1}">Berikutnya</a>
                </li>`;

                paginationEl.innerHTML = paginationHtml;

                paginationEl.querySelectorAll('a.page-link').forEach(link => {
                    link.addEventListener('click', function(e) {
                        e.preventDefault();
                        const p = parseInt(this.dataset.page);
                        if (!isNaN(p)) {
                            currentPage = p;
                            renderTable();
                        }
                    });
                });
            }

            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    const query = this.value.toLowerCase().trim();
                    filteredRows = rows.filter(row => {
                        const text = row.textContent.toLowerCase();
                        return text.includes(query);
                    });
                    currentPage = 1;
                    renderTable();
                });
            }

            renderTable();
        }

        // --- INLINE SAVE & PERINGKAT SEMUA KATEGORI ---
        function updateMatchWinnerDisplay(row) {
            const action = row.querySelector('.btn-save-inline')?.dataset.action || '';
            if (action !== 'update_match') return;

            const scoreInputs = row.querySelectorAll('.match-score-input');
            const resultCell = row.querySelector('.match-result-cell');
            if (scoreInputs.length < 2 || !resultCell) return;

            const score1 = parseInt(scoreInputs[0].value, 10);
            const score2 = parseInt(scoreInputs[1].value, 10);

            // 0-0 dianggap belum bertanding.
            if (Number.isNaN(score1) || Number.isNaN(score2) || (score1 === 0 && score2 === 0)) {
                resultCell.innerHTML =
                    '<span class="badge match-result-status not-started">' +
                    '<i class="fas fa-clock me-1"></i>Belum Bertanding</span>';
                return;
            }

            const nameCells = row.querySelectorAll('.sesi-card-title');
            const name1 = nameCells[0]?.textContent.trim() || 'Peserta 1';
            const name2 = nameCells[1]?.textContent.trim() || 'Peserta 2';

            let label = 'Seri';
            let cssClass = 'draw';

            if (score1 > score2) {
                label = 'Menang';
                cssClass = 'winner-p1';
            } else if (score2 > score1) {
                label = 'Menang';
                cssClass = 'winner-p2';
            }

            resultCell.innerHTML =
                '<span class="badge match-result-status ' + cssClass + '">' +
                (cssClass !== 'draw' ? '<i class="fas fa-trophy me-1"></i>' : '') +
                escapeHtml(label) + '</span>';
        }

        function escapeHtml(value) {
            return String(value).replace(/[&<>"']/g, function(ch) {
                return {
                    '&':'&amp;',
                    '<':'&lt;',
                    '>':'&gt;',
                    '"':'&quot;',
                    "'":'&#039;'
                }[ch];
            });
        }

        function getRowScore(row) {
            const action = row.querySelector('.btn-save-inline')?.dataset.action || '';
            const v = (field) => parseFloat(row.querySelector('[data-field="' + field + '"]')?.value || 0) || 0;

            if (action === 'update_fastbuilding') {
                return (v('kecepatan') + v('ketepatan')) / 2;
            }
            if (action === 'update_line_follower') {
                return v('jumlah_poin');
            }
            if (action === 'update_innovative') {
                return (v('ketepatan_wiring') * .20) +
                       (v('inovatif') * .25) +
                       (v('kecepatan_programming') * .15) +
                       (v('ketepatan_programming') * .15) +
                       (v('demo_presentasi') * .25);
            }
            if (action === 'update_creative') {
                return (v('orisinalitas') * .25) +
                       (v('aplikatif') * .25) +
                       (v('inovasi') * .20) +
                       (v('presentasi') * .30);
            }
            if (action === 'update_coding_scratch') {
                return (v('kreativitas_inovasi') * .20) +
                       (v('penguasaan_materi') * .15) +
                       (v('kesesuaian_tema') * .15) +
                       (v('pemahaman_project') * .35) +
                       (v('demonstrasi_presentasi') * .15);
            }
            if (action === 'update_match') {
                return v('skor_peserta');
            }
            if (action === 'update_generic_assessment') {
                return v('skor_akhir');
            }
            return 0;
        }

        function updateAllRankings() {
            const table = document.getElementById('dataTable');
            if (!table) return;

            const tbody = table.querySelector('tbody');
            const rows = Array.from(tbody.querySelectorAll('tr'))
                .filter(row => row.querySelector('.badge-rank'));

            rows.sort((a, b) => getRowScore(b) - getRowScore(a));

            rows.forEach((row, index) => {
                tbody.appendChild(row);
                const rank = row.querySelector('.badge-rank');
                if (rank) {
                    const position = index + 1;
                    rank.textContent = position;
                    rank.classList.remove('rank-1','rank-2','rank-3');
                    if (position === 1) rank.classList.add('rank-1');
                    else if (position === 2) rank.classList.add('rank-2');
                    else if (position === 3) rank.classList.add('rank-3');
                }

                const number = row.querySelector('.row-number');
                if (number) number.textContent = index + 1;
            });
        }

        function collectSaveData(row, action) {
            const formData = new FormData();
            formData.append('action', action);

            const button = row.querySelector('.btn-save-inline');
            formData.append('id', button?.dataset.id || '');

            if (row.dataset.sesi !== undefined) {
                formData.append('sesi_pertandingan', row.dataset.sesi);
            }

            const fields = row.querySelectorAll('[data-field]');
            fields.forEach(function(input) {
                // Hasil pertandingan ditentukan otomatis dari skor untuk Match.
                if (action !== 'update_match' || input.dataset.field !== 'hasil_tanding') {
                    formData.append(input.dataset.field, input.value);
                }
            });

            if (action === 'update_match') {
                formData.append('lawan_id', button?.dataset.lawanId || '');
            }
            return formData;
        }

        document.querySelectorAll('.btn-save-inline').forEach(function(button) {
            button.addEventListener('click', function() {
                const row = button.closest('tr');
                const action = button.dataset.action;

                // Validasi semua nilai numerik.
                const numericInputs = row.querySelectorAll('input[type="number"]');
                for (const input of numericInputs) {
                    const value = parseFloat(input.value);
                    if (Number.isNaN(value) || value < 0 || (input.max && value > parseFloat(input.max))) {
                        alert('Periksa kembali nilai yang diinput.');
                        input.focus();
                        return;
                    }
                }

                const score = getRowScore(row);
                const badge = row.querySelector('.inline-skor-akhir');
                if (badge) badge.textContent = score.toFixed(2);

                button.classList.add('is-saving');
                button.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

                fetch(window.location.href.split('#')[0], {
                    method: 'POST',
                    body: collectSaveData(row, action),
                    credentials: 'same-origin'
                })
                .then(function(response) {
                    if (!response.ok) throw new Error('Gagal menyimpan');
                    button.classList.remove('is-saving');
                    button.classList.add('is-saved');
                    button.innerHTML = '<i class="fas fa-check"></i>';

                    // Hasil pemenang selalu ditentukan dari skor tertinggi.
                    if (action === 'update_match') {
                        updateMatchWinnerDisplay(row);
                    }

                    updateAllRankings();

                    setTimeout(function() {
                        button.classList.remove('is-saved');
                        button.innerHTML = '<i class="fas fa-save"></i>';
                    }, 900);
                })
                .catch(function() {
                    button.classList.remove('is-saving');
                    button.innerHTML = '<i class="fas fa-exclamation-triangle"></i>';
                    setTimeout(function() {
                        button.innerHTML = '<i class="fas fa-save"></i>';
                    }, 1200);
                });
            });
        });

        // Enter = Simpan untuk seluruh kategori.
        document.querySelectorAll('[data-field]').forEach(function(input) {
            input.addEventListener('keydown', function(event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    const row = input.closest('tr');
                    const save = row.querySelector('.btn-save-inline');
                    if (save) save.click();
                }
            });
        });

        // Hitung/peringkat hanya setelah tombol simpan, lalu tampilkan ranking awal.
        updateAllRankings();

        // --- MODAL POPULATE SCRIPTS ---
        document.querySelectorAll('.btn-edit-fast').forEach(function(button) {
            button.addEventListener('click', function() {
                document.getElementById('fast_id').value = this.dataset.id;
                document.getElementById('fast_nama').value = this.dataset.nama;
                document.getElementById('fast_sesi').value = this.dataset.sesi;
                document.getElementById('fast_kecepatan').value = this.dataset.kecepatan;
                document.getElementById('fast_ketepatan').value = this.dataset.ketepatan;
            });
        });

        document.querySelectorAll('.btn-edit-line').forEach(function(button) {
            button.addEventListener('click', function() {
                document.getElementById('line_id').value = this.dataset.id;
                document.getElementById('line_nama').value = this.dataset.nama;
                document.getElementById('line_sesi').value = this.dataset.sesi;
                document.getElementById('line_waktu').value = this.dataset.waktu;
                document.getElementById('line_poin').value = this.dataset.poin;
            });
        });

        document.querySelectorAll('.btn-edit-innovative').forEach(function(button) {
            button.addEventListener('click', function() {
                document.getElementById('innovative_id').value = this.dataset.id;
                document.getElementById('innovative_nama').value = this.dataset.nama;
                document.getElementById('innovative_sesi').value = this.dataset.sesi;
                document.getElementById('innovative_wiring').value = this.dataset.wiring;
                document.getElementById('innovative_inovatif').value = this.dataset.inovatif;
                document.getElementById('innovative_kecepatan_programming').value = this.dataset.kecepatanProgramming;
                document.getElementById('innovative_ketepatan_programming').value = this.dataset.ketepatanProgramming;
                document.getElementById('innovative_demo').value = this.dataset.demo;
            });
        });

        document.querySelectorAll('.btn-edit-creative').forEach(function(button) {
            button.addEventListener('click', function() {
                document.getElementById('creative_id').value = this.dataset.id;
                document.getElementById('creative_nama').value = this.dataset.nama;
                document.getElementById('creative_sesi').value = this.dataset.sesi;

                const tema = document.getElementById('creative_tema');
                if (tema) {
                    tema.value = this.dataset.tema;
                }

                document.getElementById('creative_orisinalitas').value = this.dataset.orisinalitas;
                document.getElementById('creative_aplikatif').value = this.dataset.aplikatif;
                document.getElementById('creative_inovasi').value = this.dataset.inovasi;
                document.getElementById('creative_presentasi').value = this.dataset.presentasi;
            });
        });

        document.querySelectorAll('.btn-edit-coding').forEach(function(button) {
            button.addEventListener('click', function() {
                document.getElementById('coding_id').value = this.dataset.id;
                document.getElementById('coding_nama').value = this.dataset.nama;
                document.getElementById('coding_sesi').value = this.dataset.sesi;
                document.getElementById('coding_kreativitas').value = this.dataset.kreativitas;
                document.getElementById('coding_penguasaan').value = this.dataset.penguasaan;
                document.getElementById('coding_tema').value = this.dataset.tema;
                document.getElementById('coding_pemahaman').value = this.dataset.pemahaman;
                document.getElementById('coding_demonstrasi').value = this.dataset.demonstrasi;
            });
        });

        document.querySelectorAll('.btn-edit-match').forEach(function(button) {
            button.addEventListener('click', function() {
                document.getElementById('match_id').value = this.dataset.id;
                document.getElementById('match_lawan_id').value = this.dataset.lawanId;
                document.getElementById('match_peserta1').value = this.dataset.peserta1;
                document.getElementById('match_peserta2').value = this.dataset.peserta2;
                document.getElementById('match_sesi').value = this.dataset.sesi;
                document.getElementById('match_skor1').value = this.dataset.skor1;
                document.getElementById('match_skor2').value = this.dataset.skor2;
                document.getElementById('match_hasil').value = this.dataset.hasil;
            });
        });

        <?php if (!$canScore): ?>
        document.querySelectorAll('.inline-score-input:not([data-field="waktu_mulai"])').forEach(function(el) {
            el.setAttribute('disabled', 'disabled');
        });
        document.querySelectorAll('.btn-save-inline, .btn-edit-match').forEach(function(btn) {
            btn.classList.add('d-none');
        });
        <?php endif; ?>

    });
</script>

<?php include "../includes/footer.php"; ?>