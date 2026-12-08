<?php
// config/access.php - Wewenang per modul. Dipakai halaman admin DAN endpoint API yang
// memberi data admin, supaya aturannya satu dan "deny by default": hanya modul yang
// terdaftar di MODUL_AKSES, dan hanya peran yang disebut, yang diizinkan.
require_once __DIR__ . '/database.php';

// Menu yang boleh diberikan ke role buatan: kunci => [label, peran bawaan pemilik menu].
// Pengaduan, pesan masuk, riwayat, dan kelola pengguna sengaja tidak ada: khusus Super Admin.
const MODUL_AKSES = [
    'beranda' => ['Halaman Beranda', 'admin_konten'],
    'profil' => ['Halaman Profil', 'admin_konten'],
    'layanan' => ['Daftar Layanan', 'admin_konten'],
    'informasi_publik' => ['Informasi Publik (PPID)', 'admin_konten'],
    'kontak' => ['Kontak & Info Situs', 'admin_konten'],
    'berita' => ['Kelola Berita', 'admin_berita'],
    'pejabat' => ['Kelola Pimpinan', 'admin_pejabat'],
];

/** Role buatan, berindeks kode. Kosong bila tabelnya belum dibuat. */
function customRoles(): array {
    static $roles = null;
    if ($roles !== null) return $roles;
    $roles = [];
    try {
        foreach (getDB()->query('SELECT id, kode, nama, wewenang FROM roles ORDER BY nama') as $r) {
            $r['wewenang'] = explode(',', $r['wewenang']);
            $roles[$r['kode']] = $r;
        }
    } catch (PDOException $e) {
        // Gagal membaca berarti tidak ada wewenang tambahan (akses ditolak)
    }
    return $roles;
}

/** Apakah peran ini boleh memakai modul. Modul tak dikenal selalu ditolak. */
function roleCanAccess(string $role, string $modul): bool {
    if (!isset(MODUL_AKSES[$modul])) return false;
    if ($role === 'super_admin' || $role === MODUL_AKSES[$modul][1]) return true;
    return in_array($modul, customRoles()[$role]['wewenang'] ?? [], true);
}

/**
 * Untuk endpoint API yang memberi data admin: sesi admin penuh (2FA selesai, tidak kedaluwarsa)
 * DAN peran berhak atas modul. isActiveAdminSession() saja TIDAK cukup.
 */
function adminSessionCan(PDO $db, string $modul): bool {
    $u = activeAdminUser($db);
    return $u !== null && roleCanAccess((string)$u['role'], $modul);
}
