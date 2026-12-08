# Retensi Data Pribadi (usulan untuk dikonfirmasi instansi)

> **Status: USULAN.** Angka di kolom "Usulan" belum diputuskan. Yang sudah ditetapkan di kode hanya kolom "Berlaku sekarang". Mohon instansi (Bapas / Biro Hukum / Pejabat Pengelola Data Pribadi) memutuskan angka final berdasarkan UU PDP dan jadwal retensi arsip, lalu isi `.env` (lihat bagian Cara menerapkan).

## Data apa yang disimpan

| Data | Tempat | Isi pribadi | Dilindungi | Berlaku sekarang | Usulan (belum final) |
|---|---|---|---|---|---|
| Laporan pengaduan | tabel `pengaduan` | nama, NIK/identitas, kontak, uraian (jika tidak anonim); uraian bisa memuat data pihak ketiga | Enkripsi AES-256-GCM per kolom (kunci aplikasi); tidak menyimpan IP (jejak IP lama dihapus oleh `migrate.php`) | `retention_until` = 1 tahun sejak dibuat; `purge_retention.php --apply` menghapus yang lewat masa DAN berstatus selesai/ditolak. Laporan yang belum ditutup tidak dihapus | Pertahankan 1 tahun setelah laporan ditutup (bukan sejak dibuat), kecuali ada kewajiban arsip yang lebih panjang; konfirmasi apakah laporan perlu diarsip permanen tanpa identitas |
| Pesan formulir kontak | tabel `pesan_kontak` | nama, email, telepon, isi pesan, **IP** | Tidak dienkripsi (teks biasa), akses hanya Super Admin | **Tidak ada penghapusan otomatis** (disimpan tanpa batas) | Hapus 12 bulan setelah dibuat; kosongkan IP setelah 30 hari (IP hanya perlu selama jendela batas kirim 1 jam). Diaktifkan lewat `KONTAK_RETENTION_DAYS` dan `KONTAK_IP_CLEAR_DAYS` (bawaan 0 = nonaktif). Pertimbangkan mengenkripsi kolom ini seperti pengaduan |
| Hitungan batas kirim | tabel `batas_kirim` (+ rahasia harian di `storage/throttle/`) | kunci hash berotasi harian, tidak bisa dikaitkan ke pelapor | HMAC dengan rahasia acak harian | Dibersihkan oleh `purge_retention.php` | Tidak perlu diubah |
| Login gagal | tabel `failed_logins`, `login_attempts` | IP, waktu, user agent, nama yang diketik (maks. 64 karakter; bisa berupa sandi yang salah ketik) | Akses hanya server/DB | `FAILED_LOGIN_RETENTION_DAYS` = 90 hari (dihapus oleh `purge_retention.php --apply`) | 90 hari (angka siap dipakai; konfirmasi) |
| Riwayat audit | tabel `audit_log` | siapa mengubah apa; login berhasil (IP), pemakaian kode pemulihan, unduhan admin, pembukaan data pengaduan | Akses Super Admin (Riwayat Perubahan) | `AUDIT_RETENTION_DAYS` = 730 hari (2 tahun) | 2 tahun; atau lebih lama bila ada kebutuhan audit/hukum |
| Akun staf | tabel `users`, `totp_recovery_codes` | nama, email, hash sandi, rahasia 2FA terenkripsi, hash kode pemulihan, `last_login` | Hash sandi, enkripsi 2FA | Selama akun ada; kode pemulihan terhapus saat 2FA dimatikan | Nonaktifkan lalu hapus akun staf yang pindah tugas dalam 30 hari |
| Log aplikasi | `logs/security_alerts.log`, `logs/php_errors.log` | IP dan user agent untuk kejadian keamanan (kecuali kejadian pengaduan: anonim) | Di luar akses web | **Tidak diputar otomatis** | Putar dengan logrotate (mingguan, simpan 8 minggu); contoh di `PRODUCTION_HARDENING.md` |
| Log akses web server | nginx/Apache `access.log` | IP, URL, user agent semua pengunjung | Server | Mengikuti konfigurasi server; formulir pengaduan dikecualikan dari log (contoh di dokumentasi) | Simpan 30 hari |
| Cadangan database | `BACKUP_DIR` (`*.sql.enc` + manifest) | **seluruh data di atas**, terenkripsi | AES-256-GCM, izin 600; kunci aplikasi disimpan terpisah | Harian 14, mingguan 8, bulanan 6 (`BACKUP_KEEP_*`) | Lihat catatan di bawah |
| Berkas unggahan | `uploads/` | foto pejabat/berita, dokumen publik (bukan data pribadi pelapor) | Metadata (GPS) dibuang saat unggah | Selama dipublikasikan | Tinjau berkala |

### Catatan penting: cadangan menyimpan data lebih lama daripada purge

Menghapus laporan dengan `purge_retention.php` **tidak** menghapusnya dari cadangan yang sudah dibuat. Dengan rotasi bawaan, data yang sudah dihapus masih bisa ada di cadangan hingga sekitar 6 bulan (bulanan). Instansi perlu memutuskan:
1. apakah masa simpan cadangan boleh melebihi masa retensi data (dan dicatat sebagai pengecualian yang sah), atau
2. cadangan dipendekkan (mis. harian 14, mingguan 4, tanpa bulanan) agar selaras dengan retensi, atau
3. saat ada permintaan penghapusan oleh subjek data, cadangan yang memuatnya ikut dipercepat rotasinya.

Memulihkan cadangan lama akan **menghidupkan kembali** data yang sudah dihapus; setelah restore, jalankan lagi `purge_retention.php --apply`.

## Cara menerapkan (purge)

```bash
# Periksa dulu (tidak mengubah apa pun):
php scripts/purge_retention.php
# Terapkan; jadwalkan harian lewat cron (lihat PRODUCTION_HARDENING.md):
php scripts/purge_retention.php --apply
```

Yang ditangani skrip itu: batas kirim kedaluwarsa, login gagal dan penghitung login lewat `FAILED_LOGIN_RETENTION_DAYS`, riwayat audit lewat `AUDIT_RETENTION_DAYS` (0 = simpan tanpa batas), pesan kontak lewat `KONTAK_RETENTION_DAYS` dan `KONTAK_IP_CLEAR_DAYS` (0 = nonaktif), dan pengaduan yang lewat `retention_until` serta selesai/ditolak. Yang **tidak** ditangani: log aplikasi dan log web server (gunakan logrotate), cadangan (rotasi `backup_db.php`), serta sesi PHP di server.

## Pertanyaan yang perlu dijawab instansi

1. Berapa lama laporan pengaduan harus disimpan, dihitung sejak dibuat atau sejak ditutup? Perlukah arsip anonim jangka panjang?
2. Berapa lama pesan kontak (dan IP-nya) boleh disimpan? Apakah kolomnya perlu dienkripsi?
3. Apakah cadangan boleh menyimpan data yang sudah lewat masa retensi, dan berapa lama?
4. Siapa Pejabat Pengelola Data Pribadi, dan bagaimana prosedur permintaan akses/penghapusan oleh subjek data?
5. Apakah ada kewajiban hukum menyimpan log akses/audit lebih dari 2 tahun?
