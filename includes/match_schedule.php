<?php

function getMatchStartTimes(mysqli $conn, string $source, string $categoryKey): array
{
    $stmt = $conn->prepare("
        SELECT match_id, TIME_FORMAT(waktu_mulai, '%H:%i') AS waktu_mulai
        FROM match_schedule_times
        WHERE source = ? AND category_key = ?
    ");
    $stmt->bind_param("ss", $source, $categoryKey);
    $stmt->execute();

    $times = [];
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $times[(int) $row["match_id"]] = (string) $row["waktu_mulai"];
    }

    $stmt->close();
    return $times;
}

function saveMatchStartTime(mysqli $conn, string $source, string $categoryKey, int $matchId, string $startTime): void
{
    if ($matchId <= 0 || !in_array($source, ["session", "group", "knockout"], true)) {
        throw new InvalidArgumentException("Data jadwal pertandingan tidak valid.");
    }

    if ($startTime !== "" && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $startTime)) {
        throw new InvalidArgumentException("Format waktu harus HH:MM.");
    }

    $value = $startTime === "" ? null : $startTime . ":00";
    $stmt = $conn->prepare("
        INSERT INTO match_schedule_times (source, category_key, match_id, waktu_mulai)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE waktu_mulai = VALUES(waktu_mulai)
    ");
    $stmt->bind_param("ssis", $source, $categoryKey, $matchId, $value);
    $stmt->execute();
    $stmt->close();
}

function startDueScheduledBracketMatches(mysqli $conn): int
{
    $updates = [
        [
            'table' => 'group_matches',
            'source' => 'group',
            'phase' => 'group',
            'modes' => "'group', 'group_knockout'",
        ],
        [
            'table' => 'knockout_matches',
            'source' => 'knockout',
            'phase' => 'knockout',
            'modes' => "'knockout', 'group_knockout'",
        ],
    ];
    $startedCount = 0;

    foreach ($updates as $update) {
        $sql = "
            UPDATE `{$update['table']}` AS m
            INNER JOIN match_schedule_times AS schedule
                ON schedule.source = '{$update['source']}'
                AND schedule.category_key COLLATE utf8mb4_general_ci = m.kategori COLLATE utf8mb4_general_ci
                AND schedule.match_id = m.id
            INNER JOIN categories AS category
                ON category.use_bracket = 1
                AND COALESCE(NULLIF(category.bracket_key, ''), category.nama) COLLATE utf8mb4_general_ci = m.kategori COLLATE utf8mb4_general_ci
                AND category.bracket_mode IN ({$update['modes']})
            INNER JOIN bracket_category_state AS state
                ON state.category_id = category.id
                AND state.phase = '{$update['phase']}'
                AND state.confirmed_hash IS NOT NULL
                AND state.confirmed_hash = state.participant_hash
            SET m.status = 'Berlangsung', m.updated_at = NOW()
            WHERE m.status = 'Belum'
                AND m.team1_id > 0
                AND m.team2_id > 0
                AND schedule.waktu_mulai IS NOT NULL
                AND schedule.waktu_mulai <= CURRENT_TIME()
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Gagal menyiapkan pemicu waktu mulai pertandingan: ' . $conn->error);
        }
        if (!$stmt->execute()) {
            throw new RuntimeException('Gagal memulai pertandingan sesuai jadwal: ' . $stmt->error);
        }
        $startedCount += $stmt->affected_rows;
        $stmt->close();
    }

    return $startedCount;
}
