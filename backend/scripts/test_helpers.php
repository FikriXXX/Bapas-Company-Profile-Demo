<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/test_helpers.php - Pembantu bersama uji HTTP (Browser, check, seed). MENULIS ke database:
// requireTestDb() menolak bila DB_NAME tidak berakhiran _test.

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/recovery.php';
require_once __DIR__ . '/../config/ratelimit.php';

function requireTestDb(): PDO {
    $name = dbConfig()['name'];
    if (!preg_match('/_test$/', $name)) {
        fwrite(STDERR, "Ditolak: DB_NAME '$name' tidak berakhiran _test. Uji ini menulis ke database.\n");
        exit(2);
    }
    return getDB();
}

$GLOBALS['t_pass'] = 0;
$GLOBALS['t_fail'] = 0;
function check(string $name, bool $ok, string $detail = ''): void {
    $ok ? $GLOBALS['t_pass']++ : $GLOBALS['t_fail']++;
    echo ($ok ? '  [OK]    ' : '  [GAGAL] ') . $name . ($ok || $detail === '' ? '' : "  -> $detail") . "\n";
}
function testSummary(): int {
    echo "\nRingkasan: {$GLOBALS['t_pass']} lulus, {$GLOBALS['t_fail']} gagal.\n";
    return $GLOBALS['t_fail'] === 0 ? 0 : 1;
}

final class Browser {
    public string $jar;
    public function __construct(private string $base) { $this->jar = tempnam(sys_get_temp_dir(), 'cj'); }
    public function __destruct() { @unlink($this->jar); }
    /** @return array{code:int,loc:string,body:string,head:string} */
    public function req(string $method, string $path, array $post = [], array $headers = [], bool $json = false): array {
        $ch = curl_init($this->base . $path);
        $hdr = array_merge(['Accept: text/html'], $headers);
        if ($json) $hdr[] = 'Content-Type: application/json';
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => $hdr,
        ]);
        if ($method === 'POST') curl_setopt($ch, CURLOPT_POSTFIELDS, $json ? json_encode($post) : http_build_query($post));
        $raw = (string)curl_exec($ch);
        $size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $head = substr($raw, 0, $size);
        preg_match('/^Location:\s*(\S+)/mi', $head, $m);
        return ['code' => $code, 'loc' => $m[1] ?? '', 'body' => substr($raw, $size), 'head' => $head];
    }
    public function csrf(string $path, array $headers = []): string {
        $r = $this->req('GET', $path, [], $headers);
        return preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $r['body'], $m) ? $m[1] : '';
    }
    public function login(string $email, string $pw, array $headers = []): array {
        return $this->req('POST', '/admin/login.php', ['email' => $email, 'password' => $pw, 'csrf_token' => $this->csrf('/admin/login.php', $headers)], $headers);
    }
    public function verify(string $code, array $headers = []): array {
        return $this->req('POST', '/admin/verify_2fa.php', ['totp_code' => $code, 'csrf_token' => $this->csrf('/admin/verify_2fa.php', $headers)], $headers);
    }
    public function logout(): void {
        $this->req('POST', '/admin/logout.php', ['csrf_token' => $this->csrf('/admin/index.php')]);
    }
}

function seedUser(PDO $db, string $email, string $role, ?string $totpSecret = null, string $pw = 'Uji-Sandi-Panjang-123!'): int {
    $db->prepare('DELETE FROM users WHERE email = ?')->execute([$email]);
    $db->prepare("INSERT INTO users (nama, email, password_hash, role, status, totp_secret, totp_enabled) VALUES (?, ?, ?, ?, 'aktif', ?, ?)")
       ->execute(['Uji ' . $role, $email, hashPassword($pw), $role, $totpSecret ? encryptSensitiveData($totpSecret) : null, $totpSecret ? 1 : 0]);
    return (int)$db->lastInsertId();
}
function freshCode(PDO $db, int $uid, string $secret): string {
    $db->prepare('UPDATE users SET totp_last_slice = NULL WHERE id = ?')->execute([$uid]);
    return TOTP::getCode($secret);
}
function resetLimiter(PDO $db): void {
    $db->exec('DELETE FROM login_attempts');
    $db->exec('DELETE FROM failed_logins');
}
