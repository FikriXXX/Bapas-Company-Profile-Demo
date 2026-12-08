<?php
// scripts/prelaunch_audit.php
// Production Hardening & Pre-Launch Verification Script for Bapas Jakarta Timur/Utara

if (php_sapi_name() !== 'cli') {
    die("This tool can only be run via CLI for security reasons.\n");
}

echo "====================================================================\n";
echo "  BAPAS JAKARTA TIMUR/UTARA - PRODUCTION PRE-LAUNCH HARDENING AUDIT \n";
echo "====================================================================\n\n";

$issues = [];
$warnings = [];
$passed = [];

// 1. Check .gitignore
$gitignorePath = file_exists(__DIR__ . '/../../.gitignore') ? __DIR__ . '/../../.gitignore' : __DIR__ . '/../.gitignore';
if (file_exists($gitignorePath)) {
    $gi = file_get_contents($gitignorePath);
    if (strpos($gi, '.env') !== false && strpos($gi, 'security_keys.php') !== false && strpos($gi, 'backups') !== false) {
        $passed[] = "[PASS] .gitignore exists and properly excludes .env, security keys, and backups.";
    } else {
        $warnings[] = "[WARN] .gitignore exists but might be missing exclusions for .env or backups.";
    }
} else {
    $issues[] = "[FAIL] .gitignore is missing!";
}

// 2. Check robots.txt
$robotsPath = file_exists(__DIR__ . '/../robots.txt') ? __DIR__ . '/../robots.txt' : __DIR__ . '/../../frontend/public/robots.txt';
if (file_exists($robotsPath)) {
    $rbt = file_get_contents($robotsPath);
    if (strpos($rbt, 'Disallow: /admin/') !== false) {
        $passed[] = "[PASS] robots.txt exists and disallows /admin/ from search crawlers.";
    } else {
        $warnings[] = "[WARN] robots.txt exists but does not disallow /admin/.";
    }
} else {
    $issues[] = "[FAIL] robots.txt is missing in web root.";
}

// 3. Check .htaccess and uploads/.htaccess
if (file_exists(__DIR__ . '/../.htaccess')) {
    $hta = file_get_contents(__DIR__ . '/../.htaccess');
    if (strpos($hta, 'Options -Indexes') !== false && strpos($hta, 'X-Frame-Options') !== false) {
        $passed[] = "[PASS] Root .htaccess exists with 'Options -Indexes' and Security Headers.";
    } else {
        $warnings[] = "[WARN] Root .htaccess may be missing directory indexing or security header directives.";
    }
} else {
    $warnings[] = "[WARN] Root .htaccess is missing (Required if hosting on Apache).";
}

if (file_exists(__DIR__ . '/../uploads/.htaccess')) {
    $upHta = file_get_contents(__DIR__ . '/../uploads/.htaccess');
    if (strpos($upHta, 'RemoveHandler') !== false || strpos($upHta, 'Denied') !== false) {
        $passed[] = "[PASS] uploads/.htaccess exists and blocks server-side script execution (Anti-Webshell).";
    } else {
        $warnings[] = "[WARN] uploads/.htaccess exists but may not restrict PHP execution.";
    }
} else {
    $issues[] = "[FAIL] uploads/.htaccess is missing! Uploaded files might execute arbitrary code.";
}

// 4. Check Environment & Security Configuration
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

if (defined('APP_ENV') && APP_ENV === 'production') {
    $passed[] = "[PASS] APP_ENV is set to 'production'.";
} else {
    $warnings[] = "[WARN] APP_ENV is currently '" . (defined('APP_ENV') ? APP_ENV : 'undefined') . "'. Ensure it is set to 'production' on live server.";
}

if (ini_get('display_errors') === '0' || ini_get('display_errors') === '') {
    $passed[] = "[PASS] PHP display_errors is OFF.";
} else {
    $warnings[] = "[WARN] PHP display_errors is ON (" . ini_get('display_errors') . "). In production, it must be OFF.";
}

if (defined('APP_ENCRYPTION_KEY') && APP_ENCRYPTION_KEY === 'qCFAYDsS2Qfelnk3L+ov5zbrIHaSIa0Gkw3m9sE4UBQ=') {
    $warnings[] = "[WARN] APP_ENCRYPTION_KEY is using the development fallback key! Run 'php scripts/generate_production_secrets.php' and set a fresh key in .env for production.";
} else {
    $passed[] = "[PASS] APP_ENCRYPTION_KEY is configured with custom secret.";
}

// 5. Check Database Connection & Default Admin Password
try {
    $db = getDB();
    $passed[] = "[PASS] Database connection to MySQL succeeded.";

    // Check if any account still uses a password that was ever shipped in the code
    $defaults = DEFAULT_PASSWORDS;
    $weak = [];
    foreach ($db->query("SELECT email, password_hash FROM users WHERE status = 'aktif'")->fetchAll() as $account) {
        foreach ($defaults as $candidate) {
            if (password_verify($candidate, $account['password_hash'])) {
                $weak[] = $account['email'];
                break;
            }
        }
    }
    if ($weak) {
        $issues[] = "[FAIL] Kata sandi bawaan masih aktif pada: " . implode(', ', $weak) . ". Ganti sebelum publik.";
    } else {
        $passed[] = "[PASS] Tidak ada akun aktif yang memakai kata sandi bawaan.";
    }

    $noTotp = $db->query("SELECT email FROM users WHERE status = 'aktif' AND role = 'super_admin' AND totp_enabled = 0")->fetchAll(PDO::FETCH_COLUMN);
    if ($noTotp) {
        $issues[] = "[FAIL] 2FA belum aktif untuk Super Admin: " . implode(', ', $noTotp) . ". Aktifkan lewat menu Autentikasi 2FA.";
    } else {
        $passed[] = "[PASS] Semua Super Admin aktif memakai 2FA.";
    }

    foreach (['batas_kirim', 'informasi_publik', 'pesan_kontak', 'pengaduan', 'login_attempts', 'failed_logins'] as $table) {
        if (!$db->query("SHOW TABLES LIKE '$table'")->fetch()) {
            $issues[] = "[FAIL] Tabel $table belum ada. Jalankan scripts/migrate.php.";
        }
    }
} catch (Exception $e) {
    $warnings[] = "[WARN] Could not audit database users: " . $e->getMessage();
}

// 6. Check Backups
$backupDir = envValue('BACKUP_DIR', dirname(__DIR__, 2) . '/backups/db');
$backups = glob($backupDir . '/*.sql.enc');
if (!empty($backups)) {
    $latestBackup = basename(end($backups));
    $passed[] = "[PASS] Database backup archive found: $latestBackup";
} else {
    $warnings[] = "[WARN] Belum ada cadangan database. Jalankan 'php scripts/backup_db.php' sebelum online.";
}
if (glob(__DIR__ . '/../backups/*.sql') || glob($backupDir . '/*.sql')) {
    $issues[] = "[FAIL] Ada cadangan SQL tanpa enkripsi. Pindahkan keluar server atau hapus.";
}

// Output Results
echo "PASSED CHECKS (" . count($passed) . "):\n";
foreach ($passed as $p) echo "  $p\n";

if (!empty($warnings)) {
    echo "\nWARNINGS / ACTION ITEMS (" . count($warnings) . "):\n";
    foreach ($warnings as $w) echo "  $w\n";
}

if (!empty($issues)) {
    echo "\nCRITICAL ISSUES (" . count($issues) . "):\n";
    foreach ($issues as $iss) echo "  $iss\n";
}

echo "\n====================================================================\n";
if (empty($issues)) {
    echo "  PRE-LAUNCH HARDENING AUDIT STATUS: HEALTHY / READY FOR DEPLOYMENT \n";
} else {
    echo "  PRE-LAUNCH HARDENING AUDIT STATUS: ATTENTION REQUIRED             \n";
}
echo "====================================================================\n";