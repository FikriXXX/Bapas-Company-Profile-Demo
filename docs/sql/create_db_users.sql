-- ============================================================================
-- Tiga user MySQL dengan hak minimum untuk Bapas Jakarta Timur/Utara
--   bapas_app      runtime web   : SELECT, INSERT, UPDATE, DELETE
--   bapas_migrate  migrasi/setup : DDL; DIPAKAI MANUAL SAAT DEPLOY, bukan oleh web
--   bapas_backup   cadangan      : hak minimum untuk mysqldump
--
-- CARA PAKAI (sebagai root/DBA, sekali saat menyiapkan server):
--   1. Salin berkas ini, ganti SEMUA placeholder GANTI_... dengan kata sandi acak yang
--      panjang dan BERBEDA satu sama lain (mis. `openssl rand -base64 24`).
--      JANGAN commit salinan yang sudah berisi kata sandi.
--   2. mysql -u root -p < create_db_users_terisi.sql
--   3. Isi .env:  DB_USER/DB_PASS, DB_MIGRATE_USER/DB_MIGRATE_PASS, DB_BACKUP_USER/DB_BACKUP_PASS
--      (lihat .env.example). Web hanya membaca DB_USER; peran lain dipakai skrip CLI.
--   4. Jalankan: php scripts/setup_complete_db.php  (database kosong) atau scripts/migrate.php
--
-- HOST: 'localhost' bila MySQL satu mesin dengan web (disarankan; pakai socket/127.0.0.1).
-- Bila MySQL di mesin lain pada jaringan privat, ganti 'localhost' dengan IP web server
-- (mis. '10.0.0.5'). JANGAN memakai '%'.
-- Disarankan menambahkan REQUIRE SSL pada user bila koneksi melewati jaringan.
--
-- cPanel/shared hosting: buat user lewat "MySQL Databases" lalu centang hak berikut
-- (cPanel menamai database/user dengan awalan akun, sesuaikan DB_NAME dan DB_USER di .env):
--   app     : SELECT, INSERT, UPDATE, DELETE
--   migrate : SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES
--   backup  : SELECT, LOCK TABLES, SHOW VIEW, TRIGGER
-- ============================================================================

CREATE DATABASE IF NOT EXISTS bapas_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- ---- 1. User aplikasi (runtime web) -----------------------------------------
-- Tidak punya CREATE/ALTER/DROP/INDEX/GRANT/FILE. Kode runtime tidak menjalankan DDL
-- bila skema sudah dimigrasi (scripts/migrate.php dijalankan dengan user migrasi).
CREATE USER IF NOT EXISTS 'bapas_app'@'localhost' IDENTIFIED BY 'GANTI_PASSWORD_APP';
GRANT SELECT, INSERT, UPDATE, DELETE ON bapas_db.* TO 'bapas_app'@'localhost';

-- ---- 2. User migrasi (tidak dipakai saat runtime) ---------------------------
-- DROP sengaja tidak diberikan: migrate.php/setup_complete_db.php hanya menambah
-- tabel/kolom/indeks. Tambahkan DROP hanya sementara bila suatu migrasi tertentu memerlukannya.
CREATE USER IF NOT EXISTS 'bapas_migrate'@'localhost' IDENTIFIED BY 'GANTI_PASSWORD_MIGRATE';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES ON bapas_db.* TO 'bapas_migrate'@'localhost';

-- ---- 3. User backup (mysqldump --single-transaction) ------------------------
-- PROCESS tidak diperlukan: backup_db.php memakai --no-tablespaces bila didukung.
-- EVENT hanya bila BACKUP_EVENTS=true; routine memerlukan hak tambahan bila BACKUP_ROUTINES=true.
CREATE USER IF NOT EXISTS 'bapas_backup'@'localhost' IDENTIFIED BY 'GANTI_PASSWORD_BACKUP';
GRANT SELECT, LOCK TABLES, SHOW VIEW, TRIGGER ON bapas_db.* TO 'bapas_backup'@'localhost';
-- GRANT EVENT ON bapas_db.* TO 'bapas_backup'@'localhost';

-- ---- 4. (Opsional) database sementara untuk uji restore berkala -------------
-- scripts/test_restore.php hanya memulihkan ke database berakhiran _test dan tidak
-- pernah ke bapas_db. Siapkan databasenya dan beri hak ke user migrasi saja.
CREATE DATABASE IF NOT EXISTS bapas_restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON bapas_restore_test.* TO 'bapas_migrate'@'localhost';

FLUSH PRIVILEGES;

-- ---- Verifikasi (jalankan manual) -------------------------------------------
-- SHOW GRANTS FOR 'bapas_app'@'localhost';
-- SHOW GRANTS FOR 'bapas_migrate'@'localhost';
-- SHOW GRANTS FOR 'bapas_backup'@'localhost';
-- Pastikan tidak ada user tanpa kata sandi dan root tidak bisa login dari jaringan:
-- SELECT user, host, authentication_string = '' AS tanpa_sandi FROM mysql.user;
