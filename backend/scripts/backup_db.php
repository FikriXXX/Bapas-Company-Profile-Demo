<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/backup_db.php - Cadangan database terenkripsi + rotasi.
//
// Pemakaian: php scripts/backup_db.php [--no-rotate]
//  - Memakai user BACKUP (DB_BACKUP_USER/DB_BACKUP_PASS; hak: SELECT, LOCK TABLES, SHOW VIEW, TRIGGER).
//  - mysqldump --single-transaction (snapshot konsisten untuk InnoDB) bila tersedia; bila tidak
//    (mis. shared hosting tanpa exec), dump PHP dengan START TRANSACTION WITH CONSISTENT SNAPSHOT.
//    Paksa lewat BACKUP_METHOD=mysqldump|pdo.
//  - Kata sandi dikirim lewat berkas opsi sementara (mode 600), BUKAN argumen perintah.
//  - Hasil dienkripsi dengan APP_ENCRYPTION_KEY (AES-256-GCM), disimpan di luar webroot,
//    izin 600, plus manifest .json (nama tabel dan jumlah baris, tanpa data) untuk uji restore.
//  - Rotasi harian/mingguan/bulanan: BACKUP_KEEP_DAILY=14, BACKUP_KEEP_WEEKLY=8, BACKUP_KEEP_MONTHLY=6.
//
// PENTING: cadangan tidak bisa dibuka tanpa APP_ENCRYPTION_KEY. Simpan kunci itu di tempat
// TERPISAH dari cadangan (jangan satu server/folder/penyimpanan yang sama).

require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/backup.php';

$cfg = dbConfig('backup');
$dbName = $cfg['name'];
if ($cfg['fallback']) {
    fwrite(STDERR, "Catatan: DB_BACKUP_USER belum diisi; memakai DB_USER. Di produksi buat user backup khusus (docs/sql/create_db_users.sql).\n");
}

$backupDir = envValue('BACKUP_DIR', dirname(__DIR__, 2) . '/backups/db');
if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true)) {
    fwrite(STDERR, "Folder cadangan tidak bisa dibuat: $backupDir. Atur BACKUP_DIR di .env.\n");
    exit(1);
}
@chmod($backupDir, 0700);
if (!is_file($backupDir . '/.htaccess')) {
    file_put_contents($backupDir . '/.htaccess', "Require all denied\n"); // lapisan tambahan bila di dalam webroot
}

$method = strtolower(envValue('BACKUP_METHOD', 'auto'));
$dumpBin = $method === 'pdo' ? null : findDbBinary('mysqldump', 'MYSQLDUMP_BIN');
if ($method === 'mysqldump' && $dumpBin === null) {
    fwrite(STDERR, "BACKUP_METHOD=mysqldump tetapi mysqldump tidak ditemukan (atur MYSQLDUMP_BIN).\n");
    exit(1);
}
$useDumpBin = $dumpBin !== null;

$stamp = date('Y-m-d_His');
$backupFile = "$backupDir/bapas_backup_{$stamp}.sql.enc";
$tmpSql = tempnam(sys_get_temp_dir(), 'bapas_sql');
chmod($tmpSql, 0600);
$optFile = null;
$pdoOpts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false];

/** Jumlah baris tiap tabel dasar. */
function tableCounts(PDO $pdo): array {
    $counts = [];
    foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as [$t]) {
        $counts[$t] = (int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    }
    ksort($counts);
    return $counts;
}

try {
    echo "=== BACKUP DATABASE BAPAS ($dbName) ===\n";
    $pdo = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};dbname=$dbName;charset=utf8mb4", $cfg['user'], $cfg['pass'], $pdoOpts);
    $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
    $toolVersion = 'php-pdo';

    if ($useDumpBin) {
        $counts = tableCounts($pdo); // snapshot dibuka tepat sebelum mysqldump
        $optFile = writeMysqlOptionFile($cfg);
        $help = (string)shell_exec(escapeshellarg($dumpBin) . ' --help 2>&1');
        $toolVersion = trim((string)shell_exec(escapeshellarg($dumpBin) . ' --version 2>&1'));
        $args = [$dumpBin, "--defaults-extra-file=$optFile", '--single-transaction', '--quick', '--triggers',
                 '--hex-blob', '--default-character-set=utf8mb4', "--result-file=$tmpSql"];
        if (strpos($help, 'no-tablespaces') !== false) $args[] = '--no-tablespaces'; // MySQL 8 tanpa hak PROCESS
        if (strtolower(envValue('BACKUP_ROUTINES')) === 'true') $args[] = '--routines';
        if (strtolower(envValue('BACKUP_EVENTS')) === 'true') $args[] = '--events';
        $args[] = $dbName;
        echo "Metode: mysqldump --single-transaction\n";
        $proc = proc_open($args, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes); // array: tanpa shell
        if (!is_resource($proc)) throw new RuntimeException('mysqldump tidak bisa dijalankan.');
        $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $code = proc_close($proc);
        @unlink($optFile); $optFile = null;
        $tail = (string)file_get_contents($tmpSql, false, null, max(0, filesize($tmpSql) - 400));
        if ($code !== 0 || strpos($tail, 'Dump completed') === false) {
            throw new RuntimeException('mysqldump gagal (kode ' . $code . '): ' . trim($stderr ?: $stdout));
        }
        $method = 'mysqldump';
    } else {
        echo "Metode: dump PHP dengan snapshot konsisten (" . ($method === 'pdo' ? 'BACKUP_METHOD=pdo' : 'mysqldump tidak ditemukan') . ")\n";
        $h = fopen($tmpSql, 'wb');
        fwrite($h, "-- Bapas Database Backup (php-pdo)\n-- Database: $dbName\n-- Generated: " . date('Y-m-d H:i:s') . "\n\n");
        fwrite($h, "SET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\nSET NAMES utf8mb4;\n\n");
        $counts = [];
        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        sort($tables);
        foreach ($tables as $table) {
            echo "  tabel: $table\n";
            $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
            fwrite($h, "DROP TABLE IF EXISTS `$table`;\n$create;\n\n");
            $rows = $pdo->query("SELECT * FROM `$table`");
            $batch = []; $n = 0; $cols = null;
            $flush = static function () use (&$batch, &$cols, $h, $table): void {
                if (!$batch) return;
                fwrite($h, "INSERT INTO `$table` (" . $cols . ") VALUES\n" . implode(",\n", $batch) . ";\n\n");
                $batch = [];
            };
            while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                // quote() meloloskan newline, sehingga tidak ada baris mentah di dalam nilai
                $cols ??= implode(', ', array_map(static fn($c) => "`$c`", array_keys($row)));
                $batch[] = '(' . implode(', ', array_map(static fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), array_values($row))) . ')';
                $n++;
                if (count($batch) >= 200) $flush();
            }
            $flush();
            $counts[$table] = $n;
        }
        fwrite($h, "SET FOREIGN_KEY_CHECKS=1;\n-- Dump completed\n");
        fclose($h);
        $method = 'pdo';
    }
    $pdo->exec('COMMIT');

    // Enkripsi ke berkas sementara lalu pindahkan, supaya berkas akhir tidak pernah setengah jadi
    $plain = (string)file_get_contents($tmpSql);
    $plainBytes = strlen($plain);
    $payload = 'BAPASBK1' . encryptBytes($plain, base64_decode(APP_ENCRYPTION_KEY));
    unset($plain);
    $part = $backupFile . '.part';
    $old = umask(0177);
    $ok = file_put_contents($part, $payload, LOCK_EX) !== false;
    umask($old);
    if (!$ok || !rename($part, $backupFile)) throw new RuntimeException('Berkas cadangan tidak bisa ditulis.');
    chmod($backupFile, 0600);

    $manifest = [
        'created_at' => date('c'), 'database' => $dbName, 'method' => $method, 'tool' => $toolVersion,
        'tables' => $counts, 'plain_bytes' => $plainBytes, 'enc_bytes' => filesize($backupFile),
        'sha256_enc' => hash_file('sha256', $backupFile),
    ];
    file_put_contents($backupFile . '.json', json_encode($manifest, JSON_PRETTY_PRINT));
    chmod($backupFile . '.json', 0600);

    echo "\n=== BACKUP BERHASIL ===\n";
    echo "Berkas  : $backupFile (" . round(filesize($backupFile) / 1024, 1) . " KB, izin 600)\n";
    echo "Metode  : $method; tabel: " . count($counts) . ", baris: " . array_sum($counts) . "\n";
    echo "Terenkripsi. Tanpa APP_ENCRYPTION_KEY yang sama cadangan TIDAK bisa dibuka: simpan kunci di tempat TERPISAH.\n";
    echo "Pulihkan: php scripts/decrypt_backup.php <berkas>; uji: DB_NAME=<db> php scripts/test_restore.php <berkas>\n";

    if (!in_array('--no-rotate', $argv ?? [], true)) {
        $keepD = (int)envValue('BACKUP_KEEP_DAILY', '14');
        $keepW = (int)envValue('BACKUP_KEEP_WEEKLY', '8');
        $keepM = (int)envValue('BACKUP_KEEP_MONTHLY', '6');
        $r = rotateBackups($backupDir, $keepD, $keepW, $keepM, true);
        echo "Rotasi (harian $keepD, mingguan $keepW, bulanan $keepM): dipertahankan " . count($r['keep']) . ", dihapus " . count($r['delete']) . ".\n";
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->exec('ROLLBACK');
    @unlink($backupFile . '.part');
    echo "Backup GAGAL: " . $e->getMessage() . "\n";
    exit(1);
} finally {
    @unlink($tmpSql);
    if ($optFile) @unlink($optFile);
}
