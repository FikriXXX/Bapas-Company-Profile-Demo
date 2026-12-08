<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/test_auth_flow.php - Uji alur login admin lewat HTTP: sandi salah, 2FA benar/salah,
// kode pemulihan, logout, regenerasi, hash ulang sandi, dan catatan audit.
//
// MENULIS ke database, jadi HANYA boleh dijalankan pada database yang namanya berakhiran
// "_test". Contoh:
//   DB_NAME=bapas_test php scripts/setup_complete_db.php
//   DB_NAME=bapas_test php -S 127.0.0.1:8013 scripts/php-router.php     (terminal lain, dari folder backend)
//   DB_NAME=bapas_test php scripts/test_auth_flow.php http://127.0.0.1:8013

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/recovery.php';

$dbName = dbConfig()['name'];
if (!preg_match('/_test$/', $dbName)) {
    fwrite(STDERR, "Ditolak: DB_NAME '$dbName' tidak berakhiran _test. Uji ini menulis ke database.\n");
    exit(2);
}
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8013', '/');
$db = getDB();
$PW = 'Uji-Sandi-Panjang-123!';
$pass = 0; $fail = 0;
function check(string $name, bool $ok, string $detail = ''): void {
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? '  [OK]    ' : '  [GAGAL] ') . $name . ($ok || $detail === '' ? '' : "  -> $detail") . "\n";
}

final class Browser {
    public string $jar;
    public function __construct(private string $base) { $this->jar = tempnam(sys_get_temp_dir(), 'cj'); }
    public function req(string $method, string $path, array $post = []): array {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Accept: text/html'],
        ]);
        if ($method === 'POST') curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        $raw = (string)curl_exec($ch);
        $size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $head = substr($raw, 0, $size);
        preg_match('/^Location:\s*(\S+)/mi', $head, $m);
        return ['code' => $code, 'loc' => $m[1] ?? '', 'body' => substr($raw, $size), 'head' => $head];
    }
    public function csrf(string $path): string {
        $r = $this->req('GET', $path);
        return preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $r['body'], $m) ? $m[1] : '';
    }
    public function login(string $email, string $pw): array {
        return $this->req('POST', '/admin/login.php', ['email' => $email, 'password' => $pw, 'csrf_token' => $this->csrf('/admin/login.php')]);
    }
    public function logout(): void {
        $this->req('POST', '/admin/logout.php', ['csrf_token' => $this->csrf('/admin/index.php')]);
    }
}

function seedUser(PDO $db, string $email, string $role, string $hash, ?string $totpSecret): int {
    $db->prepare('DELETE FROM users WHERE email = ?')->execute([$email]); // cascade menghapus kode pemulihan
    $db->prepare("INSERT INTO users (nama, email, password_hash, role, status, totp_secret, totp_enabled) VALUES (?, ?, ?, ?, 'aktif', ?, ?)")
       ->execute(['Uji ' . $role, $email, $hash, $role, $totpSecret ? encryptSensitiveData($totpSecret) : null, $totpSecret ? 1 : 0]);
    return (int)$db->lastInsertId();
}
function freshCode(PDO $db, int $uid, string $secret): string {
    $db->prepare('UPDATE users SET totp_last_slice = NULL WHERE id = ?')->execute([$uid]);
    return TOTP::getCode($secret);
}
function resetLimiter(PDO $db): void { $db->exec('DELETE FROM login_attempts'); $db->exec('DELETE FROM failed_logins'); }
function auditCount(PDO $db, int $uid, string $field): int {
    $s = $db->prepare("SELECT COUNT(*) FROM audit_log WHERE record_id = ? AND field_name = ?"); $s->execute([$uid, $field]); return (int)$s->fetchColumn();
}
function lastAudit(PDO $db, int $uid, string $field): ?string {
    $s = $db->prepare("SELECT new_value FROM audit_log WHERE record_id = ? AND field_name = ? ORDER BY id DESC LIMIT 1"); $s->execute([$uid, $field]); $v = $s->fetchColumn(); return $v === false ? null : (string)$v;
}

echo "Database uji: $dbName, server: $base\n";
resetLimiter($db);
$secretB = TOTP::generateSecret(32);
$uidA = seedUser($db, 'a@uji.local', 'admin_konten', password_hash($PW, PASSWORD_BCRYPT, ['cost' => 4]), null);
$uidB = seedUser($db, 'b@uji.local', 'super_admin', hashPassword($PW), $secretB);
$hashA0 = $db->query("SELECT password_hash FROM users WHERE id = $uidA")->fetchColumn();

echo "\n1. Login dengan sandi salah\n";
$b = new Browser($base);
$weird = "salah\x07\x1b" . str_repeat('a', 100) . '@uji.local';
$r = $b->login($weird, 'sandi-salah');
check('sandi salah ditolak dengan pesan umum', $r['code'] === 200 && str_contains($r['body'], 'tidak valid'));
$row = $db->query('SELECT email, ip_address, attempted_at, reason FROM failed_logins ORDER BY id DESC LIMIT 1')->fetch();
check('username dicatat <= 64 karakter', $row && mb_strlen($row['email']) === 64, (string)mb_strlen($row['email'] ?? ''));
check('karakter kontrol dibuang dari catatan', $row && !preg_match('/[[:cntrl:]]/', $row['email']));
check('IP dan waktu tercatat', $row && $row['ip_address'] !== '' && $row['attempted_at'] !== '');
check('kata sandi tidak ada di catatan gagal login', (int)$db->query("SELECT COUNT(*) FROM failed_logins WHERE email LIKE '%sandi-salah%' OR user_agent LIKE '%sandi-salah%' OR reason LIKE '%sandi-salah%'")->fetchColumn() === 0);
resetLimiter($db);

echo "\n2. Login berhasil, hash ulang, sesi, logout (akun tanpa 2FA)\n";
$r = $b->login('a@uji.local', $PW);
check('login berhasil diarahkan ke dasbor', $r['code'] === 302 && str_contains($r['loc'], '/admin/index.php'), $r['loc']);
$hashA1 = $db->query("SELECT password_hash FROM users WHERE id = $uidA")->fetchColumn();
check('hash bcrypt cost rendah diperbarui setelah verifikasi sukses', $hashA1 !== $hashA0 && !password_needs_rehash($hashA1, passwordHashAlgo()));
check('sandi lama masih berlaku dengan hash baru', password_verify($PW, $hashA1));
check('halaman admin tetap terbuka setelah hash ulang (sidik jari sesi diperbarui)', $b->req('GET', '/admin/index.php')['code'] === 200);
check('login berhasil tercatat di audit (dengan IP)', str_starts_with((string)lastAudit($db, $uidA, 'login_success'), 'IP '));
$b->logout();
check('setelah logout halaman admin diarahkan ke login', str_contains($b->req('GET', '/admin/index.php')['loc'], 'login.php'));
$r = $b->login('a@uji.local', $PW);
$hashA2 = $db->query("SELECT password_hash FROM users WHERE id = $uidA")->fetchColumn();
check('login berikutnya tidak menulis ulang hash', $hashA2 === $hashA1);

echo "\n3. Aktifkan 2FA dan kode pemulihan (akun A)\n";
$page = $b->req('GET', '/admin/setup_2fa.php')['body'];
preg_match('/select-all break-all">\s*([A-Z2-7]{32})/', $page, $m);
$secretA = $m[1] ?? '';
check('rahasia pending tampil untuk dipindai', strlen($secretA) === 32);
$r = $b->req('POST', '/admin/setup_2fa.php', ['action' => 'enable', 'current_password' => $PW, 'verify_code' => TOTP::getCode($secretA), 'csrf_token' => $b->csrf('/admin/setup_2fa.php')]);
$page = $b->req('GET', '/admin/setup_2fa.php');
preg_match_all('/\b([0-9A-Z]{4}-[0-9A-Z]{4}-[0-9A-Z]{4})\b/', $page['body'], $mm);
$codesA = array_values(array_unique($mm[1]));
check('10 kode pemulihan tampil setelah aktivasi', count($codesA) === 10, (string)count($codesA));
check('halaman kode pemulihan tidak di-cache', stripos($page['head'], 'no-store') !== false);
$page2 = $b->req('GET', '/admin/setup_2fa.php');
check('kode TIDAK tampil lagi pada pembukaan berikutnya', !preg_match('/\b[0-9A-Z]{4}-[0-9A-Z]{4}-[0-9A-Z]{4}\b/', $page2['body']));
check('halaman menampilkan sisa 10 dari 10', str_contains(preg_replace('/\s+/', ' ', strip_tags($page2['body'])), 'Sisa kode yang belum dipakai: 10 dari 10'));
$hashes = $db->query("SELECT code_hash FROM totp_recovery_codes WHERE user_id = $uidA")->fetchAll(PDO::FETCH_COLUMN);
check('database menyimpan 10 hash, bukan teks polos', count($hashes) === 10 && !array_intersect(array_map(fn($c) => str_replace('-', '', $c), $codesA), $hashes) && str_starts_with($hashes[0], '$'));
check('pembuatan kode tercatat di audit', auditCount($db, $uidA, 'totp_recovery_generated') === 1);
$b->logout();

echo "\n4. Login 2FA (akun A): kode salah, kode benar, kode pemulihan\n";
resetLimiter($db);
$r = $b->login('a@uji.local', $PW);
check('sandi benar -> diminta kode 2FA', $r['code'] === 302 && str_contains($r['loc'], 'verify_2fa.php'), $r['loc']);
$r = $b->req('POST', '/admin/verify_2fa.php', ['totp_code' => '000000', 'csrf_token' => $b->csrf('/admin/verify_2fa.php')]);
check('kode 2FA salah ditolak', $r['code'] === 200 && str_contains($r['body'], 'tidak valid'));
check('kode 2FA salah dihitung di limiter', (int)$db->query("SELECT COUNT(*) FROM failed_logins WHERE reason = 'invalid_2fa_code'")->fetchColumn() === 1);
check('halaman admin masih tertutup sebelum 2FA selesai', str_contains($b->req('GET', '/admin/layanan.php')['loc'], 'verify_2fa'));
$r = $b->req('POST', '/admin/verify_2fa.php', ['totp_code' => freshCode($db, $uidA, $secretA), 'csrf_token' => $b->csrf('/admin/verify_2fa.php')]);
check('kode 2FA benar -> masuk dasbor', $r['code'] === 302 && str_contains($r['loc'], 'index.php'));
check('dasbor terbuka', $b->req('GET', '/admin/index.php')['code'] === 200);
check('login 2FA tercatat di audit', str_contains((string)lastAudit($db, $uidA, 'login_success'), '(2FA)'));
$b->logout();
$r = $b->login('a@uji.local', $PW);
$r = $b->req('POST', '/admin/verify_2fa.php', ['totp_code' => TOTP::getCode($secretA), 'csrf_token' => $b->csrf('/admin/verify_2fa.php')]);
check('kode 2FA yang sama tidak bisa dipakai dua kali (replay)', $r['code'] === 200 && str_contains($r['body'], 'tidak valid'));
resetLimiter($db);
$r = $b->req('POST', '/admin/verify_2fa.php', ['recovery_code' => $codesA[0], 'csrf_token' => $b->csrf('/admin/verify_2fa.php')]);
check('kode pemulihan benar -> masuk dasbor', $r['code'] === 302 && str_contains($r['loc'], 'index.php'), $r['loc']);
$dash = $b->req('GET', '/admin/index.php');
check('sisa kode ditampilkan setelah dipakai (9)', str_contains(preg_replace('/\s+/', ' ', strip_tags($dash['body'])), 'Sisa kode pemulihan: 9'));
check('pemakaian tercatat di audit tanpa nilai kode', lastAudit($db, $uidA, 'totp_recovery_used') === 'sisa 9 kode');
$b->logout();
$r = $b->login('a@uji.local', $PW);
$r = $b->req('POST', '/admin/verify_2fa.php', ['recovery_code' => $codesA[0], 'csrf_token' => $b->csrf('/admin/verify_2fa.php')]);
check('kode pemulihan yang sama ditolak (sekali pakai)', $r['code'] === 200 && str_contains($r['body'], 'tidak valid'));
$lower = strtolower(str_replace('-', '', $codesA[1]));
$r = $b->req('POST', '/admin/verify_2fa.php', ['recovery_code' => $lower, 'csrf_token' => $b->csrf('/admin/verify_2fa.php')]);
check('kode huruf kecil tanpa tanda hubung diterima', $r['code'] === 302 && str_contains($r['loc'], 'index.php'));
$b->logout();

echo "\n5. Limiter dipakai bersama kode pemulihan\n";
resetLimiter($db);
$b->login('a@uji.local', $PW);
$killed = false; $at = 0;
for ($i = 1; $i <= 6; $i++) {
    $r = $b->req('POST', '/admin/verify_2fa.php', ['recovery_code' => 'AAAA-AAAA-AAAA', 'csrf_token' => $b->csrf('/admin/verify_2fa.php')]);
    $at = $i;
    if ($r['code'] === 302 && str_contains($r['loc'], 'login.php')) { $killed = true; break; }
    if (str_contains($r['body'], 'Terlalu')) { $killed = true; break; }
    $db->exec("UPDATE login_attempts SET last_attempt = NOW() - INTERVAL 20 SECOND WHERE locked_until IS NULL"); // lewati penundaan progresif
}
check('kode pemulihan salah berulang: sesi dihentikan/terkunci paling lambat pada percobaan ke-5', $killed && $at <= 5, "pada percobaan ke-$at");
$r = $b->login('a@uji.local', $PW);
check('login ulang dari sumber yang sama ditolak (terkunci), sandi benar pun tidak cukup', !str_contains($r['loc'], 'verify_2fa') && !str_contains($r['loc'], 'index.php') && str_contains($r['body'], 'Terlalu'));
resetLimiter($db);
$b->logout();

echo "\n6. Regenerasi kode pemulihan (butuh sandi + TOTP)\n";
$b->login('a@uji.local', $PW);
$b->req('POST', '/admin/verify_2fa.php', ['totp_code' => freshCode($db, $uidA, $secretA), 'csrf_token' => $b->csrf('/admin/verify_2fa.php')]);
$before = recoveryCodesRemaining($db, $uidA);
$regen = fn(string $pw, string $code) => $b->req('POST', '/admin/setup_2fa.php', ['action' => 'regenerate_recovery', 'current_password' => $pw, 'verify_code' => $code, 'csrf_token' => $b->csrf('/admin/setup_2fa.php')]);
$regen('sandi-salah', freshCode($db, $uidA, $secretA));
check('sandi salah: kode lama tidak berubah', recoveryCodesRemaining($db, $uidA) === $before && auditCount($db, $uidA, 'totp_recovery_regenerated') === 0);
$regen($PW, '000000');
check('TOTP salah: kode lama tidak berubah', recoveryCodesRemaining($db, $uidA) === $before && auditCount($db, $uidA, 'totp_recovery_regenerated') === 0);
$regen($PW, freshCode($db, $uidA, $secretA));
$page = $b->req('GET', '/admin/setup_2fa.php');
preg_match_all('/\b([0-9A-Z]{4}-[0-9A-Z]{4}-[0-9A-Z]{4})\b/', $page['body'], $mm);
$codesNew = array_values(array_unique($mm[1]));
check('sandi + TOTP benar: 10 kode baru tampil sekali', count($codesNew) === 10 && recoveryCodesRemaining($db, $uidA) === 10);
check('regenerasi tercatat di audit', auditCount($db, $uidA, 'totp_recovery_regenerated') === 1);
check('kode baru berbeda dari kode lama', !array_intersect($codesNew, $codesA));
$b->logout();
resetLimiter($db);
$b->login('a@uji.local', $PW);
$r = $b->req('POST', '/admin/verify_2fa.php', ['recovery_code' => $codesA[3], 'csrf_token' => $b->csrf('/admin/verify_2fa.php')]);
check('kode lama tidak berlaku lagi setelah regenerasi', $r['code'] === 200 && str_contains($r['body'], 'tidak valid'));
$r = $b->req('POST', '/admin/verify_2fa.php', ['recovery_code' => $codesNew[0], 'csrf_token' => $b->csrf('/admin/verify_2fa.php')]);
check('kode baru berlaku', $r['code'] === 302 && str_contains($r['loc'], 'index.php'));

echo "\n7. Nonaktifkan 2FA menghapus kode pemulihan\n";
$r = $b->req('POST', '/admin/setup_2fa.php', ['action' => 'disable', 'current_password' => $PW, 'verify_code' => freshCode($db, $uidA, $secretA), 'csrf_token' => $b->csrf('/admin/setup_2fa.php')]);
check('2FA nonaktif dan semua kode pemulihan terhapus', (int)$db->query("SELECT COUNT(*) FROM totp_recovery_codes WHERE user_id = $uidA")->fetchColumn() === 0 && (int)$db->query("SELECT totp_enabled FROM users WHERE id = $uidA")->fetchColumn() === 0);
$b->logout();

echo "\n8. Unduhan dokumen oleh admin dicatat, unduhan publik tidak\n";
$db->exec("DELETE FROM informasi_publik WHERE judul = 'DOKUMEN UJI UNDUH'");
$db->prepare("INSERT INTO informasi_publik (judul, file_path, file_name_original, file_type, file_size, status) VALUES ('DOKUMEN UJI UNDUH', '/uploads/logo.png', 'uji.png', 'pdf', 1, 'published')")->execute();
$docId = (int)$db->lastInsertId();
$anon = new Browser($base);
$r = $anon->req('GET', "/api/unduh_dokumen.php?id=$docId");
check('unduhan publik berjalan', $r['code'] === 200);
check('unduhan publik tidak dicatat', auditCount($db, $docId, 'unduh_admin') === 0);
$adm = new Browser($base);
$adm->login('b@uji.local', $PW);
$adm->req('POST', '/admin/verify_2fa.php', ['totp_code' => freshCode($db, $uidB, $secretB), 'csrf_token' => $adm->csrf('/admin/verify_2fa.php')]);
$r = $adm->req('GET', "/api/unduh_dokumen.php?id=$docId");
check('unduhan oleh admin tercatat di audit', $r['code'] === 200 && auditCount($db, $docId, 'unduh_admin') === 1);
$db->prepare('DELETE FROM informasi_publik WHERE id = ?')->execute([$docId]);

echo "\n9. Tidak ada rahasia di catatan\n";
$leak = (int)$db->query("SELECT COUNT(*) FROM audit_log WHERE new_value LIKE '%Uji-Sandi%' OR old_value LIKE '%Uji-Sandi%' OR (field_name <> 'akses_data' AND new_value REGEXP '^[0-9A-Z]{4}-[0-9A-Z]{4}-[0-9A-Z]{4}$')")->fetchColumn();
check('audit_log tidak memuat sandi maupun kode pemulihan', $leak === 0, (string)$leak);

echo "\nRingkasan: $pass lulus, $fail gagal.\n";
exit($fail === 0 ? 0 : 1);
