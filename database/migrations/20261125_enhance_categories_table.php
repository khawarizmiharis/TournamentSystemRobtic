<?php
require_once __DIR__ . '/../../config/database.php';

echo "Memeriksa dan memperbarui tabel categories...\n";

// Cek apakah kolom deskripsi sudah ada
$checkCol = $conn->query("SHOW COLUMNS FROM `categories` LIKE 'deskripsi'");
if ($checkCol && $checkCol->num_rows === 0) {
    $sqlAlter = "ALTER TABLE `categories` 
        ADD COLUMN `deskripsi` TEXT NULL AFTER `use_bracket`,
        ADD COLUMN `icon` VARCHAR(50) DEFAULT 'fa-robot' AFTER `deskripsi`,
        ADD COLUMN `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`";
    if ($conn->query($sqlAlter)) {
        echo "Kolom deskripsi, icon, dan updated_at berhasil ditambahkan ke tabel categories.\n";
    } else {
        echo "Gagal menambahkan kolom: " . $conn->error . "\n";
    }
} else {
    echo "Kolom deskripsi sudah ada di tabel categories.\n";
}

// Cek dan insert Innovative Challenge jika belum ada
$checkInno = $conn->query("SELECT id FROM `categories` WHERE `slug` = 'innovative-challenge'");
if ($checkInno && $checkInno->num_rows === 0) {
    $sqlInno = "INSERT INTO `categories` (`nama`, `slug`, `use_bracket`, `deskripsi`, `icon`) 
        VALUES ('Innovative Challenge', 'innovative-challenge', 0, 'Kompetisi perancangan ide inovasi robotika dan tantangan teknologi aplikatif.', 'fa-lightbulb')";
    if ($conn->query($sqlInno)) {
        echo "Kategori 'Innovative Challenge' berhasil ditambahkan.\n";
    } else {
        echo "Gagal menambahkan Innovative Challenge: " . $conn->error . "\n";
    }
}

// Update default icon dan deskripsi untuk kategori yang ada
$defaults = [
    'fastbuilding-sd' => ['icon' => 'fa-cubes', 'deskripsi' => 'Kategori perakitan robot cepat dan tepat untuk tingkat Sekolah Dasar.'],
    'fastbuilding-tk' => ['icon' => 'fa-cube', 'deskripsi' => 'Kategori perakitan konstruksi robot dasar untuk tingkat Taman Kanak-Kanak.'],
    'line-follower' => ['icon' => 'fa-route', 'deskripsi' => 'Kompetisi robot pengikut garis berkecepatan tinggi dengan sensor presisi untuk usia 12-18 tahun.'],
    'creative-innovation-sd' => ['icon' => 'fa-lightbulb', 'deskripsi' => 'Pameran karya dan proyek inovasi robotika kreatif untuk tingkat SD/MI.'],
    'creative-innovation-smp' => ['icon' => 'fa-microchip', 'deskripsi' => 'Proyek inovasi teknologi robotika dan otomatisasi untuk tingkat SMP.'],
    'creative-innovation-sma' => ['icon' => 'fa-brain', 'deskripsi' => 'Inovasi teknologi terapan, AI, dan robotika cerdas untuk tingkat SMA/MA.'],
    'robot-soccer-open-senior' => ['icon' => 'fa-futbol', 'deskripsi' => 'Pertandingan sepak bola robot tingkat lanjut kategori senior usia 12-18 tahun.'],
    'robot-soccer-junior' => ['icon' => 'fa-futbol', 'deskripsi' => 'Pertandingan sepak bola robotik kompetitif untuk tingkat SD/MI.'],
    'sumo-1kg' => ['icon' => 'fa-shield-halved', 'deskripsi' => 'Kompetisi tarung robot sumo kelas berat 1 Kg dengan sistem bagan eliminasi.'],
    'sumo-basic' => ['icon' => 'fa-shield', 'deskripsi' => 'Kompetisi pertarungan robot sumo kelas dasar dengan adu strategi dan dorongan sensorik.'],
    'coding-scratch-sd' => ['icon' => 'fa-code', 'deskripsi' => 'Kompetisi logika pemrograman animasi, game, dan algoritma menggunakan Scratch untuk SD.']
];

foreach ($defaults as $slug => $data) {
    $stmt = $conn->prepare("UPDATE `categories` SET `icon` = ?, `deskripsi` = ? WHERE `slug` = ? AND (`deskripsi` IS NULL OR `deskripsi` = '')");
    $stmt->bind_param("sss", $data['icon'], $data['deskripsi'], $slug);
    $stmt->execute();
    $stmt->close();
}

echo "Migrasi kategori selesai dengan sukses.\n";
