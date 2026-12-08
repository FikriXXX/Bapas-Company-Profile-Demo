<?php
// config/security.php
// Central Security, Encryption & Hardening Library for Bapas Jakarta Timur/Utara

date_default_timezone_set('Asia/Jakarta');

// 0. Konfigurasi: .env didahulukan, config/security_keys.php sebagai cadangan.
require_once __DIR__ . '/env.php';
loadEnvConfig();

$legacyKeys = readLegacyKeys();

if (!defined('APP_ENV')) {
    define('APP_ENV', envValue('APP_ENV', $legacyKeys['APP_ENV'] ?? 'production'));
}

// Log diarahkan lebih dulu agar kegagalan konfigurasi di bawah ikut tercatat.
ini_set('log_errors', '1');
$logDir = __DIR__ . '/../logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0750, true);
}
ini_set('error_log', $logDir . '/php_errors.log');

function abortSecurityConfig(string $logMessage): void {
    error_log('FATAL: ' . $logMessage);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $logMessage . PHP_EOL);
        exit(1);
    }
    http_response_code(500);
    exit('Konfigurasi keamanan server belum lengkap.');
}

// SECURITY: never ship a hardcoded fallback key. The key must come from
// .env (APP_ENCRYPTION_KEY) or config/security_keys.php (both git-ignored).
if (!defined('APP_ENCRYPTION_KEY')) {
    $envKey = envEncryptionKey();
    $legacyKey = $legacyKeys['APP_ENCRYPTION_KEY'] ?? '';
    // Dua kunci berbeda berarti salah satunya tidak bisa membuka data lama.
    // Berhenti daripada diam-diam memilih kunci yang salah.
    if ($envKey !== '' && $legacyKey !== '' && !hash_equals($legacyKey, $envKey)) {
        abortSecurityConfig('APP_ENCRYPTION_KEY di .env berbeda dengan config/security_keys.php. Pertahankan kunci yang dipakai mengenkripsi data lama, lalu hapus yang lain.');
    }
    $activeKey = $envKey !== '' ? $envKey : $legacyKey;
    if (strlen((string)base64_decode($activeKey, true)) !== 32) {
        abortSecurityConfig('APP_ENCRYPTION_KEY belum dikonfigurasi atau bukan base64 32-byte. Jalankan scripts/generate_production_secrets.php.');
    }
    define('APP_ENCRYPTION_KEY', $activeKey);
}

if (!defined('CSRF_SECRET')) {
    define('CSRF_SECRET', envValue('CSRF_SECRET', $legacyKeys['CSRF_SECRET'] ?? bin2hex(random_bytes(16))));
}
unset($legacyKeys, $envKey, $legacyKey, $activeKey);

// 1. Error Display & Production Hardening
if (APP_ENV === 'production') {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('expose_php', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

// 1a. Parameter permintaan hanya boleh berupa teks. Bentuk array (?q[]=a) tidak
// dipakai formulir mana pun dan membuat trim() dkk. berhenti dengan galat 500.
$_GET = array_filter($_GET, 'is_string');
$_POST = array_filter($_POST, 'is_string');

// 1b. HTTPS detection (X-Forwarded-Proto only honoured from TRUSTED_PROXIES)
function isHttpsRequest(): bool {
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    if (($_SERVER['SERVER_PORT'] ?? null) == 443) return true;
    $trustedRaw = getenv('TRUSTED_PROXIES') ?: ($_ENV['TRUSTED_PROXIES'] ?? '');
    $trusted = array_filter(array_map('trim', explode(',', $trustedRaw)));
    if (in_array($_SERVER['REMOTE_ADDR'] ?? '', $trusted, true)) {
        return strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }
    return false;
}

// 1c. Hardened session bootstrap used by admin pages AND public APIs.
// $onlyIfCookie = true resumes an existing session but never creates a new one
// (public endpoints must not mint a session file for every anonymous visitor).
const ADMIN_SESSION_NAME = 'BAPASSESSID';
const SESSION_ABSOLUTE_LIFETIME = 8 * 3600; // force re-login after 8 hours

/**
 * Atribut Secure cookie sesi. Di produksi SELALU true (tidak bergantung deteksi HTTPS,
 * yang gagal di balik terminator TLS yang tidak terdaftar), kecuali server dev lokal.
 * SESSION_COOKIE_SECURE=true|false menimpa (false hanya untuk uji lokal tanpa HTTPS).
 * Di luar produksi mengikuti isHttpsRequest().
 */
function sessionCookieSecure(): bool {
    $cfg = strtolower(envValue('SESSION_COOKIE_SECURE'));
    if (in_array($cfg, ['1', 'true', 'yes', 'on'], true)) return true;
    if (in_array($cfg, ['0', 'false', 'no', 'off'], true)) return false;
    if (APP_ENV === 'production' && !isLocalDevRequest()) return true;
    return isHttpsRequest();
}

function startSecureSession(bool $onlyIfCookie = false): bool {
    if (session_status() === PHP_SESSION_ACTIVE) return true;
    if ($onlyIfCookie && empty($_COOKIE[ADMIN_SESSION_NAME])) return false;

    ini_set('session.use_strict_mode', '1');   // reject attacker-supplied session IDs
    ini_set('session.use_only_cookies', '1');  // never accept ?PHPSESSID= in URLs
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    if (PHP_VERSION_ID < 80400) { // deprecated (and already strong by default) in PHP 8.4+
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');
    }
    session_name(ADMIN_SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => sessionCookieSecure(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();

    // Absolute lifetime + periodic ID rotation limit the value of a stolen cookie.
    $now = time();
    if (!isset($_SESSION['__created'])) {
        $_SESSION['__created'] = $now;
        $_SESSION['__rotated'] = $now;
    } elseif ($now - $_SESSION['__created'] > SESSION_ABSOLUTE_LIFETIME) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['__created'] = $now;
        $_SESSION['__rotated'] = $now;
    } elseif ($now - ($_SESSION['__rotated'] ?? 0) > 900) {
        session_regenerate_id(true);
        $_SESSION['__rotated'] = $now;
    }
    return true;
}

// True only on a local dev box: PHP built-in server (only ever bound to
// 127.0.0.1 by our launch scripts) or a server whose own address is loopback.
function isLocalDevServer(): bool {
    $addr = $_SERVER['SERVER_ADDR'] ?? null;
    if ($addr !== null) {
        return in_array($addr, ['127.0.0.1', '::1'], true);
    }
    return PHP_SAPI === 'cli-server';
}

// 1d. Public JSON POST guard. Requiring application/json forces browsers to
// send a CORS preflight for cross-site requests (which we never approve), so
// other websites cannot silently submit forms on a visitor's behalf.
function requireSameOriginJsonPost(): void {
    $ct = strtolower($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $badOrigin = false;
    if ($origin !== '') {
        $originHost = strtolower((string)parse_url($origin, PHP_URL_HOST));
        $allowed = [strtolower((string)parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST))];
        $appUrl = getenv('APP_URL') ?: ($_ENV['APP_URL'] ?? '');
        if ($appUrl) $allowed[] = strtolower((string)parse_url($appUrl, PHP_URL_HOST));
        // Local dev: PHP bound to loopback behind the Vite proxy (Host is rewritten).
        if (isLocalDevServer()) {
            array_push($allowed, 'localhost', '127.0.0.1', '[::1]');
        }
        $badOrigin = !in_array($originHost, array_filter($allowed), true);
    }
    if (strpos($ct, 'application/json') !== 0 || $badOrigin) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Permintaan ditolak.']);
        exit;
    }
}

// 1e. Permintaan dari komputer pengembang sendiri lewat server dev PHP.
// Apache dan Nginx tidak pernah cocok, termasuk bila berada di belakang proxy.
function isLocalDevRequest(): bool {
    if (PHP_SAPI !== 'cli-server') return false;
    $loopback = ['127.0.0.1', '::1', '::ffff:127.0.0.1'];
    if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', $loopback, true)) return false;
    // Proxy Vite meneruskan IP asal; `vite --host` dari komputer lain ditolak.
    $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if ($forwarded === '') return true;
    return array_diff(array_map('trim', explode(',', $forwarded)), $loopback) === [];
}

// 1f. Nonce CSP: hanya <script> yang ditulis server pada permintaan ini yang dijalankan.
function cspNonce(): string {
    static $nonce = null;
    if ($nonce === null) $nonce = base64_encode(random_bytes(16));
    return $nonce;
}

// 2. HTTP Security Headers
/**
 * Tolak permintaan ber-PATH_INFO (mis. /admin/akun.php/x.css). Tidak ada halaman yang memakainya,
 * dan perilaku SCRIPT_NAME/PATH_INFO berbeda antar server; menolaknya menutup seluruh kelas
 * kebingungan jalur. Nginx/.htaccess juga menolaknya sebelum sampai ke PHP.
 */
function rejectPathInfo(): void {
    if (PHP_SAPI === 'cli') return;
    if (($_SERVER['PATH_INFO'] ?? '') !== '' || ($_SERVER['ORIG_PATH_INFO'] ?? '') !== '') {
        http_response_code(404);
        exit('Not found');
    }
}

function sendSecurityHeaders(): void {
    rejectPathInfo();
    if (headers_sent()) return;

    // Remove server signatures
    if (function_exists('header_remove')) {
        header_remove('X-Powered-By');
    }

    // Prevent clickjacking
    header('X-Frame-Options: DENY');
    // Prevent MIME-sniffing
    header('X-Content-Type-Options: nosniff');
    // Control referrer leakage
    header('Referrer-Policy: strict-origin-when-cross-origin');
    // Restrict browser permissions
    header('Permissions-Policy: geolocation=(), camera=(), microphone=(), payment=()');
    // XSS Protection for legacy browsers
    header('X-XSS-Protection: 1; mode=block');

    // Content Security Policy (satu-satunya CSP untuk halaman PHP/admin; web server
    // TIDAK boleh menambah CSP untuk respons PHP, lihat PRODUCTION_HARDENING.md).
    // Semua aset self-hosted: CSS hasil build (npm run build:admin-css), font lokal,
    // tanpa CDN. Skrip inline wajib memakai nonce; tidak ada <style> atau atribut
    // style inline, jadi style-src cukup 'self'.
    $csp = [
        "default-src 'self'",
        "script-src 'self' 'nonce-" . cspNonce() . "'",
        "style-src 'self'",
        "font-src 'self'",
        "img-src 'self' data: https: blob:",
        "frame-src 'self' https://www.google.com https://maps.google.com",
        "connect-src 'self'",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'none'",
    ];
    header('Content-Security-Policy: ' . implode('; ', $csp));

    // HSTS (Strict-Transport-Security) for HTTPS
    // isHttpsRequest(): X-Forwarded-Proto hanya dipercaya dari proxy terdaftar (TRUSTED_PROXIES)
    if (isHttpsRequest()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
    }
}

// 3. Sensitive Data Encryption at Rest - UU PDP
// Format baru "v2:" memakai AES-256-GCM, sehingga perubahan pada data terenkripsi
// terdeteksi. Data lama (AES-256-CBC, tanpa awalan) tetap bisa dibaca dan
// dikonversi oleh scripts/migrate.php.
const CIPHER_PREFIX = 'v2:';

/** Biner: iv (12) + tag (16) + ciphertext. */
function encryptBytes(string $plain, string $key): string {
    $iv = random_bytes(12);
    $tag = '';
    $encrypted = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    if ($encrypted === false) {
        throw new RuntimeException('Enkripsi gagal.');
    }
    return $iv . $tag . $encrypted;
}

function decryptBytes(string $blob, string $key): ?string {
    if (strlen($blob) < 28) return null;
    $plain = openssl_decrypt(substr($blob, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($blob, 0, 12), substr($blob, 12, 16));
    return $plain === false ? null : $plain;
}

function encryptWithKey(?string $plainText, string $key): ?string {
    if ($plainText === null || $plainText === '') return null;
    return CIPHER_PREFIX . base64_encode(encryptBytes($plainText, $key));
}

function decryptWithKey(?string $cipherText, string $key): ?string {
    if ($cipherText === null || $cipherText === '') return null;
    if (strncmp($cipherText, CIPHER_PREFIX, 3) === 0) {
        $blob = base64_decode(substr($cipherText, 3), true);
        return $blob === false ? null : decryptBytes($blob, $key);
    }
    // Format lama: iv (16) + ciphertext AES-256-CBC
    $raw = base64_decode($cipherText, true);
    $ivLength = openssl_cipher_iv_length('AES-256-CBC');
    if ($raw === false || strlen($raw) <= $ivLength) return null;
    $plain = openssl_decrypt(substr($raw, $ivLength), 'AES-256-CBC', $key, OPENSSL_RAW_DATA, substr($raw, 0, $ivLength));
    return $plain === false ? null : $plain;
}

function encryptSensitiveData(?string $plainText): ?string {
    return encryptWithKey($plainText, base64_decode(APP_ENCRYPTION_KEY));
}

function decryptSensitiveData(?string $cipherText): ?string {
    return decryptWithKey($cipherText, base64_decode(APP_ENCRYPTION_KEY));
}

/** Rahasia TOTP dari database. Nilai lama masih berupa teks polos base32. */
function totpSecretFromStored(?string $stored): string {
    if ($stored === null || $stored === '') return '';
    if (strncmp($stored, CIPHER_PREFIX, 3) !== 0) return $stored;
    return (string)decryptSensitiveData($stored);
}

/** Menandai kode TOTP terpakai. false bila kode itu (atau yang lebih baru) sudah dipakai. */
function consumeTotpSlice(PDO $db, int $userId, int $slice): bool {
    $stmt = $db->prepare('UPDATE users SET totp_last_slice = ? WHERE id = ? AND (totp_last_slice IS NULL OR totp_last_slice < ?)');
    $stmt->execute([$slice, $userId, $slice]);
    return $stmt->rowCount() === 1;
}

// 3b. Kebijakan kata sandi. Sandi berikut pernah tertulis di kode proyek.
const DEFAULT_PASSWORDS = ['Admin123!', 'Konten123!', 'Berita123!', 'Pejabat123!'];

function isDefaultPassword(string $password): bool {
    return in_array($password, DEFAULT_PASSWORDS, true);
}

/** Pesan galat untuk kata sandi baru, atau null bila boleh dipakai. */
function passwordPolicyError(string $password): ?string {
    if (strlen($password) < 10) return 'Kata sandi minimal 10 karakter.';
    if (strlen($password) > 72) return 'Kata sandi maksimal 72 karakter.';
    if (isDefaultPassword($password)) return 'Kata sandi bawaan tidak boleh dipakai.';
    return null;
}

// 4. Normalisasi teks: <textarea> mengirim baris baru sebagai CRLF, sedangkan
// pemisah paragraf di situs mengandalkan LF. Konten CMS selalu disimpan polos
// dan di-escape saat ditampilkan (tidak ada HTML mentah).
function normalizeNewlines(string $text): string {
    return str_replace(["\r\n", "\r"], "\n", $text);
}

// 4b. URL allowlist helper (blocks javascript:, data:, vbscript: etc.)
function isSafeHttpUrl(?string $url, array $allowedHosts = []): bool {
    if ($url === null || $url === '') return true; // empty = field cleared
    if (!filter_var($url, FILTER_VALIDATE_URL)) return false;
    $parts = parse_url($url);
    $scheme = strtolower($parts['scheme'] ?? '');
    if (!in_array($scheme, ['http', 'https'], true)) return false;
    if (!empty($allowedHosts)) {
        $host = strtolower($parts['host'] ?? '');
        return in_array($host, $allowedHosts, true);
    }
    return true;
}

// 5. Pure PHP RFC 6238 TOTP (Google Authenticator Compatible 2FA)
class TOTP {
    private static string $base32Chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $length = 16): string {
        $secret = '';
        for ($i = 0; $i < $length; $i++) {
            $secret .= self::$base32Chars[random_int(0, 31)];
        }
        return $secret;
    }

    public static function getCode(string $secret, ?int $timeSlice = null): string {
        if ($timeSlice === null) {
            $timeSlice = floor(time() / 30);
        }

        $secretKey = self::base32Decode($secret);
        $timeBin = str_pad(pack('N*', 0, $timeSlice), 8, "\0", STR_PAD_LEFT);
        $hash = hash_hmac('sha1', $timeBin, $secretKey, true);

        $offset = ord(substr($hash, -1)) & 0x0F;
        $hashPart = substr($hash, $offset, 4);
        $value = unpack('N', $hashPart)[1] & 0x7FFFFFFF;
        $pin = $value % 1000000;

        return str_pad((string)$pin, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Returns the matched 30s time-slice, or null. Callers must persist the
     * slice and reject any code whose slice is <= the last accepted one
     * (prevents replaying a code that was shoulder-surfed or phished).
     */
    public static function verifySlice(string $secret, string $code, int $discrepancy = 1): ?int {
        $current = (int)floor(time() / 30);
        $code = trim($code);
        if ($secret === '' || !preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        for ($i = -$discrepancy; $i <= $discrepancy; $i++) {
            if (hash_equals(self::getCode($secret, $current + $i), $code)) {
                return $current + $i;
            }
        }
        return null;
    }

    public static function verify(string $secret, string $code, int $discrepancy = 1): bool {
        $currentTimeSlice = floor(time() / 30);
        $code = trim($code);
        if ($secret === '' || !preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        for ($i = -$discrepancy; $i <= $discrepancy; $i++) {
            $calculatedCode = self::getCode($secret, $currentTimeSlice + $i);
            if (hash_equals($calculatedCode, $code)) {
                return true;
            }
        }
        return false;
    }

    public static function getQrUri(string $secret, string $accountName, string $issuer = 'Bapas Jakarta Timur-Utara'): string {
        $encodedIssuer = rawurlencode($issuer);
        $encodedAccount = rawurlencode($accountName);
        return "otpauth://totp/{$encodedIssuer}:{$encodedAccount}?secret={$secret}&issuer={$encodedIssuer}&algorithm=SHA1&digits=6&period=30";
    }

    private static function base32Decode(string $b32): string {
        $b32 = strtoupper($b32);
        $buffer = 0;
        $bufferSize = 0;
        $binary = '';

        for ($i = 0; $i < strlen($b32); $i++) {
            $c = $b32[$i];
            $val = strpos(self::$base32Chars, $c);
            if ($val === false) continue;

            $buffer = ($buffer << 5) | $val;
            $bufferSize += 5;

            if ($bufferSize >= 8) {
                $bufferSize -= 8;
                $binary .= chr(($buffer >> $bufferSize) & 0xFF);
            }
        }
        return $binary;
    }
}

// 6. Rate Limiting & Client IP Helpers
// SECURITY: CF-Connecting-IP / X-Forwarded-For are client-controlled headers.
// They are only trusted when the direct peer (REMOTE_ADDR) is a proxy listed in
// TRUSTED_PROXIES (comma-separated IPs, e.g. your reverse proxy / load balancer).
// Without this, attackers could spoof any IP to bypass rate limits, login
// lockouts and the admin IP allowlist (e.g. "X-Forwarded-For: 127.0.0.1").
function getClientIP(): string {
    $remote = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

    $trustedRaw = getenv('TRUSTED_PROXIES') ?: ($_ENV['TRUSTED_PROXIES'] ?? '');
    $trusted = array_filter(array_map('trim', explode(',', $trustedRaw)));
    if (empty($trusted) || !in_array($remote, $trusted, true)) {
        return $remote;
    }

    $candidates = [];
    // Proxy biasa meneruskan header ini apa adanya dari pengunjung, jadi hanya
    // dipercaya bila server benar-benar berada di belakang Cloudflare.
    $cloudflare = filter_var(envValue('TRUST_CF_CONNECTING_IP'), FILTER_VALIDATE_BOOLEAN);
    if ($cloudflare && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $candidates[] = trim($_SERVER['HTTP_CF_CONNECTING_IP']);
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        // Right-most entry not belonging to our own proxies is the real client.
        $chain = array_reverse(array_map('trim', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])));
        foreach ($chain as $hop) {
            if (!in_array($hop, $trusted, true)) {
                $candidates[] = $hop;
                break;
            }
        }
    }
    foreach ($candidates as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return $remote;
}

// 6a. Kunci basis data agar "periksa batas lalu catat" tidak bisa disalip
// permintaan serentak. Dilepas otomatis saat koneksi berakhir.
function throttleLockName(string $name): string {
    return 'bapas:' . substr(hash('sha256', $name), 0, 40);
}

function acquireLock(PDO $db, string $name, int $timeoutSeconds = 5): bool {
    $stmt = $db->prepare('SELECT GET_LOCK(?, ?)');
    $stmt->execute([throttleLockName($name), $timeoutSeconds]);
    return (string)$stmt->fetchColumn() === '1';
}

function releaseLock(PDO $db, string $name): void {
    $stmt = $db->prepare('SELECT RELEASE_LOCK(?)');
    $stmt->execute([throttleLockName($name)]);
    $stmt->fetchColumn();
}

/**
 * Nama pengguna untuk catatan login/pembatasan: karakter kontrol dibuang dan dipotong
 * 64 karakter. Orang sering salah mengetik kata sandi di kolom ini, jadi isinya tidak
 * boleh disimpan utuh. Harus dipakai KONSISTEN oleh pemeriksaan dan pencatatan batas.
 */
function normalizeLoginName(string $name): string {
    $name = preg_replace('/[[:cntrl:]]+/', '', mb_scrub($name)) ?? '';
    return mb_substr($name, 0, 64);
}

/**
 * Kunci pembatas dari alamat IP. IPv4 apa adanya; IPv6 dipotong ke awalan /64 (satu
 * pelanggan/jaringan memegang seluruh /64, jadi berganti alamat di dalamnya tidak
 * menghindari batas); ::ffff:a.b.c.d dianggap IPv4. Idempoten: kunci yang sudah /64
 * dikembalikan apa adanya. Alamat tidak valid dipotong 45 karakter.
 */
function ipLimitKey(string $ip): string {
    $bin = @inet_pton($ip);
    if ($bin === false) return mb_substr($ip, 0, 45);
    if (strlen($bin) === 4) return inet_ntop($bin);
    if (substr($bin, 0, 12) === str_repeat(chr(0), 10) . chr(255) . chr(255)) return inet_ntop(substr($bin, 12));
    return inet_ntop(substr($bin, 0, 8) . str_repeat(chr(0), 8)) . '/64';
}

/** Kunci pembatas untuk pengunjung saat ini. */
function clientLimitKey(): string {
    return ipLimitKey(getClientIP());
}

/**
 * Catatan keamanan di riwayat audit tanpa bergantung pada admin/includes/audit.php.
 * $userId 0 = akun tidak dikenal. Tidak pernah memuat sandi atau kode.
 */
function auditSecurityEvent(PDO $db, int $userId, string $field, string $detail): void {
    try {
        $db->prepare("INSERT INTO audit_log (table_name, record_id, field_name, old_value, new_value, action_type, changed_by, changed_at) VALUES ('users', ?, ?, NULL, ?, 'update', NULL, NOW())")
           ->execute([$userId, mb_substr($field, 0, 100), mb_substr($detail, 0, 500)]);
    } catch (Throwable $e) {
        error_log('auditSecurityEvent gagal: ' . $e->getMessage());
    }
}

const BUSY_MESSAGE = 'Server sedang memproses percobaan lain dari alamat Anda. Silakan coba beberapa saat lagi.';

function checkLoginRateLimit(PDO $db, string $email, string $ip): array {
    $email = normalizeLoginName($email);
    $ip = ipLimitKey($ip);
    // Penguncian tidak boleh bisa dipakai untuk mengunci pemilik akun: yang
    // diblokir hanya sumber (IP) yang ikut gagal, bukan alamat emailnya saja.
    $window = "attempted_at > NOW() - INTERVAL 15 MINUTE";
    if ($email !== '') {
        // Akun sedang diserang (>= 10 kegagalan dari mana pun): setiap IP yang
        // pernah gagal untuk akun ini hanya mendapat satu kesempatan.
        $s = $db->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(ip_address = ?), 0) AS dari_ip FROM failed_logins WHERE email = ? AND $window");
        $s->execute([$ip, $email]);
        $row = $s->fetch();
        if ((int)$row['total'] >= 10 && (int)$row['dari_ip'] >= 1) {
            return [
                'is_locked' => true,
                'minutes' => 15,
                'message' => 'Terlalu banyak percobaan gagal untuk akun ini. Silakan coba lagi dalam 15 menit.'
            ];
        }
    }
    $s = $db->prepare("SELECT COUNT(*) FROM failed_logins WHERE ip_address = ? AND $window");
    $s->execute([$ip]);
    if ((int)$s->fetchColumn() >= 20) {
        return [
            'is_locked' => true,
            'minutes' => 15,
            'message' => 'Terlalu banyak percobaan gagal dari alamat IP Anda. Silakan coba lagi dalam 15 menit.'
        ];
    }

    $stmt = $db->prepare("
        SELECT attempt_count, locked_until
        FROM login_attempts
        WHERE email = ? AND ip_address = ? AND locked_until > NOW()
        ORDER BY locked_until DESC
        LIMIT 1
    ");
    $stmt->execute([$email, $ip]);
    $lock = $stmt->fetch();

    if ($lock) {
        $remainingSeconds = strtotime($lock['locked_until']) - time();
        $remainingMinutes = max(1, ceil($remainingSeconds / 60));
        return [
            'is_locked' => true,
            'minutes' => $remainingMinutes,
            'message' => "Terlalu banyak percobaan gagal. Akun / IP terkunci sementara. Silakan coba lagi dalam $remainingMinutes menit."
        ];
    }

    // Penundaan progresif per (akun, sumber): kegagalan ke-3 menunda 3 detik, ke-4 menunda 10
    // detik (ke-5 mengunci 15 menit). Tanpa kunci keras per akun agar penyerang tidak bisa
    // mengunci pemilik akun; yang tertunda hanya sumber yang sedang gagal.
    $d = $db->prepare("SELECT attempt_count, TIMESTAMPDIFF(SECOND, last_attempt, NOW()) AS detik FROM login_attempts WHERE email = ? AND ip_address = ? AND last_attempt > NOW() - INTERVAL 15 MINUTE");
    $d->execute([$email, $ip]);
    if ($row = $d->fetch()) {
        $delay = [3 => 3, 4 => 10][(int)$row['attempt_count']] ?? 0;
        $wait = $delay - (int)$row['detik'];
        if ($wait > 0) {
            return ['is_locked' => true, 'minutes' => 1, 'message' => "Terlalu cepat setelah beberapa kegagalan. Tunggu $wait detik sebelum mencoba lagi."];
        }
    }

    return ['is_locked' => false, 'minutes' => 0, 'message' => ''];
}

/**
 * Batas khusus langkah 2FA/kode pemulihan/operasi 2FA, per AKUN dan tidak bergantung IP:
 * 10 kegagalan dalam 15 menit mengunci langkah ini. Yang bisa memicunya hanya pihak yang
 * sudah tahu kata sandi (langkah ini baru tercapai setelah sandi benar), jadi kunci keras
 * di sini tidak bisa dipakai untuk mengunci admin dari luar.
 */
function twoFactorAccountLocked(PDO $db, string $email): array {
    $email = normalizeLoginName($email);
    $s = $db->prepare("SELECT COUNT(*) FROM failed_logins WHERE email = ? AND LEFT(reason, 12) = 'invalid_2fa_' AND attempted_at > NOW() - INTERVAL 15 MINUTE");
    $s->execute([$email]);
    if ((int)$s->fetchColumn() >= 10) {
        return ['is_locked' => true, 'minutes' => 15, 'message' => 'Terlalu banyak kode 2FA yang salah untuk akun ini. Coba lagi dalam 15 menit.'];
    }
    return ['is_locked' => false, 'minutes' => 0, 'message' => ''];
}

function recordFailedLogin(PDO $db, string $email, string $ip, string $reason): void {
    $email = normalizeLoginName($email);
    $ip = ipLimitKey($ip); // IPv6 = /64; tercatat sebagai kunci sumber
    $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 255);
    $db->prepare("INSERT INTO failed_logins (email, ip_address, user_agent, reason, attempted_at) VALUES (?, ?, ?, ?, NOW())")
       ->execute([$email, $ip, $ua, $reason]);

    $stmt = $db->prepare("SELECT id, attempt_count, (last_attempt < NOW() - INTERVAL 15 MINUTE) AS kedaluwarsa FROM login_attempts WHERE email = ? AND ip_address = ?");
    $stmt->execute([$email, $ip]);
    $attempt = $stmt->fetch();

    if ($attempt) {
        // Kegagalan yang lebih tua dari jendela 15 menit tidak diakumulasi.
        $newCount = !empty($attempt['kedaluwarsa']) ? 1 : $attempt['attempt_count'] + 1;
        $lockedUntil = null;
        if ($newCount >= 5) {
            $lockedUntil = date('Y-m-d H:i:s', time() + (15 * 60));
            logSecurityAlert('LOGIN_BRUTE_FORCE_LOCKOUT', [
                'email' => $email,
                'ip' => $ip,
                'attempt_count' => $newCount,
                'reason' => $reason
            ]);
            // Pemberitahuan di Riwayat Perubahan: sumber ini terkunci (hanya saat kunci dipasang)
            if ($newCount === 5) {
                $u = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
                $u->execute([$email]);
                auditSecurityEvent($db, (int)($u->fetchColumn() ?: 0), 'login_lockout', "sumber $ip terkunci 15 menit setelah $newCount kegagalan ($reason)");
            }
        }
        $db->prepare("UPDATE login_attempts SET attempt_count = ?, locked_until = ?, last_attempt = NOW() WHERE id = ?")
           ->execute([$newCount, $lockedUntil, $attempt['id']]);
    } else {
        $db->prepare("INSERT INTO login_attempts (ip_address, email, attempt_count, locked_until, last_attempt) VALUES (?, ?, 1, NULL, NOW())")
           ->execute([$ip, $email]);
    }

    // Akun diserang dari banyak sumber: satu pemberitahuan saat total kegagalan 15 menit mencapai 10
    $t = $db->prepare("SELECT COUNT(*) FROM failed_logins WHERE email = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE");
    $t->execute([$email]);
    if ((int)$t->fetchColumn() === 10) {
        $u = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $u->execute([$email]);
        auditSecurityEvent($db, (int)($u->fetchColumn() ?: 0), 'login_account_under_attack', '10 kegagalan login dalam 15 menit dari sumber berbeda');
    }
}

function resetLoginAttempts(PDO $db, string $email, string $ip): void {
    $email = normalizeLoginName($email);
    $ip = ipLimitKey($ip);
    $db->prepare("DELETE FROM login_attempts WHERE email = ? AND ip_address = ?")
       ->execute([$email, $ip]);
}

// 6b. Validasi sesi admin. Sidik jari hash sandi disimpan di sesi, sehingga
// mengganti kata sandi atau menonaktifkan akun langsung memutus sesi lama.
function passwordFingerprint(string $passwordHash): string {
    return hash('sha256', $passwordHash);
}

// 6c. Hash kata sandi. Bawaan PASSWORD_DEFAULT (bcrypt di PHP 8.2; PHP yang lebih baru
// otomatis memakai algoritma lebih kuat). argon2id HANYA bila diminta lewat
// PASSWORD_ALGO=argon2id di .env DAN PHP mendukungnya (PASSWORD_ARGON2ID terdefinisi;
// sebagian cPanel tidak). Hati-hati: hash argon2id tidak bisa diverifikasi di host
// tanpa dukungan argon2 (mis. saat pindah hosting).
function passwordHashAlgo() {
    if (strtolower(envValue('PASSWORD_ALGO')) === 'argon2id' && defined('PASSWORD_ARGON2ID')) {
        return PASSWORD_ARGON2ID;
    }
    return PASSWORD_DEFAULT;
}

function hashPassword(string $plain): string {
    return password_hash($plain, passwordHashAlgo());
}

/**
 * Perbarui hash ke algoritma/cost terkini. Panggil HANYA setelah password_verify sukses.
 * Mengembalikan hash baru (agar sidik jari sesi diperbarui) atau null bila tidak berubah.
 * Catatan: hash berubah = sidik jari sesi berubah, sehingga sesi LAIN milik pengguna ini terputus.
 */
function rehashPasswordIfNeeded(PDO $db, int $userId, string $plain, string $currentHash): ?string {
    if (!password_needs_rehash($currentHash, passwordHashAlgo())) return null;
    $new = hashPassword($plain);
    $db->prepare('UPDATE users SET password_hash = ?, updated_at = updated_at WHERE id = ?')->execute([$new, $userId]);
    return $new;
}

/** Mengembalikan data pengguna bila sesi saat ini masih sah, selain itu null. */
function findSessionUser(PDO $db): ?array {
    if (empty($_SESSION['admin_user_id'])) return null;
    $stmt = $db->prepare("SELECT id, nama, email, role, status, password_hash FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([(int)$_SESSION['admin_user_id']]);
    $user = $stmt->fetch();
    if (!$user || ($user['status'] ?? '') !== 'aktif') return null;
    $known = (string)($_SESSION['admin_pw_fp'] ?? '');
    if (!hash_equals(passwordFingerprint((string)$user['password_hash']), $known)) return null;
    unset($user['password_hash']);
    return $user;
}

/** Untuk endpoint publik: sesi admin penuh (2FA selesai, tidak kedaluwarsa). */
function activeAdminUser(PDO $db): ?array {
    if (!startSecureSession(true) || !empty($_SESSION['admin_2fa_pending'])) return null;
    if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > 1800) return null;
    return findSessionUser($db);
}

/** Hanya membuktikan "ada sesi admin". Endpoint yang memberi data admin HARUS memakai adminSessionCan(). */
function isActiveAdminSession(PDO $db): bool {
    return activeAdminUser($db) !== null;
}

// 7. Security Alert Logging & Optional Webhook Trigger
// $anonymous = true: kejadian dari formulir pengaduan, tanpa IP dan user agent.
function logSecurityAlert(string $eventType, array $details = [], bool $anonymous = false): void {
    $logFile = __DIR__ . '/../logs/security_alerts.log';
    $entry = [
        'timestamp' => date('c'),
        'event' => $eventType,
        'ip' => $anonymous ? 'disembunyikan' : getClientIP(),
        'user_agent' => $anonymous ? 'disembunyikan' : ($_SERVER['HTTP_USER_AGENT'] ?? 'None'),
        'details' => $details
    ];

    $logLine = json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL;
    @file_put_contents($logFile, $logLine, FILE_APPEND | LOCK_EX);

    // Optional webhook notification (e.g. Discord, Slack, Telegram)
    $webhookUrl = getenv('SECURITY_WEBHOOK_URL') ?: ($_ENV['SECURITY_WEBHOOK_URL'] ?? '');
    if (!empty($webhookUrl) && filter_var($webhookUrl, FILTER_VALIDATE_URL)) {
        $payload = json_encode([
            'content' => "🚨 **[BAPAS SECURITY ALERT]** `{$eventType}` from IP `{$entry['ip']}`",
            'embeds' => [[
                'title' => "Security Incident: {$eventType}",
                'color' => 15158332,
                'fields' => [
                    ['name' => 'IP Address', 'value' => $entry['ip'], 'inline' => true],
                    ['name' => 'Timestamp', 'value' => $entry['timestamp'], 'inline' => true],
                    ['name' => 'Details', 'value' => substr(json_encode($details), 0, 1000)]
                ]
            ]]
        ]);

        $ch = curl_init($webhookUrl);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
        @curl_exec($ch);
        curl_close($ch);
    }
}

// 8. Admin IP Allowlist Checker
function checkAdminIpAllowed(): bool {
    $allowedIpsRaw = getenv('ADMIN_ALLOWED_IPS') ?: ($_ENV['ADMIN_ALLOWED_IPS'] ?? '');
    if (empty(trim($allowedIpsRaw))) {
        return true; // Whitelist not configured, allow default authentication flow
    }

    // Tidak ada pengecualian otomatis untuk 127.0.0.1: di belakang proxy lokal
    // tanpa TRUSTED_PROXIES semua pengunjung akan terbaca sebagai loopback.
    $clientIP = getClientIP();
    $allowedList = array_map('trim', explode(',', $allowedIpsRaw));
    if (in_array($clientIP, $allowedList)) {
        return true;
    }

    logSecurityAlert('ADMIN_IP_RESTRICTED_ACCESS_BLOCKED', ['ip' => $clientIP]);
    return false;
}