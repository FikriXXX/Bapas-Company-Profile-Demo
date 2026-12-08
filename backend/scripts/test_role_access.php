<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/test_role_access.php - Memeriksa aturan wewenang role. Tidak menyimpan apa pun.
// Syarat: tabel roles sudah ada (buka Kelola Pengguna sekali atau jalankan migrate.php).

require_once __DIR__ . '/../admin/includes/auth.php';

function check(bool $ok, string $label): void {
    if (!$ok) { getDB()->rollBack(); fwrite(STDERR, "GAGAL: $label\n"); exit(1); }
    echo "ok  $label\n";
}

$db = getDB();
$db->beginTransaction(); // selalu dibatalkan di akhir
$db->prepare("INSERT INTO roles (kode, nama, wewenang) VALUES ('role_uji', ?, 'berita,profil,users')")
   ->execute(['Uji ' . bin2hex(random_bytes(4))]);

$_SESSION['admin_user_id'] = 1;
$sebagai = static function (string $role): array {
    $_SESSION['admin_user_role'] = $role;
    return array_values(array_filter(array_keys(MODUL_AKSES), 'canAccess'));
};

check($sebagai('role_uji') === ['profil', 'berita'], 'role buatan hanya membuka menu yang dicentang');
check(!canAccess('users') && !hasRole('super_admin'), 'role buatan tidak bisa mendapat menu khusus Super Admin');
check($sebagai('super_admin') === array_keys(MODUL_AKSES), 'super admin membuka semua menu');
check($sebagai('admin_berita') === ['berita'], 'peran bawaan tidak berubah');
check($sebagai('admin_konten') === ['beranda', 'profil', 'layanan', 'informasi_publik', 'kontak'], 'admin konten tidak berubah');
check($sebagai('role_hilang') === [], 'role yang tidak ada tidak membuka apa pun');
$_SESSION['admin_2fa_pending'] = true;
check($sebagai('role_uji') === [], '2FA tertunda: tidak ada akses');

$db->rollBack();
echo "Semua pemeriksaan lulus.\n";
