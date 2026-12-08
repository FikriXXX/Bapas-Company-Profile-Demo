# Uji lokal nginx + php-fpm + mysql

Untuk menguji `backend/nginx.conf.example`, `backend/php.ini.example`, dan header keamanan sebelum go-live. Berkas produksi **tidak diubah**: `prepare.mjs` hanya membaca lalu menurunkan konfigurasi ke folder ini. Hanya untuk uji lokal (port terikat ke `127.0.0.1`, tanpa HTTPS), jangan dipasang di internet.

## Menjalankan

```bash
npm run build                                   # frontend/dist
node dev-nginx/prepare.mjs                      # tambah --clean untuk menyalin ulang dari nol
docker compose -f dev-nginx/docker-compose.yml up -d --build
docker compose -f dev-nginx/docker-compose.yml exec php php scripts/setup_complete_db.php
```

Catatan:
- Sandi akun awal ditampilkan **sekali** oleh `setup_complete_db.php`. Catat saat itu.
- Situs: http://localhost:8080 , admin: http://localhost:8080/admin/login.php
- Setelah mengubah kode atau konfigurasi, jalankan `prepare.mjs` lagi (webroot di `www/` adalah salinan). `--clean` juga menghapus unggahan uji.
- Rahasia (kata sandi MySQL, kunci enkripsi) dibuat acak di `dev-nginx/.env` dan `dev-nginx/www/.env`; keduanya di-`.gitignore`. Aplikasi berjalan dengan `APP_ENV=production`.
- Berhenti dan hapus data: `docker compose -f dev-nginx/docker-compose.yml down -v`
- Bila `setup_complete_db.php` gagal karena hak akses, pakai akun root container: `docker compose ... exec mysql mysql -uroot -p` (kata sandi ada di `dev-nginx/.env`).
- Pada Linux, folder `www/uploads`, `www/logs`, `www/storage` harus bisa ditulis user `www-data` (`chmod -R 777` untuk uji lokal).
- HSTS dan flag `Secure` cookie hanya bermakna di HTTPS; di sini yang dicek adalah keberadaan header.

## Pemeriksaan `curl -I`

Nilai di kolom "Harapan" adalah yang harus muncul. Setiap respons PHP harus membawa **tepat satu** `Content-Security-Policy` dan satu `X-Frame-Options`.

| Perintah | Harapan |
|---|---|
| `curl -I http://localhost:8080/admin/login.php` | 200; satu CSP bernonce (`script-src 'self' 'nonce-...'`, `style-src 'self'`); satu `X-Frame-Options: DENY`; tanpa `X-Powered-By` |
| `curl -I http://localhost:8080/` | 200; CSP halaman publik (`script-src 'self'`) dari `location = /index.html` |
| `curl -I http://localhost:8080/profil` | 200 (fallback SPA ke index.html), CSP yang sama |
| `curl -I http://localhost:8080/api/settings.php` | 200, `Content-Type: application/json`, tanpa header ganda |
| `curl -I http://localhost:8080/uploads/` | 404 (tanpa daftar folder) |
| `curl -I http://localhost:8080/uploads/profil/<berkas>.jpg` | 200 bila berkas ada; `Content-Security-Policy: default-src 'none'; ... sandbox`; `X-Content-Type-Options: nosniff` |
| `curl -I http://localhost:8080/uploads/x.php` | 404 (PHP tidak dieksekusi di uploads) |
| `curl -I http://localhost:8080/config/database.php` | 404 |
| `curl -I http://localhost:8080/config/` | 404 |
| `curl -I http://localhost:8080/scripts/migrate.php` | 404 |
| `curl -I http://localhost:8080/.env` | 404 |
| `curl -I http://localhost:8080/php.ini.example` | 404 |
| `curl -I http://localhost:8080/admin/includes/auth.php` | 404 |
| `curl -I http://localhost:8080/admin/assets/admin.css` | 200, `Content-Type: text/css`, `Cache-Control` ada |
| `curl -I http://localhost:8080/admin/assets/fonts/material-symbols-outlined.woff2` | 200, `Content-Type: font/woff2` |

Hitung header ganda (harus `1`):

```bash
curl -sI http://localhost:8080/admin/login.php | grep -ci '^content-security-policy'
curl -sI http://localhost:8080/admin/login.php | grep -ci '^x-frame-options'
curl -sI http://localhost:8080/api/settings.php | grep -ci '^x-content-type-options'
```

Uji rate limit login dan kontak dari luar (opsional):

```bash
for i in $(seq 1 6); do curl -s -o /dev/null -w "%{http_code}\n" -X POST http://localhost:8080/api/kontak_submit.php -d 'nama=x&email=x@x.id&pesan=uji'; done
```
