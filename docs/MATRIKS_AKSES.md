# Matriks Akses (role x halaman/endpoint)

Dijaga oleh `scripts/test_access_matrix.php` (76 pemeriksaan) dan aturannya satu tempat: `backend/config/access.php`. **Deny by default**: modul yang tidak terdaftar di `MODUL_AKSES`, dan peran yang tidak disebut, selalu ditolak.

Peran: **S** Super Admin, **K** Admin Konten, **B** Admin Berita, **P** Admin Pejabat, **C** role buatan (contoh: hanya modul Layanan), **H** peran yang tidak ada di tabel `roles`, **anon** belum login, **2FA?** sudah memasukkan sandi tetapi belum 2FA.
Sel: ✔ = 200, ✘ = 403 (halaman) atau 404 (API, sama seperti pengunjung biasa).

## Halaman admin

| Halaman | Modul | S | K | B | P | C | H | anon | 2FA? |
|---|---|---|---|---|---|---|---|---|---|
| `index.php` (dasbor; widget per modul memakai `canAccess`) | semua yang login | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | login | verifikasi |
| `akun.php`, `setup_2fa.php` (kelola akun sendiri) | semua yang login | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | login | verifikasi |
| `beranda.php`, `profil.php`, `kontak.php` | beranda/profil/kontak | ✔ | ✔ | ✘ | ✘ | ✘ | ✘ | login | verifikasi |
| `layanan.php` | layanan | ✔ | ✔ | ✘ | ✘ | ✔ | ✘ | login | verifikasi |
| `informasi_publik.php`, `informasi-publik.php` | informasi_publik | ✔ | ✔ | ✘ | ✘ | ✘ | ✘ | login | verifikasi |
| `berita.php`, `berita_form.php`, `berita_preview.php` | berita | ✔ | ✘ | ✔ | ✘ | ✘ | ✘ | login | verifikasi |
| `pejabat.php` | pejabat | ✔ | ✘ | ✘ | ✔ | ✘ | ✘ | login | verifikasi |
| `pengaduan.php`, `pesan.php`, `riwayat.php`, `users.php` | khusus Super Admin | ✔ | ✘ | ✘ | ✘ | ✘ | ✘ | login | verifikasi |
| `verify_2fa.php`, `logout.php` | halaman yang sah untuk sesi menunggu 2FA (konstanta `ADMIN_ALLOW_PENDING_2FA`) | | | | | | | | ✔ |

## API yang memberi data admin (sebelumnya hanya mengecek "ada sesi admin")

| Endpoint | Syarat | S | K | B | P | C | H | anon / 2FA? |
|---|---|---|---|---|---|---|---|---|
| `GET /api/berita.php?preview=1` (draf berita) | modul `berita` | ✔ | ✘ | ✔ | ✘ | ✘ | ✘ | ✘ |
| `GET /api/unduh_dokumen.php?id=` untuk dokumen **draf** | modul `informasi_publik` | ✔ | ✔ | ✘ | ✘ | ✘ | ✘ | ✘ |
| `GET /api/unduh_dokumen.php?id=` untuk dokumen **terbit** | publik | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |

Endpoint lain di `api/` (berita terbit, layanan, pejabat, settings, konten, informasi publik, captcha, kontak, pengaduan) tidak membaca sesi admin sama sekali.

## Hasil pemeriksaan endpoint "hanya cek sesi"

- Tersisa **dua** pemanggil `isActiveAdminSession()` yang memberi data admin: keduanya sudah diganti `adminSessionCan($db, <modul>)`. Fungsi lama tetap ada hanya sebagai bukti "ada sesi" dan diberi catatan agar tidak dipakai untuk data admin.
- Halaman yang hanya memakai `requireLogin()` (tanpa modul): `index.php`, `akun.php`, `setup_2fa.php`. Ketiganya memang untuk semua peran yang login penuh (data diri atau dasbor yang sudah disaring per modul).
