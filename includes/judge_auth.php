
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION["judge_id"])) {
    header("Location: ../admin/login.php");
    exit;
}
