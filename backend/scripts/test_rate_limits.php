<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/test_rate_limits.php - Uji regresi Batch A (audit T1, T5, D1, D4) dan butir /64 kontak/pengaduan/captcha.
//
// MENULIS ke database: hanya untuk DB_NAME berakhiran _test. Server uji (dari folder backend):
//   DB_NAME=bapas_test TRUSTED_PROXIES=127.0.0.1 SESSION_COOKIE_SECURE=false php -S 127.0.0.1:8013 scripts/php-router.php   # BASE1: XFF dipercaya
//   DB_NAME=bapas_test SESSION_COOKIE_SECURE=true php -S 127.0.0.1:8014 scripts/php-router.php           # BASE2: tanpa proxy tepercaya
//   DB_NAME=bapas_test SESSION_COOKIE_SECURE=false php -S 127.0.0.1:8017 -t .                            # BASE3: tanpa router (PATH_INFO)
//   DB_NAME=bapas_test php scripts/test_rate_limits.php http://127.0.0.1:8013 http://127.0.0.1:8014 http://127.0.0.1:8017
require_once __DIR__ . '/test_helpers.php';

$db = requireTestDb();
[$B1, $B2, $B3] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/'), rtrim($argv[3] ?? '', '/')];
if ($B1 === '') { fwrite(STDERR, "Pemakaian: lihat komentar di atas berkas.\n"); exit(2); }
$PW = 'Uji-Sandi-Panjang-123!';
$xff = fn(string $ip) => ["X-Forwarded-For: $ip"];
echo "Database uji: " . dbConfig()['name'] . "\n";

echo "\n1. ipLimitKey (IPv6 dipotong ke /64)\n";
check('IPv4 apa adanya', ipLimitKey('203.0.113.9') === '203.0.113.9');
check('dua alamat IPv6 satu /64 -> kunci sama', ipLimitKey('2001:db8:abcd:12::1') === ipLimitKey('2001:db8:abcd:12:ffff:ffff:ffff:ffff'));
check('/64 berbeda -> kunci berbeda', ipLimitKey('2001:db8:abcd:12::1') !== ipLimitKey('2001:db8:abcd:13::1'));
check('IPv4-mapped dianggap IPv4', ipLimitKey('::ffff:198.51.100.7') === '198.51.100.7');
check('idempoten', ipLimitKey(ipLimitKey('2001:db8:abcd:12::1')) === '2001:db8:abcd:12::/64');

resetLimiter($db);
$uidA = seedUser($db, 'a@rl.local', 'admin_konten');
$secretB = TOTP::generateSecret(32);
$uidB = seedUser($db, 'b@rl.local', 'admin_konten', $secretB);

echo "\n2. Login: 40 alamat IPv6 dalam SATU /64 (skenario audit T1)\n";
$b = new Browser($B1);
$processed = 0; $blocked = 0;
for ($i = 1; $i <= 40; $i++) {
    $r = $b->login('a@rl.local', 'salah-' . $i, $xff("2001:db8:aaaa:1::$i"));
    if (str_contains($r['body'], 'Terlalu')) $blocked++;
}
$rows = (int)$db->query("SELECT COUNT(*) FROM failed_logins WHERE email = 'a@rl.local'")->fetchColumn();
check('hanya segelintir percobaan yang benar-benar diproses (<= 5 dari 40)', $rows <= 5, "diproses: $rows");
check('semua alamat dalam /64 berbagi satu baris penghitung', (int)$db->query("SELECT COUNT(*) FROM login_attempts WHERE email = 'a@rl.local'")->fetchColumn() === 1);
check('yang dicatat adalah kunci /64', (string)$db->query("SELECT ip_address FROM failed_logins WHERE email = 'a@rl.local' LIMIT 1")->fetchColumn() === '2001:db8:aaaa:1::/64');
$db->exec("UPDATE login_attempts SET last_attempt = NOW() - INTERVAL 20 SECOND WHERE email = 'a@rl.local'"); // lewati penundaan
for ($i = 0; $i < 4; $i++) { $b->login('a@rl.local', 'salah-x', $xff('2001:db8:aaaa:1::99')); $db->exec("UPDATE login_attempts SET last_attempt = NOW() - INTERVAL 20 SECOND WHERE email = 'a@rl.local' AND locked_until IS NULL"); }
check('sumber /64 terkunci setelah 5 kegagalan', (int)$db->query("SELECT COUNT(*) FROM login_attempts WHERE email = 'a@rl.local' AND locked_until > NOW()")->fetchColumn() === 1);
$r = $b->login('a@rl.local', $PW, $xff('2001:db8:aaaa:1::7'));
check('sandi BENAR dari alamat lain di /64 yang sama tetap ditolak saat terkunci', !str_contains($r['loc'], 'index.php') && str_contains($r['body'], 'Terlalu'), $r['loc']);
check('pemberitahuan penguncian tercatat di audit_log', (int)$db->query("SELECT COUNT(*) FROM audit_log WHERE record_id = $uidA AND field_name = 'login_lockout'")->fetchColumn() >= 1);

echo "\n3. Penundaan progresif untuk sumber yang sama\n";
resetLimiter($db);
$b2 = new Browser($B1);
$ip3 = $xff('203.0.113.50');
for ($i = 1; $i <= 3; $i++) $b2->login('a@rl.local', 'salah', $ip3);
$r = $b2->login('a@rl.local', 'salah', $ip3);
check('setelah 3 kegagalan, percobaan segera ditunda (tanpa dihitung)', str_contains($r['body'], 'Tunggu') && (int)$db->query("SELECT COUNT(*) FROM failed_logins WHERE email = 'a@rl.local'")->fetchColumn() === 3);
sleep(4);
$r = $b2->login('a@rl.local', 'salah', $ip3);
check('lewat 3 detik percobaan diproses lagi (kegagalan ke-4 dihitung; pesan kini menunjukkan penundaan 10 detik)', (str_contains($r['body'], 'tidak valid') || str_contains($r['body'], 'Tunggu')) && (int)$db->query("SELECT COUNT(*) FROM failed_logins WHERE email = 'a@rl.local'")->fetchColumn() === 4);

echo "\n4. Admin tidak bisa dikunci dari luar: banyak /64 berbeda gagal, admin dari /64 baru masuk\n";
resetLimiter($db);
$atk = new Browser($B1);
for ($i = 1; $i <= 12; $i++) $atk->login('a@rl.local', 'salah', $xff("2001:db8:bbbb:$i::1"));
check('serangan dari banyak /64 memicu pemberitahuan akun diserang di audit', (int)$db->query("SELECT COUNT(*) FROM audit_log WHERE record_id = $uidA AND field_name = 'login_account_under_attack'")->fetchColumn() >= 1);
$owner = new Browser($B1);
$r = $owner->login('a@rl.local', $PW, $xff('2001:db8:cccc:1::1'));
check('pemilik akun dari /64 baru tetap bisa masuk (tidak ada kunci keras per akun)', $r['code'] === 302 && str_contains($r['loc'], 'index.php'), $r['loc']);

echo "\n5. 2FA: tebakan TOTP dari alamat berganti-ganti (skenario audit T1)\n";
resetLimiter($db);
$s1 = new Browser($B1);
$r = $s1->login('b@rl.local', $PW, $xff('2001:db8:dddd:1::1'));
check('sandi benar -> menunggu 2FA', str_contains($r['loc'], 'verify_2fa'), $r['loc']);
$killed = 0;
for ($i = 1; $i <= 5; $i++) {
    $r = $s1->verify('00000' . $i, $xff("2001:db8:dddd:" . (10 + $i) . "::1")); // /64 berbeda tiap tebakan
    if ($r['code'] === 302 && str_contains($r['loc'], 'login.php')) { $killed = $i; break; }
}
check('sesi "menunggu 2FA" dihancurkan pada kegagalan ke-5 walau alamat berganti', $killed === 5, "dihancurkan pada: $killed");
check('sesi lama tidak bisa dipakai lagi', str_contains($s1->req('GET', '/admin/index.php')['loc'], 'login.php'));
check('kejadian tercatat di audit', (int)$db->query("SELECT COUNT(*) FROM audit_log WHERE record_id = $uidB AND field_name = 'twofa_session_killed'")->fetchColumn() === 1);
$s2 = new Browser($B1);
$s2->login('b@rl.local', $PW, $xff('2001:db8:eeee:1::1'));
for ($i = 1; $i <= 5; $i++) $s2->verify('11111' . $i, $xff("2001:db8:eeee:" . (10 + $i) . "::1"));
$s3 = new Browser($B1);
$s3->login('b@rl.local', $PW, $xff('2001:db8:ffff:1::1'));
$r = $s3->verify(freshCode($db, $uidB, $secretB), $xff('2001:db8:ffff:2::1'));
check('10 kegagalan 2FA/15 menit mengunci langkah 2FA per AKUN: kode BENAR pun ditolak', $r['code'] === 200 && str_contains($r['body'], 'Terlalu banyak kode 2FA'), $r['loc'] . ' ' . substr(strip_tags($r['body']), 0, 80));
check('halaman admin tetap tertutup', str_contains($s3->req('GET', '/admin/index.php')['loc'], 'verify_2fa'));
$db->exec("DELETE FROM failed_logins WHERE email = 'b@rl.local'"); $db->exec("DELETE FROM login_attempts");
$s4 = new Browser($B1);
$s4->login('b@rl.local', $PW, $xff('2001:db8:1111:1::1'));
$r = $s4->verify(freshCode($db, $uidB, $secretB), $xff('2001:db8:1111:2::1'));
check('setelah kegagalan lama dibersihkan (15 menit berlalu), kode benar diterima', $r['code'] === 302 && str_contains($r['loc'], 'index.php'), $r['loc']);
// kode pemulihan memakai batas yang sama
resetLimiter($db);
$codes = generateRecoveryCodes(); storeRecoveryCodes($db, $uidB, $codes);
$s5 = new Browser($B1);
$s5->login('b@rl.local', $PW, $xff('2001:db8:2222:1::1'));
for ($i = 1; $i <= 5; $i++) $r = $s5->req('POST', '/admin/verify_2fa.php', ['recovery_code' => 'AAAA-AAAA-A' . str_pad((string)$i, 3, '0', STR_PAD_LEFT), 'csrf_token' => $s5->csrf('/admin/verify_2fa.php', $xff("2001:db8:2222:" . (10 + $i) . "::1"))], $xff("2001:db8:2222:" . (10 + $i) . "::1"));
check('kode pemulihan salah berulang (alamat berganti) juga menghancurkan sesi', $r['code'] === 302 && str_contains($r['loc'], 'login.php'), $r['loc']);

echo "\n6. Aktivasi/nonaktif/regenerasi 2FA wajib sandi (T5) dan rahasia pending kedaluwarsa\n";
resetLimiter($db);
$uidC = seedUser($db, 'c@rl.local', 'admin_konten');
$c = new Browser($B1);
$c->login('c@rl.local', $PW, $xff('2001:db8:3333:1::1'));
$page = $c->req('GET', '/admin/setup_2fa.php')['body'];
preg_match('/select-all break-all">\s*([A-Z2-7]{32})/', $page, $m); $secretC = $m[1] ?? '';
$enable = fn(string $pw, string $code) => $c->req('POST', '/admin/setup_2fa.php', ['action' => 'enable', 'current_password' => $pw, 'verify_code' => $code, 'csrf_token' => $c->csrf('/admin/setup_2fa.php')], $xff('2001:db8:3333:1::1'));
$enable('', TOTP::getCode($secretC));
check('tanpa kata sandi: 2FA TIDAK aktif walau kode TOTP benar', (int)$db->query("SELECT totp_enabled FROM users WHERE id = $uidC")->fetchColumn() === 0);
$enable('sandi-salah', TOTP::getCode($secretC));
check('sandi salah: 2FA TIDAK aktif', (int)$db->query("SELECT totp_enabled FROM users WHERE id = $uidC")->fetchColumn() === 0);
// kedaluwarsa: majukan waktu kedaluwarsa lewat sesi tidak mungkin dari luar; uji lewat jeda singkat tidak praktis, jadi
// uji ikatan sesi: sesi lain tidak bisa memakai rahasia sesi ini
$c2 = new Browser($B1);
$c2->login('c@rl.local', $PW, $xff('2001:db8:3333:2::1'));
$page2 = $c2->req('GET', '/admin/setup_2fa.php')['body'];
preg_match('/select-all break-all">\s*([A-Z2-7]{32})/', $page2, $m2);
check('rahasia pending berbeda per sesi (terikat sesi)', ($m2[1] ?? '') !== '' && ($m2[1] ?? '') !== $secretC);
$enable($PW, TOTP::getCode($secretC));
check('sandi + kode benar: 2FA aktif', (int)$db->query("SELECT totp_enabled FROM users WHERE id = $uidC")->fetchColumn() === 1);
$page = $c->req('GET', '/admin/setup_2fa.php');
preg_match_all('/\b([0-9A-Z]{4}-[0-9A-Z]{4}-[0-9A-Z]{4})\b/', $page['body'], $mm);
check('kode pemulihan tampil sekali setelah aktivasi', count(array_unique($mm[1])) === 10);
$c->req('POST', '/admin/setup_2fa.php', ['action' => 'disable', 'verify_code' => freshCode($db, $uidC, $secretC), 'csrf_token' => $c->csrf('/admin/setup_2fa.php')], $xff('2001:db8:3333:1::1'));
check('nonaktifkan tanpa kata sandi ditolak (2FA tetap aktif)', (int)$db->query("SELECT totp_enabled FROM users WHERE id = $uidC")->fetchColumn() === 1);
$c->req('POST', '/admin/setup_2fa.php', ['action' => 'regenerate_recovery', 'verify_code' => freshCode($db, $uidC, $secretC), 'csrf_token' => $c->csrf('/admin/setup_2fa.php')], $xff('2001:db8:3333:1::1'));
check('regenerasi kode pemulihan tanpa kata sandi ditolak', (int)$db->query("SELECT COUNT(*) FROM audit_log WHERE record_id = $uidC AND field_name = 'totp_recovery_regenerated'")->fetchColumn() === 0);
$c->req('POST', '/admin/setup_2fa.php', ['action' => 'disable', 'current_password' => $PW, 'verify_code' => freshCode($db, $uidC, $secretC), 'csrf_token' => $c->csrf('/admin/setup_2fa.php')], $xff('2001:db8:3333:1::1'));
check('nonaktifkan dengan sandi + TOTP berhasil', (int)$db->query("SELECT totp_enabled FROM users WHERE id = $uidC")->fetchColumn() === 0);

echo "\n7. Kontak, pengaduan, captcha: batas per /64 (T6)\n";
$db->exec("DELETE FROM pesan_kontak WHERE email = 'rl-kontak@uji.local'");
$pub = new Browser($B1);
$codesK = [];
for ($i = 1; $i <= 6; $i++) $codesK[] = $pub->req('POST', '/api/kontak_submit.php', ['name' => 'Uji', 'email' => 'rl-kontak@uji.local', 'message' => "pesan uji $i"], $xff("2001:db8:4444:1::$i"), true)['code'];
check('kontak: 5 pesan diterima, ke-6 dari alamat lain di /64 yang sama ditolak 429', array_slice($codesK, 0, 5) === [200, 200, 200, 200, 200] && $codesK[5] === 429, implode(',', $codesK));
$r = $pub->req('POST', '/api/kontak_submit.php', ['name' => 'Uji', 'email' => 'rl-kontak@uji.local', 'message' => 'dari /64 lain'], $xff('2001:db8:4445:1::1'), true);
check('kontak: /64 lain tidak ikut terblokir', $r['code'] === 200);
check('kontak: yang tersimpan adalah kunci /64, bukan alamat penuh', (int)$db->query("SELECT COUNT(*) FROM pesan_kontak WHERE email = 'rl-kontak@uji.local' AND ip_address = '2001:db8:4444:1::/64'")->fetchColumn() === 5);
$db->exec("DELETE FROM pesan_kontak WHERE email = 'rl-kontak@uji.local'");

$db->exec('DELETE FROM batas_kirim');
$tickets = []; $codesP = [];
for ($i = 1; $i <= 4; $i++) {
    $r = $pub->req('POST', '/api/pengaduan.php', ['description' => "uji batas /64 $i", 'category' => 'Lainnya', 'is_anonymous' => true], $xff("2001:db8:5555:1::$i"), true);
    $codesP[] = $r['code'];
    if ($r['code'] === 200 && preg_match('/"ticket_number":"([^"]+)"/', $r['body'], $m)) $tickets[] = $m[1];
}
check('pengaduan: 3 laporan diterima, ke-4 dari alamat lain di /64 yang sama ditolak 429', $codesP === [200, 200, 200, 429], implode(',', $codesP));
$r = $pub->req('POST', '/api/pengaduan.php', ['description' => 'uji /64 lain', 'category' => 'Lainnya', 'is_anonymous' => true], $xff('2001:db8:5556:1::1'), true);
if ($r['code'] === 200 && preg_match('/"ticket_number":"([^"]+)"/', $r['body'], $m)) $tickets[] = $m[1];
check('pengaduan: /64 lain tidak ikut terblokir', $r['code'] === 200);
foreach ($tickets as $t) $db->prepare('DELETE FROM pengaduan WHERE ticket_number = ?')->execute([$t]);
$db->exec('DELETE FROM batas_kirim');

$db->exec("DELETE FROM rate_limit WHERE bucket = 'captcha'");
$cc = [];
for ($i = 1; $i <= 62; $i++) $cc[] = $pub->req('GET', '/api/captcha.php', [], $xff("2001:db8:6666:1::$i"))['code'];
check('captcha: 60 permintaan/menit per /64, sesudahnya 429', $cc[59] === 200 && $cc[60] === 429 && $cc[61] === 429, "ke-60=$cc[59] ke-61=$cc[60]");
check('captcha: /64 lain tidak terblokir', $pub->req('GET', '/api/captcha.php', [], $xff('2001:db8:6667:1::1'))['code'] === 200);
$db->exec("DELETE FROM rate_limit WHERE bucket = 'captcha'");

echo "\n8. Cookie sesi dan header proxy (D4)\n";
$r = (new Browser($B1))->req('GET', '/admin/login.php');
check('SESSION_COOKIE_SECURE=false (khusus uji lokal): cookie tanpa Secure', $r['code'] === 200 && !preg_match('/;\s*secure/i', $r['head']));
check('HttpOnly dan SameSite=Strict tetap ada', stripos($r['head'], 'HttpOnly') !== false && stripos($r['head'], 'SameSite=Strict') !== false);
check('proxy TERDAFTAR yang mengirim X-Forwarded-Proto: https -> HSTS terkirim', stripos((new Browser($B1))->req('GET', '/api/captcha.php', [], ['X-Forwarded-Proto: https'])['head'], 'Strict-Transport-Security') !== false);
if ($B2 !== '') {
    $r = (new Browser($B2))->req('GET', '/admin/login.php');
    check('SESSION_COOKIE_SECURE=true: cookie sesi berflag Secure + HttpOnly + SameSite=Strict', preg_match('/Set-Cookie: BAPASSESSID=[^;]+;.*Secure/i', $r['head']) && stripos($r['head'], 'HttpOnly') !== false && stripos($r['head'], 'SameSite=Strict') !== false, trim(strtok($r['head'], "\n")));
    $r = (new Browser($B2))->req('GET', '/api/captcha.php', [], ['X-Forwarded-Proto: https']);
    check('X-Forwarded-Proto dari sumber TIDAK terdaftar diabaikan (tanpa HSTS)', stripos($r['head'], 'Strict-Transport-Security') === false);
}

echo "\n9. PATH_INFO dan sesi menunggu 2FA (D1)\n";
if ($B3 !== '') {
    $p = new Browser($B3);
    $p->login('b@rl.local', $PW);
    check('sesi menunggu 2FA: /admin/akun.php diarahkan ke verifikasi', str_contains($p->req('GET', '/admin/akun.php')['loc'], 'verify_2fa'));
    foreach (['/admin/akun.php/verify_2fa.php', '/admin/akun.php/x.css', '/admin/setup_2fa.php/verify_2fa.php', '/admin/index.php/logout.php', '/api/settings.php/x'] as $path) {
        $r = $p->req('GET', $path);
        check("$path ditolak 404 (tidak ada bypass lewat PATH_INFO)", $r['code'] === 404 && !str_contains($r['body'], 'Ganti Kata Sandi'), (string)$r['code']);
    }
    check('tetap tertutup sebelum 2FA selesai', str_contains($p->req('GET', '/admin/index.php')['loc'], 'verify_2fa'));
} else {
    echo "  (dilewati: BASE3 tanpa router tidak diberikan)\n";
}

$db->exec("DELETE FROM users WHERE email IN ('a@rl.local','b@rl.local','c@rl.local')");
resetLimiter($db);
exit(testSummary());
