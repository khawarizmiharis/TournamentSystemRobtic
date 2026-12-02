<?php
require "../includes/auth.php";
require "../config/database.php";

if($_SERVER['REQUEST_METHOD']!=='POST'){
    header("Location:index.php");
    exit;
}

$kategoriMap=[
'fastbuilding-sd'=>['table'=>'fast_building_sd','nama'=>'Fast Building SD'],
'fastbuilding-tk'=>['table'=>'fast_building_tk','nama'=>'Fast Building TK'],
'line-follower'=>['table'=>'line_follower','nama'=>'Line Follower'],
'innovative-challenge'=>['table'=>'innovative_challenge','nama'=>'Innovative Challenge'],
'creative-innovation-sd'=>['table'=>'creative_innovation_sd','nama'=>'Creative Innovation SD'],
'creative-innovation-smp'=>['table'=>'creative_innovation_smp','nama'=>'Creative Innovation SMP'],
'creative-innovation-sma'=>['table'=>'creative_innovation_sma','nama'=>'Creative Innovation SMA'],
'robot-soccer-junior'=>['table'=>'robot_soccer_junior','nama'=>'Robot Soccer Junior'],
'robot-soccer-open-senior'=>['table'=>'robot_soccer_open_senior','nama'=>'Robot Soccer Open Senior'],
'sumo-1kg'=>['table'=>'sumo_1kg','nama'=>'Sumo 1 Kg'],
'sumo-basic'=>['table'=>'sumo_basic','nama'=>'Sumo Basic'],
'coding-scratch-sd'=>['table'=>'coding_scratch_sd','nama'=>'Coding Scratch SD'],
];

$slug=$_POST['kategori_slug']??'';
if(!isset($kategoriMap[$slug])) die("Kategori tidak valid.");

$table=$kategoriMap[$slug]['table'];
$kategori=$kategoriMap[$slug]['nama'];

$id=(int)($_POST['id']??0);
$nama=trim($_POST['nama_peserta']??'');
$sekolah=trim($_POST['sekolah']??'');
$sesi=trim($_POST['sesi_pertandingan']??'');

$conn->begin_transaction();

try{

$old=$conn->prepare("SELECT nama_peserta,sekolah FROM {$table} WHERE id=?");
$old->bind_param("i",$id);
$old->execute();
$lama=$old->get_result()->fetch_assoc();

if(!$lama){
    throw new Exception("Data tidak ditemukan");
}

$up=$conn->prepare("UPDATE {$table}
SET nama_peserta=?, sekolah=?, kategori=?, sesi_pertandingan=?
WHERE id=?");
$up->bind_param("ssssi",$nama,$sekolah,$kategori,$sesi,$id);

if(!$up->execute()){
    throw new Exception($up->error);
}

$dbNameRes = $conn->query("SELECT DATABASE()");
$currentDb = $dbNameRes ? $dbNameRes->fetch_row()[0] : 'tournament_db';
$cek = $conn->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE' AND Tables_in_{$currentDb} = 'peserta_all'");
if($cek && $cek->num_rows){

$upa=$conn->prepare("UPDATE peserta_all
SET nama_peserta=?, sekolah=?, kategori=?, sesi_pertandingan=?
WHERE source_table=? AND category_slug=? AND nama_peserta=? AND sekolah=?");

if ($upa) {
    $upa->bind_param(
    "ssssssss",
    $nama,
    $sekolah,
    $kategori,
    $sesi,
    $table,
    $slug,
    $lama['nama_peserta'],
    $lama['sekolah']
    );

    if(!$upa->execute()){
        throw new Exception($upa->error);
    }
    $upa->close();
}

}

$conn->commit();

header("Location:index.php?kategori=".$slug."&status=updated");
exit;

}catch(Exception $e){

$conn->rollback();
die("ERROR : ".$e->getMessage());

}
