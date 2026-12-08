# Panduan Produksi: Bapas Jakarta Timur/Utara

Dua jalur deploy: **(A) VPS/VM dengan nginx + PHP-FPM** dan **(B) cPanel/shared hosting dengan Apache + `.htaccess`**. Bagian 1 sampai 5 berlaku untuk keduanya. Pemakaian yang disarankan: baca bagian 0, kerjakan bagian jalur Anda dari atas ke bawah, lalu centang daftar di bagian 9.

> Dokumen ini memuat detail konfigurasi keamanan. Jangan diunggah ke server publik atau repositori terbuka.

---

## 0. Status pengujian (jujur: apa yang sudah dan belum dicoba)

| Hal | Status |
|---|---|
| Alur login admin (sandi, 2FA, kode pemulihan, logout, rehash, audit): `scripts/test_auth_flow.php` | **Diuji lokal**: 46/46 lulus (PHP 8.2 CLI-server, MariaDB 10.4 XAMPP, database `bapas_test`) |
| Aplikasi berjalan penuh dengan user MySQL **hanya SELECT/INSERT/UPDATE/DELETE** (login, 2FA, semua halaman admin, kontak, pengaduan, API publik) | **Diuji lokal** (MariaDB), termasuk DDL ditolak untuk user aplikasi |
| Backup `mysqldump --single-transaction` dan dump PHP konsisten; enkripsi; manifest; restore ke database `_test`; pagar penolakan; berkas rusak ditolak | **Diuji lokal** (mysqldump MariaDB, `mysql` klien, dan jalur PDO) |
| Logika rotasi cadangan 14/8/6 (`scripts/test_backup_rotation.php`) | **Diuji** (15/15, folder sementara) |
| CORS allowlist, 405 per metode, Turnstile (verifikasi, hostname, fail closed) | **Diuji lokal** dengan kunci uji Cloudflare; **widget di browser belum** |
| nginx, Apache, `.htaccess`, `nginx.conf.example` (sintaks dan perilaku nyata), `fastcgi_hide_header`, `real_ip` | **BELUM diuji di server asli** (hanya konfigurasi turunan di `dev-nginx/`; Docker belum dijalankan) |
| HTTPS/TLS, HSTS, redirect HTTP→HTTPS, Cloudflare (WAF, real IP, Full Strict), DNSSEC | **BELUM diuji** |
| PHP-FPM dengan `php.ini.example` (`open_basedir`, `disable_functions`, cookie `Secure`) | **BELUM diuji** |
| cPanel (MultiPHP, Cron Jobs, MySQL Databases, `.user.ini`) | **BELUM diuji** |
| Penolakan web berjalan sebagai `root` di produksi (`getDB()`; SAPI `cli` dan `cli-server` dikecualikan) | **BELUM diuji** (butuh PHP-FPM/Apache) |
| Izin berkas 600/700 (`chmod`) | **BELUM diuji**: lokal Windows, `chmod` tidak berefek. Periksa dengan `ls -l` di server |
| MySQL 8 sungguhan (hak `--no-tablespaces`, `SHOW_ROUTINE`), cron, logrotate | **BELUM diuji** |
| Tampilan admin/publik di browser, pelanggaran CSP di konsol | **BELUM diuji** (ekstensi browser tidak terhubung saat pengembangan) |
| Migrasi pada database produksi nyata | **BELUM**; selalu `backup_db.php` dulu |

---

## 1. Prasyarat umum

- **Domain dan DNSSEC.** Aktifkan DNSSEC di penyedia DNS/registrar (publikasikan DS record ke registri). Untuk domain `.go.id`, koordinasikan dengan pengelola domain/instansi karena DS record biasanya diminta lewat mereka. Verifikasi: `dig +dnssec NAMA_DOMAIN` (flag `ad`) atau dnsviz.net.
- **HTTPS/TLS.** Sertifikat Let's Encrypt (VPS: certbot; cPanel: AutoSSL) atau sertifikat instansi. Paksa HTTP→HTTPS (sudah ada di `nginx.conf.example`; di Apache aktifkan "Force HTTPS Redirect" cPanel atau rewrite di `.htaccess`). Setelah HTTPS stabil, HSTS (`max-age` 1 tahun) sudah dikirim; hati-hati dengan `preload`: kirim ke daftar preload hanya bila yakin seluruh subdomain HTTPS.
- **PHP 8.2+** dengan ekstensi: `pdo_mysql`, `mbstring`, `curl` (Turnstile, webhook), `openssl`, `fileinfo`, dan `gd` (pembersihan metadata gambar; tanpa `gd` ada jalur cadangan yang lebih terbatas).
- **Frontend dibangun di mesin pengembang**: `npm run build` lalu unggah isi `frontend/dist/`. Produksi memakai file statis hasil build, bukan `npm run dev`. CSS admin ikut di-commit (`backend/admin/assets/*.css`); setelah mengubah kelas Tailwind admin jalankan `npm run build:admin-css`.
- **WAF/Cloudflare dan IP asli.**
  1. Proxy DNS lewat Cloudflare (awan oranye), mode SSL **Full (Strict)**, aktifkan Managed Ruleset. Setelah proxy aktif, batasi akses origin hanya dari IP Cloudflare (firewall) agar WAF tidak bisa dilewati.
  2. Isi di `.env`: `TRUSTED_PROXIES` (daftar IP Cloudflare, https://www.cloudflare.com/ips/, perbarui berkala) dan `TRUST_CF_CONNECTING_IP=true`. Tanpa ini semua pengunjung terbaca sebagai IP Cloudflare dan batas kirim/login dipakai bersama.
  3. nginx: `set_real_ip_from` + `real_ip_header CF-Connecting-IP` (catatan di `nginx.conf.example`). Apache: `mod_remoteip` (`RemoteIPHeader CF-Connecting-IP`, `RemoteIPTrustedProxy`), biasanya diaktifkan hosting; aplikasi sendiri sudah membaca header itu lewat `TRUST_CF_CONNECTING_IP`.
  4. Tanpa Cloudflare: biarkan `TRUST_CF_CONNECTING_IP` kosong (header bisa dipalsukan).
  5. Turnstile (opsional): lihat bagian 8.2 dan `.env.example`.

---

## 2. Rahasia dan rotasi

| Rahasia | Lokasi | Rotasi | Catatan |
|---|---|---|---|
| `APP_ENCRYPTION_KEY` (enkripsi pengaduan, rahasia 2FA, **cadangan**) | `.env` atau `SECURITY_KEYS_FILE` (di luar webroot, izin 600) | `php scripts/rotate_encryption_key.php` (pakai user migrasi; enkripsi ulang pengaduan dan rahasia 2FA, kunci lama disimpan sebagai `.old`) | **Cadangkan kunci TERPISAH dari cadangan database** (password manager/brankas, bukan server yang sama). Cadangan lama hanya terbuka dengan kunci lama: simpan kunci lama sampai cadangan itu kedaluwarsa. Buat cadangan baru tepat setelah rotasi. |
| Kata sandi MySQL (app, migrate, backup) | `.env` | `ALTER USER 'bapas_app'@'localhost' IDENTIFIED BY '...'` lalu ubah `.env` | `.env` dibaca per permintaan, tanpa restart. Ganti ketiganya terpisah. |
| Kunci Turnstile (`TURNSTILE_SECRET_KEY`) | `.env` | Roll secret di dashboard Cloudflare, ubah `.env`; site key tidak berubah | Jangan memakai kunci uji Cloudflare di produksi. |
| `CSRF_SECRET` | `.env` | Ganti nilainya | Token form yang terbuka jadi tidak valid; pengguna cukup memuat ulang. |
| Kata sandi akun admin | database | `php scripts/set_password.php email [--reset-2fa]` atau menu Kata Sandi | Sandi bawaan ditolak di luar server dev. |
| Kode pemulihan 2FA | database (hash) | Menu *Autentikasi 2FA* → buat kode baru (butuh sandi + TOTP) | Mencabut semua kode lama. |

Jadwal usulan: kata sandi DB dan kunci Turnstile tiap 12 bulan atau saat staf pengelola berganti; kunci aplikasi hanya bila diduga bocor (rotasinya rumit karena cadangan lama); segera semua bila ada insiden.

---

## 3. Database: tiga user, setup, bind lokal

1. **Tiga user dengan hak minimum** lewat `docs/sql/create_db_users.sql` (isi placeholder, jalankan sebagai root, jangan commit salinan berisi sandi):
   - `bapas_app` (runtime web): `SELECT, INSERT, UPDATE, DELETE`. Kode web memakai ini lewat `DB_USER`/`DB_PASS`; web **menolak berjalan sebagai root di produksi**.
   - `bapas_migrate` (deploy/migrasi): `CREATE, ALTER, INDEX, REFERENCES` + DML. Dipakai `migrate.php`, `setup_complete_db.php`, `rotate_encryption_key.php` lewat `DB_MIGRATE_USER`/`DB_MIGRATE_PASS`. Kosongkan di `.env` server web bila mau; isi hanya saat deploy.
   - `bapas_backup`: `SELECT, LOCK TABLES, SHOW VIEW, TRIGGER`. Dipakai `backup_db.php` lewat `DB_BACKUP_USER`/`DB_BACKUP_PASS`.
   - Peran migrate/backup yang kosong jatuh ke `DB_USER` (praktis di dev); di produksi itu membuat migrasi/backup gagal, dan itu disengaja.
   - Hasil audit kode: runtime web tidak lagi menjalankan DDL bila skema sudah dimigrasi (`ensure*()` memeriksa dulu). Bila ada instalasi lama yang belum dimigrasi, jalankan `migrate.php` dengan user migrasi **sebelum** beralih ke user aplikasi.
2. **Database kosong**: `DB_MIGRATE_USER=... DB_MIGRATE_PASS=... php scripts/setup_complete_db.php` (membuat tabel dan 4 akun awal dengan sandi acak yang ditampilkan **sekali**; catat lalu ganti dengan `set_password.php`). Tambahkan `--with-sample-data` hanya untuk pengembangan.
3. **Database berisi**: `php scripts/backup_db.php` lalu `php scripts/migrate.php` (idempotent; aman diulang).
4. **Bind lokal**: MySQL hanya mendengarkan `127.0.0.1` dan port 3306 tidak dibuka ke internet:
   ```ini
   # /etc/mysql/mysql.conf.d/mysqld.cnf
   bind-address = 127.0.0.1
   ```
   Bila MySQL di mesin lain: jaringan privat saja, user dengan host = IP web server (bukan `%`), `REQUIRE SSL`, dan firewall hanya mengizinkan web server.

---

## 4. Backup, rotasi, dan uji restore

- **Buat cadangan**: `php scripts/backup_db.php`. `mysqldump --single-transaction` bila ada (snapshot konsisten InnoDB), jika tidak dump PHP dengan `START TRANSACTION WITH CONSISTENT SNAPSHOT` (paksa lewat `BACKUP_METHOD`). Kata sandi masuk lewat berkas opsi sementara mode 600, bukan argumen perintah. Hasil `bapas_backup_*.sql.enc` (AES-256-GCM, izin 600) + manifest `.json` (nama tabel dan jumlah baris, tanpa data) di `BACKUP_DIR` (di luar webroot, izin 700).
- **Rotasi**: harian 14, mingguan 8, bulanan 6 (`BACKUP_KEEP_DAILY/WEEKLY/MONTHLY`), dijalankan otomatis oleh `backup_db.php` (`--no-rotate` untuk melewati). Hanya berkas `bapas_backup_*.sql.enc` (dan manifestnya) yang bisa dihapus; berkas lain di folder itu tidak disentuh.
- **Kunci**: cadangan terenkripsi **tidak bisa dibuka tanpa `APP_ENCRYPTION_KEY`**. Simpan kunci di tempat terpisah dari cadangan (jangan satu server, folder, atau penyimpanan). Salinan cadangan di luar server (mis. penyimpanan objek/NAS) wajib terenkripsi seperti ini; cadangan tanpa kunci terpisah = tidak bisa dipulihkan.
- **Uji restore** (otomatis dan aman): `php scripts/test_restore.php [berkas] --drop-after`. Hanya memulihkan ke database berakhiran `_test` (bawaan `bapas_restore_test`, atur `RESTORE_TEST_DB`) yang **bukan** database aplikasi; menolak yang lain, menolak tujuan yang sudah berisi tabel kecuali `--overwrite`. Memeriksa: dekripsi dengan kunci saat ini, checksum, daftar tabel dan jumlah baris sama dengan manifest, tabel kunci ada, data pengaduan bisa didekripsi. Siapkan databasenya sekali (ada di `docs/sql/create_db_users.sql`, bagian 4).
- **Pemulihan nyata (insiden)**: `php scripts/decrypt_backup.php berkas.sql.enc` → impor SQL ke database kosong dengan user migrasi → `php scripts/migrate.php` → jalankan `purge_retention.php --apply` (data yang sudah dihapus tidak boleh hidup kembali) → hapus berkas `.sql` hasil dekripsi.
- Cadangan menyimpan data pribadi lebih lama daripada purge; lihat `docs/KEBIJAKAN_RETENSI_DATA.md`.

---

## 5. Cron dan logrotate

```cron
# VPS (pengguna web; sesuaikan path). Satu baris per tugas.
15 1 * * *  cd /var/www/bapas && php scripts/backup_db.php        >> logs/backup.log 2>&1
40 1 * * *  cd /var/www/bapas && php scripts/purge_retention.php --apply >> logs/purge.log 2>&1
0  3 * * 0  cd /var/www/bapas && php scripts/test_restore.php --drop-after >> logs/restore_test.log 2>&1
```
- cPanel: *Cron Jobs* dengan perintah `/usr/local/bin/php /home/AKUN/public_html/scripts/backup_db.php` (pakai versi PHP CLI yang sama dengan web; periksa path dengan `which php` di Terminal).
- Setelah `test_restore.php` gagal (keluaran bukan 0), anggap cadangan **tidak valid** dan tindak lanjuti hari itu juga; pasang notifikasi email cron (`MAILTO`) atau pantau log.
- `purge_retention.php` tanpa `--apply` hanya melaporkan; gunakan untuk mengecek sebelum diaktifkan. Angka retensi final menunggu keputusan instansi.
- logrotate untuk log aplikasi (`/etc/logrotate.d/bapas`):
  ```
  /var/www/bapas/logs/*.log {
      weekly
      rotate 8
      compress
      missingok
      notifempty
      create 0640 www-data www-data
  }
  ```

---

## 6. JALUR A: VPS/VM dengan nginx + PHP-FPM (deploy dari nol)

> **BELUM diuji di server asli.** Konfigurasi turunannya bisa dicoba lokal lewat `dev-nginx/` (Docker), lihat `dev-nginx/README.md`.

1. **Server dasar**: Ubuntu LTS terbaru, pengguna non-root + SSH key, nonaktifkan login password/root (`PermitRootLogin no`, `PasswordAuthentication no`), UFW:
   `ufw default deny incoming; ufw allow 22/tcp; ufw allow 80/tcp; ufw allow 443/tcp; ufw enable`. Pasang pembaruan otomatis keamanan.
2. **Paket**: `nginx php8.2-fpm php8.2-mysql php8.2-mbstring php8.2-curl php8.2-gd mysql-server certbot python3-certbot-nginx`. `mysql_secure_installation`, set `bind-address = 127.0.0.1`.
3. **Database**: buat tiga user (bagian 3, langkah 1).
4. **Kode**: unggah isi `backend/` ke `/var/www/bapas` lalu salin isi `frontend/dist/` ke folder yang sama (`index.html`, `assets/`, dst.). Jangan unggah `backups/`, `.env` lokal, `node_modules`.
5. **Rahasia**: `cp .env.example .env`; `chmod 600 .env`; `php scripts/generate_production_secrets.php` (kunci aplikasi dan CSRF); isi `APP_ENV=production`, `APP_URL=https://DOMAIN`, kredensial tiga user, `TRUSTED_PROXIES` bila di belakang Cloudflare. Pindahkan kunci ke luar webroot (`SECURITY_KEYS_FILE=/etc/bapas/security_keys.php`, izin 600) bila memakai berkas kunci. **Cadangkan kunci di tempat terpisah sekarang.**
6. **PHP**: salin `php.ini.example` ke `/etc/php/8.2/fpm/conf.d/99-bapas.ini` (sesuaikan `open_basedir`, hapus komentar yang perlu), `systemctl restart php8.2-fpm`. Jangan menyalin `disable_functions` ke `php.ini` CLI (cron memakainya).
7. **nginx**: salin `nginx.conf.example` ke `/etc/nginx/sites-available/bapas`, ganti `server_name`, aktifkan, `certbot --nginx`, `nginx -t && systemctl reload nginx`. Bila memakai Cloudflare: aktifkan blok `real_ip`; bila membatasi admin: aktifkan blok allowlist IP.
8. **Izin**: pemilik `www-data` untuk `logs/`, `storage/`, `uploads/` (755/700 sesuai kebutuhan); kode dimiliki pengguna deploy dan hanya dibaca oleh `www-data`; folder cadangan di luar webroot izin 700.
9. **Database kosong**: `DB_MIGRATE_USER=bapas_migrate DB_MIGRATE_PASS=... php scripts/setup_complete_db.php`. Catat sandi awal (tampil sekali), segera ganti dengan `php scripts/set_password.php email`.
10. **Akun**: login admin, aktifkan **2FA untuk Super Admin dan simpan kode pemulihan** di tempat aman; isi konten.
11. **Cron dan logrotate** (bagian 5). Jalankan `backup_db.php` dan `test_restore.php` sekali secara manual dan pastikan lulus.
12. **Cloudflare/DNS/DNSSEC** (bagian 1). Setelah DNS menyala: `curl -I` daftar di `dev-nginx/README.md` terhadap domain asli, `php scripts/prelaunch_audit.php`, securityheaders.com, dan OWASP ZAP terhadap staging.
13. **Server dibuka setelah checklist bagian 9 selesai.**

---

## 7. JALUR B: cPanel/shared hosting dengan Apache + `.htaccess`

> **BELUM diuji di server asli.** Perilaku `.htaccess`, `mod_headers`, dan `FilesMatch` bergantung pada konfigurasi hosting; periksa hasilnya dengan `curl -I`.

1. **PHP**: MultiPHP Manager pilih 8.2+, aktifkan ekstensi (`pdo_mysql`, `mbstring`, `curl`, `fileinfo`, `gd`, `openssl`). Terapkan direktif `php.ini.example` lewat *MultiPHP INI Editor* atau `.user.ini` (direktif `PHP_INI_SYSTEM` seperti `disable_functions`/`open_basedir` mungkin hanya bisa lewat panel hosting; minta ke penyedia bila perlu).
2. **Database**: *MySQL Databases* buat database dan **tiga user** terpisah; centang hak: app `SELECT, INSERT, UPDATE, DELETE`; migrate `+CREATE, ALTER, INDEX, REFERENCES`; backup `SELECT, LOCK TABLES, SHOW VIEW, TRIGGER` (padanan `docs/sql/create_db_users.sql`). Nama database/user berawalan akun cPanel; sesuaikan `.env`.
3. **Struktur folder**: unggah isi `backend/` dan `frontend/dist/` ke `public_html`. **Letakkan di luar `public_html`** (di home akun, izin 700): kunci aplikasi (`SECURITY_KEYS_FILE=/home/AKUN/bapas_private/security_keys.php`) dan `BACKUP_DIR=/home/AKUN/bapas_backups`. `.env` dilindungi `.htaccess` (dotfile ditolak) tetapi akan lebih aman di atas `public_html` bila hosting mengizinkan (aplikasi juga membaca `../.env`).
4. **`.htaccess`** di root sudah memblokir `config/`, `scripts/`, `storage/`, `logs/`, `backups/`, dotfile, `.sql/.log/.md/.env/...`, dan menjalankan SPA fallback + header keamanan. Pastikan `mod_rewrite`, `mod_headers`, `mod_deflate`, `mod_expires` aktif. `uploads/.htaccess` mencegah eksekusi PHP. Verifikasi dengan `curl -I` ke `/.env`, `/config/database.php`, `/scripts/migrate.php`, `/uploads/x.php` (harus 403/404).
5. **HTTPS**: AutoSSL, lalu "Force HTTPS Redirect". Cloudflare/real IP: bagian 1.
6. **Database kosong**: butuh akses CLI (SSH/Terminal cPanel): `DB_MIGRATE_USER=... DB_MIGRATE_PASS=... php scripts/setup_complete_db.php`. Tanpa CLI: jalankan setup di komputer lokal ke database sementara, ekspor, impor lewat phpMyAdmin, lalu ganti semua kata sandi dengan menu admin. (Skrip sengaja hanya CLI.)
7. **Admin**: aktifkan 2FA Super Admin, simpan kode pemulihan; ganti sandi bawaan.
8. **Cron Jobs** (bagian 5): `backup_db.php`, `purge_retention.php --apply`, `test_restore.php --drop-after`. Siapkan database `*_test` untuk uji restore (hosting sering melarang `CREATE DATABASE` dari skrip: buat lewat panel dan beri hak ke user migrate).
9. **Log akses**: kecualikan `/api/pengaduan.php` dari log (contoh di 8.4); tanya penyedia apakah log akses bisa diatur.
10. **Verifikasi**: `curl -I` daftar di `dev-nginx/README.md` (abaikan baris khusus nginx), `php scripts/prelaunch_audit.php`, securityheaders.com.

---

## 8. Referensi keamanan

### 8.1 CSP: satu respons, satu header
| Respons | Siapa yang mengirim CSP | Jalur Nginx | Jalur Apache/cPanel |
|---|---|---|---|
| Halaman publik (`index.html` hasil build) | Web server | `location = /index.html` di `nginx.conf.example` | `FilesMatch .html` di `.htaccess` |
| Halaman PHP (`/admin/*`, `/api/*`) | **PHP saja** (`config/security.php`, bernonce) | Tidak ada `add_header Content-Security-Policy` di tingkat server | Tidak ada CSP Apache untuk `.php` |
| `/uploads/*` | Web server (sandbox) | `location ^~ /uploads/` | `uploads/.htaccess` |

Jangan menambah CSP web server untuk respons PHP: dua CSP berlaku bersamaan (irisan keduanya) dan nonce bisa tertolak. Header keamanan lain (X-Frame-Options dst.) di Nginx dikirim web server, dan versi PHP disembunyikan dengan `fastcgi_hide_header` agar tidak dobel.

CSP panel admin sekarang `style-src 'self'` dan `font-src 'self'`: tanpa `unsafe-inline`, tanpa Google Fonts/CDN. Syaratnya aset hasil build ada di server:
- `backend/admin/assets/admin.css` dan `preview.css` (CSS Tailwind hasil build, **ikut di-commit/unggah**; server produksi tidak perlu Node).
- `backend/admin/assets/fonts/*.woff2` (Public Sans, IBM Plex Mono, Material Symbols; lisensi SIL OFL/Apache 2.0).
- Setelah mengubah kelas Tailwind di `backend/admin/*.php`, jalankan `npm run build:admin-css` lalu unggah ulang kedua berkas CSS (sumber ada di `admin-css/`). Jangan menaruh `<style>` atau atribut `style="..."` baru di halaman admin: akan diblokir CSP. Pakai kelas di `admin-css/admin.src.css`.

### 8.2 Pencegahan spam dan penyalahgunaan form

1. **Honeypot Anti-Spam:** Field tersembunyi `website_url` ditanam di form pengaduan. Bot spam otomatis yang mengisi field ini akan langsung ditolak/dinetralkan.
2. **Anti-Instant Submission:** Pengecekan durasi pengisian form (< 2 detik dianggap bot headless).
3. **Rate Limiting Ketat:** Maksimal 3 pengiriman per alamat per 10 menit dan 10 per hari kalender.
4. **Anonimitas:** Laporan tidak menyimpan alamat IP. Hitungan batas kirim disimpan terpisah (tabel `batas_kirim`) dengan rahasia acak harian di `storage/throttle/`; folder itu harus bisa ditulis dan **tidak perlu ikut dicadangkan**.
5. **Enkripsi Data (UU PDP):** Data identitas dan uraian disimpan terenkripsi AES-256-GCM.
6. **Jejak akses:** Setiap pembukaan halaman Pengaduan dicatat di Riwayat Perubahan.
7. **CAPTCHA (Cloudflare Turnstile), opsional:** buat widget di dashboard Cloudflare lalu isi `TURNSTILE_SITE_KEY` dan `TURNSTILE_SECRET_KEY` di `.env`. Bila keduanya terisi, formulir pengaduan dan kontak menampilkan widget dan server memverifikasi token ke Cloudflare (`config/turnstile.php`) sebelum batas kirim dan penyimpanan. Gagal verifikasi atau Cloudflare tidak terjangkau = kiriman ditolak (fail closed). IP pengunjung tidak dikirim ke Cloudflare. `TURNSTILE_ENABLED=false` mematikan sementara. CSP halaman publik sudah mengizinkan `challenges.cloudflare.com` di `script-src` dan `frame-src` (`nginx.conf.example`, `.htaccess`); bila CSP dikelola di tempat lain (CDN), tambahkan juga di sana.
8. **CORS:** API publik tidak mengirim header CORS sama sekali (hanya same-origin). Bila situs lain perlu memanggil API, isi `CORS_ALLOWED_ORIGINS=https://situs.go.id` (pisahkan koma; `*` ditolak). Hanya origin yang persis cocok yang mendapat `Access-Control-Allow-Origin`.
   - **Alur dev (Vite ke PHP):** browser hanya bicara ke `localhost:5173`; Vite meneruskan `/api`, `/uploads`, `/admin` ke PHP (`frontend/vite.config.js`), jadi semuanya same-origin dan **tidak perlu** CORS. Hanya bila frontend dibuka dari origin lain dan memanggil `:8000` langsung, isi `CORS_ALLOWED_ORIGINS=http://localhost:5173` di `.env` dev (hanya berlaku untuk endpoint baca dan `captcha.php`).
   - **Endpoint POST (`pengaduan.php`, `kontak_submit.php`) sengaja same-origin saja**: tidak memakai `applyCors()`, preflight `OPTIONS` dijawab 405 `Allow: POST`, dan `requireSameOriginJsonPost()` menolak Origin yang bukan host situs/`APP_URL`. Karena itu `CORS_ALLOWED_ORIGINS` tidak membuka formulir untuk situs lain.
9. **Metode HTTP:** endpoint baca hanya menerima GET/HEAD (405 + `Allow` untuk metode lain); pengaduan dan kontak hanya POST dengan `Content-Type: application/json` dan origin yang sama.

---

### 8.2b Pembatas laju dan sesi (hasil audit independen, Batch A)
- **Kunci pembatas per sumber:** IPv4 apa adanya, **IPv6 dipotong ke /64** di SEMUA pembatas (login, 2FA, kode pemulihan, kontak, pengaduan, captcha, kunci GET_LOCK). `failed_logins`/`login_attempts`/`pesan_kontak.ip_address` menyimpan kunci itu (untuk IPv6 berupa awalan /64), bukan alamat penuh.
- **Login (langkah sandi):** per (akun, sumber /64): kegagalan ke-3 menunda 3 detik, ke-4 menunda 10 detik, ke-5 mengunci 15 menit; per sumber 20 kegagalan/15 menit. **Tidak ada kunci keras per akun** (agar admin tidak bisa dikunci dari luar). Penguncian sumber dan serangan terhadap satu akun dari banyak sumber (10 kegagalan/15 menit) dicatat di Riwayat Perubahan (`login_lockout`, `login_account_under_attack`). Keterbatasan yang diterima: penyerang dengan banyak /64 berbeda atau botnet IPv4 tetap mendapat satu percobaan per sumber; kompensasinya langkah 2FA di bawah dan kebijakan sandi.
- **Langkah 2FA dan kode pemulihan:** batas **per akun**, tidak bergantung IP: 10 kegagalan 2FA/15 menit mengunci langkah ini; 5 kode salah pada satu sesi menghancurkan sesi "menunggu 2FA" (harus login ulang, tercatat `twofa_session_killed`). Langkah ini baru tercapai setelah sandi benar, jadi kunci keras di sini tidak bisa dipakai untuk mengunci admin dari luar.
- **Operasi 2FA** (aktifkan, nonaktifkan, buat ulang kode pemulihan) wajib verifikasi ulang **kata sandi** (dan kode TOTP untuk nonaktif/regenerasi). Rahasia TOTP yang belum dikonfirmasi terikat ke sesi dan akun, kedaluwarsa 10 menit.
- **Otorisasi:** satu sumber aturan `config/access.php`; API admin memakai `adminSessionCan()` (bukan sekadar "ada sesi"). Matriks: `docs/MATRIKS_AKSES.md`.
- **PATH_INFO:** ditolak di tiga lapis: nginx (`location ~* \.php/`), Apache (`AcceptPathInfo Off` + RewriteRule), dan PHP (`rejectPathInfo()`). Halaman yang sah untuk sesi menunggu 2FA menyatakannya dengan konstanta `ADMIN_ALLOW_PENDING_2FA`, bukan dari URL.
- **Cookie sesi:** di `APP_ENV=production` atribut **Secure selalu aktif** (kecuali server dev lokal); HttpOnly dan SameSite=Strict tetap. `SESSION_COOKIE_SECURE=true|false` menimpa (false hanya untuk uji lokal lewat HTTP, mis. `dev-nginx`). `X-Forwarded-Proto` (HSTS dan deteksi HTTPS) dan `CF-Connecting-IP` hanya dipercaya dari `TRUSTED_PROXIES`.
- **Tabel baru:** `rate_limit` (penghitung serba guna, kunci di-HMAC). Dibuat oleh `php scripts/migrate.php`; **jalankan migrasi sebelum memakai kode ini** (user aplikasi hanya DML).

### 8.3 Proteksi panel admin

1. **Robots.txt:** Endpoint `/admin/`, `/api/`, `/config/`, `/logs/`, `/backups/` diblokir dari indeks mesin pencari (Google, Bing).
2. **IP Whitelist (Opsional):** Jika kantor Bapas memiliki IP statis/VPN, masukkan di `.env` (contoh pembatasan di tingkat server juga tersedia, dikomentari, di `nginx.conf.example` dan `.htaccess`):
   ```ini
   ADMIN_ALLOWED_IPS=103.x.x.x,182.x.x.x
   ```
3. **Pencegahan Brute-Force:** Sumber (pasangan email + IP) dikunci 15 menit setelah 5x gagal; satu IP maksimal 20 kegagalan per 15 menit. Bila satu akun diserang dari banyak IP, tiap IP hanya mendapat satu kesempatan. Pemilik akun dari IP lain tidak ikut terkunci. Bila server berada di belakang proxy, **wajib** isi `TRUSTED_PROXIES`.
4. **Pesan Kontak:** dibaca di menu *Pesan Masuk* (Super Admin).
5. **Kata sandi bawaan ditolak** di luar server dev lokal. Ganti dengan `php scripts/set_password.php email@instansi.go.id`; `prelaunch_audit.php` memeriksanya.
6. **2FA** tersedia untuk semua peran (menu *Akun Saya*). Wajibkan minimal untuk Super Admin. Ponsel hilang: Super Admin lain memakai tombol *Reset 2FA* di Kelola Pengguna, atau `php scripts/set_password.php email --reset-2fa`.
   **Kode pemulihan 2FA:** saat 2FA diaktifkan dibuat 10 kode acak (12 karakter, `random_bytes`), hanya **hash**-nya disimpan (tabel `totp_recovery_codes`), tiap kode sekali pakai, teks polos tampil **sekali**. Login memakai kolom "kode pemulihan" di halaman verifikasi 2FA dan memakai limiter login yang sama. Membuat ulang kode (menu *Autentikasi 2FA*) butuh kata sandi dan kode TOTP, dan mencabut semua kode lama. Menonaktifkan atau mereset 2FA menghapus kodenya. Akun yang sudah punya 2FA sebelum fitur ini belum punya kode; mintalah mereka membuatnya lewat menu yang sama.
   **Hash sandi:** `PASSWORD_DEFAULT` (bcrypt di PHP 8.2). Hash lama diperbarui otomatis saat login berhasil bila algoritma/cost berubah (`password_needs_rehash`; sesi lain pengguna itu terputus karena sidik jari sesi mengikuti hash). argon2id hanya dipakai bila `PASSWORD_ARGON2ID` tersedia **dan** `PASSWORD_ALGO=argon2id` diisi; hash argon2id tidak bisa diverifikasi di host tanpa dukungan argon2, jadi jangan aktifkan bila mungkin pindah hosting.
7. **Log aktivitas dan retensi:** `audit_log` (Riwayat Perubahan) mencatat login berhasil (`login_success`, dengan IP dan cara: sandi/2FA/kode pemulihan), pemakaian dan pembuatan/regenerasi kode pemulihan, reset 2FA, pembukaan data pengaduan, dan unduhan dokumen oleh admin (`unduh_admin`; unduhan publik tidak dicatat). Login gagal ada di `failed_logins` (IP, waktu, nama yang diketik dipotong 64 karakter tanpa karakter kontrol, alasan). Tidak pernah dicatat: sandi, kode 2FA, kode pemulihan, token sesi. Catatan: nama yang diketik di kolom email bisa saja sebenarnya sandi yang salah ketik; itu sebabnya dipotong dan masa simpannya singkat. **Retensi** (jalankan `php scripts/purge_retention.php --apply` harian lewat cron): login gagal 90 hari (`FAILED_LOGIN_RETENTION_DAYS`), riwayat audit 730 hari (`AUDIT_RETENTION_DAYS`, `0` = tanpa batas). Tanpa `--apply` skrip hanya melaporkan jumlah baris.
8. **Cloudflare:** isi `TRUSTED_PROXIES` dan `TRUST_CF_CONNECTING_IP=true`. Untuk proxy lain biarkan `TRUST_CF_CONNECTING_IP` kosong.

---

### 8.4 Versi server dan log akses

- Apache: atur `ServerTokens Prod` pada konfigurasi utama. PHP: `expose_php = Off` di `php.ini`. Keduanya tidak bisa diatur dari `.htaccess`.
- Agar alamat IP pelapor tidak tercatat, kecualikan formulir pengaduan dari log akses. Contoh Apache (konfigurasi utama/VirtualHost):
  ```apache
  SetEnvIf Request_URI "^/api/pengaduan\.php" tanpa_log
  CustomLog ${APACHE_LOG_DIR}/access.log combined env=!tanpa_log
  ```
  Contoh Nginx sudah ada di `nginx.conf.example`. Periksa juga log di CDN, load balancer, dan panel hosting.

### 8.5 Audit pra-peluncuran

Sebelum situs dipublikasikan ke publik, jalankan audit otomatis:
```bash
php scripts/prelaunch_audit.php
```

---

## 9. Checklist go-live

Centang setelah dikerjakan dan **diverifikasi di server asli**.

**Rahasia dan akun**
- [ ] `.env` izin 600, tidak ada di webroot/Git; `APP_ENV=production`, `APP_URL` benar
- [ ] Kunci aplikasi dicadangkan **terpisah** dari cadangan database (dan dari server)
- [ ] Kunci di luar webroot (`SECURITY_KEYS_FILE`) dan `config/security_keys.php` lama diamankan/dihapus
- [ ] Tiga user MySQL dengan hak minimum; web tidak berjalan sebagai root; kata sandi unik dan acak
- [ ] Sandi akun awal diganti; tidak ada sandi bawaan
- [ ] 2FA aktif untuk semua Super Admin; kode pemulihan tersimpan aman
- [ ] `ADMIN_ALLOWED_IPS` atau allowlist server diisi (bila kantor punya IP tetap)

**Server dan jaringan**
- [ ] HTTPS valid, redirect HTTP→HTTPS, HSTS terkirim (`curl -I https://...`)
- [ ] DNSSEC aktif (`dig +dnssec`)
- [ ] Cloudflare: proxy, Full (Strict), WAF Managed Ruleset, origin hanya menerima IP Cloudflare
- [ ] IP asli pengunjung terbaca (`TRUSTED_PROXIES`, `TRUST_CF_CONNECTING_IP`, `real_ip`/`mod_remoteip`); uji batas kirim tidak dipakai bersama
- [ ] MySQL hanya `127.0.0.1`/jaringan privat; port 3306 tidak terbuka dari luar (`nmap` dari luar)
- [ ] Firewall: hanya 22 (terbatas), 80, 443
- [ ] `php.ini` produksi aktif (`display_errors=Off`, `expose_php=Off`, cookie `Secure`/`HttpOnly`/`SameSite`, `open_basedir`)
- [ ] `curl -I`: `/.env`, `/config/`, `/scripts/migrate.php`, `/backups/`, `/uploads/x.php`, `/php.ini.example` semuanya 403/404
- [ ] Satu `Content-Security-Policy` per respons; `/admin/login.php` bernonce; tidak ada pelanggaran CSP di konsol browser
- [ ] `ServerTokens Prod` / `server_tokens off`; formulir pengaduan dikecualikan dari log akses

**Data dan operasional**
- [ ] `backup_db.php` berhasil dan berkas berizin 600 di folder di luar webroot (`ls -l`)
- [ ] `test_restore.php --drop-after` lulus; cron mingguan terpasang dan notifikasinya diterima
- [ ] Cron harian: `backup_db.php`, `purge_retention.php --apply`; logrotate terpasang
- [ ] Angka retensi pesan kontak dan cadangan diputuskan instansi dan diisi di `.env` (`docs/KEBIJAKAN_RETENSI_DATA.md`)
- [ ] Turnstile (bila dipakai): kunci produksi (bukan kunci uji), `TURNSTILE_HOSTNAMES` benar, widget tampil dan kirim berhasil di browser
- [ ] `php scripts/prelaunch_audit.php` bersih; securityheaders.com; OWASP ZAP terhadap staging tanpa temuan tinggi
- [ ] Cadangan lama dan berkas `.sql` tidak terunggah ke server publik

**Setelah go-live**
- [ ] Jadwal rotasi rahasia (bagian 2) masuk kalender
- [ ] Pembaruan PHP/OS/nginx dipantau; `npm audit` dijalankan sebelum tiap build
