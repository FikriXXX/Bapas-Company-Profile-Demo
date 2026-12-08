<?php
// config/backup.php - Pola nama, rotasi, dan pencarian alat untuk backup database.

const BACKUP_NAME_PATTERN = '/^bapas_backup_(\d{4})-(\d{2})-(\d{2})_(\d{2})(\d{2})(\d{2})\.sql\.enc$/';

/** Waktu pembuatan dari nama berkas cadangan, atau null bila bukan berkas cadangan kita. */
function backupFileTime(string $name): ?int {
    if (!preg_match(BACKUP_NAME_PATTERN, $name, $m)) return null;
    $t = mktime((int)$m[4], (int)$m[5], (int)$m[6], (int)$m[2], (int)$m[3], (int)$m[1]);
    return $t === false ? null : $t;
}

/**
 * Pilih cadangan yang DIPERTAHANKAN (bapas_backup_*.sql.enc saja; berkas lain diabaikan):
 *   - harian  : terbaru per hari, sebanyak $daily hari terakhir
 *   - mingguan: terbaru per minggu ISO, sebanyak $weekly minggu terakhir
 *   - bulanan : terbaru per bulan, sebanyak $monthly bulan terakhir
 * Cadangan paling baru selalu dipertahankan. Semua angka 0 = jangan hapus apa pun.
 * @param string[] $names nama berkas
 * @return string[] nama yang dipertahankan
 */
function selectBackupsToKeep(array $names, int $daily, int $weekly, int $monthly): array {
    $items = [];
    foreach ($names as $n) {
        $t = backupFileTime($n);
        if ($t !== null) $items[$n] = $t;
    }
    if (!$items) return [];
    if ($daily <= 0 && $weekly <= 0 && $monthly <= 0) return array_keys($items);
    arsort($items); // terbaru dulu
    $keep = [array_key_first($items) => true];
    foreach ([['Y-m-d', $daily], ['o-W', $weekly], ['Y-m', $monthly]] as [$fmt, $limit]) {
        if ($limit <= 0) continue;
        $seen = [];
        foreach ($items as $n => $t) {
            $bucket = date($fmt, $t);
            if (isset($seen[$bucket])) continue; // sudah ada yang lebih baru di bucket ini
            if (count($seen) >= $limit) break;
            $seen[$bucket] = true;
            $keep[$n] = true;
        }
    }
    return array_keys($keep);
}

/**
 * Terapkan rotasi di satu folder. Hanya menyentuh bapas_backup_*.sql.enc beserta berkas
 * manifest .json pendampingnya; berkas lain (cadangan lama, .sql) TIDAK disentuh.
 * @return array{keep:string[],delete:string[]}
 */
function rotateBackups(string $dir, int $daily, int $weekly, int $monthly, bool $apply): array {
    $names = [];
    foreach (scandir($dir) ?: [] as $f) {
        if (backupFileTime($f) !== null) $names[] = $f;
    }
    $keep = selectBackupsToKeep($names, $daily, $weekly, $monthly);
    $delete = array_values(array_diff($names, $keep));
    if ($apply) {
        foreach ($delete as $f) {
            @unlink($dir . '/' . $f);
            @unlink($dir . '/' . $f . '.json');
        }
    }
    return ['keep' => $keep, 'delete' => $delete];
}

/** Cari program (mysqldump/mysql): env, lalu PATH, lalu lokasi umum XAMPP/Laragon. */
function findDbBinary(string $name, string $envVar): ?string {
    $custom = envValue($envVar);
    if ($custom !== '') return is_file($custom) ? $custom : null;
    $exts = DIRECTORY_SEPARATOR === chr(92) ? ['.exe', ''] : [''];
    $dirs = array_filter(explode(PATH_SEPARATOR, (string)getenv('PATH')));
    if (DIRECTORY_SEPARATOR === chr(92)) {
        array_push($dirs, 'C:'.chr(92).'xampp'.chr(92).'mysql'.chr(92).'bin', 'D:'.chr(92).'xampp'.chr(92).'mysql'.chr(92).'bin', 'C:'.chr(92).'laragon'.chr(92).'bin'.chr(92).'mysql'.chr(92).'current'.chr(92).'bin');
    }
    foreach ($dirs as $d) {
        foreach ($exts as $e) {
            $p = rtrim($d, '/'.chr(92)) . DIRECTORY_SEPARATOR . $name . $e;
            if (is_file($p)) return $p;
        }
    }
    return null;
}

/**
 * Berkas opsi MySQL sementara (mode 600) agar kata sandi TIDAK muncul di argumen perintah
 * (terlihat di daftar proses). Hapus dengan unlink() segera setelah dipakai.
 */
function writeMysqlOptionFile(array $cfg): string {
    $path = tempnam(sys_get_temp_dir(), 'bapas_my');
    if ($path === false) throw new RuntimeException('Berkas opsi sementara tidak bisa dibuat.');
    chmod($path, 0600); // sebelum rahasia ditulis
    $q = static fn(string $v): string => '"' . addcslashes($v, "\\\"") . '"';
    $body = "[client]\nuser=" . $q($cfg['user']) . "\npassword=" . $q($cfg['pass']) .
            "\nhost=" . $q($cfg['host']) . "\nport=" . (int)$cfg['port'] . "\ndefault-character-set=utf8mb4\n";
    if (file_put_contents($path, $body) === false) {
        @unlink($path);
        throw new RuntimeException('Berkas opsi sementara tidak bisa ditulis.');
    }
    return $path;
}
