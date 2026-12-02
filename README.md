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

## Instalasi XAMPP
1. Extract folder ke `C:\xampp\htdocs\tournament_php_native`
2. Jalankan Apache dan MySQL.
3. Buka phpMyAdmin.
4. Import `database/tournament.sql`.
5. Pastikan config di `config/database.php` sesuai.
6. Buka `http://localhost/tournament_php_native/`

Login:
- Username: admin
- Password: admin123

## Catatan
Versi ini adalah MVP sederhana. Sesi sudah dapat dibuat, sementara assignment sesi per pertandingan dapat dikembangkan pada tahap berikutnya bersama kategori, multi-turnamen, cetak A4/A3, PDF/Excel/PNG, upload logo, dan bracket visual lanjutan.

Untuk database yang sudah digunakan, jalankan migrasi yang tersedia di `database/migrations/` sesuai urutan tanggal. Migrasi `20261202_auto_bracket_generation.sql` menyiapkan status draf dan konfirmasi bagan otomatis per kategori dan fase.
