# SRC 2026 Tournament - PHP Native

Aplikasi tournament sederhana menggunakan PHP Native + MySQL.

## Fitur
- Login admin
- Dashboard statistik
- CRUD peserta/tim
- Data sesi pertandingan
- Edit nama/sekolah peserta dan atur waktu mulai dari halaman sesi/bagan
- Generate knockout bracket otomatis 2-64 tim
- Mendukung jumlah non-power-of-two seperti 28/30 tim dengan BYE otomatis
- Input skor dan pilih pemenang
- Pemenang otomatis masuk ronde berikutnya
- Tampilan responsive tema biru-emas SRC 2026

## Instalasi Lokal (Laragon / XAMPP)
1. Letakkan folder proyek ke root web server (mis. `C:\laragon\www\tournament` atau `C:\xampp\htdocs\tournament`).
2. Jalankan Apache dan MySQL.
3. Siapkan database sesuai panduan **Database Setup** di bawah.
4. Pastikan konfigurasi koneksi di `config/database.php` sudah sesuai.
5. Buka aplikasi melalui browser (mis. `http://localhost/tournament/`).

Login Admin Default:
- Username: `admin`
- Password: `admin123`

## Database Setup

### 1. Instalasi Baru (Fresh Install)
Jika Anda memasang aplikasi dari awal pada database kosong:
1. Buat database baru bernama `tournament_db` (atau sesuai `config/database.php`).
2. **Cukup impor satu file saja**: `database/tournament_db.sql` melalui phpMyAdmin atau MySQL CLI:
   ```bash
   mysql -u root tournament_db < database/tournament_db.sql
   ```
   File `database/tournament_db.sql` sudah merupakan skema lengkap terbaru (*single source of truth*) beserta seluruh tabel, view, relasi, dan data awal kategori/admin. Anda **tidak perlu** menjalankan isi `database/migrations/`.

### 2. Pembaruan Server Lama (Existing Database)
Jika Anda sudah memiliki database dari versi sebelumnya dan tidak ingin menimpa data yang ada:
1. Jalankan file di folder `database/migrations/` **secara berurutan sesuai tanggal** (`YYYYMMDD_*`).
2. Untuk setiap migrasi, pilih salah satu format (`.php` via `php database/migrations/<file>.php` **atau** `.sql` via phpMyAdmin/MySQL CLI) — detail aturan eksekusi tersedia di `database/migrations/README.md`.
3. Seluruh skrip migrasi bersifat idempoten sehingga aman jika dijalankan ulang.

## Catatan
Versi ini mendukung manajemen kategori dinamis, penilaian juri berbasis sesi maupun bagan (grup & knockout), penjadwalan sesi otomatis, serta Live Score publik.
