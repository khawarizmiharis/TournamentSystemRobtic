-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Waktu pembuatan: 23 Jul 2026 pada 10.40
-- Versi server: 10.4.32-MariaDB
-- Versi PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `tournament_db`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `admins`
--

CREATE TABLE `admins` (
  `id` int(11) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `admins`
--

INSERT INTO `admins` (`id`, `nama`, `username`, `password`, `created_at`) VALUES
(1, 'Administrator', 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.', '2026-07-20 06:55:16'),
(2, 'Bekoks', 'ilyas1', '$2y$10$qkuc8gIVpkDbcmtTpyjqPuzCJ15NI/XtsQygs2h.VSzTtD2n5YhMG', '2026-07-21 01:58:12');

-- --------------------------------------------------------

--
-- Struktur dari tabel `categories`
--

CREATE TABLE `categories` (
  `id` int(11) NOT NULL,
  `nama` varchar(255) NOT NULL,
  `slug` varchar(150) NOT NULL,
  `use_bracket` tinyint(1) NOT NULL DEFAULT 0,
  `evaluation_type` enum('assessment','match_score') NOT NULL DEFAULT 'match_score',
  `bracket_mode` enum('none','group','knockout','group_knockout') NOT NULL DEFAULT 'none',
  `participant_table` varchar(120) DEFAULT NULL,
  `bracket_key` varchar(150) DEFAULT NULL,
  `deskripsi` text DEFAULT NULL,
  `icon` varchar(50) DEFAULT 'fa-robot',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Status draf dan konfirmasi bagan per kategori dan fase
--

CREATE TABLE `bracket_category_state` (
  `category_id` int(11) NOT NULL,
  `phase` varchar(20) NOT NULL,
  `participant_hash` char(64) NOT NULL,
  `confirmed_hash` char(64) DEFAULT NULL,
  `confirmed_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`category_id`, `phase`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `categories`
--

INSERT INTO `categories` (`id`, `nama`, `slug`, `use_bracket`, `evaluation_type`, `bracket_mode`, `participant_table`, `bracket_key`, `deskripsi`, `icon`, `created_at`) VALUES
(1, 'Fast Building SD', 'fastbuilding-sd', 0, 'assessment', 'none', 'fast_building_sd', NULL, 'Kategori perakitan robot cepat dan tepat untuk tingkat Sekolah Dasar.', 'fa-cubes', '2026-07-20 06:55:16'),
(2, 'Fast Building TK', 'fastbuilding-tk', 0, 'assessment', 'none', 'fast_building_tk', NULL, 'Kategori perakitan konstruksi robot dasar untuk tingkat Taman Kanak-Kanak.', 'fa-cube', '2026-07-20 06:55:16'),
(3, 'Line Follower | 12-18 Tahun', 'line-follower', 0, 'assessment', 'none', 'line_follower', NULL, 'Kompetisi robot pengikut garis berkecepatan tinggi dengan sensor presisi untuk usia 12-18 tahun.', 'fa-route', '2026-07-20 06:55:16'),
(4, 'Creative Innovation Tingkat SD/MI', 'creative-innovation-sd', 0, 'assessment', 'none', 'creative_innovation_sd', NULL, 'Pameran karya dan proyek inovasi robotika kreatif untuk tingkat SD/MI.', 'fa-lightbulb', '2026-07-20 06:55:16'),
(5, 'Creative Innovation Tingkat SMP', 'creative-innovation-smp', 0, 'assessment', 'none', 'creative_innovation_smp', NULL, 'Proyek inovasi teknologi robotika dan otomatisasi untuk tingkat SMP.', 'fa-microchip', '2026-07-20 06:55:16'),
(6, 'Creative Innovation Tingkat SMA/MA', 'creative-innovation-sma', 0, 'assessment', 'none', 'creative_innovation_sma', NULL, 'Inovasi teknologi terapan, AI, dan robotika cerdas untuk tingkat SMA/MA.', 'fa-brain', '2026-07-20 06:55:16'),
(7, 'Robot Soccer Open Senior | 12-18 Tahun', 'robot-soccer-open-senior', 1, 'match_score', 'knockout', 'robot_soccer_open_senior', 'Robot Soccer Senior', 'Pertandingan sepak bola robot tingkat lanjut kategori senior usia 12-18 tahun.', 'fa-futbol', '2026-07-20 06:55:16'),
(8, 'Robot Soccer Junior Tingkat SD/MI', 'robot-soccer-junior', 1, 'match_score', 'knockout', 'robot_soccer_junior', 'Robot Soccer Junior', 'Pertandingan sepak bola robotik kompetitif untuk tingkat SD/MI.', 'fa-futbol', '2026-07-20 06:55:16'),
(9, 'Sumo 1 Kg', 'sumo-1kg', 1, 'match_score', 'group_knockout', 'sumo_1kg', 'Sumo 1 Kg', 'Kompetisi tarung robot sumo kelas berat 1 Kg dengan sistem bagan eliminasi.', 'fa-shield-halved', '2026-07-20 06:55:16'),
(10, 'Sumo Basic', 'sumo-basic', 1, 'match_score', 'group', 'sumo_basic', 'Sumo Basic', 'Kompetisi pertarungan robot sumo kelas dasar dengan adu strategi dan dorongan sensorik.', 'fa-shield', '2026-07-20 06:55:16'),
(11, 'Coding Scratch SD', 'coding-scratch-sd', 0, 'assessment', 'none', 'coding_scratch_sd', NULL, 'Kompetisi logika pemrograman animasi, game, dan algoritma menggunakan Scratch untuk SD.', 'fa-code', '2026-07-20 06:55:16'),
(12, 'Innovative Challenge', 'innovative-challenge', 0, 'assessment', 'none', 'innovative_challenge', NULL, 'Kompetisi perancangan ide inovasi robotika dan tantangan teknologi aplikatif.', 'fa-lightbulb', '2026-07-20 06:55:16');

-- --------------------------------------------------------

--
-- Struktur dari tabel `coding_scratch_sd`
--

CREATE TABLE `coding_scratch_sd` (
  `id` int(11) NOT NULL,
  `nama_peserta` varchar(150) NOT NULL,
  `sekolah` varchar(255) NOT NULL,
  `kategori` varchar(150) NOT NULL DEFAULT 'Coding Scratch SD',
  `sesi_pertandingan` varchar(150) DEFAULT NULL,
  `kreativitas_inovasi` decimal(10,2) DEFAULT 0.00,
  `penguasaan_materi` decimal(10,2) DEFAULT 0.00,
  `kesesuaian_tema` decimal(10,2) DEFAULT 0.00,
  `pemahaman_project` decimal(10,2) DEFAULT 0.00,
  `demonstrasi_presentasi` decimal(10,2) DEFAULT 0.00,
  `skor_akhir` decimal(10,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `coding_scratch_sd`
--

INSERT INTO `coding_scratch_sd` (`id`, `nama_peserta`, `sekolah`, `kategori`, `sesi_pertandingan`, `kreativitas_inovasi`, `penguasaan_materi`, `kesesuaian_tema`, `pemahaman_project`, `demonstrasi_presentasi`, `skor_akhir`, `created_at`, `updated_at`) VALUES
(1, 'Andi Pratama', 'SDN 1 Sukabumi', 'Coding Scratch SD', 'Sesi 1', 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(2, 'Budi Saputra', 'SDN 2 Sukabumi', 'Coding Scratch SD', 'Sesi 1', 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(3, 'Citra Maharani', 'SDN 3 Sukabumi', 'Coding Scratch SD', 'Sesi 2', 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28');

-- --------------------------------------------------------

--
-- Struktur dari tabel `creative_innovation_sd`
--

CREATE TABLE `creative_innovation_sd` (
  `id` int(11) NOT NULL,
  `nama_peserta` varchar(150) NOT NULL,
  `sekolah` varchar(255) NOT NULL,
  `kategori` varchar(150) NOT NULL DEFAULT 'Creative Innovation Tingkat SD/MI',
  `sesi_pertandingan` varchar(150) DEFAULT NULL,
  `orisinalitas` decimal(10,2) DEFAULT 0.00,
  `aplikatif` decimal(10,2) DEFAULT 0.00,
  `inovasi` decimal(10,2) DEFAULT 0.00,
  `presentasi` decimal(10,2) DEFAULT 0.00,
  `skor_akhir` decimal(10,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `creative_innovation_sd`
--

INSERT INTO `creative_innovation_sd` (`id`, `nama_peserta`, `sekolah`, `kategori`, `sesi_pertandingan`, `orisinalitas`, `aplikatif`, `inovasi`, `presentasi`, `skor_akhir`, `created_at`, `updated_at`) VALUES
(1, 'Tim Inovasi Junior 1', 'SDN 1 Cisaat', 'Creative Innovation Tingkat SD/MI', 'Sesi 1', 0.00, 0.00, 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(2, 'Tim Inovasi Junior 2', 'MI Sukabumi', 'Creative Innovation Tingkat SD/MI', 'Sesi 1', 0.00, 0.00, 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(3, 'Tim Kreatif Muda', 'SDN 5 Sukabumi', 'Creative Innovation Tingkat SD/MI', 'Sesi 2', 0.00, 0.00, 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28');

-- --------------------------------------------------------

--
-- Struktur dari tabel `creative_innovation_sma`
--

CREATE TABLE `creative_innovation_sma` (
  `id` int(11) NOT NULL,
  `nama_peserta` varchar(150) NOT NULL,
  `sekolah` varchar(255) NOT NULL,
  `kategori` varchar(150) NOT NULL DEFAULT 'Creative Innovation Tingkat SMA/MA',
  `sesi_pertandingan` varchar(150) DEFAULT NULL,
  `tema` varchar(255) DEFAULT NULL,
  `orisinalitas` decimal(10,2) DEFAULT 0.00,
  `aplikatif` decimal(10,2) DEFAULT 0.00,
  `inovasi` decimal(10,2) DEFAULT 0.00,
  `presentasi` decimal(10,2) DEFAULT 0.00,
  `skor_akhir` decimal(10,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `creative_innovation_sma`
--

INSERT INTO `creative_innovation_sma` (`id`, `nama_peserta`, `sekolah`, `kategori`, `sesi_pertandingan`, `tema`, `orisinalitas`, `aplikatif`, `inovasi`, `presentasi`, `skor_akhir`, `created_at`, `updated_at`) VALUES
(1, 'Tim Innovation One', 'SMAN 1 Sukabumi', 'Creative Innovation Tingkat SMA/MA', 'Sesi 1', '80', 90.00, 90.00, 89.00, 90.00, 89.80, '2026-07-20 07:04:28', '2026-07-20 07:33:56'),
(2, 'Tim Innovation Two', 'SMKN 1 Sukabumi', 'Creative Innovation Tingkat SMA/MA', 'Sesi 1', NULL, 0.00, 0.00, 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(3, 'Tim Future Technology', 'MAN 1 Sukabumi', 'Creative Innovation Tingkat SMA/MA', 'Sesi 2', NULL, 0.00, 0.00, 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28');

-- --------------------------------------------------------

--
-- Struktur dari tabel `creative_innovation_smp`
--

CREATE TABLE `creative_innovation_smp` (
  `id` int(11) NOT NULL,
  `nama_peserta` varchar(150) NOT NULL,
  `sekolah` varchar(255) NOT NULL,
  `kategori` varchar(150) NOT NULL DEFAULT 'Creative Innovation Tingkat SMP',
  `sesi_pertandingan` varchar(150) DEFAULT NULL,
  `orisinalitas` decimal(10,2) DEFAULT 0.00,
  `aplikatif` decimal(10,2) DEFAULT 0.00,
  `inovasi` decimal(10,2) DEFAULT 0.00,
  `presentasi` decimal(10,2) DEFAULT 0.00,
  `skor_akhir` decimal(10,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `creative_innovation_smp`
--

INSERT INTO `creative_innovation_smp` (`id`, `nama_peserta`, `sekolah`, `kategori`, `sesi_pertandingan`, `orisinalitas`, `aplikatif`, `inovasi`, `presentasi`, `skor_akhir`, `created_at`, `updated_at`) VALUES
(1, 'Tim Kreatif SMP 1', 'SMPN 1 Sukabumi', 'Creative Innovation Tingkat SMP', 'Sesi 1', 0.00, 0.00, 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(2, 'Tim Kreatif SMP 2', 'SMPN 2 Sukabumi', 'Creative Innovation Tingkat SMP', 'Sesi 1', 0.00, 0.00, 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(3, 'Tim Innovator Muda', 'SMPN 3 Sukabumi', 'Creative Innovation Tingkat SMP', 'Sesi 2', 0.00, 0.00, 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28');

-- --------------------------------------------------------

--
-- Struktur dari tabel `fast_building_sd`
--

CREATE TABLE `fast_building_sd` (
  `id` int(11) NOT NULL,
  `nama_peserta` varchar(150) NOT NULL,
  `sekolah` varchar(255) NOT NULL,
  `kategori` varchar(150) NOT NULL DEFAULT 'Fast Building SD',
  `sesi_pertandingan` varchar(150) DEFAULT NULL,
  `kecepatan` decimal(10,2) DEFAULT 0.00,
  `ketepatan` decimal(10,2) DEFAULT 0.00,
  `skor_akhir` decimal(10,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `fast_building_sd`
--

INSERT INTO `fast_building_sd` (`id`, `nama_peserta`, `sekolah`, `kategori`, `sesi_pertandingan`, `kecepatan`, `ketepatan`, `skor_akhir`, `created_at`, `updated_at`) VALUES
(1, 'Ahmad Rizky', 'SDN 1 Sukabumi', 'Fast Building SD', 'Sesi 1', 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-23 06:54:39'),
(2, 'Dimas Saputra', 'SDN 2 Sukabumi', 'Fast Building SD', 'Sesi 1', 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(3, 'Raka Pratama', 'SDN 3 Sukabumi', 'Fast Building SD', 'Sesi 2', 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28');

-- --------------------------------------------------------

--
-- Struktur dari tabel `fast_building_tk`
--

CREATE TABLE `fast_building_tk` (
  `id` int(11) NOT NULL,
  `nama_peserta` varchar(150) NOT NULL,
  `sekolah` varchar(255) NOT NULL,
  `kategori` varchar(150) NOT NULL DEFAULT 'Fast Building TK',
  `sesi_pertandingan` varchar(150) DEFAULT NULL,
  `kecepatan` decimal(10,2) DEFAULT 0.00,
  `ketepatan` decimal(10,2) DEFAULT 0.00,
  `skor_akhir` decimal(10,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `fast_building_tk`
--

INSERT INTO `fast_building_tk` (`id`, `nama_peserta`, `sekolah`, `kategori`, `sesi_pertandingan`, `kecepatan`, `ketepatan`, `skor_akhir`, `created_at`, `updated_at`) VALUES
(1, 'Fahri Akbar', 'TK Harapan Bangsa', 'Fast Building TK', 'Sesi 1', 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(2, 'Rizky Maulana', 'TK Tunas Bangsa', 'Fast Building TK', 'Sesi 1', 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(3, 'Rafi Alfarizi', 'TK Pelita', 'Fast Building TK', 'Sesi 2', 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28');

-- --------------------------------------------------------

--
-- Struktur dari tabel `group_matches`
--

CREATE TABLE `group_matches` (
  `id` int(11) NOT NULL,
  `kategori` varchar(100) DEFAULT NULL,
  `group_name` varchar(10) DEFAULT NULL,
  `team1_id` int(11) DEFAULT NULL,
  `team2_id` int(11) DEFAULT NULL,
  `score1` int(11) DEFAULT 0,
  `score2` int(11) DEFAULT 0,
  `winner_id` int(11) DEFAULT NULL,
  `status` enum('Belum','Berlangsung','Selesai') DEFAULT 'Belum',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `group_matches`
--

INSERT INTO `group_matches` (`id`, `kategori`, `group_name`, `team1_id`, `team2_id`, `score1`, `score2`, `winner_id`, `status`, `created_at`) VALUES
(71, 'Sumo 1 Kg', 'A', 8, 2, 1, 2, 2, 'Selesai', '2026-07-23 03:51:55'),
(72, 'Sumo 1 Kg', 'A', 8, 7, 2, 0, 8, 'Selesai', '2026-07-23 03:51:55'),
(73, 'Sumo 1 Kg', 'A', 8, 4, 1, 2, 4, 'Selesai', '2026-07-23 03:51:55'),
(74, 'Sumo 1 Kg', 'A', 2, 7, 2, 1, 2, 'Selesai', '2026-07-23 03:51:55'),
(75, 'Sumo 1 Kg', 'A', 2, 4, 2, 0, 2, 'Selesai', '2026-07-23 03:51:55'),
(76, 'Sumo 1 Kg', 'A', 7, 4, 0, 2, 4, 'Selesai', '2026-07-23 03:51:55'),
(77, 'Sumo 1 Kg', 'B', 9, 6, 0, 0, NULL, 'Belum', '2026-07-23 03:51:55'),
(78, 'Sumo 1 Kg', 'B', 9, 3, 0, 0, NULL, 'Belum', '2026-07-23 03:51:55'),
(79, 'Sumo 1 Kg', 'B', 9, 1, 0, 0, NULL, 'Belum', '2026-07-23 03:51:55'),
(80, 'Sumo 1 Kg', 'B', 6, 3, 0, 0, NULL, 'Belum', '2026-07-23 03:51:55'),
(81, 'Sumo 1 Kg', 'B', 6, 1, 0, 0, NULL, 'Belum', '2026-07-23 03:51:55'),
(82, 'Sumo 1 Kg', 'B', 3, 1, 0, 0, NULL, 'Belum', '2026-07-23 03:51:55'),
(89, 'Sumo Basic', 'A', 2, 1, 2, 0, 2, 'Selesai', '2026-07-23 04:14:03'),
(90, 'Sumo Basic', 'B', 4, 3, 0, 0, NULL, 'Belum', '2026-07-23 04:14:03');

-- --------------------------------------------------------

--
-- Struktur dari tabel `innovative_challenge`
--

CREATE TABLE `innovative_challenge` (
  `id` int(11) NOT NULL,
  `nama_peserta` varchar(255) NOT NULL,
  `sekolah` varchar(255) NOT NULL,
  `kategori` varchar(255) DEFAULT 'Innovative Challenge',
  `sesi_pertandingan` varchar(100) DEFAULT NULL,
  `ketepatan_wiring` decimal(10,2) DEFAULT 0.00,
  `inovatif` decimal(10,2) DEFAULT 0.00,
  `kecepatan_programming` decimal(10,2) DEFAULT 0.00,
  `ketepatan_programming` decimal(10,2) DEFAULT 0.00,
  `demo_presentasi` decimal(10,2) DEFAULT 0.00,
  `skor_akhir` decimal(10,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `innovative_challenge`
--

INSERT INTO `innovative_challenge` (`id`, `nama_peserta`, `sekolah`, `kategori`, `sesi_pertandingan`, `ketepatan_wiring`, `inovatif`, `kecepatan_programming`, `ketepatan_programming`, `demo_presentasi`, `skor_akhir`, `created_at`, `updated_at`) VALUES
(4, 'bekoks', 'SMKN 1 Sukabumi', 'Innovative Challenge', 'SESI 1', 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, '2026-07-21 07:30:15', '2026-07-21 07:30:15');

-- --------------------------------------------------------

--
-- Struktur dari tabel `knockout_matches`
--

CREATE TABLE `knockout_matches` (
  `id` int(11) NOT NULL,
  `kategori` varchar(100) DEFAULT NULL,
  `babak` varchar(50) DEFAULT NULL,
  `stage` varchar(50) DEFAULT NULL,
  `round_no` int(11) DEFAULT NULL,
  `match_no` int(11) DEFAULT NULL,
  `team1_id` int(11) DEFAULT NULL,
  `team2_id` int(11) DEFAULT NULL,
  `score1` int(11) DEFAULT 0,
  `score2` int(11) DEFAULT 0,
  `winner_id` int(11) DEFAULT NULL,
  `status` enum('Belum','Berlangsung','Selesai') DEFAULT 'Belum',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `knockout_matches`
--

INSERT INTO `knockout_matches` (`id`, `kategori`, `babak`, `stage`, `round_no`, `match_no`, `team1_id`, `team2_id`, `score1`, `score2`, `winner_id`, `status`, `created_at`) VALUES
(188, 'Robot Soccer Junior', 'Semifinal', 'Semifinal', 1, 1, 3, 1, 0, 0, NULL, 'Belum', '2026-07-23 05:58:45'),
(189, 'Robot Soccer Junior', 'Semifinal', 'Semifinal', 1, 2, 2, NULL, 0, 0, 2, 'Selesai', '2026-07-23 05:58:45'),
(190, 'Robot Soccer Junior', 'Juara 3', 'Juara 3', 2, 1, NULL, 2, 0, 0, NULL, 'Belum', '2026-07-23 05:58:45'),
(191, 'Robot Soccer Junior', 'Final', 'Final', 2, 2, NULL, NULL, 0, 0, NULL, 'Belum', '2026-07-23 05:58:45'),
(192, 'Robot Soccer Senior', 'Semifinal', 'Semifinal', 1, 1, 3, 2, 0, 0, NULL, 'Belum', '2026-07-23 06:05:16'),
(193, 'Robot Soccer Senior', 'Semifinal', 'Semifinal', 1, 2, 1, NULL, 0, 0, 1, 'Selesai', '2026-07-23 06:05:16'),
(194, 'Robot Soccer Senior', 'Juara 3', 'Juara 3', 2, 1, NULL, 1, 0, 0, NULL, 'Belum', '2026-07-23 06:05:16'),
(195, 'Robot Soccer Senior', 'Final', 'Final', 2, 2, NULL, NULL, 0, 0, NULL, 'Belum', '2026-07-23 06:05:16'),
(208, 'Sumo 1 Kg', 'Semifinal 1', NULL, NULL, NULL, 2, 1, 0, 0, NULL, 'Belum', '2026-07-23 06:45:13'),
(209, 'Sumo 1 Kg', 'Semifinal 2', NULL, NULL, NULL, 9, 4, 0, 0, NULL, 'Belum', '2026-07-23 06:45:13'),
(210, 'Sumo 1 Kg', 'Juara 3', NULL, NULL, NULL, NULL, NULL, 0, 0, NULL, 'Belum', '2026-07-23 06:45:13'),
(211, 'Sumo 1 Kg', 'Final', NULL, NULL, NULL, NULL, NULL, 0, 0, NULL, 'Belum', '2026-07-23 06:45:13'),
(216, 'Sumo Basic', 'Semifinal 1', NULL, NULL, NULL, 2, 3, 0, 0, NULL, 'Belum', '2026-07-23 08:34:28'),
(217, 'Sumo Basic', 'Semifinal 2', NULL, NULL, NULL, 4, 1, 0, 0, NULL, 'Belum', '2026-07-23 08:34:28'),
(218, 'Sumo Basic', 'Juara 3', NULL, NULL, NULL, NULL, NULL, 0, 0, NULL, 'Belum', '2026-07-23 08:34:28'),
(219, 'Sumo Basic', 'Final', NULL, NULL, NULL, NULL, NULL, 0, 0, NULL, 'Belum', '2026-07-23 08:34:28');

-- --------------------------------------------------------

--
-- Struktur dari tabel `line_follower`
--

CREATE TABLE `line_follower` (
  `id` int(11) NOT NULL,
  `nama_peserta` varchar(150) NOT NULL,
  `sekolah` varchar(255) NOT NULL,
  `kategori` varchar(150) NOT NULL DEFAULT 'Line Follower | 12-18 Tahun',
  `sesi_pertandingan` varchar(150) DEFAULT NULL,
  `waktu_tercepat` decimal(10,2) DEFAULT 0.00,
  `jumlah_poin` decimal(10,2) DEFAULT 0.00,
  `skor_akhir` decimal(10,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `line_follower`
--

INSERT INTO `line_follower` (`id`, `nama_peserta`, `sekolah`, `kategori`, `sesi_pertandingan`, `waktu_tercepat`, `jumlah_poin`, `skor_akhir`, `created_at`, `updated_at`) VALUES
(1, 'Robot Alpha', 'SMPN 1 Sukabumi', 'Line Follower | 12-18 Tahun', 'Sesi 1', 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(2, 'Robot Garuda', 'SMKN 1 Sukabumi', 'Line Follower | 12-18 Tahun', 'Sesi 1', 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(3, 'Robot Nusantara', 'SMA Negeri 1 Sukabumi', 'Line Follower | 12-18 Tahun', 'Sesi 2', 0.00, 0.00, 0.00, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(4, 'Keenandhita', 'SDIT ADZKIA 3', 'Line Follower | 12-18 Tahun', 'Sesi 1', 0.00, 0.00, 0.00, '2026-07-21 09:22:14', '2026-07-21 09:22:14');

-- --------------------------------------------------------

--
-- Struktur dari tabel `matches`
--

CREATE TABLE `matches` (
  `id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `round_no` int(11) NOT NULL DEFAULT 1,
  `match_no` int(11) NOT NULL,
  `team1_id` int(11) DEFAULT NULL,
  `team2_id` int(11) DEFAULT NULL,
  `score1` int(11) DEFAULT 0,
  `score2` int(11) DEFAULT 0,
  `winner_id` int(11) DEFAULT NULL,
  `next_match_id` int(11) DEFAULT NULL,
  `next_slot` tinyint(4) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `peserta_all`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `peserta_all` (
`id` int(11)
,`nama_peserta` varchar(150)
,`sekolah` varchar(255)
,`kategori` varchar(150)
,`sesi_pertandingan` varchar(150)
,`source_table` varchar(24)
,`category_slug` varchar(24)
);

-- --------------------------------------------------------

--
-- Struktur dari tabel `robot_soccer_junior`
--

CREATE TABLE `robot_soccer_junior` (
  `id` int(11) NOT NULL,
  `nama_peserta` varchar(150) NOT NULL,
  `sekolah` varchar(255) NOT NULL,
  `kategori` varchar(150) NOT NULL DEFAULT 'Robot Soccer Junior Tingkat SD/MI',
  `sesi_pertandingan` varchar(150) DEFAULT NULL,
  `lawan_id` int(11) DEFAULT NULL,
  `skor_peserta` int(11) NOT NULL DEFAULT 0,
  `skor_lawan` int(11) NOT NULL DEFAULT 0,
  `hasil_tanding` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `robot_soccer_junior`
--

INSERT INTO `robot_soccer_junior` (`id`, `nama_peserta`, `sekolah`, `kategori`, `sesi_pertandingan`, `lawan_id`, `skor_peserta`, `skor_lawan`, `hasil_tanding`, `created_at`, `updated_at`) VALUES
(1, 'Soccer Junior Alpha', 'SDN 1 Sukabumi', 'Robot Soccer Junior Tingkat SD/MI', 'Sesi 1', 2, 0, 0, '', '2026-07-20 07:04:28', '2026-07-22 07:54:36'),
(2, 'Soccer Junior Beta', 'SDN 2 Sukabumi', 'Robot Soccer Junior Tingkat SD/MI', 'Sesi 1', NULL, 0, 0, NULL, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(3, 'Soccer Junior Garuda', 'MI Sukabumi', 'Robot Soccer Junior Tingkat SD/MI', 'Sesi 2', NULL, 0, 0, NULL, '2026-07-20 07:04:28', '2026-07-20 07:04:28');

-- --------------------------------------------------------

--
-- Struktur dari tabel `robot_soccer_open_senior`
--

CREATE TABLE `robot_soccer_open_senior` (
  `id` int(11) NOT NULL,
  `nama_peserta` varchar(150) NOT NULL,
  `sekolah` varchar(255) NOT NULL,
  `kategori` varchar(150) NOT NULL DEFAULT 'Robot Soccer Open Senior | 12-18 Tahun',
  `sesi_pertandingan` varchar(150) DEFAULT NULL,
  `lawan_id` int(11) DEFAULT NULL,
  `skor_peserta` int(11) NOT NULL DEFAULT 0,
  `skor_lawan` int(11) NOT NULL DEFAULT 0,
  `hasil_tanding` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `robot_soccer_open_senior`
--

INSERT INTO `robot_soccer_open_senior` (`id`, `nama_peserta`, `sekolah`, `kategori`, `sesi_pertandingan`, `lawan_id`, `skor_peserta`, `skor_lawan`, `hasil_tanding`, `created_at`, `updated_at`) VALUES
(1, 'Soccer Robot Alpha', 'SMKN 1 Sukabumi', 'Robot Soccer Open Senior | 12-18 Tahun', 'Sesi 1', 2, 0, 0, '', '2026-07-20 07:04:28', '2026-07-22 07:54:07'),
(2, 'Soccer Robot Beta', 'SMAN 1 Sukabumi', 'Robot Soccer Open Senior | 12-18 Tahun', 'Sesi 1', NULL, 0, 0, NULL, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(3, 'Soccer Robot Garuda', 'SMKN 2 Sukabumi', 'Robot Soccer Open Senior | 12-18 Tahun', 'Sesi 2', NULL, 0, 0, NULL, '2026-07-20 07:04:28', '2026-07-20 07:04:28');

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `sesi_soccer_junior`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `sesi_soccer_junior` (
`id` int(11)
,`nama_peserta` varchar(150)
,`sekolah` varchar(255)
,`kategori` varchar(150)
,`sesi_pertandingan` varchar(150)
,`lawan_id` int(11)
,`nama_lawan` varchar(150)
,`sekolah_lawan` varchar(255)
,`versus` varchar(2)
,`skor_peserta` int(11)
,`skor_lawan` int(11)
,`hasil_tanding` varchar(255)
,`created_at` timestamp
,`updated_at` timestamp
);

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `sesi_soccer_senior`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `sesi_soccer_senior` (
`id` int(11)
,`nama_peserta` varchar(150)
,`sekolah` varchar(255)
,`kategori` varchar(150)
,`sesi_pertandingan` varchar(150)
,`lawan_id` int(11)
,`nama_lawan` varchar(150)
,`sekolah_lawan` varchar(255)
,`versus` varchar(2)
,`skor_peserta` int(11)
,`skor_lawan` int(11)
,`hasil_tanding` varchar(255)
,`created_at` timestamp
,`updated_at` timestamp
);

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `sesi_sumo_1kg`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `sesi_sumo_1kg` (
`id` int(11)
,`nama_peserta` varchar(150)
,`sekolah` varchar(255)
,`kategori` varchar(150)
,`sesi_pertandingan` varchar(150)
,`lawan_id` int(11)
,`nama_lawan` varchar(150)
,`sekolah_lawan` varchar(255)
,`versus` varchar(2)
,`skor_peserta` int(11)
,`skor_lawan` int(11)
,`hasil_tanding` varchar(255)
,`created_at` timestamp
,`updated_at` timestamp
);

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `sesi_sumo_basic`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `sesi_sumo_basic` (
`id` int(11)
,`nama_peserta` varchar(150)
,`sekolah` varchar(255)
,`kategori` varchar(150)
,`sesi_pertandingan` varchar(150)
,`lawan_id` int(11)
,`nama_lawan` varchar(150)
,`sekolah_lawan` varchar(255)
,`versus` varchar(2)
,`skor_peserta` int(11)
,`skor_lawan` int(11)
,`hasil_tanding` varchar(255)
,`created_at` timestamp
,`updated_at` timestamp
);

-- --------------------------------------------------------

--
-- Struktur dari tabel `sessions`
--

CREATE TABLE `sessions` (
  `id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `nama` varchar(150) NOT NULL,
  `tanggal` date DEFAULT NULL,
  `jam` time DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Jadwal waktu mulai untuk sesi, pertandingan grup, dan knockout
-- --------------------------------------------------------

CREATE TABLE `match_schedule_times` (
  `source` enum('session','group','knockout') NOT NULL,
  `category_key` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `match_id` int(11) NOT NULL,
  `waktu_mulai` time DEFAULT NULL,
  PRIMARY KEY (`source`, `category_key`, `match_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `sumo_1kg`
--

CREATE TABLE `sumo_1kg` (
  `id` int(11) NOT NULL,
  `nama_peserta` varchar(150) NOT NULL,
  `sekolah` varchar(255) NOT NULL,
  `kategori` varchar(150) NOT NULL DEFAULT 'Sumo 1 Kg',
  `sesi_pertandingan` varchar(150) DEFAULT NULL,
  `lawan_id` int(11) DEFAULT NULL,
  `skor_peserta` int(11) NOT NULL DEFAULT 0,
  `skor_lawan` int(11) NOT NULL DEFAULT 0,
  `hasil_tanding` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `sumo_1kg`
--

INSERT INTO `sumo_1kg` (`id`, `nama_peserta`, `sekolah`, `kategori`, `sesi_pertandingan`, `lawan_id`, `skor_peserta`, `skor_lawan`, `hasil_tanding`, `created_at`, `updated_at`) VALUES
(1, 'Sumo Alpha', 'SMPN 1 Sukabumi', 'Sumo 1 Kg', 'Sesi 1', 2, 0, 0, '', '2026-07-20 07:04:28', '2026-07-22 07:53:18'),
(2, 'Sumo Beta', 'SMKN 1 Sukabumi', 'Sumo 1 Kg', 'Sesi 1', NULL, 0, 0, NULL, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(3, 'Sumo Garuda', 'SMA Negeri 1 Sukabumi', 'Sumo 1 Kg', 'Sesi 2', NULL, 0, 0, NULL, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(4, 'Sumo Best', 'SMKN 1 SUKARAJA', 'Sumo 1 Kg', 'Sesi 2', NULL, 0, 0, NULL, '2026-07-21 02:04:14', '2026-07-21 02:04:14'),
(6, 'Bekoks', 'SMK ULUL ALBAB', 'Sumo 1 Kg', 'Sesi 3', NULL, 0, 0, NULL, '2026-07-23 02:58:47', '2026-07-23 02:58:47'),
(7, 'Muhammad Ramdan', 'TK Harapan Bangsa', 'Sumo 1 Kg', 'Sesi 3', NULL, 0, 0, NULL, '2026-07-23 02:59:00', '2026-07-23 02:59:00'),
(8, 'Fahri Akbar', 'SMKN 1 SUKARAJA', 'Sumo 1 Kg', 'Sesi 3', NULL, 0, 0, NULL, '2026-07-23 02:59:12', '2026-07-23 02:59:12'),
(9, 'Ahmad Rizky', 'SMKN 1 SUKARAJA', 'Sumo 1 Kg', 'Sesi 2', NULL, 0, 0, NULL, '2026-07-23 02:59:25', '2026-07-23 02:59:25');

-- --------------------------------------------------------

--
-- Struktur dari tabel `sumo_basic`
--

CREATE TABLE `sumo_basic` (
  `id` int(11) NOT NULL,
  `nama_peserta` varchar(150) NOT NULL,
  `sekolah` varchar(255) NOT NULL,
  `kategori` varchar(150) NOT NULL DEFAULT 'Sumo Basic',
  `sesi_pertandingan` varchar(150) DEFAULT NULL,
  `lawan_id` int(11) DEFAULT NULL,
  `skor_peserta` int(11) NOT NULL DEFAULT 0,
  `skor_lawan` int(11) NOT NULL DEFAULT 0,
  `hasil_tanding` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `sumo_basic`
--

INSERT INTO `sumo_basic` (`id`, `nama_peserta`, `sekolah`, `kategori`, `sesi_pertandingan`, `lawan_id`, `skor_peserta`, `skor_lawan`, `hasil_tanding`, `created_at`, `updated_at`) VALUES
(1, 'Sumo Basic Alpha', 'SDN 1 Sukabumi', 'Sumo Basic', 'Sesi 1', NULL, 0, 0, NULL, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(2, 'Sumo Basic Beta', 'SDN 2 Sukabumi', 'Sumo Basic', 'Sesi 1', NULL, 0, 0, NULL, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(3, 'Sumo Basic Garuda', 'SDN 3 Sukabumi', 'Sumo Basic', 'Sesi 2', NULL, 0, 0, NULL, '2026-07-20 07:04:28', '2026-07-20 07:04:28'),
(4, 'Sumo Basic Sutra', 'SMKN 1 SUKARAJA', 'Sumo Basic', 'Sesi 2', NULL, 0, 0, NULL, '2026-07-21 02:17:55', '2026-07-21 02:17:55');

-- --------------------------------------------------------

--
-- Struktur dari tabel `teams`
--

CREATE TABLE `teams` (
  `id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `nama` varchar(150) NOT NULL,
  `asal` varchar(150) DEFAULT NULL,
  `seed` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `tournament_matches`
--

CREATE TABLE `tournament_matches` (
  `match_id` varchar(50) NOT NULL,
  `round_name` varchar(50) DEFAULT NULL,
  `team_1` varchar(100) DEFAULT NULL,
  `team_2` varchar(100) DEFAULT NULL,
  `score_1` int(11) DEFAULT 0,
  `score_2` int(11) DEFAULT 0,
  `winner` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `tournament_matches`
--

INSERT INTO `tournament_matches` (`match_id`, `round_name`, `team_1`, `team_2`, `score_1`, `score_2`, `winner`) VALUES
('16_left_1', NULL, 'Winner M1', 'Soccer Junior Garuda', 0, 0, NULL),
('16_left_2', NULL, 'BYE', 'BYE', 0, 0, NULL),
('16_left_3', NULL, 'BYE', 'BYE', 0, 0, NULL),
('16_left_4', NULL, 'BYE', 'BYE', 0, 0, NULL),
('16_right_1', NULL, 'Winner M9', 'Winner M10', 0, 0, NULL),
('16_right_2', NULL, 'Winner M11', 'Winner M12', 0, 0, NULL),
('16_right_3', NULL, 'Winner M13', 'Winner M14', 0, 0, NULL),
('16_right_4', NULL, 'Winner M15', 'Winner M16', 0, 0, NULL),
('32_left_1', NULL, 'Soccer Junior Alpha', 'Soccer Junior Beta', 0, 0, NULL),
('32_left_2', NULL, 'Soccer Junior Garuda', 'BYE', 0, 0, 'Soccer Junior Garuda'),
('32_left_3', NULL, 'BYE', 'BYE', 1, 0, 'BYE'),
('32_left_4', NULL, 'BYE', 'BYE', 1, 0, 'BYE'),
('32_left_5', NULL, 'BYE', 'BYE', 1, 0, 'BYE'),
('32_left_6', NULL, 'BYE', 'BYE', 1, 0, 'BYE'),
('32_left_7', NULL, 'BYE', 'BYE', 1, 0, 'BYE'),
('32_left_8', NULL, 'BYE', 'BYE', 1, 0, 'BYE'),
('32_right_10', NULL, 'BYE', 'BYE', 1, 0, 'BYE'),
('32_right_11', NULL, 'BYE', 'BYE', 1, 0, 'BYE'),
('32_right_12', NULL, 'BYE', 'BYE', 1, 0, 'BYE'),
('32_right_13', NULL, 'BYE', 'BYE', 1, 0, 'BYE'),
('32_right_14', NULL, 'BYE', 'BYE', 1, 0, 'BYE'),
('32_right_15', NULL, 'BYE', 'BYE', 1, 0, 'BYE'),
('32_right_16', NULL, 'BYE', 'BYE', 1, 0, 'BYE'),
('32_right_9', NULL, 'BYE', 'BYE', 1, 0, 'BYE'),
('qf_left_1', NULL, 'Winner 16-1', 'Winner 16-2', 0, 0, NULL),
('qf_left_2', NULL, 'Winner 16-3', 'Winner 16-4', 0, 0, NULL),
('qf_right_1', NULL, 'Winner 16-5', 'Winner 16-6', 0, 0, NULL),
('qf_right_2', NULL, 'Winner 16-7', 'Winner 16-8', 0, 0, NULL);

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `view_bracket_categories`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `view_bracket_categories` (
`id` int(11)
,`nama` varchar(255)
,`slug` varchar(150)
);

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `view_sessions_categories`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `view_sessions_categories` (
`id` int(11)
,`nama` varchar(150)
,`tanggal` date
,`jam` time
,`category_id` int(11)
,`category_name` varchar(255)
,`category_slug` varchar(150)
);

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `view_teams_categories`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `view_teams_categories` (
`id` int(11)
,`nama` varchar(150)
,`asal` varchar(150)
,`seed` int(11)
,`created_at` timestamp
,`category_id` int(11)
,`category_name` varchar(255)
,`category_slug` varchar(150)
);

-- --------------------------------------------------------

--
-- Struktur untuk view `peserta_all`
--
DROP TABLE IF EXISTS `peserta_all`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `peserta_all`  AS SELECT `fast_building_sd`.`id` AS `id`, `fast_building_sd`.`nama_peserta` AS `nama_peserta`, `fast_building_sd`.`sekolah` AS `sekolah`, `fast_building_sd`.`kategori` AS `kategori`, `fast_building_sd`.`sesi_pertandingan` AS `sesi_pertandingan`, 'fast_building_sd' AS `source_table`, 'fastbuilding-sd' AS `category_slug` FROM `fast_building_sd`union all select `fast_building_tk`.`id` AS `id`,`fast_building_tk`.`nama_peserta` AS `nama_peserta`,`fast_building_tk`.`sekolah` AS `sekolah`,`fast_building_tk`.`kategori` AS `kategori`,`fast_building_tk`.`sesi_pertandingan` AS `sesi_pertandingan`,'fast_building_tk' AS `fast_building_tk`,'fastbuilding-tk' AS `fastbuilding-tk` from `fast_building_tk` union all select `line_follower`.`id` AS `id`,`line_follower`.`nama_peserta` AS `nama_peserta`,`line_follower`.`sekolah` AS `sekolah`,`line_follower`.`kategori` AS `kategori`,`line_follower`.`sesi_pertandingan` AS `sesi_pertandingan`,'line_follower' AS `line_follower`,'line-follower' AS `line-follower` from `line_follower` union all select `creative_innovation_sd`.`id` AS `id`,`creative_innovation_sd`.`nama_peserta` AS `nama_peserta`,`creative_innovation_sd`.`sekolah` AS `sekolah`,`creative_innovation_sd`.`kategori` AS `kategori`,`creative_innovation_sd`.`sesi_pertandingan` AS `sesi_pertandingan`,'creative_innovation_sd' AS `creative_innovation_sd`,'creative-innovation-sd' AS `creative-innovation-sd` from `creative_innovation_sd` union all select `creative_innovation_smp`.`id` AS `id`,`creative_innovation_smp`.`nama_peserta` AS `nama_peserta`,`creative_innovation_smp`.`sekolah` AS `sekolah`,`creative_innovation_smp`.`kategori` AS `kategori`,`creative_innovation_smp`.`sesi_pertandingan` AS `sesi_pertandingan`,'creative_innovation_smp' AS `creative_innovation_smp`,'creative-innovation-smp' AS `creative-innovation-smp` from `creative_innovation_smp` union all select `creative_innovation_sma`.`id` AS `id`,`creative_innovation_sma`.`nama_peserta` AS `nama_peserta`,`creative_innovation_sma`.`sekolah` AS `sekolah`,`creative_innovation_sma`.`kategori` AS `kategori`,`creative_innovation_sma`.`sesi_pertandingan` AS `sesi_pertandingan`,'creative_innovation_sma' AS `creative_innovation_sma`,'creative-innovation-sma' AS `creative-innovation-sma` from `creative_innovation_sma` union all select `robot_soccer_open_senior`.`id` AS `id`,`robot_soccer_open_senior`.`nama_peserta` AS `nama_peserta`,`robot_soccer_open_senior`.`sekolah` AS `sekolah`,`robot_soccer_open_senior`.`kategori` AS `kategori`,`robot_soccer_open_senior`.`sesi_pertandingan` AS `sesi_pertandingan`,'robot_soccer_open_senior' AS `robot_soccer_open_senior`,'robot-soccer-open-senior' AS `robot-soccer-open-senior` from `robot_soccer_open_senior` union all select `robot_soccer_junior`.`id` AS `id`,`robot_soccer_junior`.`nama_peserta` AS `nama_peserta`,`robot_soccer_junior`.`sekolah` AS `sekolah`,`robot_soccer_junior`.`kategori` AS `kategori`,`robot_soccer_junior`.`sesi_pertandingan` AS `sesi_pertandingan`,'robot_soccer_junior' AS `robot_soccer_junior`,'robot-soccer-junior' AS `robot-soccer-junior` from `robot_soccer_junior` union all select `sumo_1kg`.`id` AS `id`,`sumo_1kg`.`nama_peserta` AS `nama_peserta`,`sumo_1kg`.`sekolah` AS `sekolah`,`sumo_1kg`.`kategori` AS `kategori`,`sumo_1kg`.`sesi_pertandingan` AS `sesi_pertandingan`,'sumo_1kg' AS `sumo_1kg`,'sumo-1kg' AS `sumo-1kg` from `sumo_1kg` union all select `sumo_basic`.`id` AS `id`,`sumo_basic`.`nama_peserta` AS `nama_peserta`,`sumo_basic`.`sekolah` AS `sekolah`,`sumo_basic`.`kategori` AS `kategori`,`sumo_basic`.`sesi_pertandingan` AS `sesi_pertandingan`,'sumo_basic' AS `sumo_basic`,'sumo-basic' AS `sumo-basic` from `sumo_basic` union all select `coding_scratch_sd`.`id` AS `id`,`coding_scratch_sd`.`nama_peserta` AS `nama_peserta`,`coding_scratch_sd`.`sekolah` AS `sekolah`,`coding_scratch_sd`.`kategori` AS `kategori`,`coding_scratch_sd`.`sesi_pertandingan` AS `sesi_pertandingan`,'coding_scratch_sd' AS `coding_scratch_sd`,'coding-scratch-sd' AS `coding-scratch-sd` from `coding_scratch_sd`  ;

-- --------------------------------------------------------

--
-- Struktur untuk view `sesi_soccer_junior`
--
DROP TABLE IF EXISTS `sesi_soccer_junior`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `sesi_soccer_junior`  AS SELECT `p`.`id` AS `id`, `p`.`nama_peserta` AS `nama_peserta`, `p`.`sekolah` AS `sekolah`, `p`.`kategori` AS `kategori`, `p`.`sesi_pertandingan` AS `sesi_pertandingan`, `p`.`lawan_id` AS `lawan_id`, `l`.`nama_peserta` AS `nama_lawan`, `l`.`sekolah` AS `sekolah_lawan`, 'VS' AS `versus`, `p`.`skor_peserta` AS `skor_peserta`, `p`.`skor_lawan` AS `skor_lawan`, `p`.`hasil_tanding` AS `hasil_tanding`, `p`.`created_at` AS `created_at`, `p`.`updated_at` AS `updated_at` FROM (`robot_soccer_junior` `p` left join `robot_soccer_junior` `l` on(`p`.`lawan_id` = `l`.`id`)) ;

-- --------------------------------------------------------

--
-- Struktur untuk view `sesi_soccer_senior`
--
DROP TABLE IF EXISTS `sesi_soccer_senior`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `sesi_soccer_senior`  AS SELECT `p`.`id` AS `id`, `p`.`nama_peserta` AS `nama_peserta`, `p`.`sekolah` AS `sekolah`, `p`.`kategori` AS `kategori`, `p`.`sesi_pertandingan` AS `sesi_pertandingan`, `p`.`lawan_id` AS `lawan_id`, `l`.`nama_peserta` AS `nama_lawan`, `l`.`sekolah` AS `sekolah_lawan`, 'VS' AS `versus`, `p`.`skor_peserta` AS `skor_peserta`, `p`.`skor_lawan` AS `skor_lawan`, `p`.`hasil_tanding` AS `hasil_tanding`, `p`.`created_at` AS `created_at`, `p`.`updated_at` AS `updated_at` FROM (`robot_soccer_open_senior` `p` left join `robot_soccer_open_senior` `l` on(`p`.`lawan_id` = `l`.`id`)) ;

-- --------------------------------------------------------

--
-- Struktur untuk view `sesi_sumo_1kg`
--
DROP TABLE IF EXISTS `sesi_sumo_1kg`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `sesi_sumo_1kg`  AS SELECT `p`.`id` AS `id`, `p`.`nama_peserta` AS `nama_peserta`, `p`.`sekolah` AS `sekolah`, `p`.`kategori` AS `kategori`, `p`.`sesi_pertandingan` AS `sesi_pertandingan`, `p`.`lawan_id` AS `lawan_id`, `l`.`nama_peserta` AS `nama_lawan`, `l`.`sekolah` AS `sekolah_lawan`, 'VS' AS `versus`, `p`.`skor_peserta` AS `skor_peserta`, `p`.`skor_lawan` AS `skor_lawan`, `p`.`hasil_tanding` AS `hasil_tanding`, `p`.`created_at` AS `created_at`, `p`.`updated_at` AS `updated_at` FROM (`sumo_1kg` `p` left join `sumo_1kg` `l` on(`p`.`lawan_id` = `l`.`id`)) ;

-- --------------------------------------------------------

--
-- Struktur untuk view `sesi_sumo_basic`
--
DROP TABLE IF EXISTS `sesi_sumo_basic`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `sesi_sumo_basic`  AS SELECT `p`.`id` AS `id`, `p`.`nama_peserta` AS `nama_peserta`, `p`.`sekolah` AS `sekolah`, `p`.`kategori` AS `kategori`, `p`.`sesi_pertandingan` AS `sesi_pertandingan`, `p`.`lawan_id` AS `lawan_id`, `l`.`nama_peserta` AS `nama_lawan`, `l`.`sekolah` AS `sekolah_lawan`, 'VS' AS `versus`, `p`.`skor_peserta` AS `skor_peserta`, `p`.`skor_lawan` AS `skor_lawan`, `p`.`hasil_tanding` AS `hasil_tanding`, `p`.`created_at` AS `created_at`, `p`.`updated_at` AS `updated_at` FROM (`sumo_basic` `p` left join `sumo_basic` `l` on(`p`.`lawan_id` = `l`.`id`)) ;

-- --------------------------------------------------------

--
-- Struktur untuk view `view_bracket_categories`
--
DROP TABLE IF EXISTS `view_bracket_categories`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `view_bracket_categories`  AS SELECT `categories`.`id` AS `id`, `categories`.`nama` AS `nama`, `categories`.`slug` AS `slug` FROM `categories` WHERE `categories`.`use_bracket` = 1 ;

-- --------------------------------------------------------

--
-- Struktur untuk view `view_sessions_categories`
--
DROP TABLE IF EXISTS `view_sessions_categories`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `view_sessions_categories`  AS SELECT `s`.`id` AS `id`, `s`.`nama` AS `nama`, `s`.`tanggal` AS `tanggal`, `s`.`jam` AS `jam`, `c`.`id` AS `category_id`, `c`.`nama` AS `category_name`, `c`.`slug` AS `category_slug` FROM (`sessions` `s` join `categories` `c` on(`s`.`category_id` = `c`.`id`)) ;

-- --------------------------------------------------------

--
-- Struktur untuk view `view_teams_categories`
--
DROP TABLE IF EXISTS `view_teams_categories`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `view_teams_categories`  AS SELECT `t`.`id` AS `id`, `t`.`nama` AS `nama`, `t`.`asal` AS `asal`, `t`.`seed` AS `seed`, `t`.`created_at` AS `created_at`, `c`.`id` AS `category_id`, `c`.`nama` AS `category_name`, `c`.`slug` AS `category_slug` FROM (`teams` `t` join `categories` `c` on(`t`.`category_id` = `c`.`id`)) ;

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indeks untuk tabel `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Indeks untuk tabel `coding_scratch_sd`
--
ALTER TABLE `coding_scratch_sd`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `creative_innovation_sd`
--
ALTER TABLE `creative_innovation_sd`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `creative_innovation_sma`
--
ALTER TABLE `creative_innovation_sma`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `creative_innovation_smp`
--
ALTER TABLE `creative_innovation_smp`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `fast_building_sd`
--
ALTER TABLE `fast_building_sd`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `fast_building_tk`
--
ALTER TABLE `fast_building_tk`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `group_matches`
--
ALTER TABLE `group_matches`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `innovative_challenge`
--
ALTER TABLE `innovative_challenge`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `knockout_matches`
--
ALTER TABLE `knockout_matches`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `line_follower`
--
ALTER TABLE `line_follower`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `matches`
--
ALTER TABLE `matches`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_matches_team1` (`team1_id`),
  ADD KEY `fk_matches_team2` (`team2_id`),
  ADD KEY `fk_matches_winner` (`winner_id`),
  ADD KEY `fk_matches_next` (`next_match_id`),
  ADD KEY `idx_matches_category` (`category_id`),
  ADD KEY `idx_matches_session` (`session_id`),
  ADD KEY `idx_matches_round` (`round_no`);

--
-- Indeks untuk tabel `robot_soccer_junior`
--
ALTER TABLE `robot_soccer_junior`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `robot_soccer_open_senior`
--
ALTER TABLE `robot_soccer_open_senior`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `sessions`
--
ALTER TABLE `sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sessions_category` (`category_id`);

--
-- Indeks untuk tabel `sumo_1kg`
--
ALTER TABLE `sumo_1kg`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `sumo_basic`
--
ALTER TABLE `sumo_basic`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `teams`
--
ALTER TABLE `teams`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_teams_category` (`category_id`);

--
-- Indeks untuk tabel `tournament_matches`
--
ALTER TABLE `tournament_matches`
  ADD PRIMARY KEY (`match_id`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `admins`
--
ALTER TABLE `admins`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT untuk tabel `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT untuk tabel `coding_scratch_sd`
--
ALTER TABLE `coding_scratch_sd`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `creative_innovation_sd`
--
ALTER TABLE `creative_innovation_sd`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `creative_innovation_sma`
--
ALTER TABLE `creative_innovation_sma`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `creative_innovation_smp`
--
ALTER TABLE `creative_innovation_smp`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `fast_building_sd`
--
ALTER TABLE `fast_building_sd`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `fast_building_tk`
--
ALTER TABLE `fast_building_tk`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `group_matches`
--
ALTER TABLE `group_matches`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=91;

--
-- AUTO_INCREMENT untuk tabel `innovative_challenge`
--
ALTER TABLE `innovative_challenge`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `knockout_matches`
--
ALTER TABLE `knockout_matches`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=220;

--
-- AUTO_INCREMENT untuk tabel `line_follower`
--
ALTER TABLE `line_follower`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `matches`
--
ALTER TABLE `matches`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `robot_soccer_junior`
--
ALTER TABLE `robot_soccer_junior`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `robot_soccer_open_senior`
--
ALTER TABLE `robot_soccer_open_senior`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `sessions`
--
ALTER TABLE `sessions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `sumo_1kg`
--
ALTER TABLE `sumo_1kg`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT untuk tabel `sumo_basic`
--
ALTER TABLE `sumo_basic`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `teams`
--
ALTER TABLE `teams`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `matches`
--
ALTER TABLE `matches`
  ADD CONSTRAINT `fk_matches_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_matches_next` FOREIGN KEY (`next_match_id`) REFERENCES `matches` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_matches_session` FOREIGN KEY (`session_id`) REFERENCES `sessions` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_matches_team1` FOREIGN KEY (`team1_id`) REFERENCES `teams` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_matches_team2` FOREIGN KEY (`team2_id`) REFERENCES `teams` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_matches_winner` FOREIGN KEY (`winner_id`) REFERENCES `teams` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `sessions`
--
ALTER TABLE `sessions`
  ADD CONSTRAINT `fk_sessions_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `teams`
--
ALTER TABLE `teams`
  ADD CONSTRAINT `fk_teams_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON UPDATE CASCADE;

--
-- Struktur dari tabel `judges` (akun juri)
--
CREATE TABLE IF NOT EXISTS `judges` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_by` int(11) DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_judges_username` (`username`),
  UNIQUE KEY `uq_judges_email` (`email`),
  KEY `idx_judges_status` (`status`),
  KEY `fk_judges_created_by` (`created_by`),
  CONSTRAINT `fk_judges_created_by` FOREIGN KEY (`created_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Struktur dari tabel `session_schedule_configs` (konfigurasi jadwal sesi otomatis)
--
CREATE TABLE IF NOT EXISTS `session_schedule_configs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_table` varchar(120) NOT NULL,
  `category_slug` varchar(150) NOT NULL DEFAULT '',
  `start_time` time NOT NULL DEFAULT '08:00:00',
  `slot_duration_minutes` int(11) NOT NULL DEFAULT 15,
  `break_minutes` int(11) NOT NULL DEFAULT 5,
  `max_per_session` int(11) NOT NULL DEFAULT 4,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `category_table` (`category_table`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Struktur dari tabel `assessment_scores` (penilaian kriteria juri untuk kategori assessment)
--
CREATE TABLE IF NOT EXISTS `assessment_scores` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_table` varchar(120) NOT NULL,
  `category_slug` varchar(150) NOT NULL DEFAULT '',
  `session_name` varchar(150) NOT NULL DEFAULT '',
  `participant_id` int(11) NOT NULL,
  `judge_id` int(11) DEFAULT NULL,
  `kriteria_1` decimal(6,2) NOT NULL DEFAULT 0.00,
  `kriteria_2` decimal(6,2) NOT NULL DEFAULT 0.00,
  `kriteria_3` decimal(6,2) NOT NULL DEFAULT 0.00,
  `skor_akhir` decimal(8,2) NOT NULL DEFAULT 0.00,
  `catatan` varchar(255) DEFAULT NULL,
  `status` enum('draft','completed') NOT NULL DEFAULT 'draft',
  `completed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_assessment_participant_session` (`category_table`, `participant_id`, `session_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
