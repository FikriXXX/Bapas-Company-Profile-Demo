<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/test_access_matrix.php - Matriks role x halaman/endpoint (audit T4). Deny by default.
// Lihat docs/MATRIKS_AKSES.md. MENULIS ke database: hanya DB_NAME berakhiran _test.
//   DB_NAME=bapas_test SESSION_COOKIE_SECURE=false php -S 127.0.0.1:8013 ../scripts/php-router.php   (dari folder backend)
//   DB_NAME=bapas_test php scripts/test_access_matrix.php http://127.0.0.1:8013
require_once __DIR__ . '/test_helpers.php';
require_once __DIR__ . '/../config/access.php';

$db = requireTestDb();
$base = rtrim($argv[1] ?? '', '/');
if ($base === '') { fwrite(STDERR, "Pemakaian: lihat komentar di atas berkas.\n"); exit(2); }
$PW = 'Uji-Sandi-Panjang-123!';
echo "Database uji: " . dbConfig()['name'] . "\n";

// ---- data uji
$db->exec("DELETE FROM users WHERE email LIKE '%@mx.local'");
$db->exec("DELETE FROM roles WHERE kode = 'uji_layanan'");
$db->exec("DELETE FROM berita WHERE slug = 'draf-uji-matriks'");
$db->exec("DELETE FROM informasi_publik WHERE judul IN ('DOK DRAF MATRIKS', 'DOK TERBIT MATRIKS')");
ensureRoleSchema($db);
$db->prepare("INSERT INTO roles (kode, nama, wewenang) VALUES ('uji_layanan', 'Uji Layanan', 'layanan')")->execute();
$roles = ['S' => 'super_admin', 'K' => 'admin_konten', 'B' => 'admin_berita', 'P' => 'admin_pejabat', 'C' => 'uji_layanan', 'H' => 'hantu'];
$ids = [];
foreach ($roles as $k => $role) $ids[$k] = seedUser($db, strtolower($k) . '@mx.local', $role);
$secretX = TOTP::generateSecret(32);
$ids['X'] = seedUser($db, 'x@mx.local', 'super_admin', $secretX); // 2FA aktif: sesi menunggu 2FA

$db->prepare("INSERT INTO berita (judul, slug, kategori, tanggal, excerpt, konten, status) VALUES ('DRAF UJI MATRIKS', 'draf-uji-matriks', 'Kegiatan', CURRENT_DATE(), 'ringkasan', 'isi draf rahasia', 'draft')")->execute();
$draftNews = (int)$db->lastInsertId();
$db->prepare("INSERT INTO informasi_publik (judul, file_path, file_name_original, file_type, file_size, status) VALUES ('DOK DRAF MATRIKS', '/uploads/logo.png', 'draf.png', 'pdf', 1, 'draft')")->execute();
$draftDoc = (int)$db->lastInsertId();
$db->prepare("INSERT INTO informasi_publik (judul, file_path, file_name_original, file_type, file_size, status) VALUES ('DOK TERBIT MATRIKS', '/uploads/logo.png', 'terbit.png', 'pdf', 1, 'published')")->execute();
$pubDoc = (int)$db->lastInsertId();

// ---- peramban per role
$br = [];
foreach ($roles as $k => $_) { $br[$k] = new Browser($base); $r = $br[$k]->login(strtolower($k) . '@mx.local', $PW); if (!str_contains($r['loc'], 'index.php')) { echo "login $k gagal: {$r['loc']}\n"; exit(1); } }
$br['anon'] = new Browser($base);
$br['X'] = new Browser($base); $br['X']->login('x@mx.local', $PW); // berhenti di langkah 2FA

// ---- halaman admin: modul => peran yang berhak. '*' = semua yang sudah login penuh.
$ALL = array_keys($roles);
$pages = [
    '/admin/index.php' => $ALL, '/admin/akun.php' => $ALL, '/admin/setup_2fa.php' => $ALL,
    '/admin/beranda.php' => ['K', 'S'], '/admin/profil.php' => ['K', 'S'], '/admin/layanan.php' => ['K', 'S', 'C'],
    '/admin/informasi_publik.php' => ['K', 'S'], '/admin/informasi-publik.php' => ['K', 'S'], '/admin/kontak.php' => ['K', 'S'],
    '/admin/berita.php' => ['B', 'S'], '/admin/berita_form.php' => ['B', 'S'], "/admin/berita_preview.php?id=$draftNews" => ['B', 'S'],
    '/admin/pejabat.php' => ['P', 'S'],
    '/admin/pengaduan.php' => ['S'], '/admin/pesan.php' => ['S'], '/admin/riwayat.php' => ['S'], '/admin/users.php' => ['S'],
];
echo "\n1. Halaman admin: role x halaman (200 = berhak, 403 = ditolak)\n";
$matrix = [];
foreach ($pages as $path => $allowed) {
    $row = [];
    foreach ($roles as $k => $_) {
        $code = $br[$k]->req('GET', $path)['code'];
        $expect = in_array($k, $allowed, true) ? 200 : 403;
        $row[$k] = $code;
        if ($code !== $expect) check("$path sebagai $k: harus $expect", false, "dapat $code");
    }
    $matrix[$path] = $row;
    $bad = array_filter($row, fn($c, $k) => $c !== (in_array($k, $allowed, true) ? 200 : 403), ARRAY_FILTER_USE_BOTH);
    check("$path: " . implode(' ', array_map(fn($k) => $k . '=' . $row[$k], array_keys($roles))), !$bad);
    check("$path: anonim diarahkan ke login", str_contains($br['anon']->req('GET', $path)['loc'], 'login.php'));
    check("$path: sesi menunggu 2FA diarahkan ke verifikasi", str_contains($br['X']->req('GET', $path)['loc'], 'verify_2fa'));
}

echo "\n2. Aksi tulis tanpa wewenang ditolak sebelum menyentuh data\n";
$before = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
$r = $br['K']->req('POST', '/admin/users.php', ['action' => 'create', 'nama' => 'Penyusup', 'email' => 'penyusup@mx.local', 'role' => 'super_admin', 'password' => 'Penyusup-Sandi-12345!', 'csrf_token' => $br['K']->csrf('/admin/index.php')]);
check('Admin Konten tidak bisa membuat pengguna (403, tidak ada baris baru)', $r['code'] === 403 && (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn() === $before);
$r = $br['P']->req('POST', '/admin/layanan.php', ['action' => 'delete', 'id' => '1', 'csrf_token' => $br['P']->csrf('/admin/index.php')]);
check('Admin Pejabat tidak bisa menghapus layanan (403)', $r['code'] === 403);
$r = $br['B']->req('POST', '/admin/riwayat.php', ['action' => 'rollback', 'audit_id' => '1', 'csrf_token' => $br['B']->csrf('/admin/index.php')]);
check('Admin Berita tidak bisa rollback riwayat (403)', $r['code'] === 403);

echo "\n3. API admin: sesi admin SAJA tidak cukup (audit T4)\n";
$apiNews = "/api/berita.php?preview=1&id=$draftNews";
$apiDoc = "/api/unduh_dokumen.php?id=$draftDoc";
foreach ($roles as $k => $_) {
    $okNews = in_array($k, ['B', 'S'], true);
    $r = $br[$k]->req('GET', $apiNews);
    check("draf berita via preview sebagai $k: " . ($okNews ? 'boleh' : 'ditolak (404)'), $okNews ? ($r['code'] === 200 && str_contains($r['body'], 'DRAF UJI MATRIKS')) : ($r['code'] === 404 && !str_contains($r['body'], 'isi draf rahasia')), (string)$r['code']);
    $okDoc = in_array($k, ['K', 'S'], true);
    $r = $br[$k]->req('GET', $apiDoc);
    check("dokumen draf via unduh sebagai $k: " . ($okDoc ? 'boleh' : 'ditolak (404)'), $okDoc ? $r['code'] === 200 : $r['code'] === 404, (string)$r['code']);
}
check('anonim: draf berita 404', $br['anon']->req('GET', $apiNews)['code'] === 404);
check('anonim: dokumen draf 404', $br['anon']->req('GET', $apiDoc)['code'] === 404);
check('sesi menunggu 2FA: draf berita 404', $br['X']->req('GET', $apiNews)['code'] === 404);
check('sesi menunggu 2FA: dokumen draf 404', $br['X']->req('GET', $apiDoc)['code'] === 404);
foreach (['H', 'anon'] as $k) check("dokumen TERBIT tetap publik untuk $k", $br[$k]->req('GET', "/api/unduh_dokumen.php?id=$pubDoc")['code'] === 200);
check('unduhan admin berhak dicatat; yang tidak berhak tidak', (int)$db->query("SELECT COUNT(*) FROM audit_log WHERE record_id = $draftDoc AND field_name = 'unduh_admin'")->fetchColumn() === 2, 'harus 2 (K dan S)');

echo "\n4. Deny by default\n";
check('modul tak dikenal ditolak untuk semua peran, termasuk super_admin', !roleCanAccess('super_admin', 'modul_ngawur') && !roleCanAccess('', 'berita'));
check("peran yang tidak ada di tabel ('hantu') tidak punya modul apa pun", !array_filter(array_keys(MODUL_AKSES), fn($m) => roleCanAccess('hantu', $m)));
check('role buatan hanya mendapat modul yang dicentang', roleCanAccess('uji_layanan', 'layanan') && !roleCanAccess('uji_layanan', 'berita') && !roleCanAccess('uji_layanan', 'pejabat'));

// ---- bersih-bersih
$db->exec("DELETE FROM users WHERE email LIKE '%@mx.local'");
$db->exec("DELETE FROM roles WHERE kode = 'uji_layanan'");
$db->prepare('DELETE FROM berita WHERE id = ?')->execute([$draftNews]);
$db->prepare('DELETE FROM informasi_publik WHERE id IN (?, ?)')->execute([$draftDoc, $pubDoc]);
resetLimiter($db);
exit(testSummary());
