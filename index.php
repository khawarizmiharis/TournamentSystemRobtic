<?php
require __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/match_schedule.php";

startDueScheduledBracketMatches($conn);

function getPublicMatchState(string $status): string
{
    $status = trim($status);
    if (in_array($status, ["Selesai", "Menang", "Kalah", "Seri", "Peserta 1 Menang", "Peserta 2 Menang"], true)) {
        return "finished";
    }

    if ($status === "Berlangsung" || $status === "Live") {
        return "live";
    }

    return "waiting";
}

function appendPublicMatchRows(mysqli_result $result, array &$matches, string $source): void
{
    while ($row = $result->fetch_assoc()) {
        $score1 = (int) ($row["score1"] ?? 0);
        $score2 = (int) ($row["score2"] ?? 0);
        $status = (string) ($row["status"] ?? "");
        $team1  = trim((string) ($row["team1"] ?? ""));
        $team2  = trim((string) ($row["team2"] ?? ""));

        if ($team1 === "" || $team2 === "") {
            continue;
        }

        $matches[] = [
            "id" => (int) ($row["id"] ?? $row["match_number"] ?? 0),
            "category" => (string) $row["category"],
            "stage" => (string) ($row["stage"] ?? ""),
            "matchNumber" => (string) ($row["match_number"] ?? ""),
            "team1" => $team1,
            "team2" => $team2,
            "score1" => $score1,
            "score2" => $score2,
            "status" => $status,
            "state" => getPublicMatchState($status),
            "source" => $source,
            "startTime" => (string) ($row["start_time"] ?? ""),
            "updatedAt" => (string) ($row["updated_at"] ?? "")
        ];
    }
}

function getPublicMatchScores(mysqli $conn): array
{
    $matches = [];

    $sessionCategories = [
        "sumo_1kg" => "Sumo 1 Kg",
        "sumo_basic" => "Sumo Basic",
        "robot_soccer_junior" => "Robot Soccer Junior",
        "robot_soccer_open_senior" => "Robot Soccer Open Senior"
    ];

    foreach ($sessionCategories as $table => $category) {
        $stmt = $conn->prepare("
            SELECT
                p.id AS id,
                ? AS category,
                COALESCE(NULLIF(p.sesi_pertandingan, ''), 'Sesi Pertandingan') AS stage,
                p.id AS match_number,
                TIME_FORMAT(mt.waktu_mulai, '%H:%i') AS start_time,
                p.nama_peserta AS team1,
                o.nama_peserta AS team2,
                p.skor_peserta AS score1,
                p.skor_lawan AS score2,
                p.hasil_tanding AS status,
                p.updated_at AS updated_at
            FROM `{$table}` p
            INNER JOIN `{$table}` o ON o.id = p.lawan_id
            LEFT JOIN match_schedule_times mt
                ON mt.source = 'session' AND mt.category_key = ? AND mt.match_id = LEAST(p.id, o.id)
            WHERE p.lawan_id IS NOT NULL
              AND p.id <> p.lawan_id
              AND (o.lawan_id IS NULL OR o.lawan_id <> p.id OR p.id < o.id)
        ");
        $stmt->bind_param("ss", $category, $table);
        $stmt->execute();
        appendPublicMatchRows($stmt->get_result(), $matches, "Sesi");
        $stmt->close();
    }

    $groupCategories = [];
    $knockoutCategories = [];
    $catRes = $conn->query("SELECT nama, slug, bracket_mode, participant_table, bracket_key FROM categories WHERE use_bracket = 1 ORDER BY id ASC");
    if ($catRes) {
        while ($cRow = $catRes->fetch_assoc()) {
            $cTable = !empty($cRow["participant_table"])
                ? $cRow["participant_table"]
                : preg_replace("/[^a-z0-9_]/", "_", strtolower((string) $cRow["slug"]));
            if (!preg_match("/^[a-zA-Z0-9_]+$/", $cTable)) {
                continue;
            }
            $tblCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($cTable) . "'");
            if (!$tblCheck || $tblCheck->num_rows === 0) {
                continue;
            }
            $cMode = $cRow["bracket_mode"] ?? "knockout";
            $cKey  = !empty($cRow["bracket_key"]) ? $cRow["bracket_key"] : $cRow["nama"];
            $cName = $cRow["nama"];

            if ($cMode === "group" || $cMode === "group_knockout") {
                $groupCategories[$cTable] = [$cName, $cKey];
            }
            if ($cMode === "knockout" || $cMode === "group_knockout" || $cMode === "group") {
                // Tetap cek knockout_matches jika pernah digenerate
                $knockoutCategories[$cTable] = [$cName, $cKey];
            }
        }
    }

    if (empty($groupCategories)) {
        $groupCategories = [
            "sumo_1kg" => ["Sumo 1 Kg", "Sumo 1 Kg"],
            "sumo_basic" => ["Sumo Basic", "Sumo Basic"]
        ];
    }

    foreach ($groupCategories as $table => [$category, $databaseCategory]) {
        $stmt = $conn->prepare("
            SELECT
                gm.id AS id,
                ? AS category,
                CONCAT('Grup ', COALESCE(gm.group_name, '-')) AS stage,
                gm.id AS match_number,
                TIME_FORMAT(smt.waktu_mulai, '%H:%i') AS start_time,
                t1.nama_peserta AS team1,
                t2.nama_peserta AS team2,
                gm.score1,
                gm.score2,
                gm.status,
                gm.updated_at AS updated_at
            FROM group_matches gm
            LEFT JOIN match_schedule_times smt
                ON smt.source = 'group' AND smt.category_key = gm.kategori AND smt.match_id = gm.id
            INNER JOIN `{$table}` t1 ON t1.id = gm.team1_id
            INNER JOIN `{$table}` t2 ON t2.id = gm.team2_id
            WHERE gm.kategori = ?
        ");
        $stmt->bind_param("ss", $category, $databaseCategory);
        $stmt->execute();
        appendPublicMatchRows($stmt->get_result(), $matches, "Bagan Grup");
        $stmt->close();
    }

    if (empty($knockoutCategories)) {
        $knockoutCategories = [
            "sumo_1kg" => ["Sumo 1 Kg", "Sumo 1 Kg"],
            "sumo_basic" => ["Sumo Basic", "Sumo Basic"],
            "robot_soccer_junior" => ["Robot Soccer Junior", "Robot Soccer Junior"],
            "robot_soccer_open_senior" => ["Robot Soccer Open Senior", "Robot Soccer Senior"]
        ];
    }

    foreach ($knockoutCategories as $table => [$category, $databaseCategory]) {
        $stmt = $conn->prepare("
            SELECT
                km.id AS id,
                ? AS category,
                COALESCE(
                    NULLIF(km.babak, ''),
                    NULLIF(km.stage, ''),
                    CONCAT('Babak ', COALESCE(km.round_no, 1))
                ) AS stage,
                COALESCE(km.match_no, km.id) AS match_number,
                TIME_FORMAT(smt.waktu_mulai, '%H:%i') AS start_time,
                t1.nama_peserta AS team1,
                t2.nama_peserta AS team2,
                km.score1,
                km.score2,
                km.status,
                km.updated_at AS updated_at
            FROM knockout_matches km
            LEFT JOIN match_schedule_times smt
                ON smt.source = 'knockout' AND smt.category_key = km.kategori AND smt.match_id = km.id
            INNER JOIN `{$table}` t1 ON t1.id = km.team1_id
            INNER JOIN `{$table}` t2 ON t2.id = km.team2_id
            WHERE km.kategori = ?
        ");
        $stmt->bind_param("ss", $category, $databaseCategory);
        $stmt->execute();
        appendPublicMatchRows($stmt->get_result(), $matches, "Bagan Knockout");
        $stmt->close();
    }

    usort($matches, static function (array $a, array $b): int {
        $stateOrder = ["live" => 1, "finished" => 2, "waiting" => 3];
        $aOrder = $stateOrder[$a["state"]] ?? 4;
        $bOrder = $stateOrder[$b["state"]] ?? 4;

        if ($aOrder !== $bOrder) {
            return $aOrder <=> $bOrder;
        }

        $updatedComparison = strcmp($b["updatedAt"], $a["updatedAt"]);
        if ($updatedComparison !== 0) {
            return $updatedComparison;
        }

        $matchNumberComparison = (int) $b["matchNumber"] <=> (int) $a["matchNumber"];
        if ($matchNumberComparison !== 0) {
            return $matchNumberComparison;
        }

        return strcmp($a["source"], $b["source"]);
    });

    return $matches;
}

function getPublicSessionScores(mysqli $conn): array
{
    $nonMatchCategories = [
        "fast_building_sd" => "Fast Building SD",
        "fast_building_tk" => "Fast Building TK",
        "line_follower" => "Line Follower",
        "innovative_challenge" => "Innovative Challenge",
        "creative_innovation_sd" => "Creative Innovation SD",
        "creative_innovation_smp" => "Creative Innovation SMP",
        "creative_innovation_sma" => "Creative Innovation SMA",
        "coding_scratch_sd" => "Coding Scratch SD"
    ];

    $sessionScores = [];
    foreach ($nonMatchCategories as $table => $catName) {
        $query = $conn->query("
            SELECT 
                id,
                nama_peserta,
                sekolah,
                COALESCE(NULLIF(sesi_pertandingan, ''), 'Sesi 1') AS stage,
                skor_akhir,
                updated_at
            FROM `{$table}`
            ORDER BY skor_akhir DESC, updated_at DESC
        ");
        if ($query) {
            while ($row = $query->fetch_assoc()) {
                $sessionScores[] = [
                    "category" => $catName,
                    "table" => $table,
                    "id" => (int) $row["id"],
                    "name" => (string) $row["nama_peserta"],
                    "school" => (string) $row["sekolah"],
                    "stage" => (string) $row["stage"],
                    "score" => (float) ($row["skor_akhir"] ?? 0),
                    "updatedAt" => (string) ($row["updated_at"] ?? "")
                ];
            }
        }
    }
    return $sessionScores;
}

$matches = getPublicMatchScores($conn);
$sessionScores = getPublicSessionScores($conn);

if (isset($_GET["live_scores"])) {
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    echo json_encode([
        "matches" => $matches,
        "sessionScores" => $sessionScores,
        "updatedAt" => date(DATE_ATOM)
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function publicEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

$publicCategories = [];
$catQuery = $conn->query("SELECT id, nama, slug, use_bracket, icon, deskripsi FROM categories ORDER BY id ASC");
if ($catQuery) {
    while ($cq = $catQuery->fetch_assoc()) {
        $publicCategories[] = $cq;
    }
}

$lastUpdated = date("H:i:s");

$totalMatchesCount = count($matches);
$scoredCount = count(array_filter($matches, static function (array $m): bool {
    return $m["score1"] > 0 || $m["score2"] > 0 || $m["state"] === "finished";
}));
$liveCount = count(array_filter($matches, static function (array $m): bool {
    return $m["state"] === "live";
}));
$baganCount = count(array_filter($matches, static function (array $m): bool {
    return str_starts_with($m["source"], "Bagan");
}));
$sesiCount = count(array_filter($matches, static function (array $m): bool {
    return $m["source"] === "Sesi";
}));
$nonMatchCount = count($sessionScores);

$distinctCategories = array_values(array_unique(array_merge(
    array_column($matches, "category"),
    array_column($sessionScores, "category")
)));
sort($distinctCategories);
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#071a33">
    <meta name="description" content="Informasi Sukabumi Robotic Competition 2026 dan skor pertandingan terbaru.">
    <title>SRC 2026 | Sukabumi Robotic Competition</title>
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
            --paper: #f3f6fb;
            --line: #e2e8f0;
        }

        body {
            min-height: 100vh;
            color: var(--ink);
            background: var(--paper);
            font-family: "Segoe UI", Arial, sans-serif;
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

        .hero {
            position: relative;
            overflow: hidden;
            padding: clamp(52px, 8vw, 100px) 0 56px;
            color: #fff;
            background:
                radial-gradient(circle at 85% 20%, rgba(217,164,65,.22), transparent 28%),
                linear-gradient(120deg, var(--navy), #0b4f8a);
        }

        .hero::after {
            position: absolute;
            right: -120px;
            bottom: -240px;
            width: 480px;
            height: 480px;
            border: 1px solid rgba(243,213,138,.22);
            border-radius: 50%;
            box-shadow: 0 0 0 34px rgba(243,213,138,.04), 0 0 0 70px rgba(243,213,138,.03);
            content: "";
            pointer-events: none;
        }

        .hero-content {
            position: relative;
            z-index: 1;
        }

        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 18px;
            color: var(--gold-light);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .15em;
            text-transform: uppercase;
        }

        .hero h1 {
            max-width: 760px;
            margin-bottom: 18px;
            font-size: clamp(38px, 6vw, 66px);
            font-weight: 850;
            letter-spacing: -.045em;
            line-height: 1.04;
        }

        .hero h1 span {
            color: var(--gold-light);
        }

        .hero-copy {
            max-width: 620px;
            color: rgba(255,255,255,.77);
            font-size: clamp(15px, 2vw, 18px);
            line-height: 1.7;
        }

        .hero-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 28px;
        }

        .btn-gold {
            padding: 12px 19px;
            border: 1px solid var(--gold-light);
            border-radius: 10px;
            color: var(--navy);
            background: var(--gold-light);
            font-size: 13px;
            font-weight: 800;
            text-decoration: none;
        }

        .btn-glass {
            padding: 12px 19px;
            border: 1px solid rgba(255,255,255,.25);
            border-radius: 10px;
            color: #fff;
            background: rgba(255,255,255,.07);
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
        }

        .hero-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            max-width: 580px;
            margin-top: 46px;
        }

        .hero-stat {
            padding: 15px 16px;
            border: 1px solid rgba(255,255,255,.13);
            border-radius: 13px;
            background: rgba(255,255,255,.07);
        }

        .hero-stat strong {
            display: block;
            color: #fff;
            font-size: 22px;
            font-weight: 850;
        }

        .hero-stat span {
            color: rgba(255,255,255,.65);
            font-size: 11px;
        }

        .page-section {
            padding: 56px 0;
        }

        .section-heading {
            margin-bottom: 24px;
        }

        .section-kicker {
            color: #a87516;
            font-size: 10px;
            font-weight: 850;
            letter-spacing: .13em;
            text-transform: uppercase;
        }

        .section-heading h2 {
            margin: 5px 0 7px;
            color: var(--navy);
            font-size: clamp(25px, 4vw, 34px);
            font-weight: 850;
            letter-spacing: -.03em;
        }

        .section-heading p {
            margin: 0;
            color: var(--muted);
            font-size: 14px;
        }

        .score-section {
            background: #fff;
            border-top: 1px solid var(--line);
            border-bottom: 1px solid var(--line);
        }

        .score-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            margin-bottom: 16px;
        }

        .filter-toolbar {
            display: flex;
            flex-direction: column;
            gap: 12px;
            margin-bottom: 22px;
        }

        .category-carousel {
            display: grid;
            grid-template-columns: 38px minmax(0, 1fr) 38px;
            align-items: center;
            gap: 9px;
        }

        .category-carousel-viewport {
            min-width: 0;
            overflow-x: auto;
            overscroll-behavior-x: contain;
            scroll-behavior: smooth;
            scroll-snap-type: x proximity;
            scrollbar-width: none;
            -webkit-overflow-scrolling: touch;
        }

        .category-carousel-viewport::-webkit-scrollbar {
            display: none;
        }

        .filter-pills {
            display: flex;
            flex-wrap: nowrap;
            gap: 9px;
            width: max-content;
            min-width: 100%;
            padding: 2px 2px 8px;
        }

        .btn-filter-pill {
            display: inline-flex;
            align-items: center;
            flex: 0 0 auto;
            gap: 8px;
            max-width: 280px;
            min-height: 42px;
            padding: 7px 12px;
            border: 1px solid var(--line);
            border-radius: 999px;
            background: #fff;
            color: var(--ink);
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: all .2s ease;
            user-select: none;
            scroll-snap-align: start;
        }

        .btn-filter-pill > i {
            flex: 0 0 auto;
            color: var(--navy);
            font-size: 14px;
        }

        .category-pill-name {
            max-width: 185px;
            overflow-wrap: anywhere;
            line-height: 1.2;
            text-align: left;
        }

        .category-carousel-arrow {
            display: inline-grid;
            place-items: center;
            width: 38px;
            height: 38px;
            padding: 0;
            border: 1px solid var(--line);
            border-radius: 50%;
            background: #fff;
            color: var(--navy);
            cursor: pointer;
            transition: color .2s ease, background .2s ease, border-color .2s ease, opacity .2s ease;
        }

        .category-carousel-arrow:hover:not(:disabled) {
            border-color: var(--navy);
            background: var(--navy);
            color: #fff;
        }

        .category-carousel-arrow:disabled {
            cursor: default;
            opacity: .42;
        }

        .category-carousel-arrow:focus-visible,
        .category-carousel-dot:focus-visible,
        .btn-filter-pill:focus-visible {
            outline: 3px solid rgba(22,119,200,.25);
            outline-offset: 2px;
        }

        .category-carousel-dots {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 7px;
            min-height: 12px;
            margin-top: 1px;
        }

        .category-carousel-dots:empty {
            display: none;
        }

        .category-carousel-dot {
            width: 7px;
            height: 7px;
            padding: 0;
            border: 0;
            border-radius: 50%;
            background: #d3d9e2;
            cursor: pointer;
            transition: background .2s ease, transform .2s ease;
        }

        .category-carousel-dot.active {
            background: var(--navy);
            transform: scale(1.2);
        }

        .btn-filter-pill:hover {
            border-color: var(--blue);
            background: #f0f7ff;
            color: var(--blue);
        }

        .btn-filter-pill.active {
            border-color: var(--navy);
            background: var(--navy);
            color: #fff;
            box-shadow: 0 4px 12px rgba(7,26,51,.15);
        }

        .btn-filter-pill .pill-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 25px;
            margin-left: auto;
            padding: 3px 7px;
            border-radius: 999px;
            background: rgba(0, 0, 0, 0.08);
            font-size: 11px;
            font-weight: 800;
        }

        .btn-filter-pill.active .pill-badge {
            background: rgba(255, 255, 255, 0.22);
            color: #fff;
        }

        .btn-filter-pill.active > i {
            color: #fff;
        }

        .filter-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .filter-search-box {
            position: relative;
            flex: 1;
            min-width: 220px;
            max-width: 380px;
        }

        .filter-search-box i {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--muted);
            font-size: 13px;
        }

        .filter-search-input {
            width: 100%;
            padding: 8px 14px 8px 36px;
            border: 1px solid var(--line);
            border-radius: 10px;
            background: #fff;
            color: var(--ink);
            font-size: 13px;
            outline: none;
            transition: border-color .2s ease, box-shadow .2s ease;
        }

        .filter-search-input:focus {
            border-color: var(--blue);
            box-shadow: 0 0 0 3px rgba(22,119,200,.12);
        }

        .filter-select {
            padding: 8px 14px;
            border: 1px solid var(--line);
            border-radius: 10px;
            background: #fff;
            color: var(--ink);
            font-size: 13px;
            font-weight: 650;
            outline: none;
            cursor: pointer;
            transition: border-color .2s ease;
        }

        .filter-select:focus {
            border-color: var(--blue);
        }

        .score-live-indicator {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--muted);
            font-size: 12px;
            font-weight: 650;
        }

        .live-dot {
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background: #19a76f;
            box-shadow: 0 0 0 4px rgba(25,167,111,.12);
            animation: pulseLiveDot 2s infinite;
        }

        @keyframes pulseLiveDot {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.2); opacity: .75; }
        }

        .score-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .match-card {
            padding: 18px;
            border: 1px solid var(--line);
            border-radius: 15px;
            background: #fff;
            box-shadow: 0 8px 22px rgba(7,26,51,.045);
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .match-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 26px rgba(7,26,51,.08);
        }

        .match-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 17px;
            color: var(--muted);
            font-size: 11px;
            font-weight: 650;
        }

        .match-category {
            color: var(--navy);
            font-weight: 800;
        }

        .match-state {
            padding: 5px 9px;
            border-radius: 999px;
            font-size: 10px;
            font-weight: 800;
            white-space: nowrap;
        }

        .match-state-live {
            color: #b42318;
            background: #fee4e2;
            border: 1px solid rgba(220, 38, 38, .2);
        }

        .match-state-waiting {
            color: #765814;
            background: #fff5d9;
            border: 1px solid rgba(217, 164, 65, .25);
        }

        .match-state-finished {
            color: #08734a;
            background: #d1fae5;
            border: 1px solid rgba(16, 185, 129, .25);
        }

        .match-team.is-winner strong {
            color: #08734a;
        }

        .winner-crown {
            color: #d97706;
            margin-left: 4px;
            font-size: 11px;
        }

        .session-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }

        .session-card {
            padding: 16px;
            border: 1px solid var(--line);
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 4px 15px rgba(7,26,51,.03);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            transition: transform .2s ease;
        }

        .session-card:hover {
            transform: translateY(-2px);
        }

        .match-scoreboard {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
            align-items: center;
            gap: 12px;
        }

        .match-team {
            min-width: 0;
        }

        .match-team:last-child {
            text-align: right;
        }

        .match-team strong {
            display: block;
            overflow: hidden;
            color: var(--ink);
            font-size: 14px;
            font-weight: 800;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .match-team small {
            color: var(--muted);
            font-size: 10px;
        }

        .match-score {
            color: var(--navy);
            font-size: 24px;
            font-weight: 900;
            white-space: nowrap;
        }

        .match-score-separator {
            margin: 0 5px;
            color: #aab4c3;
        }

        .empty-score {
            grid-column: 1 / -1;
            padding: 35px 20px;
            border: 1px dashed #cbd5e1;
            border-radius: 15px;
            color: var(--muted);
            background: #f8fafc;
            text-align: center;
        }

        .category-card {
            height: 100%;
            padding: 20px;
            border: 1px solid var(--line);
            border-radius: 15px;
            background: #fff;
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .category-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 26px rgba(7,26,51,.08);
        }

        .category-icon {
            display: grid;
            width: 42px;
            height: 42px;
            margin-bottom: 14px;
            place-items: center;
            border-radius: 12px;
            color: #966b18;
            background: #fff5d9;
        }

        .category-card h3 {
            margin-bottom: 8px;
            color: var(--navy);
            font-size: 15px;
            font-weight: 800;
        }

        .category-list {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .category-pill {
            padding: 5px 8px;
            border: 1px solid #e6ebf2;
            border-radius: 999px;
            color: #52627a;
            background: #f8fafc;
            font-size: 10px;
            font-weight: 650;
        }

        .hover-white {
            transition: color .2s ease;
        }

        .hover-white:hover {
            color: #fff !important;
        }

        /* ARTICLE SECTION */
        .article-section {
            background: #f8fafc;
            border-top: 1px solid var(--line);
            border-bottom: 1px solid var(--line);
        }

        .article-card {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 18px;
            overflow: hidden;
            box-shadow: 0 4px 18px rgba(7,26,51,.04);
            transition: transform .25s ease, box-shadow .25s ease, border-color .25s ease;
        }

        .article-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 14px 30px rgba(7,26,51,.10);
            border-color: rgba(22,119,200,.35);
        }

        .article-card-thumb-wrap {
            position: relative;
            width: 100%;
            height: 190px;
            overflow: hidden;
            background: #eef2f6;
        }

        .article-card-thumb {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform .35s ease;
        }

        .article-card:hover .article-card-thumb {
            transform: scale(1.05);
        }

        .article-card-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, rgba(7,26,51,.88), rgba(11,79,138,.92));
            color: var(--gold-light);
            font-size: 42px;
        }

        .article-card-badge {
            position: absolute;
            top: 12px;
            left: 12px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 750;
            background: rgba(7,26,51,.85);
            color: #fff;
            backdrop-filter: blur(6px);
            border: 1px solid rgba(255,255,255,.2);
        }

        .article-card-meta {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 11px;
            color: var(--muted);
        }

        .article-card-title {
            font-size: 16px;
            font-weight: 800;
            line-height: 1.4;
            margin-bottom: 10px;
        }

        .article-card-title a {
            color: var(--navy);
            transition: color .2s ease;
        }

        .article-card-title a:hover {
            color: var(--blue);
        }

        .article-card-excerpt {
            font-size: 13px;
            color: var(--muted);
            line-height: 1.6;
            margin-bottom: 14px;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .btn-read-more {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            font-weight: 750;
            color: var(--blue);
            text-decoration: none;
            transition: gap .2s ease, color .2s ease;
        }

        .btn-read-more:hover {
            gap: 10px;
            color: var(--navy);
        }

        .public-footer {
            padding: 22px 0;
            color: rgba(255,255,255,.65);
            background: var(--navy);
            font-size: 11px;
        }

        @media (max-width: 767.98px) {
            .score-grid {
                grid-template-columns: 1fr;
            }

            .hero-stats {
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 7px;
            }

            .hero-stat {
                padding: 12px 9px;
            }

            .hero-stat strong {
                font-size: 18px;
            }

            .hero-stat span {
                font-size: 9px;
            }

            .page-section {
                padding: 42px 0;
            }
        }

        @media (max-width: 420px) {
            .score-toolbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .category-carousel {
                grid-template-columns: 32px minmax(0, 1fr) 32px;
                gap: 6px;
            }

            .category-carousel-arrow {
                width: 32px;
                height: 32px;
            }

            .filter-pills {
                gap: 7px;
            }

            .btn-filter-pill {
                max-width: 245px;
                min-height: 38px;
                gap: 7px;
                padding: 6px 9px;
            }

            .category-pill-name {
                max-width: 155px;
            }

            .match-card {
                padding: 14px;
            }

            .match-scoreboard {
                gap: 7px;
            }

            .match-team strong {
                font-size: 12px;
            }

            .match-score {
                font-size: 20px;
            }
        }
    </style>
</head>
<body>
    <header class="public-header">
        <div class="container d-flex align-items-center justify-content-between py-3">
            <a class="brand-lockup" href="index.php" aria-label="SRC 2026 Beranda">
                <img src="assets/img/logo.png" alt="">
                <span>SRC <strong>2026</strong></span>
            </a>
            <div class="d-flex align-items-center gap-3">
                <a class="login-link" href="admin/login.php">
                    <i class="fa-solid fa-right-to-bracket me-1" aria-hidden="true"></i>Login
                </a>
            </div>
        </div>
    </header>

    <main>
        <section class="hero">
            <div class="container hero-content">
                <span class="eyebrow"><i class="fa-solid fa-microchip" aria-hidden="true"></i>Sukabumi Robotic Competition</span>
                <h1>Ruang bagi ide,<br><span>robot, dan inovasi.</span></h1>
                <p class="hero-copy">
                    Ikuti informasi kompetisi robotika SRC 2026 dan pantau perkembangan skor pertandingan dari satu halaman.
                    Mengusung semangat GreenTech &amp; AI Innovation.
                </p>
                <div class="hero-actions">
                    <a class="btn-gold" href="#live-score"><i class="fa-solid fa-tower-broadcast me-2" aria-hidden="true"></i>Lihat Live Score</a>
                    <a class="btn-glass" href="#kategori">Jelajahi Kategori</a>
                </div>
                <div class="hero-stats" aria-label="Informasi kompetisi">
                    <div class="hero-stat"><strong>2026</strong><span>Edisi kompetisi</span></div>
                    <div class="hero-stat"><strong id="heroMatchCount"><?= $totalMatchesCount ?></strong><span>Total pertandingan</span></div>
                    <div class="hero-stat"><strong id="heroScoredCount"><?= $scoredCount ?></strong><span>Skor diinput</span></div>
                </div>
            </div>
        </section>

        <section class="page-section score-section" id="live-score">
            <div class="container">
                <div class="section-heading text-center">
                    <span class="section-kicker"><i class="fa-solid fa-tower-broadcast me-1 text-danger"></i> Pantau Langsung</span>
                    <h2>Live Score Pertandingan &amp; Sesi</h2>
                    <p>Skor setiap pertandingan dari sesi dan bagan diperbarui secara langsung saat admin menginput nilai.</p>
                </div>

                <div class="score-toolbar">
                    <div class="score-live-indicator" role="status" aria-live="polite">
                        <span class="live-dot" aria-hidden="true"></span>
                        <span id="refreshStatus">Pembaruan otomatis aktif</span>
                    </div>
                    <span class="text-secondary small">Diperbarui: <time id="lastUpdated"><?= publicEscape($lastUpdated) ?></time></span>
                </div>

                <div class="filter-toolbar">
                    <div class="category-carousel" aria-label="Kategori perlombaan">
                        <button type="button" class="category-carousel-arrow" id="categoryCarouselPrev" aria-label="Geser kategori ke kiri" disabled>
                            <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                        </button>
                        <div class="category-carousel-viewport" id="categoryCarouselViewport">
                            <div class="filter-pills" id="categoryFilterPills" role="tablist" aria-label="Filter kategori perlombaan">
                                <button type="button" class="btn-filter-pill active" data-category="all" role="tab" aria-selected="true">
                                    <i class="fa-solid fa-trophy" aria-hidden="true"></i>
                                    <span class="category-pill-name">Semua Kategori</span>
                                    <span class="pill-badge" id="badgeCategoryAll"><?= $totalMatchesCount + $nonMatchCount ?></span>
                                </button>
                                <?php foreach ($distinctCategories as $cat):
                                    $catCount = count(array_filter($matches, static fn(array $m): bool => $m["category"] === $cat))
                                              + count(array_filter($sessionScores, static fn(array $s): bool => $s["category"] === $cat));
                                ?>
                                    <button type="button" class="btn-filter-pill" data-category="<?= publicEscape($cat) ?>" role="tab" aria-selected="false">
                                        <i class="fa-solid fa-trophy" aria-hidden="true"></i>
                                        <span class="category-pill-name"><?= publicEscape($cat) ?></span>
                                        <span class="pill-badge" data-cat-badge="<?= publicEscape($cat) ?>"><?= $catCount ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <button type="button" class="category-carousel-arrow" id="categoryCarouselNext" aria-label="Geser kategori ke kanan">
                            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div class="category-carousel-dots" id="categoryCarouselDots" aria-label="Posisi kategori"></div>

                    <div class="filter-controls">
                        <div class="filter-search-box">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input type="text" id="searchInput" class="filter-search-input" placeholder="Cari tim, peserta, atau sekolah..." aria-label="Cari tim, peserta, atau sekolah">
                        </div>
                        <div>
                            <select id="statusFilterSelect" class="filter-select" aria-label="Filter status pertandingan">
                                <option value="all">Semua Status (<?= $totalMatchesCount ?>)</option>
                                <option value="scored">Sudah Ada Skor (<?= $scoredCount ?>)</option>
                                <option value="live">Sedang Berlangsung (<?= $liveCount ?>)</option>
                                <option value="bagan">Sumber: Bagan (<?= $baganCount ?>)</option>
                                <option value="sesi">Sumber: Sesi Tanding (<?= $sesiCount ?>)</option>
                                <option value="nonmatch">Penilaian Kategori Lain (<?= $nonMatchCount ?>)</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="score-grid" id="scoreGrid" aria-live="polite">
                    <!-- Populated by JavaScript -->
                </div>

                <div class="session-grid d-none" id="nonMatchGrid" aria-live="polite">
                    <!-- Populated by JavaScript for non-match session scores -->
                </div>
            </div>
        </section>

        <section class="page-section" id="kategori">
            <div class="container">
                <div class="section-heading">
                    <span class="section-kicker">SRC 2026</span>
                    <h2>Kategori Perlombaan</h2>
                    <p>Kompetisi mencakup berbagai bidang robotika, inovasi, dan pemrograman.</p>
                </div>
                <div class="row g-3">
                    <?php if (!empty($publicCategories)): ?>
                        <?php foreach ($publicCategories as $category): ?>
                            <div class="col-12 col-sm-6 col-lg-4">
                                <article class="category-card d-flex flex-column">
                                    <div class="d-flex align-items-center justify-content-between mb-3">
                                        <div class="category-icon mb-0">
                                            <i class="fa-solid <?= publicEscape(!empty($category['icon']) ? $category['icon'] : 'fa-robot') ?>" aria-hidden="true"></i>
                                        </div>
                                        <span class="category-pill <?= (int)$category['use_bracket'] === 1 ? 'border-primary text-primary' : 'border-success text-success' ?>">
                                            <i class="fa-solid <?= (int)$category['use_bracket'] === 1 ? 'fa-sitemap' : 'fa-stopwatch' ?> me-1"></i><?= (int)$category['use_bracket'] === 1 ? 'Bagan' : 'Sesi' ?>
                                        </span>
                                    </div>
                                    <h3 class="mb-2"><?= publicEscape($category['nama']) ?></h3>
                                    <?php if (!empty($category['deskripsi'])): ?>
                                        <p class="small text-muted mb-0 flex-grow-1"><?= publicEscape($category['deskripsi']) ?></p>
                                    <?php endif; ?>
                                </article>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </main>

    <footer class="public-footer">
        <div class="container d-flex flex-column flex-sm-row justify-content-between gap-2">
            <span>Sukabumi Robotic Competition 2026 · GreenTech &amp; AI Innovation</span>
            <a class="text-white-50 text-decoration-none" href="admin/login.php">Akses Admin &amp; Juri</a>
        </div>
    </footer>

    <script>
        let allMatches = <?= json_encode($matches, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        let allSessionScores = <?= json_encode($sessionScores, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        let currentFilter = 'all';
        let currentCategory = 'all';
        let currentSearch = '';

        const scoreGrid = document.getElementById("scoreGrid");
        const nonMatchGrid = document.getElementById("nonMatchGrid");
        const refreshStatus = document.getElementById("refreshStatus");
        const lastUpdated = document.getElementById("lastUpdated");
        const heroMatchCount = document.getElementById("heroMatchCount");
        const heroScoredCount = document.getElementById("heroScoredCount");
        const searchInput = document.getElementById("searchInput");
        const statusFilterSelect = document.getElementById("statusFilterSelect");
        const categoryFilterPills = document.getElementById("categoryFilterPills");
        const categoryCarouselViewport = document.getElementById("categoryCarouselViewport");
        const categoryCarouselPrev = document.getElementById("categoryCarouselPrev");
        const categoryCarouselNext = document.getElementById("categoryCarouselNext");
        const categoryCarouselDots = document.getElementById("categoryCarouselDots");
        let categoryCarouselDotCount = -1;
        let categoryCarouselFrame = 0;

        function getCategoryParticipantCount(categoryName) {
            const participantNames = new Set();

            allMatches.forEach(match => {
                if (match.category !== categoryName) return;
                [match.team1, match.team2].forEach(name => {
                    const normalizedName = String(name || '').trim().toLowerCase();
                    if (normalizedName) participantNames.add(normalizedName);
                });
            });

            allSessionScores.forEach(item => {
                if (item.category !== categoryName) return;
                const normalizedName = String(item.name || '').trim().toLowerCase();
                if (normalizedName) participantNames.add(normalizedName);
            });

            return participantNames.size;
        }

        function updateCategoryCarousel() {
            if (!categoryCarouselViewport || !categoryCarouselDots) return;

            const maxScroll = Math.max(0, categoryCarouselViewport.scrollWidth - categoryCarouselViewport.clientWidth);
            const canScroll = maxScroll > 1;
            const pageCount = canScroll
                ? Math.ceil(categoryCarouselViewport.scrollWidth / categoryCarouselViewport.clientWidth)
                : 0;

            if (categoryCarouselPrev) {
                categoryCarouselPrev.disabled = !canScroll || categoryCarouselViewport.scrollLeft <= 1;
            }
            if (categoryCarouselNext) {
                categoryCarouselNext.disabled = !canScroll || categoryCarouselViewport.scrollLeft >= maxScroll - 1;
            }

            if (pageCount !== categoryCarouselDotCount) {
                categoryCarouselDots.replaceChildren();
                categoryCarouselDotCount = pageCount;

                for (let index = 0; index < pageCount; index += 1) {
                    const dot = document.createElement('button');
                    dot.type = 'button';
                    dot.className = 'category-carousel-dot';
                    dot.setAttribute('aria-label', `Tampilkan bagian kategori ${index + 1} dari ${pageCount}`);
                    dot.addEventListener('click', () => {
                        const currentMaxScroll = Math.max(0, categoryCarouselViewport.scrollWidth - categoryCarouselViewport.clientWidth);
                        const targetScroll = pageCount > 1 ? currentMaxScroll * index / (pageCount - 1) : 0;
                        categoryCarouselViewport.scrollTo({ left: targetScroll, behavior: 'smooth' });
                    });
                    categoryCarouselDots.append(dot);
                }
            }

            const currentPage = pageCount > 1 && canScroll
                ? Math.round((categoryCarouselViewport.scrollLeft / maxScroll) * (pageCount - 1))
                : 0;
            categoryCarouselDots.querySelectorAll('.category-carousel-dot').forEach((dot, index) => {
                const isActive = index === currentPage;
                dot.classList.toggle('active', isActive);
                if (isActive) {
                    dot.setAttribute('aria-current', 'true');
                } else {
                    dot.removeAttribute('aria-current');
                }
            });
        }

        if (categoryCarouselViewport) {
            categoryCarouselViewport.addEventListener('scroll', () => {
                if (categoryCarouselFrame) return;
                categoryCarouselFrame = window.requestAnimationFrame(() => {
                    categoryCarouselFrame = 0;
                    updateCategoryCarousel();
                });
            }, { passive: true });

            window.addEventListener('resize', updateCategoryCarousel);
        }

        if (categoryCarouselPrev && categoryCarouselViewport) {
            categoryCarouselPrev.addEventListener('click', () => {
                categoryCarouselViewport.scrollBy({
                    left: -Math.max(180, categoryCarouselViewport.clientWidth * .75),
                    behavior: 'smooth'
                });
            });
        }

        if (categoryCarouselNext && categoryCarouselViewport) {
            categoryCarouselNext.addEventListener('click', () => {
                categoryCarouselViewport.scrollBy({
                    left: Math.max(180, categoryCarouselViewport.clientWidth * .75),
                    behavior: 'smooth'
                });
            });
        }

        function updateBadgeCounts() {
            const totalMatches = allMatches.length;
            const scored = allMatches.filter(m => (m.score1 > 0 || m.score2 > 0 || m.state === 'finished')).length;
            const live = allMatches.filter(m => m.state === 'live').length;
            const bagan = allMatches.filter(m => m.source.startsWith('Bagan')).length;
            const sesi = allMatches.filter(m => m.source === 'Sesi').length;
            const nonMatch = allSessionScores.length;

            const badgeCategoryAll = document.getElementById("badgeCategoryAll");
            const categoryNames = categoryFilterPills
                ? Array.from(categoryFilterPills.querySelectorAll(".btn-filter-pill"))
                    .map(button => button.dataset.category)
                    .filter(categoryName => categoryName && categoryName !== 'all')
                : [];
            const totalParticipants = categoryNames.reduce(
                (total, categoryName) => total + getCategoryParticipantCount(categoryName),
                0
            );
            if (badgeCategoryAll) badgeCategoryAll.textContent = String(totalParticipants);

            document.querySelectorAll("[data-cat-badge]").forEach(badge => {
                const catName = badge.getAttribute("data-cat-badge");
                badge.textContent = String(getCategoryParticipantCount(catName));
            });

            if (statusFilterSelect) {
                const optLabels = {
                    all: `Semua Status (${totalMatches})`,
                    scored: `Sudah Ada Skor (${scored})`,
                    live: `Sedang Berlangsung (${live})`,
                    bagan: `Sumber: Bagan (${bagan})`,
                    sesi: `Sumber: Sesi Tanding (${sesi})`,
                    nonmatch: `Penilaian Kategori Lain (${nonMatch})`
                };
                Array.from(statusFilterSelect.options).forEach(opt => {
                    if (optLabels[opt.value]) opt.textContent = optLabels[opt.value];
                });
            }

            if (heroMatchCount) heroMatchCount.textContent = String(totalMatches);
            if (heroScoredCount) heroScoredCount.textContent = String(scored);
        }

        function createMatchCard(match) {
            const card = document.createElement("article");
            card.className = "match-card";

            const meta = document.createElement("div");
            meta.className = "match-meta";

            const details = document.createElement("span");
            const category = document.createElement("span");
            category.className = "match-category";
            category.textContent = match.category;
            details.append(category, document.createTextNode(" · " + match.source));
            if (match.stage) {
                details.append(document.createTextNode(" · " + match.stage));
            }
            if (match.startTime) {
                details.append(document.createTextNode(" · " + match.startTime));
            }

            const state = document.createElement("span");
            state.className = "match-state match-state-" + match.state;
            state.textContent = {
                live: "Berlangsung",
                waiting: "Belum dimulai",
                finished: "Selesai"
            }[match.state] || "Status";
            meta.append(details, state);

            const scoreboard = document.createElement("div");
            scoreboard.className = "match-scoreboard";

            const s1 = Number(match.score1) || 0;
            const s2 = Number(match.score2) || 0;
            const isFinished = match.state === "finished";
            const team1Wins = isFinished && s1 > s2;
            const team2Wins = isFinished && s2 > s1;

            const team1 = document.createElement("div");
            team1.className = "match-team" + (team1Wins ? " is-winner" : "");
            const team1Name = document.createElement("strong");
            team1Name.textContent = match.team1;
            if (team1Wins) {
                const crown = document.createElement("i");
                crown.className = "fa-solid fa-trophy winner-crown";
                crown.title = "Pemenang";
                team1Name.append(" ", crown);
            }
            team1.append(team1Name);

            const score = document.createElement("div");
            score.className = "match-score";
            const s1Span = document.createElement("span");
            s1Span.textContent = String(s1);
            if (team1Wins) s1Span.className = "text-success fw-bold";

            const sep = document.createElement("span");
            sep.className = "match-score-separator";
            sep.textContent = ":";

            const s2Span = document.createElement("span");
            s2Span.textContent = String(s2);
            if (team2Wins) s2Span.className = "text-success fw-bold";

            score.append(s1Span, sep, s2Span);

            const team2 = document.createElement("div");
            team2.className = "match-team" + (team2Wins ? " is-winner" : "");
            const team2Name = document.createElement("strong");
            team2Name.textContent = match.team2;
            if (team2Wins) {
                const crown = document.createElement("i");
                crown.className = "fa-solid fa-trophy winner-crown";
                crown.title = "Pemenang";
                team2Name.append(" ", crown);
            }
            team2.append(team2Name);

            scoreboard.append(team1, score, team2);
            card.append(meta, scoreboard);
            return card;
        }

        function createSessionCard(item, rank) {
            const card = document.createElement("div");
            card.className = "session-card";

            const left = document.createElement("div");
            left.className = "d-flex align-items-center gap-3";

            const rankBadge = document.createElement("span");
            let badgeClass = "badge bg-light text-muted border";
            if (rank === 1) badgeClass = "badge bg-warning text-dark";
            else if (rank === 2) badgeClass = "badge bg-secondary text-white";
            else if (rank === 3) badgeClass = "badge bg-info text-dark";
            rankBadge.className = badgeClass;
            rankBadge.style.minWidth = "32px";
            rankBadge.textContent = "#" + rank;

            const info = document.createElement("div");
            const name = document.createElement("strong");
            name.className = "d-block text-dark";
            name.textContent = item.name;
            const sub = document.createElement("small");
            sub.className = "text-muted";
            sub.textContent = item.school + " · " + item.category + " · " + item.stage;
            info.append(name, sub);
            left.append(rankBadge, info);

            const right = document.createElement("div");
            right.className = "text-end";
            const scoreVal = document.createElement("div");
            scoreVal.className = "fs-5 fw-bold text-success";
            scoreVal.textContent = parseFloat(item.score).toFixed(2);
            const scoreLabel = document.createElement("small");
            scoreLabel.className = "text-muted d-block";
            scoreLabel.textContent = "Skor Akhir";
            right.append(scoreVal, scoreLabel);

            card.append(left, right);
            return card;
        }

        function applyFilters() {
            const q = currentSearch.trim().toLowerCase();

            const filteredSessions = allSessionScores.filter(item => {
                if (currentCategory !== 'all' && item.category !== currentCategory) {
                    return false;
                }
                if (q !== '') {
                    const hay = (item.name + ' ' + item.school + ' ' + item.category + ' ' + item.stage).toLowerCase();
                    if (!hay.includes(q)) return false;
                }
                return true;
            });

            const filteredMatches = allMatches.filter(m => {
                if (currentFilter === 'scored') {
                    if (!(m.score1 > 0 || m.score2 > 0 || m.state === 'finished')) return false;
                } else if (currentFilter === 'live') {
                    if (m.state !== 'live') return false;
                } else if (currentFilter === 'bagan') {
                    if (!m.source.startsWith('Bagan')) return false;
                } else if (currentFilter === 'sesi') {
                    if (m.source !== 'Sesi') return false;
                }

                if (currentCategory !== 'all' && m.category !== currentCategory) {
                    return false;
                }

                if (q !== '') {
                    const hay = (m.team1 + ' ' + m.team2 + ' ' + m.category + ' ' + m.stage + ' ' + m.source).toLowerCase();
                    if (!hay.includes(q)) return false;
                }

                return true;
            });

            const showSessionOnly =
                currentFilter === 'nonmatch' ||
                (currentCategory !== 'all' && filteredMatches.length === 0 && filteredSessions.length > 0);

            if (showSessionOnly) {
                scoreGrid.classList.add("d-none");
                nonMatchGrid.classList.remove("d-none");
                nonMatchGrid.replaceChildren();

                if (filteredSessions.length === 0) {
                    const empty = document.createElement("div");
                    empty.className = "empty-score";
                    empty.innerHTML = '<i class="fa-regular fa-folder-open fs-3 mb-2 d-block"></i>Tidak ada data penilaian sesi yang sesuai filter.';
                    nonMatchGrid.append(empty);
                } else {
                    const frag = document.createDocumentFragment();
                    filteredSessions.forEach((item, idx) => frag.append(createSessionCard(item, idx + 1)));
                    nonMatchGrid.append(frag);
                }
                return;
            }

            nonMatchGrid.classList.add("d-none");
            scoreGrid.classList.remove("d-none");
            scoreGrid.replaceChildren();

            if (filteredMatches.length === 0) {
                const empty = document.createElement("div");
                empty.className = "empty-score";
                empty.innerHTML = '<i class="fa-regular fa-calendar-xmark fs-3 mb-2 d-block"></i>Tidak ada pertandingan yang sesuai dengan kategori/filter.';
                scoreGrid.append(empty);
            } else {
                const frag = document.createDocumentFragment();
                filteredMatches.forEach(m => frag.append(createMatchCard(m)));
                scoreGrid.append(frag);
            }
        }

        function selectCategoryPill(categoryName) {
            currentCategory = categoryName || 'all';
            if (categoryFilterPills) {
                categoryFilterPills.querySelectorAll(".btn-filter-pill").forEach(btn => {
                    const isActive = btn.dataset.category === currentCategory;
                    btn.classList.toggle("active", isActive);
                    btn.setAttribute("aria-selected", String(isActive));
                });
            }
            applyFilters();
        }

        if (categoryFilterPills) {
            categoryFilterPills.querySelectorAll(".btn-filter-pill").forEach(btn => {
                btn.addEventListener("click", () => {
                    selectCategoryPill(btn.dataset.category);
                });
            });
        }

        updateCategoryCarousel();

        if (statusFilterSelect) {
            statusFilterSelect.addEventListener("change", () => {
                currentFilter = statusFilterSelect.value;
                applyFilters();
            });
        }

        if (searchInput) {
            searchInput.addEventListener("input", () => {
                currentSearch = searchInput.value;
                applyFilters();
            });
        }

        async function refreshLiveScores() {
            try {
                const response = await fetch("index.php?live_scores=1", { cache: "no-store" });
                if (!response.ok) {
                    throw new Error("HTTP " + response.status);
                }
                const payload = await response.json();
                if (Array.isArray(payload.matches)) {
                    allMatches = payload.matches;
                }
                if (Array.isArray(payload.sessionScores)) {
                    allSessionScores = payload.sessionScores;
                }
                updateBadgeCounts();
                applyFilters();
                if (payload.updatedAt) {
                    lastUpdated.textContent = new Date(payload.updatedAt).toLocaleTimeString("id-ID");
                }
                refreshStatus.textContent = "Pembaruan otomatis aktif";
            } catch (err) {
                console.error("Gagal refresh live score:", err);
                refreshStatus.textContent = "Mencoba memuat ulang...";
            }
        }

        // Inisialisasi awal
        applyFilters();
        updateBadgeCounts();

        // Refresh setiap 15 detik
        window.setInterval(refreshLiveScores, 15000);
    </script>
</body>
</html>
