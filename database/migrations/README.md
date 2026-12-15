# Panduan Eksekusi Migrasi Database

Folder ini berisi skrip migrasi inkremental untuk **database yang sudah berjalan** (existing server).
Untuk instalasi baru (fresh install), cukup impor `../tournament_db.sql` saja tanpa menjalankan folder ini.

## Aturan Eksekusi
- Setiap migrasi memiliki tanggal berurutan (`YYYYMMDD_*.sql` dan/atau `YYYYMMDD_*.php`).
- **Pilih salah satu format per migrasi**:
  - Jalankan versi `.php` melalui CLI (`php database/migrations/<nama_file>.php`), **atau**
  - Jalankan versi `.sql` melalui phpMyAdmin / MySQL CLI.
  - Tidak perlu menjalankan keduanya untuk tanggal yang sama.
- Seluruh skrip `.sql` dan `.php` di folder ini sudah bersifat **idempoten** (menggunakan `CREATE TABLE IF NOT EXISTS` dan pengecekan `INFORMATION_SCHEMA.COLUMNS` / `SHOW COLUMNS`), sehingga aman apabila dijalankan ulang.

## Urutan Migrasi
1. `20261116_add_match_schedule_times.sql`
2. `20261116_add_updated_at_to_matches.php` (atau `.sql`)
3. `20261125_enhance_categories_table.php` (atau `.sql`)
4. `20261130_add_berlangsung_status_to_matches.php` (atau `.sql`)
5. `20261201_create_session_schedule_configs.php` (atau `.sql`)
6. `20261201_enhance_categories_for_bracket.php` (atau `.sql`)
7. `20261202_auto_bracket_generation.php` (atau `.sql`)
8. `20261207_add_evaluation_type_to_categories.php` (atau `.sql`)
9. `20261214_enhance_assessment_scores.php` (atau `.sql`)
