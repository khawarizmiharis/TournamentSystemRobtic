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
