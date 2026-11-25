
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

unset(
    $_SESSION['judge_id'],
    $_SESSION['judge_name'],
    $_SESSION['judge_username'],
    $_SESSION['judge_login_csrf']
);

session_regenerate_id(true);

header("Location: login.php");
exit;

?>
