<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/test_restore.php - Uji pemulihan cadangan ke database SEMENTARA.
//
// HANYA memulihkan ke database yang namanya berakhiran "_test" dan BUKAN database aplikasi
// (DB_NAME). Selain itu ditolak. Bila database tujuan sudah berisi tabel, ditolak kecuali
// --overwrite (tabel-tabelnya akan ditimpa). Jangan pernah mengarahkan ke database yang masih
// dipakai uji lain.
//
// Pemakaian:
//   php scripts/test_restore.php [berkas.sql.enc] [--target=nama_test] [--overwrite] [--drop-after]
//   - tanpa berkas: cadangan terbaru di BACKUP_DIR
//   - tujuan bawaan: RESTORE_TEST_DB atau "bapas_restore_test"
//   - --drop-after: hapus database tujuan setelah uji, HANYA bila database itu dibuat oleh uji ini
// Kredensial: peran 'migrate' (butuh CREATE DATABASE bila tujuan belum ada, atau hak penuh di tujuan).
// Keluaran: 0 = lulus, 1 = gagal, 2 = ditolak oleh pagar keamanan.
// Jadwal berkala (mis. mingguan) lewat cron; lihat PRODUCTION_HARDENING.md.

require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/backup.php';

$args = array_slice($argv, 1);
$flag = static fn(string $f): bool => in_array($f, $args, true);
$target = envValue('RESTORE_TEST_DB', 'bapas_restore_test');
$file = '';
foreach ($args as $a) {
    if (strpos($a, '--target=') === 0) $target = substr($a, 9);
    elseif (strpos($a, '--') !== 0) $file = $a;
}
$live = dbConfig()['name'];
if (!preg_match('/^[A-Za-z0-9]+(_[A-Za-z0-9]+)*_test$/', $target)) {
    fwrite(STDERR, "Ditolak: database tujuan '$target' harus berakhiran _test (huruf, angka, garis bawah).\n");
    exit(2);
}
if (strcasecmp($target, $live) === 0) {
    fwrite(STDERR, "Ditolak: database tujuan sama dengan database aplikasi ($live).\n");
    exit(2);
}

$pass = 0; $fail = 0;
function check(string $n, bool $ok, string $d = ''): void {
    global $pass, $fail; $ok ? $pass++ : $fail++;
    echo ($ok ? '  [OK]    ' : '  [GAGAL] ') . $n . ($ok || $d === '' ? '' : "  -> $d") . "\n";
}

if ($file === '') {
    $dir = envValue('BACKUP_DIR', dirname(__DIR__, 2) . '/backups/db');
    $all = array_filter(scandir($dir) ?: [], static fn($f) => backupFileTime($f) !== null);
    rsort($all);
    if (!$all) { fwrite(STDERR, "Tidak ada cadangan .sql.enc di $dir\n"); exit(1); }
    $file = $dir . '/' . $all[0];
}
if (!is_file($file)) { fwrite(STDERR, "Berkas tidak ada: $file\n"); exit(1); }
echo "Cadangan: $file\nTujuan  : $target (database aplikasi: $live tidak disentuh)\n\n";

$cfg = dbConfig('migrate');
if ($cfg['fallback']) fwrite(STDERR, "Catatan: DB_MIGRATE_USER belum diisi; memakai DB_USER.\n");
$tmpSql = tempnam(sys_get_temp_dir(), 'bapas_rst');
chmod($tmpSql, 0600);
$optFile = null;
$created = false;
$admin = null;
try {
    $raw = (string)file_get_contents($file);
    $sql = strncmp($raw, 'BAPASBK1', 8) === 0 ? decryptBytes(substr($raw, 8), base64_decode(APP_ENCRYPTION_KEY)) : null;
    check('cadangan terbuka dengan kunci aplikasi saat ini', $sql !== null);
    if ($sql === null) throw new RuntimeException('Cadangan tidak bisa dibuka (kunci berbeda atau berkas rusak).');
    file_put_contents($tmpSql, $sql);
    unset($sql, $raw);

    $manifest = is_file($file . '.json') ? json_decode((string)file_get_contents($file . '.json'), true) : null;
    if ($manifest && isset($manifest['sha256_enc'])) {
        check('checksum berkas sesuai manifest', hash_file('sha256', $file) === $manifest['sha256_enc']);
    }

    $admin = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};charset=utf8mb4", $cfg['user'], $cfg['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $exists = $admin->query('SHOW DATABASES LIKE ' . $admin->quote($target))->fetch() !== false;
    if ($exists) {
        $n = (int)$admin->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ' . $admin->quote($target))->fetchColumn();
        if ($n > 0 && !$flag('--overwrite')) {
            fwrite(STDERR, "Ditolak: $target sudah berisi $n tabel. Pakai --overwrite hanya bila isinya boleh ditimpa.\n");
            exit(2);
        }
    } else {
        $admin->exec("CREATE DATABASE `$target` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $created = true;
    }

    // Pemulihan: klien mysql bila ada (format apa pun), jika tidak PDO (format dump PHP kita)
    $mysqlBin = findDbBinary('mysql', 'MYSQL_BIN');
    if ($mysqlBin !== null) {
        $optFile = writeMysqlOptionFile($cfg);
        $proc = proc_open([$mysqlBin, "--defaults-extra-file=$optFile", $target], [0 => ['file', $tmpSql, 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $code = proc_close($proc);
        @unlink($optFile); $optFile = null;
        check('impor ke ' . $target . ' lewat klien mysql', $code === 0, trim($out));
    } else {
        $restore = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};dbname=$target;charset=utf8mb4", $cfg['user'], $cfg['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $ok = true; $err = '';
        foreach (preg_split('/;\r?\n/', (string)file_get_contents($tmpSql)) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '' || strpos($stmt, '--') === 0 && strpos($stmt, "\n") === false) continue;
            try { $restore->exec($stmt); } catch (Throwable $e) { $ok = false; $err = $e->getMessage(); break; }
        }
        check('impor ke ' . $target . ' lewat PDO (klien mysql tidak ditemukan)', $ok, $err);
    }

    $vdb = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};dbname=$target;charset=utf8mb4", $cfg['user'], $cfg['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $got = [];
    foreach ($vdb->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as [$t]) {
        $got[$t] = (int)$vdb->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    }
    ksort($got);
    check('database hasil pemulihan berisi tabel (' . count($got) . ')', count($got) > 0);
    foreach (['users', 'pengaduan', 'audit_log'] as $must) {
        check("tabel $must ada", array_key_exists($must, $got));
    }
    if ($manifest && isset($manifest['tables'])) {
        $want = $manifest['tables'];
        ksort($want);
        check('daftar tabel sama dengan manifest', array_keys($want) === array_keys($got), implode(',', array_diff(array_keys($want), array_keys($got))));
        $diff = [];
        foreach ($want as $t => $n) if (($got[$t] ?? -1) !== $n) $diff[] = "$t: manifest $n, pulih " . ($got[$t] ?? 'tidak ada');
        $strict = ($manifest['method'] ?? '') === 'pdo';
        if ($diff && !$strict) {
            echo "  [PERINGATAN] jumlah baris berbeda dari manifest (metode mysqldump: manifest diambil sesaat sebelum dump): " . implode('; ', $diff) . "\n";
        } else {
            check('jumlah baris tiap tabel sama dengan manifest', !$diff, implode('; ', $diff));
        }
    } else {
        echo "  [INFO] manifest tidak ada; jumlah baris tidak dibandingkan.\n";
    }
    if (($got['pengaduan'] ?? 0) > 0) {
        $row = $vdb->query('SELECT deskripsi_encrypted FROM pengaduan ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_NUM);
        check('data terenkripsi hasil pemulihan bisa didekripsi dengan kunci saat ini', decryptSensitiveData((string)$row[0]) !== null);
    }
    if ($flag('--drop-after')) {
        if ($created) {
            $admin->exec("DROP DATABASE `$target`");
            echo "  Database $target (dibuat oleh uji ini) dihapus.\n";
        } else {
            echo "  --drop-after diabaikan: $target sudah ada sebelum uji, tidak dihapus.\n";
        }
    }
} catch (Throwable $e) {
    $fail++;
    echo "  [GAGAL] " . $e->getMessage() . "\n";
} finally {
    @unlink($tmpSql);
    if ($optFile) @unlink($optFile);
}
echo "\nRingkasan: $pass lulus, $fail gagal. (Tujuan: $target)\n";
exit($fail === 0 ? 0 : 1);
