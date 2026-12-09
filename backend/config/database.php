<?php
// config/database.php
// Central Database Connection configuration for Bapas Jakarta Timur/Utara (Production-Hardened)

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/security.php';

/**
 * Koneksi PDO. Tanpa argumen = peran 'app' (hak minimum) yang dipakai seluruh kode web.
 * Skrip migrasi memakai getDB('migrate'). Lihat dbConfig() di env.php.
 */
function getDB(string $role = 'app'): PDO {
    static $pdos = [];
    $pdo = $pdos[$role] ?? null;
    if ($pdo === null) {
        $cfg = dbConfig($role);
        ['host' => $host, 'port' => $port, 'name' => $db, 'user' => $user, 'pass' => $pass] = $cfg;
        if ($cfg['fallback'] && PHP_SAPI === 'cli') {
            fwrite(STDERR, "Catatan: DB_" . strtoupper($role) . "_USER belum diisi; memakai DB_USER (hak terbatas dapat membuat operasi ini gagal).
");
        }
        // Web produksi tidak boleh berjalan sebagai root (server dev lokal dan CLI dikecualikan)
        if ($role === 'app' && PHP_SAPI !== 'cli' && PHP_SAPI !== 'cli-server' && APP_ENV === 'production' && strtolower($user) === 'root') {
            abortSecurityConfig('DB_USER tidak boleh root di produksi. Buat user aplikasi dengan hak SELECT, INSERT, UPDATE, DELETE saja (docs/sql/create_db_users.sql).');
        }
        $charset = 'utf8mb4';

        $dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+07:00'"
        ];
        // DB terkelola (mis. TiDB Cloud) mewajibkan TLS: DB_SSL=1, DB_SSL_CA opsional.
        if (envValue('DB_SSL') === '1') {
            $options[PDO::MYSQL_ATTR_SSL_CA] = envValue('DB_SSL_CA', '/etc/ssl/certs/ca-certificates.crt');
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }

        try {
            $pdo = new PDO($dsn, $user, $pass, $options);
            $pdos[$role] = $pdo;
        } catch (PDOException $e) {
            error_log("Database connection failed: " . $e->getMessage());
            logSecurityAlert('DB_CONNECTION_ERROR', ['error' => $e->getMessage()]);

            $isApi = (!empty($_SERVER['REQUEST_URI']) && str_contains($_SERVER['REQUEST_URI'], '/api/')) || 
                     (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));

            if ($isApi && !headers_sent()) {
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => false,
                    'error' => 'Layanan basis data sedang dalam pemeliharaan atau tidak dapat dijangkau.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (php_sapi_name() === 'cli') {
                throw $e;
            }

            if (APP_ENV === 'production') {
                http_response_code(503);
                // Tanpa <style>/style="" inline agar lolos CSP style-src 'self'.
                die("<!DOCTYPE html><html lang='id'><head><meta charset='UTF-8'><title>503 Gangguan Sistem</title><link rel='stylesheet' href='/admin/assets/admin.css'></head><body class='ip-blocked-body'><div class='ip-blocked-card'><h2>503 Layanan Sementara Tidak Tersedia</h2><p>Terjadi gangguan koneksi basis data. Silakan hubungi administrator sistem Bapas.</p></div></body></html>");
            } else {
                http_response_code(500);
                die("Database connection failed: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
            }
        }
    }
    return $pdo;
}