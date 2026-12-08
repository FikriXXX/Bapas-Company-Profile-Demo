<?php
// config/env.php
// Pemuat .env tanpa dependensi. Dipisah dari security.php agar skrip CLI bisa
// membaca konfigurasi sebelum kunci enkripsi tersedia.

function loadEnvConfig(): void {
    static $loaded = false;
    if ($loaded) return;
    $loaded = true;

    $envFiles = [
        __DIR__ . '/../.env',
        __DIR__ . '/../../.env',
        __DIR__ . '/.env'
    ];

    foreach ($envFiles as $file) {
        if (file_exists($file) && is_readable($file)) {
            $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                $line = trim(preg_replace('/^\xEF\xBB\xBF/', '', $line));
                if ($line === '' || strpos($line, '#') === 0) continue;
                if (strpos($line, '=') !== false) {
                    list($name, $value) = explode('=', $line, 2);
                    $name = trim($name);
                    $value = trim($value);
                    // Strip surrounding quotes
                    if (preg_match('/^"(.*)"$/', $value, $m) || preg_match("/^'(.*)'$/", $value, $m)) {
                        $value = $m[1];
                    }
                    if (!array_key_exists($name, $_SERVER) && !array_key_exists($name, $_ENV)) {
                        putenv("$name=$value");
                        $_ENV[$name] = $value;
                        $_SERVER[$name] = $value;
                    }
                }
            }
            break;
        }
    }
}

function envValue(string $name, string $default = ''): string {
    loadEnvConfig();
    $value = getenv($name);
    if ($value === false || $value === '') {
        $value = $_ENV[$name] ?? '';
    }
    return $value === '' ? $default : (string)$value;
}

/**
 * Koneksi database menurut PERAN (hak berbeda, kredensial berbeda):
 *   'app'     (DB_USER/DB_PASS)                   runtime web: SELECT, INSERT, UPDATE, DELETE saja
 *   'migrate' (DB_MIGRATE_USER/DB_MIGRATE_PASS)   migrate.php, setup_complete_db.php, rotasi kunci: DDL
 *   'backup'  (DB_BACKUP_USER/DB_BACKUP_PASS)     backup_db.php: SELECT, LOCK TABLES, SHOW VIEW, TRIGGER
 * Peran migrate/backup yang belum diisi memakai kredensial 'app' (praktis di dev lokal;
 * di produksi hak 'app' yang terbatas akan membuat migrasi/backup gagal, itu disengaja).
 * Kunci 'fallback' = true bila kredensial peran itu belum diisi.
 */
function dbConfig(string $role = 'app'): array {
    $prefix = ['app' => 'DB_', 'migrate' => 'DB_MIGRATE_', 'backup' => 'DB_BACKUP_'][$role] ?? null;
    if ($prefix === null) throw new InvalidArgumentException("Peran database tidak dikenal: $role");
    $user = $prefix === 'DB_' ? '' : envValue($prefix . 'USER');
    $fallback = $role !== 'app' && $user === '';
    if ($role === 'app' || $fallback) {
        $user = envValue('DB_USER', 'root');
        $pass = envValue('DB_PASS', '');
    } else {
        $pass = envValue($prefix . 'PASS');
    }
    return [
        'host' => envValue('DB_HOST', '127.0.0.1'),
        'port' => envValue('DB_PORT', '3306'),
        'name' => envValue('DB_NAME', 'bapas_db'),
        'user' => $user,
        'pass' => $pass,
        'role' => $role,
        'fallback' => $fallback,
    ];
}

function isAbsolutePath(string $path): bool {
    return (bool)preg_match('~^(/|[A-Za-z]:[\\\\/])~', $path);
}

/**
 * Lokasi berkas kunci untuk DITULIS (generate_keys, rotate_encryption_key).
 * SECURITY_KEYS_FILE (path absolut, sebaiknya di luar webroot) didahulukan;
 * tanpa itu dipakai config/security_keys.php. Path relatif tidak pernah dipakai
 * untuk menulis; securityKeysFile() menolaknya.
 */
function securityKeysTarget(): string {
    $custom = envValue('SECURITY_KEYS_FILE');
    return isAbsolutePath($custom) ? $custom : __DIR__ . '/security_keys.php';
}

/**
 * Lokasi berkas kunci untuk DIBACA.
 * Produksi (APP_ENV=production atau tidak diisi): bila SECURITY_KEYS_FILE diisi
 * tetapi berkasnya tidak ada, tidak terbaca, atau tidak berisi APP_ENCRYPTION_KEY
 * base64 32-byte yang valid, aplikasi BERHENTI (fail closed); tidak ada fallback
 * diam-diam ke config/security_keys.php.
 * Non-produksi: jatuh ke config/security_keys.php dan mencatat peringatan.
 */
function securityKeysFile(): string {
    $target = securityKeysTarget();
    $legacy = __DIR__ . '/security_keys.php';
    $raw = envValue('SECURITY_KEYS_FILE');
    if ($raw === '') return $legacy;

    $problem = null;
    if (!isAbsolutePath($raw)) {
        $target = $raw;
        $problem = 'bukan path absolut';
    } elseif (!is_file($target) || !is_readable($target)) {
        $problem = 'tidak ditemukan atau tidak terbaca';
    } else {
        $key = readLegacyKeys($target)['APP_ENCRYPTION_KEY'] ?? '';
        if (strlen((string)base64_decode($key, true)) !== 32) {
            $problem = 'tidak berisi APP_ENCRYPTION_KEY base64 32-byte yang valid';
        }
    }
    if ($problem === null) return $target;

    $msg = "SECURITY_KEYS_FILE ($target) $problem.";
    if (strtolower(envValue('APP_ENV', 'production')) === 'production') {
        error_log('FATAL: ' . $msg . ' Aplikasi dihentikan (produksi tidak memakai fallback).');
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $msg . PHP_EOL);
            exit(1);
        }
        http_response_code(500);
        exit('Konfigurasi keamanan server belum lengkap.');
    }
    error_log($msg . ' Non-produksi: memakai config/security_keys.php.');
    return $legacy;
}

/**
 * Membaca nilai define() dari berkas kunci (lihat securityKeysFile()) TANPA menjalankannya,
 * sehingga nilai di .env bisa didahulukan.
 */
function readLegacyKeys(?string $file = null): array {
    $file = $file ?? securityKeysFile();
    if (!is_file($file) || !is_readable($file)) return [];
    $found = [];
    if (preg_match_all(
        '/^\s*define\(\s*([\'"])(APP_ENCRYPTION_KEY|APP_ENV|CSRF_SECRET)\1\s*,\s*([\'"])(.*?)\3\s*\)\s*;/m',
        (string)file_get_contents($file),
        $matches,
        PREG_SET_ORDER
    )) {
        foreach ($matches as $m) {
            $found[$m[2]] = $m[4];
        }
    }
    return $found;
}

/** Kunci dari .env; placeholder bawaan .env.example dianggap belum diisi. */
function envEncryptionKey(): string {
    $key = envValue('APP_ENCRYPTION_KEY');
    return strpos($key, 'GENERATE_') === 0 ? '' : $key;
}
