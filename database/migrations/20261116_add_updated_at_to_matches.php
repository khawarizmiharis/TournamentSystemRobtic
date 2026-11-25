<?php
require __DIR__ . '/../../config/database.php';

try {
    $res1 = $conn->query("SHOW COLUMNS FROM `group_matches` LIKE 'updated_at'");
    if ($res1 && $res1->num_rows === 0) {
        $conn->query("ALTER TABLE `group_matches` ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
        echo "Added updated_at to group_matches.\n";
    } else {
        echo "group_matches already has updated_at.\n";
    }

    $res2 = $conn->query("SHOW COLUMNS FROM `knockout_matches` LIKE 'updated_at'");
    if ($res2 && $res2->num_rows === 0) {
        $conn->query("ALTER TABLE `knockout_matches` ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
        echo "Added updated_at to knockout_matches.\n";
    } else {
        echo "knockout_matches already has updated_at.\n";
    }

    echo "ALL_MIGRATIONS_SUCCESSFUL\n";
} catch (Throwable $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
