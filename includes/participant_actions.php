<?php

function participantEditAction(int $participantId, string $table, string $returnTo, string $sessionCategory = ""): string
{
    if ($participantId <= 0) {
        return "";
    }

    $query = http_build_query([
        "table" => $table,
        "id" => $participantId,
        "return_to" => $returnTo,
        "session_category" => $sessionCategory
    ]);

    return '<a class="btn btn-sm btn-outline-primary ms-1" href="../peserta/edit.php?' .
        htmlspecialchars($query, ENT_QUOTES, "UTF-8") .
        '" title="Edit peserta"><i class="fas fa-user-pen" aria-hidden="true"></i> Edit</a>';
}
