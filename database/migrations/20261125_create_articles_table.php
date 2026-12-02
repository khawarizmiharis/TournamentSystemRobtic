<?php
require __DIR__ . '/../../config/database.php';

try {
    $sql = "CREATE TABLE IF NOT EXISTS `articles` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `judul` varchar(255) NOT NULL,
        `slug` varchar(255) DEFAULT NULL,
        `ringkasan` text DEFAULT NULL,
        `konten` longtext NOT NULL,
        `gambar` varchar(255) DEFAULT NULL,
        `kategori` varchar(100) DEFAULT 'Berita',
        `penulis` varchar(100) DEFAULT 'Admin',
        `status` enum('draft','published') DEFAULT 'published',
        `views` int(11) DEFAULT 0,
        `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

    if ($conn->query($sql)) {
        echo "Table `articles` created or already exists.\n";
    } else {
        echo "Failed to create table: " . $conn->error . "\n";
        exit(1);
    }

    // Add some initial sample articles if empty so the user can immediately see articles on the frontpage!
    $check = $conn->query("SELECT COUNT(*) AS total FROM `articles`");
    $row = $check->fetch_assoc();
    if ((int)$row['total'] === 0) {
        $insert = $conn->prepare("INSERT INTO `articles` (`judul`, `slug`, `ringkasan`, `konten`, `kategori`, `penulis`, `status`) VALUES (?, ?, ?, ?, ?, ?, ?)");
        
        $art1 = [
            "Sukabumi Robotic Competition 2026 Resmi Dimulai: Semangat GreenTech & AI",
            "sukabumi-robotic-competition-2026-resmi-dimulai",
            "Kompetisi robotika terbesar di Sukabumi kembali digelar dengan tema GreenTech & AI Innovation, menghadirkan ratusan peserta berbakat dari jenjang TK hingga perguruan tinggi.",
            "<p>Sukabumi Robotic Competition (SRC) 2026 resmi dibuka hari ini dengan antusiasme yang luar biasa. Mengusung tema besar <strong>GreenTech & AI Innovation</strong>, ajang tahunan ini menjadi wadah unjuk kebolehan dan inovasi bagi para perancang robot muda dari berbagai tingkatan pendidikan.</p><p>Kompetisi tahun ini melombakan 12 kategori bergengsi, mulai dari Fast Building SD & TK, Line Follower, Robot Soccer Junior & Senior, Sumo Robot 1 Kg & Basic, hingga Innovative Challenge dan Creative Innovation. Para peserta ditantang tidak hanya untuk merancang robot yang tangguh dan presisi, tetapi juga memikirkan aspek keberlanjutan dan integrasi kecerdasan buatan.</p><p>Mari saksikan dan dukung tim favorit Anda melalui fitur Live Score real-time yang dapat diakses langsung dari beranda website SRC 2026!</p>",
            "Kompetisi",
            "Admin SRC",
            "published"
        ];
        $insert->bind_param("sssssss", $art1[0], $art1[1], $art1[2], $art1[3], $art1[4], $art1[5], $art1[6]);
        $insert->execute();

        $art2 = [
            "Tips Menang di Kategori Robot Soccer & Sumo: Strategi dan Kalibrasi Sensor",
            "tips-menang-kategori-robot-soccer-sumo",
            "Pelajari tips jitu seputar kalibrasi sensor inframerah dan pengaturan torsi motor DC untuk mendominasi arena tanding Robot Soccer dan Sumo Robot.",
            "<p>Bagi tim yang berlaga di kategori adu strategi dan ketangkasan mekanik seperti <strong>Robot Soccer</strong> dan <strong>Sumo Robot</strong>, persiapan teknis menjelang laga adalah penentu utama kemenangan.</p><p>Berikut beberapa tips penting yang dibagikan oleh juri dan teknisi berpengalaman:</p><ul><li><strong>Kalibrasi Sensor Cahaya / Garis:</strong> Intensitas cahaya di panggung perlombaan seringkali berbeda dari arena latihan. Selalu lakukan kalibrasi ulang batas ambang (threshold) sensor sesaat sebelum tanding.</li><li><strong>Keseimbangan Bobot & Titik Berat (CoG):</strong> Khusus Sumo Robot 1 Kg dan Basic, pastikan titik berat serendah mungkin untuk mencegah robot terjungkal saat terjadi dorongan keras.</li><li><strong>Cek Daya Baterai:</strong> Penurunan tegangan (voltage drop) pada baterai LiPo dapat menurunkan kecepatan dan torsi motor secara drastis saat babak kedua.</li></ul><p>Semoga sukses untuk seluruh peserta SRC 2026!</p>",
            "Tips & Trik",
            "Admin SRC",
            "published"
        ];
        $insert->bind_param("sssssss", $art2[0], $art2[1], $art2[2], $art2[3], $art2[4], $art2[5], $art2[6]);
        $insert->execute();

        $insert->close();
        echo "Sample articles added successfully.\n";
    }

    echo "MIGRATION_ARTICLES_SUCCESS\n";
} catch (Throwable $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
