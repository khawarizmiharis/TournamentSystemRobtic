<?php
require_once __DIR__ . '/match_schedule.php';

function ensureSessionScheduleConfigTable(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS session_schedule_configs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            category_table VARCHAR(120) NOT NULL UNIQUE,
            category_slug VARCHAR(150) NOT NULL DEFAULT '',
            start_time TIME NOT NULL DEFAULT '08:00:00',
            slot_duration_minutes INT NOT NULL DEFAULT 15,
            break_minutes INT NOT NULL DEFAULT 5,
            max_per_session INT NOT NULL DEFAULT 4,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function isHeadToHeadSessionTable(string $table): bool
{
    return in_array($table, [
        'sumo_1kg',
        'sumo_basic',
        'robot_soccer_junior',
        'robot_soccer_open_senior',
    ], true);
}

function getSessionScheduleConfig(mysqli $conn, string $table, string $slug = ''): array
{
    ensureSessionScheduleConfigTable($conn);

    $defaultMax = isHeadToHeadSessionTable($table) ? 2 : 4;
    $config = [
        'category_table'        => $table,
        'category_slug'         => $slug,
        'start_time'            => '08:00',
        'slot_duration_minutes' => 15,
        'break_minutes'         => 5,
        'max_per_session'       => $defaultMax,
    ];

    $stmt = $conn->prepare("
        SELECT category_slug, TIME_FORMAT(start_time, '%H:%i') AS start_time, slot_duration_minutes, break_minutes, max_per_session
        FROM session_schedule_configs
        WHERE category_table = ?
        LIMIT 1
    ");
    if ($stmt) {
        $stmt->bind_param('s', $table);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row) {
            $config['category_slug']         = $row['category_slug'] ?: $slug;
            $config['start_time']            = $row['start_time'] ?: '08:00';
            $config['slot_duration_minutes'] = max(1, (int) $row['slot_duration_minutes']);
            $config['break_minutes']         = max(0, (int) $row['break_minutes']);
            $config['max_per_session']       = max(1, (int) $row['max_per_session']);
        }
    }

    return $config;
}

function saveSessionScheduleConfig(
    mysqli $conn,
    string $table,
    string $slug,
    string $startTime,
    int $slotMinutes,
    int $breakMinutes,
    int $maxPerSession
): void {
    ensureSessionScheduleConfigTable($conn);

    if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $startTime)) {
        throw new InvalidArgumentException('Format jam mulai harus HH:MM.');
    }

    $timeDb       = $startTime . ':00';
    $slotMinutes  = max(1, min(240, $slotMinutes));
    $breakMinutes = max(0, min(120, $breakMinutes));
    $maxPerSession = max(1, min(100, $maxPerSession));

    $stmt = $conn->prepare("
        INSERT INTO session_schedule_configs
            (category_table, category_slug, start_time, slot_duration_minutes, break_minutes, max_per_session)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            category_slug = VALUES(category_slug),
            start_time = VALUES(start_time),
            slot_duration_minutes = VALUES(slot_duration_minutes),
            break_minutes = VALUES(break_minutes),
            max_per_session = VALUES(max_per_session)
    ");
    $stmt->bind_param('sssiii', $table, $slug, $timeDb, $slotMinutes, $breakMinutes, $maxPerSession);
    $stmt->execute();
    $stmt->close();
}

function computeSlotTime(string $startTime, int $slotIndex, int $slotMinutes, int $breakMinutes): string
{
    [$h, $m] = array_map('intval', explode(':', $startTime));
    $totalMinutes = ($h * 60 + $m) + ($slotIndex * ($slotMinutes + $breakMinutes));
    $totalMinutes = $totalMinutes % (24 * 60);
    $outH = (int) floor($totalMinutes / 60);
    $outM = $totalMinutes % 60;
    return sprintf('%02d:%02d', $outH, $outM);
}

/**
 * Otomatis menentukan sesi dan waktu perlombaan untuk peserta yang baru diinput.
 */
function assignAutoSessionForParticipant(mysqli $conn, string $table, int $participantId, string $slug = ''): array
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || $participantId <= 0) {
        return ['sesi' => 'Sesi 1', 'waktu_mulai' => '08:00'];
    }

    $config = getSessionScheduleConfig($conn, $table, $slug);
    $maxPerSession = isHeadToHeadSessionTable($table) ? 2 : max(1, (int) $config['max_per_session']);

    // Hitung posisi peserta (0-based)
    $stmtCnt = $conn->prepare("SELECT COUNT(*) FROM `{$table}` WHERE id < ?");
    $stmtCnt->bind_param('i', $participantId);
    $stmtCnt->execute();
    $index = (int) $stmtCnt->get_result()->fetch_row()[0];
    $stmtCnt->close();

    $sessionNumber = (int) floor($index / $maxPerSession) + 1;
    $sesiLabel     = 'Sesi ' . $sessionNumber;

    $stmtUp = $conn->prepare("UPDATE `{$table}` SET sesi_pertandingan = ? WHERE id = ?");
    $stmtUp->bind_param('si', $sesiLabel, $participantId);
    $stmtUp->execute();
    $stmtUp->close();

    $slotIndex = isHeadToHeadSessionTable($table) ? ($sessionNumber - 1) : $index;
    $slotTime  = computeSlotTime(
        $config['start_time'],
        $slotIndex,
        (int) $config['slot_duration_minutes'],
        (int) $config['break_minutes']
    );

    // Jika head-to-head dan ada peserta belum berpasangan di sesi yang sama, pasangkan otomatis
    $scheduleId = $participantId;
    if (isHeadToHeadSessionTable($table)) {
        $stmtOpp = $conn->prepare("
            SELECT id FROM `{$table}`
            WHERE id <> ? AND sesi_pertandingan = ? AND (lawan_id IS NULL OR lawan_id = 0)
            ORDER BY id ASC LIMIT 1
        ");
        $stmtOpp->bind_param('is', $participantId, $sesiLabel);
        $stmtOpp->execute();
        $opp = $stmtOpp->get_result()->fetch_assoc();
        $stmtOpp->close();

        if ($opp) {
            $oppId = (int) $opp['id'];
            $u1 = $conn->prepare("UPDATE `{$table}` SET lawan_id = ? WHERE id = ?");
            $u1->bind_param('ii', $oppId, $participantId);
            $u1->execute();
            $u1->close();

            $u2 = $conn->prepare("UPDATE `{$table}` SET lawan_id = ? WHERE id = ?");
            $u2->bind_param('ii', $participantId, $oppId);
            $u2->execute();
            $u2->close();

            $scheduleId = min($participantId, $oppId);
        }
    }

    saveMatchStartTime($conn, 'session', $table, $scheduleId, $slotTime);

    return ['sesi' => $sesiLabel, 'waktu_mulai' => $slotTime];
}

/**
 * Mengacak urutan peserta, membagi ke dalam sesi otomatis, dan menentukan jadwal waktu setiap peserta.
 */
function randomizeAndScheduleCategorySessions(
    mysqli $conn,
    string $table,
    string $slug = '',
    bool $isMatchCategory = false,
    ?array $overrideConfig = null
): array {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        throw new InvalidArgumentException('Nama tabel tidak valid.');
    }

    $config = $overrideConfig ?? getSessionScheduleConfig($conn, $table, $slug);
    $startTime     = $config['start_time'];
    $slotMinutes   = max(1, (int) $config['slot_duration_minutes']);
    $breakMinutes  = max(0, (int) $config['break_minutes']);
    $maxPerSession = $isMatchCategory ? 2 : max(1, (int) $config['max_per_session']);

    $res = $conn->query("SELECT id FROM `{$table}` ORDER BY id ASC");
    $ids = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int) $row['id'];
        }
    }

    if (empty($ids)) {
        return ['total' => 0, 'sessions' => 0];
    }

    // Pengacakan urutan peserta (randomisasi)
    shuffle($ids);

    $conn->begin_transaction();
    try {
        // Bersihkan jadwal sesi lama untuk kategori ini
        $delSched = $conn->prepare("DELETE FROM match_schedule_times WHERE source = 'session' AND category_key = ?");
        if ($delSched) {
            $delSched->bind_param('s', $table);
            $delSched->execute();
            $delSched->close();
        }

        if ($isMatchCategory) {
            $conn->query("UPDATE `{$table}` SET lawan_id = NULL");
            $totalSessions = (int) ceil(count($ids) / 2);

            for ($s = 0; $s < $totalSessions; $s++) {
                $sesiLabel = 'Sesi ' . ($s + 1);
                $slotTime  = computeSlotTime($startTime, $s, $slotMinutes, $breakMinutes);
                $p1 = $ids[$s * 2];
                $p2 = $ids[$s * 2 + 1] ?? null;

                if ($p2 !== null) {
                    $u1 = $conn->prepare("UPDATE `{$table}` SET sesi_pertandingan = ?, lawan_id = ? WHERE id = ?");
                    $u1->bind_param('sii', $sesiLabel, $p2, $p1);
                    $u1->execute();
                    $u1->close();

                    $u2 = $conn->prepare("UPDATE `{$table}` SET sesi_pertandingan = ?, lawan_id = ? WHERE id = ?");
                    $u2->bind_param('sii', $sesiLabel, $p1, $p2);
                    $u2->execute();
                    $u2->close();

                    saveMatchStartTime($conn, 'session', $table, min($p1, $p2), $slotTime);
                } else {
                    $u1 = $conn->prepare("UPDATE `{$table}` SET sesi_pertandingan = ?, lawan_id = NULL WHERE id = ?");
                    $u1->bind_param('si', $sesiLabel, $p1);
                    $u1->execute();
                    $u1->close();

                    saveMatchStartTime($conn, 'session', $table, $p1, $slotTime);
                }
            }

            $conn->commit();
            return ['total' => count($ids), 'sessions' => $totalSessions];
        }

        // Kategori non-match: tiap peserta mendapat sesi + slot waktu berurutan
        $stmtUp = $conn->prepare("UPDATE `{$table}` SET sesi_pertandingan = ? WHERE id = ?");
        $totalSessions = 0;

        foreach ($ids as $idx => $pid) {
            $sessionNum    = (int) floor($idx / $maxPerSession) + 1;
            $totalSessions = max($totalSessions, $sessionNum);
            $sesiLabel     = 'Sesi ' . $sessionNum;
            $slotTime      = computeSlotTime($startTime, $idx, $slotMinutes, $breakMinutes);

            $stmtUp->bind_param('si', $sesiLabel, $pid);
            $stmtUp->execute();

            saveMatchStartTime($conn, 'session', $table, $pid, $slotTime);
        }
        $stmtUp->close();

        $conn->commit();
        return ['total' => count($ids), 'sessions' => $totalSessions];
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}
