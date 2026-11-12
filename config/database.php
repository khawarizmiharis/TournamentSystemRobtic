<?php
$host="localhost"; $user="root"; $pass=""; $db="tournament_db";
$conn=new mysqli($host,$user,$pass,$db);
if($conn->connect_error){ die("Koneksi database gagal: ".$conn->connect_error); }
$conn->set_charset("utf8mb4");
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
?>