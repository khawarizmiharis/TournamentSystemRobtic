<?php
/**
 * helper.php
 * Fungsi umum sistem Bracket Tournament
 */

function slugifyBracketCategory(string $text): string
{
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    if (function_exists('iconv')) {
        $converted = @iconv('utf-8', 'us-ascii//TRANSLIT', $text);
        if ($converted !== false) {
            $text = $converted;
        }
    }
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = trim($text, '-');
    $text = preg_replace('~-+~', '-', $text);
    $text = strtolower($text);
    return empty($text) ? 'kategori-' . time() : $text;
}

function sanitizeParticipantTableName(string $slug): string
{
    $name = preg_replace('/[^a-z0-9_]/', '_', strtolower($slug));
    $name = preg_replace('/_+/', '_', trim($name, '_'));
    if ($name === '' || preg_match('/^[0-9]/', $name)) {
        $name = 'cat_' . $name;
    }
    return substr($name, 0, 60);
}

function isBaseTableExists(mysqli $conn, string $table): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return false;
    }
    $stmt = $conn->prepare("
        SELECT 1
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND TABLE_TYPE = 'BASE TABLE'
        LIMIT 1
    ");
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('s', $table);
    if (!$stmt->execute()) {
        $stmt->close();
        return false;
    }

    $stmt->store_result();
    $exists = $stmt->num_rows > 0;
    $stmt->close();
    return $exists;
}

function ensureAssessmentScoreSchema(mysqli $conn): bool
{
    $createSql = "
        CREATE TABLE IF NOT EXISTS `assessment_scores` (
            `id` int NOT NULL AUTO_INCREMENT,
            `category_table` varchar(120) NOT NULL,
            `category_slug` varchar(150) NOT NULL DEFAULT '',
            `session_name` varchar(150) NOT NULL DEFAULT '',
            `participant_id` int NOT NULL,
            `judge_id` int DEFAULT NULL,
            `kriteria_1` decimal(6,2) NOT NULL DEFAULT 0.00,
            `kriteria_2` decimal(6,2) NOT NULL DEFAULT 0.00,
            `kriteria_3` decimal(6,2) NOT NOT NULL DEFAULT 0.00,
            `skor_akhir` decimal(8,2) NOT NULL DEFAULT 0.00,
            `catatan` varchar(255) DEFAULT NULL,
            `status` enum('draft','completed') NOT NULL DEFAULT 'draft',
            `completed_at` datetime DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_assessment_participant_session` (`category_table`,`participant_id`,`session_name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";
    // Keep CREATE TABLE syntax valid for deployments that have not run migrations.
    $createSql = str_replace('NOT NOT NULL', 'NOT NULL', $createSql);
    if (!$conn->query($createSql)) {
        return false;
    }

    $columns = [
        'category_slug' => "ALTER TABLE `assessment_scores` ADD COLUMN `category_slug` varchar(150) NOT NULL DEFAULT '' AFTER `category_table`",
        'session_name' => "ALTER TABLE `assessment_scores` ADD COLUMN `session_name` varchar(150) NOT NULL DEFAULT '' AFTER `category_slug`",
        'status' => "ALTER TABLE `assessment_scores` ADD COLUMN `status` enum('draft','completed') NOT NULL DEFAULT 'draft' AFTER `catatan`",
        'completed_at' => "ALTER TABLE `assessment_scores` ADD COLUMN `completed_at` datetime DEFAULT NULL AFTER `status`",
        'created_at' => "ALTER TABLE `assessment_scores` ADD COLUMN `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `completed_at`",
    ];
    foreach ($columns as $column => $alterSql) {
        $check = $conn->query("SHOW COLUMNS FROM `assessment_scores` LIKE '" . $column . "'");
        if ($check && $check->num_rows === 0) {
            if (!$conn->query($alterSql)) {
                return false;
            }
        }
    }

    $indexes = $conn->query("SHOW INDEX FROM `assessment_scores`");
    $hasOldUnique = false;
    $hasSessionUnique = false;
    if ($indexes) {
        while ($index = $indexes->fetch_assoc()) {
            if (($index['Key_name'] ?? '') === 'uniq_assessment_participant') {
                $hasOldUnique = true;
            }
            if (($index['Key_name'] ?? '') === 'uniq_assessment_participant_session') {
                $hasSessionUnique = true;
            }
        }
    }
    if ($hasOldUnique) {
        $conn->query("ALTER TABLE `assessment_scores` DROP INDEX `uniq_assessment_participant`");
    }
    if (!$hasSessionUnique) {
        $conn->query("ALTER TABLE `assessment_scores` ADD UNIQUE KEY `uniq_assessment_participant_session` (`category_table`,`participant_id`,`session_name`)");
    }

    return true;
}

function syncAssessmentScore(
    mysqli $conn,
    string $categoryTable,
    string $categorySlug,
    int $participantId,
    ?int $judgeId,
    float $finalScore,
    string $sessionName,
    string $status = 'draft',
    array $criteria = [],
    string $notes = ''
): bool {
    if (!ensureAssessmentScoreSchema($conn)) {
        return false;
    }

    $categoryTable = preg_replace('/[^a-zA-Z0-9_]/', '', $categoryTable);
    $sessionName = trim($sessionName);
    $status = $status === 'completed' ? 'completed' : 'draft';
    $completedAt = $status === 'completed' ? date('Y-m-d H:i:s') : null;
    $k1 = (float) ($criteria[0] ?? 0);
    $k2 = (float) ($criteria[1] ?? 0);
    $k3 = (float) ($criteria[2] ?? 0);
    $notes = trim($notes);

    $delete = $conn->prepare("
        DELETE FROM `assessment_scores`
        WHERE `category_table` = ?
          AND `participant_id` = ?
          AND `session_name` <> ?
    ");
    if ($delete) {
        $delete->bind_param("sis", $categoryTable, $participantId, $sessionName);
        $delete->execute();
        $delete->close();
    }

    $stmt = $conn->prepare("
        INSERT INTO `assessment_scores`
            (`category_table`,`category_slug`,`session_name`,`participant_id`,`judge_id`,`kriteria_1`,`kriteria_2`,`kriteria_3`,`skor_akhir`,`catatan`,`status`,`completed_at`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            `category_slug` = VALUES(`category_slug`),
            `judge_id` = VALUES(`judge_id`),
            `kriteria_1` = VALUES(`kriteria_1`),
            `kriteria_2` = VALUES(`kriteria_2`),
            `kriteria_3` = VALUES(`kriteria_3`),
            `skor_akhir` = VALUES(`skor_akhir`),
            `catatan` = VALUES(`catatan`),
            `status` = VALUES(`status`),
            `completed_at` = VALUES(`completed_at`)
    ");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param(
        'sssiiddddsss',
        $categoryTable,
        $categorySlug,
        $sessionName,
        $participantId,
        $judgeId,
        $k1,
        $k2,
        $k3,
        $finalScore,
        $notes,
        $status,
        $completedAt
    );
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function ensureBracketParticipantTable(mysqli $conn, string $table, string $defaultCategoryName): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return false;
    }
    if (isBaseTableExists($conn, $table)) {
        return true;
    }
    $escapedDefault = $conn->real_escape_string($defaultCategoryName);
    $sql = "
        CREATE TABLE IF NOT EXISTS `{$table}` (
            `id` int NOT NULL AUTO_INCREMENT,
            `nama_peserta` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
            `sekolah` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
            `kategori` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '{$escapedDefault}',
            `sesi_pertandingan` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            `lawan_id` int DEFAULT NULL,
            `skor_peserta` int NOT NULL DEFAULT 0,
            `skor_lawan` int NOT NULL DEFAULT 0,
            `hasil_tanding` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";
    return $conn->query($sql) && isBaseTableExists($conn, $table);
}

function syncBracketCategoryReferences(mysqli $conn, string $oldKey, string $newKey, string $participantTable = ''): void
{
    if ($oldKey === '' || $newKey === '' || $oldKey === $newKey) {
        return;
    }

    foreach (['group_matches', 'knockout_matches'] as $matchTable) {
        if (isBaseTableExists($conn, $matchTable)) {
            $stmt = $conn->prepare("UPDATE `{$matchTable}` SET kategori = ? WHERE kategori = ?");
            if ($stmt) {
                $stmt->bind_param("ss", $newKey, $oldKey);
                $stmt->execute();
                $stmt->close();
            }
        }
    }

    if (isBaseTableExists($conn, 'match_schedule_times')) {
        $stmt = $conn->prepare("UPDATE `match_schedule_times` SET category_key = ? WHERE source IN ('group','knockout') AND category_key = ?");
        if ($stmt) {
            $stmt->bind_param("ss", $newKey, $oldKey);
            $stmt->execute();
            $stmt->close();
        }
    }

    if ($participantTable !== '' && isBaseTableExists($conn, $participantTable)) {
        $stmt = $conn->prepare("UPDATE `{$participantTable}` SET kategori = ? WHERE kategori = ?");
        if ($stmt) {
            $stmt->bind_param("ss", $newKey, $oldKey);
            $stmt->execute();
            $stmt->close();
        }
    }
}

function resolveBracketUrls(array $cat): array
{
    $mode  = $cat['bracket_mode'] ?? 'knockout';
    $slug  = $cat['slug'] ?? '';

    $hasGroup    = in_array($mode, ['group', 'group_knockout'], true);
    $hasKnockout = in_array($mode, ['knockout', 'group_knockout'], true);

    $groupUrl = $hasGroup ? 'group_view.php?slug=' . urlencode($slug) : null;
    $knockoutUrl = $hasKnockout ? 'knockout_view.php?slug=' . urlencode($slug) : null;

    return [
        'group_url'         => $groupUrl,
        'knockout_url'      => $knockoutUrl,
        'generate_group'    => $hasGroup,
        'generate_knockout' => $hasKnockout,
    ];
}

function getBracketCategoryByTable(mysqli $conn, string $table, array $fallback): array
{
    $stmt = $conn->prepare("SELECT id, nama, slug, icon, bracket_mode, participant_table, bracket_key FROM categories WHERE participant_table = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $table);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            if (empty($row['bracket_key'])) {
                $row['bracket_key'] = $fallback['bracket_key'] ?? $row['nama'];
            }
            return $row;
        }
    }
    return $fallback;
}

function getBracketCategories(mysqli $conn): array
{
    $list = [];
    $res = $conn->query("SELECT id, nama, slug, icon, deskripsi, use_bracket, bracket_mode, participant_table, bracket_key FROM categories WHERE use_bracket = 1 ORDER BY id ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            if (empty($row['participant_table'])) {
                $row['participant_table'] = sanitizeParticipantTableName($row['slug']);
            }
            if (empty($row['bracket_key'])) {
                $row['bracket_key'] = $row['nama'];
            }
            if (empty($row['bracket_mode']) || $row['bracket_mode'] === 'none') {
                $row['bracket_mode'] = 'knockout';
            }

            $urls = resolveBracketUrls($row);
            $participantCount = 0;
            if (isBaseTableExists($conn, $row['participant_table'])) {
                $cRes = $conn->query("SELECT COUNT(*) FROM `{$row['participant_table']}`");
                if ($cRes) {
                    $participantCount = (int) $cRes->fetch_row()[0];
                }
            }

            $list[] = array_merge($row, $urls, ['participant_count' => $participantCount]);
        }
    }
    return $list;
}

function getKategoriConfig($kategori, ?mysqli $conn = null)
{
    if ($conn === null && isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof mysqli) {
        $conn = $GLOBALS['conn'];
    }

    if ($conn instanceof mysqli) {
        $stmt = $conn->prepare("
            SELECT id, nama, slug, icon, bracket_mode, participant_table, bracket_key
            FROM categories
            WHERE use_bracket = 1 AND (bracket_key = ? OR nama = ? OR slug = ?)
            LIMIT 1
        ");
        if ($stmt) {
            $stmt->bind_param("sss", $kategori, $kategori, $kategori);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                $table = !empty($row['participant_table'])
                    ? $row['participant_table']
                    : sanitizeParticipantTableName($row['slug']);
                $mode = (!empty($row['bracket_mode']) && $row['bracket_mode'] !== 'none')
                    ? $row['bracket_mode']
                    : 'knockout';
                $bracketKey = !empty($row['bracket_key']) ? $row['bracket_key'] : $row['nama'];
                return [
                    'id'          => (int) $row['id'],
                    'nama'        => $row['nama'],
                    'slug'        => $row['slug'],
                    'icon'        => $row['icon'] ?: 'fa-robot',
                    'table'       => $table,
                    'mode'        => $mode,
                    'bracket_key' => $bracketKey,
                    'urls'        => resolveBracketUrls(array_merge($row, [
                        'participant_table' => $table,
                        'bracket_mode'      => $mode,
                    ])),
                ];
            }
        }
    }

    $map = [
        'Sumo 1 Kg' => ['table'=>'sumo_1kg','mode'=>'group_knockout','slug'=>'sumo-1kg','nama'=>'Sumo 1 Kg','bracket_key'=>'Sumo 1 Kg'],
        'Sumo Basic' => ['table'=>'sumo_basic','mode'=>'group','slug'=>'sumo-basic','nama'=>'Sumo Basic','bracket_key'=>'Sumo Basic'],
        'Robot Soccer Junior' => ['table'=>'robot_soccer_junior','mode'=>'knockout','slug'=>'robot-soccer-junior','nama'=>'Robot Soccer Junior','bracket_key'=>'Robot Soccer Junior'],
        'Robot Soccer Senior' => ['table'=>'robot_soccer_open_senior','mode'=>'knockout','slug'=>'robot-soccer-open-senior','nama'=>'Robot Soccer Open Senior','bracket_key'=>'Robot Soccer Senior'],
    ];
    return $map[$kategori] ?? null;
}

function getPeserta(mysqli $conn, string $table): array
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        throw new InvalidArgumentException('Nama tabel peserta tidak valid.');
    }

    $data=[];
    $q=$conn->query("SELECT * FROM `{$table}` ORDER BY id ASC");
    if (!$q) {
        throw new RuntimeException('Gagal membaca peserta: ' . $conn->error);
    }
    while($r=$q->fetch_assoc()){
        $data[]=$r;
    }
    return $data;
}

function shufflePeserta(array $peserta): array
{
    shuffle($peserta);
    return $peserta;
}

function generateGroup(array $peserta,int $jumlahGroup=4): array
{
    $groups=[];
    for($i=0;$i<$jumlahGroup;$i++){
        $groups[chr(65+$i)]=[];
    }

    $i=0;
    foreach($peserta as $p){
        $key=array_keys($groups)[$i % $jumlahGroup];
        $groups[$key][]=$p;
        $i++;
    }

    return $groups;
}

function generateRoundRobin(array $group): array
{
    $match=[];

    $n=count($group);

    for($i=0;$i<$n;$i++){
        for($j=$i+1;$j<$n;$j++){
            $match[]=[
                'team1'=>$group[$i],
                'team2'=>$group[$j],
                'score1'=>0,
                'score2'=>0,
                'winner'=>null
            ];
        }
    }

    return $match;
}

function generateKnockout(array $peserta): array
{
    $match=[];

    for($i=0;$i<count($peserta);$i+=2){

        $match[]=[
            'team1'=>$peserta[$i] ?? null,
            'team2'=>$peserta[$i+1] ?? null,
            'score1'=>0,
            'score2'=>0,
            'winner'=>null
        ];
    }

    return $match;
}

function autoBye(array &$match): void
{
    foreach($match as &$m){
        if($m['team1'] && !$m['team2']){
            $m['winner']=$m['team1'];
        }
    }
}

function updateScore(array &$match,int $index,int $s1,int $s2): void
{
    if(!isset($match[$index])) return;

    $match[$index]['score1']=$s1;
    $match[$index]['score2']=$s2;

    if($s1>$s2){
        $match[$index]['winner']=$match[$index]['team1'];
    }elseif($s2>$s1){
        $match[$index]['winner']=$match[$index]['team2'];
    }
}

function getStandings(array $matches): array
{
    $table=[];

    foreach($matches as $m){

        foreach(['team1','team2'] as $side){

            if(empty($m[$side])) continue;

            $id=$m[$side]['id'];
            $nama=$m[$side]['nama_peserta'];

            if(!isset($table[$id])){
                $table[$id]=[
                    'nama'=>$nama,
                    'main'=>0,
                    'menang'=>0,
                    'kalah'=>0,
                    'seri'=>0,
                    'poin'=>0
                ];
            }
        }

        if(!$m['winner']) continue;

        $t1=$m['team1']['id'];
        $t2=$m['team2']['id'];

        $table[$t1]['main']++;
        $table[$t2]['main']++;

        if($m['winner']['id']==$t1){
            $table[$t1]['menang']++;
            $table[$t2]['kalah']++;
            $table[$t1]['poin']+=3;
        }else{
            $table[$t2]['menang']++;
            $table[$t1]['kalah']++;
            $table[$t2]['poin']+=3;
        }
    }

    usort($table,function($a,$b){
        return $b['poin'] <=> $a['poin'];
    });

    return $table;
}

function getJuaraGroup(array $standing,int $ambil=2): array
{
    return array_slice($standing,0,$ambil);
}

/**
 * Render badge status pertandingan yang konsisten untuk semua halaman bagan.
 */
function renderMatchStatusBadge(string $status, string $winnerLabel = ''): string
{
    if ($status === 'Selesai') {
        $text = $winnerLabel !== ''
            ? '<i class="fas fa-trophy text-warning me-1"></i> ' . htmlspecialchars($winnerLabel, ENT_QUOTES, 'UTF-8')
            : '<i class="fas fa-check-circle me-1"></i> Selesai';
        return '<span class="badge bg-success bg-opacity-25 text-success border border-success px-2 py-1" style="font-size: 11px;">' . $text . '</span>';
    }

    if ($status === 'Berlangsung') {
        return '<span class="badge bg-warning text-dark border border-warning fw-bold px-2 py-1" style="font-size: 11px;">'
            . '<i class="fas fa-circle text-danger me-1" style="font-size: 8px; vertical-align: middle;"></i> Berlangsung'
            . '</span>';
    }

    return '<span class="badge bg-secondary bg-opacity-20 text-secondary border border-secondary px-2 py-1" style="font-size: 11px;">'
        . '<i class="fas fa-clock me-1"></i> Belum'
        . '</span>';
}

function resetKnockoutMatchState(mysqli $conn, string $categoryKey, int $matchId): void
{
    $stmt = $conn->prepare("
        UPDATE knockout_matches
        SET score1 = 0, score2 = 0, winner_id = NULL, status = 'Belum'
        WHERE id = ? AND kategori = ?
    ");
    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan reset pertandingan knockout: ' . $conn->error);
    }

    $stmt->bind_param('is', $matchId, $categoryKey);
    if (!$stmt->execute()) {
        throw new RuntimeException('Gagal mereset pertandingan knockout: ' . $stmt->error);
    }
    $stmt->close();
}

function resetKnockoutSuccessors(mysqli $conn, string $categoryKey, int $sourceMatchId): void
{
    $stmt = $conn->prepare("
        SELECT round_no, match_no
        FROM knockout_matches
        WHERE id = ? AND kategori = ?
        LIMIT 1
    ");
    if (!$stmt) {
        throw new RuntimeException('Gagal membaca babak pertandingan knockout: ' . $conn->error);
    }

    $stmt->bind_param('is', $sourceMatchId, $categoryKey);
    if (!$stmt->execute()) {
        throw new RuntimeException('Gagal membaca babak pertandingan knockout: ' . $stmt->error);
    }
    $match = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$match) {
        return;
    }

    $nextRound = (int) $match['round_no'] + 1;
    $nextMatchNo = (int) ceil((int) $match['match_no'] / 2);
    $stmt = $conn->prepare("
        SELECT id
        FROM knockout_matches
        WHERE kategori = ? AND round_no = ? AND match_no = ?
        LIMIT 1
    ");
    if (!$stmt) {
        throw new RuntimeException('Gagal mencari pertandingan knockout berikutnya: ' . $conn->error);
    }

    $stmt->bind_param('sii', $categoryKey, $nextRound, $nextMatchNo);
    if (!$stmt->execute()) {
        throw new RuntimeException('Gagal mencari pertandingan knockout berikutnya: ' . $stmt->error);
    }
    $nextMatch = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($nextMatch) {
        resetKnockoutMatchState($conn, $categoryKey, (int) $nextMatch['id']);
        resetKnockoutSuccessors($conn, $categoryKey, (int) $nextMatch['id']);
    }
}

function clearKnockoutMatchSlot(mysqli $conn, string $categoryKey, int $matchId, string $slot): void
{
    if (!in_array($slot, ['team1_id', 'team2_id'], true)) {
        throw new InvalidArgumentException('Slot peserta knockout tidak valid.');
    }

    $stmt = $conn->prepare("
        UPDATE knockout_matches
        SET {$slot} = NULL, score1 = 0, score2 = 0, winner_id = NULL, status = 'Belum'
        WHERE id = ? AND kategori = ?
    ");
    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan pembaruan jalur knockout: ' . $conn->error);
    }

    $stmt->bind_param('is', $matchId, $categoryKey);
    if (!$stmt->execute()) {
        throw new RuntimeException('Gagal memperbarui jalur knockout: ' . $stmt->error);
    }
    $stmt->close();
}

function clearKnockoutSuccessors(mysqli $conn, string $categoryKey, int $sourceMatchId): void
{
    $stmt = $conn->prepare("
        SELECT round_no, match_no
        FROM knockout_matches
        WHERE id = ? AND kategori = ?
        LIMIT 1
    ");
    if (!$stmt) {
        throw new RuntimeException('Gagal membaca jalur pertandingan knockout: ' . $conn->error);
    }

    $stmt->bind_param('is', $sourceMatchId, $categoryKey);
    if (!$stmt->execute()) {
        throw new RuntimeException('Gagal membaca jalur pertandingan knockout: ' . $stmt->error);
    }
    $match = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$match || (int) $match['round_no'] <= 0 || (int) $match['match_no'] <= 0) {
        return;
    }

    $nextRound = (int) $match['round_no'] + 1;
    $nextMatchNo = (int) ceil((int) $match['match_no'] / 2);
    $stmt = $conn->prepare("
        SELECT id
        FROM knockout_matches
        WHERE kategori = ? AND round_no = ? AND match_no = ?
        LIMIT 1
    ");
    if (!$stmt) {
        throw new RuntimeException('Gagal mencari pertandingan knockout berikutnya: ' . $conn->error);
    }

    $stmt->bind_param('sii', $categoryKey, $nextRound, $nextMatchNo);
    if (!$stmt->execute()) {
        throw new RuntimeException('Gagal mencari pertandingan knockout berikutnya: ' . $stmt->error);
    }
    $nextMatch = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($nextMatch) {
        $nextSlot = ((int) $match['match_no'] % 2 === 1) ? 'team1_id' : 'team2_id';
        $nextMatchId = (int) $nextMatch['id'];
        clearKnockoutMatchSlot($conn, $categoryKey, $nextMatchId, $nextSlot);
        resetKnockoutSuccessors($conn, $categoryKey, $nextMatchId);
    }
}

function resetKnockoutMatchAndSuccessors(mysqli $conn, string $categoryKey, int $matchId): void
{
    resetKnockoutMatchState($conn, $categoryKey, $matchId);
    resetKnockoutSuccessors($conn, $categoryKey, $matchId);
}

function getBracketParticipantHash(array $participants): string
{
    $ids = array_map(static function (array $participant): int {
        return (int) $participant['id'];
    }, $participants);
    sort($ids, SORT_NUMERIC);
    return hash('sha256', implode(',', $ids));
}

function getBracketPhaseState(mysqli $conn, array $config, string $phase): array
{
    $participants = getPeserta($conn, $config['table']);
    $participantHash = getBracketParticipantHash($participants);
    $matchTable = $phase === 'group' ? 'group_matches' : 'knockout_matches';
    $state = [
        'participant_hash' => $participantHash,
        'confirmed' => false,
        'has_state' => false,
        'has_matches' => false,
    ];

    $hasStartedMatches = false;
    if (isBaseTableExists($conn, $matchTable)) {
        $matchStmt = $conn->prepare(
            "SELECT COUNT(*) AS total, SUM(CASE WHEN status IN ('Berlangsung', 'Selesai') THEN 1 ELSE 0 END) AS started
             FROM `{$matchTable}` WHERE kategori = ?"
        );
        if (!$matchStmt) {
            throw new RuntimeException('Gagal memeriksa pertandingan bagan: ' . $conn->error);
        }
        $kategori = (string) $config['bracket_key'];
        $matchStmt->bind_param('s', $kategori);
        if (!$matchStmt->execute()) {
            throw new RuntimeException('Gagal memeriksa pertandingan bagan: ' . $matchStmt->error);
        }
        $matchSummary = $matchStmt->get_result()->fetch_assoc();
        $matchStmt->close();
        $state['has_matches'] = (int) $matchSummary['total'] > 0;
        $hasStartedMatches = (int) ($matchSummary['started'] ?? 0) > 0;
    }

    $stmt = $conn->prepare(
        "SELECT participant_hash, confirmed_hash FROM bracket_category_state WHERE category_id = ? AND phase = ? LIMIT 1"
    );
    if (!$stmt) {
        throw new RuntimeException('Tabel status bagan belum tersedia. Jalankan migrasi 20261202_auto_bracket_generation.sql.');
    }

    $categoryId = (int) $config['id'];
    $stmt->bind_param('is', $categoryId, $phase);
    if (!$stmt->execute()) {
        throw new RuntimeException('Gagal membaca status konfirmasi bagan: ' . $stmt->error);
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row) {
        $state['has_state'] = true;
        $state['confirmed'] = hash_equals(
            (string) $row['participant_hash'],
            $participantHash
        ) && !empty($row['confirmed_hash']) && hash_equals(
            (string) $row['confirmed_hash'],
            $participantHash
        );
    } elseif ($state['has_matches']) {
        setBracketPhaseState(
            $conn,
            (int) $config['id'],
            $phase,
            $participantHash,
            $hasStartedMatches
        );
        $state['has_state'] = true;
        $state['confirmed'] = $hasStartedMatches;
    }

    return $state;
}

function setBracketPhaseState(mysqli $conn, int $categoryId, string $phase, string $participantHash, bool $confirmed = false): void
{
    $confirmedHash = $confirmed ? $participantHash : null;
    $stmt = $conn->prepare("
        INSERT INTO bracket_category_state (category_id, phase, participant_hash, confirmed_hash, confirmed_at)
        VALUES (?, ?, ?, ?, " . ($confirmed ? 'NOW()' : 'NULL') . ")
        ON DUPLICATE KEY UPDATE
            participant_hash = VALUES(participant_hash),
            confirmed_hash = VALUES(confirmed_hash),
            confirmed_at = VALUES(confirmed_at),
            updated_at = NOW()
    ");
    if (!$stmt) {
        throw new RuntimeException('Tabel status bagan belum tersedia. Jalankan migrasi 20261202_auto_bracket_generation.sql.');
    }
    $stmt->bind_param('isss', $categoryId, $phase, $participantHash, $confirmedHash);
    if (!$stmt->execute()) {
        throw new RuntimeException('Gagal menyimpan status bagan: ' . $stmt->error);
    }
    $stmt->close();
}

function confirmBracketPhase(mysqli $conn, array $config, string $phase): bool
{
    $state = getBracketPhaseState($conn, $config, $phase);
    if (!$state['has_state']) {
        return false;
    }

    $matchTable = $phase === 'group' ? 'group_matches' : 'knockout_matches';
    if (!isBaseTableExists($conn, $matchTable)) {
        return false;
    }
    $matchCheck = $conn->prepare("SELECT COUNT(*) AS total FROM `{$matchTable}` WHERE kategori = ?");
    if (!$matchCheck) {
        throw new RuntimeException('Gagal memeriksa bagan sebelum konfirmasi: ' . $conn->error);
    }
    $kategori = (string) $config['bracket_key'];
    $matchCheck->bind_param('s', $kategori);
    if (!$matchCheck->execute()) {
        throw new RuntimeException('Gagal memeriksa bagan sebelum konfirmasi: ' . $matchCheck->error);
    }
    $hasMatches = (int) $matchCheck->get_result()->fetch_assoc()['total'] > 0;
    $matchCheck->close();
    if (!$hasMatches) {
        return false;
    }

    $stmt = $conn->prepare("
        UPDATE bracket_category_state
        SET confirmed_hash = participant_hash, confirmed_at = NOW(), updated_at = NOW()
        WHERE category_id = ? AND phase = ? AND participant_hash = ?
    ");
    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan konfirmasi bagan: ' . $conn->error);
    }
    $categoryId = (int) $config['id'];
    $stmt->bind_param('iss', $categoryId, $phase, $state['participant_hash']);
    if (!$stmt->execute()) {
        throw new RuntimeException('Gagal mengonfirmasi bagan: ' . $stmt->error);
    }
    $confirmed = $stmt->affected_rows > 0;
    $stmt->close();

    return $confirmed || $state['confirmed'];
}

function bracketPhaseHasStarted(mysqli $conn, string $table, string $kategori): bool
{
    if (!in_array($table, ['group_matches', 'knockout_matches'], true) || !isBaseTableExists($conn, $table)) {
        return false;
    }
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS started
        FROM `{$table}`
        WHERE kategori = ?
          AND (status IN ('Berlangsung', 'Selesai') OR COALESCE(score1, 0) <> 0 OR COALESCE(score2, 0) <> 0)
    ");
    if (!$stmt) {
        throw new RuntimeException('Gagal memeriksa status pertandingan: ' . $conn->error);
    }
    $stmt->bind_param('s', $kategori);
    if (!$stmt->execute()) {
        throw new RuntimeException('Gagal memeriksa status pertandingan: ' . $stmt->error);
    }
    $started = (int) $stmt->get_result()->fetch_assoc()['started'] > 0;
    $stmt->close();
    return $started;
}

function assertBracketCanBeRegenerated(mysqli $conn, array $config): void
{
    $phases = $config['mode'] === 'group'
        ? ['group_matches']
        : ($config['mode'] === 'group_knockout'
            ? ['group_matches', 'knockout_matches']
            : ['knockout_matches']);

    foreach ($phases as $table) {
        if (bracketPhaseHasStarted($conn, $table, (string) $config['bracket_key'])) {
            throw new RuntimeException('Bagan tidak dapat diperbarui karena pertandingan pada kategori ini sudah dimulai.');
        }
    }
}

function deleteCategoryMatches(mysqli $conn, string $table, string $kategori, string $source): void
{
    if (!isBaseTableExists($conn, $table)) {
        return;
    }

    if (isBaseTableExists($conn, 'match_schedule_times')) {
        $schedule = $conn->prepare("DELETE FROM match_schedule_times WHERE source = ? AND category_key = ?");
        if (!$schedule) {
            throw new RuntimeException('Gagal menyiapkan penghapusan jadwal lama: ' . $conn->error);
        }
        $schedule->bind_param('ss', $source, $kategori);
        if (!$schedule->execute()) {
            throw new RuntimeException('Gagal menghapus jadwal lama: ' . $schedule->error);
        }
        $schedule->close();
    }

    $stmt = $conn->prepare("DELETE FROM `{$table}` WHERE kategori = ?");
    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan pembaruan bagan: ' . $conn->error);
    }
    $stmt->bind_param('s', $kategori);
    if (!$stmt->execute()) {
        throw new RuntimeException('Gagal menghapus bagan lama: ' . $stmt->error);
    }
    $stmt->close();
}

function generateKnockoutBracket(mysqli $conn, string $kategori, array $participantIds, bool $shuffle = true): void
{
    if ($shuffle) {
        shuffle($participantIds);
    }
    $participantCount = count($participantIds);
    if ($participantCount < 2) {
        return;
    }
    if ($participantCount > 64) {
        throw new RuntimeException('Maksimal 64 peserta untuk bagan knockout.');
    }

    $size = 1;
    while ($size < $participantCount) {
        $size *= 2;
    }
    $roundCount = (int) log($size, 2);
    $byeCount = $size - $participantCount;
    $firstRound = [];
    $firstRoundMatchCount = (int) ($size / 2);
    $byeMatchNumbers = [];
    for ($i = 0; $i < $byeCount; $i++) {
        $byeMatchNumbers[] = (int) floor(($i + 0.5) * $firstRoundMatchCount / $byeCount) + 1;
    }
    $byeMatches = array_fill_keys($byeMatchNumbers, true);
    $participantIndex = 0;
    for ($matchNo = 1; $matchNo <= $firstRoundMatchCount; $matchNo++) {
        $team1 = (int) $participantIds[$participantIndex++];
        $team2 = null;
        if (!isset($byeMatches[$matchNo])) {
            $team2 = (int) $participantIds[$participantIndex++];
        } elseif (random_int(0, 1) === 1) {
            $team2 = $team1;
            $team1 = null;
        }
        $firstRound[$matchNo] = [$team1, $team2];
    }

    $matchIds = [];
    for ($round = 1; $round <= $roundCount; $round++) {
        $matchesThisRound = (int) ($size / (2 ** $round));
        $roundSlots = (int) ($size / (2 ** ($round - 1)));
        $stage = $round === $roundCount
            ? 'Final'
            : ($roundSlots === 4 ? 'Semifinal'
                : ($roundSlots === 8 ? 'Perempat Final'
                    : ($roundSlots >= 16 ? 'Babak ' . $roundSlots . ' Besar' : 'Babak ' . $round)));
        for ($matchNo = 1; $matchNo <= $matchesThisRound; $matchNo++) {
            $team1 = $round === 1 ? $firstRound[$matchNo][0] : null;
            $team2 = $round === 1 ? $firstRound[$matchNo][1] : null;
            $stmt = $conn->prepare("
                INSERT INTO knockout_matches
                    (kategori, babak, stage, round_no, match_no, team1_id, team2_id, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'Belum')
            ");
            if (!$stmt) {
                throw new RuntimeException('Gagal menyiapkan pertandingan knockout: ' . $conn->error);
            }
            $stmt->bind_param('sssiiii', $kategori, $stage, $stage, $round, $matchNo, $team1, $team2);
            if (!$stmt->execute()) {
                throw new RuntimeException('Gagal membuat pertandingan knockout: ' . $stmt->error);
            }
            $matchIds[$round][$matchNo] = (int) $stmt->insert_id;
            $stmt->close();
        }
    }

    foreach ($firstRound as $matchNo => [$team1, $team2]) {
        if ($team1 !== null && $team2 !== null) {
            continue;
        }
        $winner = $team1 ?? $team2;
        $stmt = $conn->prepare("UPDATE knockout_matches SET winner_id = ? WHERE id = ?");
        $stmt->bind_param('ii', $winner, $matchIds[1][$matchNo]);
        if (!$stmt->execute()) {
            throw new RuntimeException('Gagal memajukan peserta BYE: ' . $stmt->error);
        }
        $stmt->close();

        if ($roundCount > 1) {
            $nextMatchNo = (int) ceil($matchNo / 2);
            $nextColumn = $matchNo % 2 === 1 ? 'team1_id' : 'team2_id';
            $nextId = $matchIds[2][$nextMatchNo];
            $stmt = $conn->prepare("UPDATE knockout_matches SET {$nextColumn} = ? WHERE id = ?");
            $stmt->bind_param('ii', $winner, $nextId);
            if (!$stmt->execute()) {
                throw new RuntimeException('Gagal memajukan peserta BYE: ' . $stmt->error);
            }
            $stmt->close();
        }
    }
}

function addKnockoutBronzeMatch(mysqli $conn, string $kategori): void
{
    $stmt = $conn->prepare("
        INSERT INTO knockout_matches
            (kategori, babak, stage, round_no, match_no, status)
        VALUES (?, 'Juara 3', 'Juara 3', 2, 2, 'Belum')
    ");
    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan pertandingan perebutan juara 3: ' . $conn->error);
    }
    $stmt->bind_param('s', $kategori);
    if (!$stmt->execute()) {
        throw new RuntimeException('Gagal membuat pertandingan perebutan juara 3: ' . $stmt->error);
    }
    $stmt->close();
}

function generateAutomaticCategoryBracket(mysqli $conn, array $config): void
{
    if (empty($config['id']) || (int) $config['id'] <= 0) {
        throw new RuntimeException('Kategori bagan belum memiliki ID database. Jalankan migrasi kategori bagan terlebih dahulu.');
    }
    assertBracketCanBeRegenerated($conn, $config);
    $participants = getPeserta($conn, $config['table']);
    $participantHash = getBracketParticipantHash($participants);
    $participantIds = array_map(static function (array $participant): int {
        return (int) $participant['id'];
    }, $participants);
    $categoryId = (int) $config['id'];
    $kategori = (string) $config['bracket_key'];
    $mode = (string) $config['mode'];

    if ($mode === 'group' || $mode === 'group_knockout') {
        deleteCategoryMatches($conn, 'group_matches', $kategori, 'group');
        if (count($participants) >= 2) {
            $groupCount = $mode === 'group_knockout'
                ? (count($participants) >= 4 ? 2 : 1)
                : max(1, min(8, (int) ceil(count($participants) / 4)));
            shuffle($participants);
            $groups = generateGroup($participants, $groupCount);
            $stmt = $conn->prepare("
                INSERT INTO group_matches (kategori, group_name, team1_id, team2_id, status)
                VALUES (?, ?, ?, ?, 'Belum')
            ");
            if (!$stmt) {
                throw new RuntimeException('Gagal menyiapkan pertandingan grup: ' . $conn->error);
            }
            foreach ($groups as $groupName => $members) {
                for ($i = 0; $i < count($members); $i++) {
                    for ($j = $i + 1; $j < count($members); $j++) {
                        $team1 = (int) $members[$i]['id'];
                        $team2 = (int) $members[$j]['id'];
                        $stmt->bind_param('ssii', $kategori, $groupName, $team1, $team2);
                        if (!$stmt->execute()) {
                            throw new RuntimeException('Gagal membuat pertandingan grup: ' . $stmt->error);
                        }
                    }
                }
            }
            $stmt->close();
        }
        setBracketPhaseState($conn, $categoryId, 'group', $participantHash);

        if ($mode === 'group_knockout') {
            deleteCategoryMatches($conn, 'knockout_matches', $kategori, 'knockout');
            if (isBaseTableExists($conn, 'bracket_category_state')) {
                $stmt = $conn->prepare("DELETE FROM bracket_category_state WHERE category_id = ? AND phase = 'knockout'");
                $stmt->bind_param('i', $categoryId);
                $stmt->execute();
                $stmt->close();
            }
        }
        return;
    }

    deleteCategoryMatches($conn, 'knockout_matches', $kategori, 'knockout');
    if (count($participantIds) >= 2) {
        generateKnockoutBracket($conn, $kategori, $participantIds);
        if (count($participantIds) === 4) {
            addKnockoutBronzeMatch($conn, $kategori);
        }
    }
    setBracketPhaseState($conn, $categoryId, 'knockout', $participantHash);
}

function generateGroupKnockoutPhase(mysqli $conn, array $config): bool
{
    if (($config['mode'] ?? '') !== 'group_knockout' || !isBaseTableExists($conn, 'group_matches')) {
        return false;
    }
    if (empty($config['id']) || (int) $config['id'] <= 0) {
        throw new RuntimeException('Kategori bagan belum memiliki ID database. Jalankan migrasi kategori bagan terlebih dahulu.');
    }
    if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $config['table'])) {
        throw new InvalidArgumentException('Nama tabel peserta tidak valid.');
    }

    $kategori = (string) $config['bracket_key'];
    $countStmt = $conn->prepare("
        SELECT COUNT(*) AS total,
               SUM(CASE WHEN status = 'Selesai' THEN 1 ELSE 0 END) AS completed
        FROM group_matches WHERE kategori = ?
    ");
    if (!$countStmt) {
        throw new RuntimeException('Gagal memeriksa penyelesaian group stage: ' . $conn->error);
    }
    $countStmt->bind_param('s', $kategori);
    if (!$countStmt->execute()) {
        throw new RuntimeException('Gagal memeriksa penyelesaian group stage: ' . $countStmt->error);
    }
    $counts = $countStmt->get_result()->fetch_assoc();
    $countStmt->close();
    if ((int) $counts['total'] === 0 || (int) $counts['total'] !== (int) $counts['completed']) {
        return false;
    }

    $groupStmt = $conn->prepare("SELECT DISTINCT group_name FROM group_matches WHERE kategori = ? ORDER BY group_name");
    if (!$groupStmt) {
        throw new RuntimeException('Gagal membaca daftar grup: ' . $conn->error);
    }
    $groupStmt->bind_param('s', $kategori);
    if (!$groupStmt->execute()) {
        throw new RuntimeException('Gagal membaca daftar grup: ' . $groupStmt->error);
    }
    $groupResult = $groupStmt->get_result();
    $groups = [];
    while ($row = $groupResult->fetch_assoc()) {
        $groups[] = (string) $row['group_name'];
    }
    $groupStmt->close();
    if (count($groups) !== 2) {
        return false;
    }

    $ranked = [];
    foreach ($groups as $groupName) {
        $sql = "
            SELECT p.id,
                   SUM(CASE WHEN gm.winner_id = p.id THEN 3 ELSE 0 END) AS points,
                   SUM(CASE WHEN gm.winner_id = p.id THEN 1 ELSE 0 END) AS wins,
                   SUM(CASE WHEN gm.team1_id = p.id THEN gm.score1 - gm.score2
                            WHEN gm.team2_id = p.id THEN gm.score2 - gm.score1 ELSE 0 END) AS difference
            FROM `{$config['table']}` p
            JOIN group_matches gm ON (gm.team1_id = p.id OR gm.team2_id = p.id)
            WHERE gm.kategori = ? AND gm.group_name = ?
            GROUP BY p.id
            ORDER BY points DESC, wins DESC, difference DESC, p.id ASC
            LIMIT 2
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Gagal menyiapkan klasemen grup: ' . $conn->error);
        }
        $stmt->bind_param('ss', $kategori, $groupName);
        if (!$stmt->execute()) {
            throw new RuntimeException('Gagal membaca klasemen grup: ' . $stmt->error);
        }
        $result = $stmt->get_result();
        $ranked[$groupName] = [];
        while ($row = $result->fetch_assoc()) {
            $ranked[$groupName][] = (int) $row['id'];
        }
        $stmt->close();
    }
    if (count($ranked[$groups[0]]) < 2 || count($ranked[$groups[1]]) < 2) {
        return false;
    }

    if (bracketPhaseHasStarted($conn, 'knockout_matches', $kategori)) {
        throw new RuntimeException('Hasil grup tidak dapat mengubah bagan knockout karena pertandingan knockout sudah dimulai.');
    }
    deleteCategoryMatches($conn, 'knockout_matches', $kategori, 'knockout');
    $qualifiers = [
        $ranked[$groups[0]][0],
        $ranked[$groups[1]][1],
        $ranked[$groups[1]][0],
        $ranked[$groups[0]][1],
    ];
    generateKnockoutBracket($conn, $kategori, $qualifiers, false);
    addKnockoutBronzeMatch($conn, $kategori);
    $participants = getPeserta($conn, $config['table']);
    setBracketPhaseState($conn, (int) $config['id'], 'knockout', getBracketParticipantHash($participants));
    return true;
}
?>
