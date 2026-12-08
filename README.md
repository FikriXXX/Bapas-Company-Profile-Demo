
```text
├── frontend/                 # Seluruh kode antarmuka publik (React + Vite)
│   ├── src/                  # Komponen, Halaman, Design System
│   ├── public/               # Gambar, Video Drone WebP, Aset Statis
│   ├── dist/                 # Hasil build produksi
│   ├── index.html            # Entry point HTML & SEO metadata
│   ├── vite.config.js        # Konfigurasi Vite & API Proxy
│   └── package.json          # Dependencies React
│
├── backend/                  # Seluruh logika server, API & Panel Admin (PHP)
│   ├── admin/                # Dashboard Admin CMS
│   ├── api/                  # REST API Endpoints (/api/berita.php, dll)
│   ├── config/               # Koneksi, keamanan, skema database
│   ├── scripts/              # Skrip migrasi, generator key, dan backup DB
│   ├── uploads/              # Media upload terproteksi anti-webshell
│   ├── backups/              # Arsip backup basis data SQL
│   ├── logs/                 # Log error & audit insiden keamanan
│   ├── .htaccess             # Apache hardening & compression
│   └── nginx.conf.example    # Nginx configuration template
│
├── scripts/                  # Runner helper
│   └── serve-backend.js      # Otomatis menjalankan server PHP dari folder backend/
│
└── package.json              # Root script runner
```

---

## 🗄️ Menyiapkan Database

Jalankan MySQL, salin `.env.example` menjadi `.env`, lalu dari folder `backend/`:

```bash
# Hanya bila belum ada kunci enkripsi (skrip menolak menimpa kunci lama)
php scripts/generate_keys.php

# Instalasi baru. Kata sandi akun awal dibuat acak dan ditampilkan SEKALI.
php scripts/setup_complete_db.php
# Tambahkan --with-sample-data untuk pejabat & berita contoh (pengembangan saja)

# Database yang sudah ada: cadangkan, lalu perbarui skema tanpa menghapus data
php scripts/backup_db.php
php scripts/migrate.php

# Ganti kata sandi akun (sandi bawaan ditolak di luar server dev lokal)
php scripts/set_password.php email@instansi.go.id
```

Cadangan database terenkripsi tersimpan di `backups/db/`. Untuk memulihkan:
`php scripts/decrypt_backup.php <berkas.sql.enc>`.

---

## 🚀 Cara Menjalankan Project

Dari folder utama:
```bash
# Menjalankan Frontend & Backend sekaligus
npm run dev

# Menjalankan Frontend saja (Port 5173)
npm run dev:frontend

# Menjalankan Backend saja (Port 8000)
npm run dev:backend

# Build produksi frontend
npm run build
```

---

## 🌐 Alamat Akses (URLs)

* **Website Publik:** [http://localhost:5173](http://localhost:5173)
* **Panel Admin:** [http://localhost:8000/admin](http://localhost:8000/admin) (atau [http://localhost:5173/admin](http://localhost:5173/admin) via proxy)
* **Login Admin:** [http://localhost:8000/admin/login.php](http://localhost:8000/admin/login.php)