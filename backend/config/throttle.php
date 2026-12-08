<?php
// config/throttle.php - Batas kirim formulir pengaduan tanpa mengaitkan laporan
// dengan alamat IP pelapor.
//
// Hitungan disimpan terpisah dari tabel pengaduan, dikunci dengan HMAC memakai
// rahasia acak harian. Baris dan rahasia dibuang setelah jendelanya berakhir,
// sehingga alamat IP tidak bisa ditelusuri lagi.

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/schema.php';

/** [nama jendela, panjang dalam detik, batas kiriman] */
const BATAS_ADUAN = [['10menit', 600, 3], ['harian', 86400, 10]];

function throttleDir(): string {
    return __DIR__ . '/../storage/throttle';
}

/** Rahasia hari ini. Rahasia hari-hari sebelumnya dihapus. */
function throttleSecret(): string {
    $dir = throttleDir();
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $file = $dir . '/rahasia-' . date('Ymd');

    foreach (glob($dir . '/rahasia-*') ?: [] as $old) {
        if (basename($old) !== basename($file)) @unlink($old);
    }
    if (!is_file($file)) {
        @file_put_contents($file, bin2hex(random_bytes(32)), LOCK_EX);
    }
    $secret = is_file($file) ? trim((string)file_get_contents($file)) : '';
    if (strlen($secret) === 64) return $secret;

    error_log('Folder storage/throttle tidak bisa ditulis; rahasia batas kirim diturunkan dari kunci aplikasi.');
    return hash_hmac('sha256', 'throttle-' . date('Ymd'), APP_ENCRYPTION_KEY);
}

function purgeThrottle(PDO $db): void {
    ensureThrottleTable($db);
    $db->prepare('DELETE FROM batas_kirim WHERE berakhir <= ?')->execute([date('Y-m-d H:i:s')]);
}

/**
 * Hitungan untuk satu pengirim. Panggil di dalam kunci 'aduan'.
 * 'penuh' berisi nama jendela yang batasnya sudah tercapai, atau null.
 */
function complaintQuota(PDO $db, string $ip): array {
    purgeThrottle($db);
    $secret = throttleSecret();
    $now = time();
    $quota = ['penuh' => null, 'baris' => []];
    $find = $db->prepare('SELECT jumlah FROM batas_kirim WHERE kunci = ?');
    foreach (BATAS_ADUAN as [$name, $length, $limit]) {
        // Jendela tetap: kelipatan 10 menit, dan hari kalender
        $start = $length >= 86400 ? strtotime('today') : $now - ($now % $length);
        $key = hash_hmac('sha256', "$name|$start|$ip", $secret);
        $find->execute([$key]);
        if ((int)$find->fetchColumn() >= $limit && $quota['penuh'] === null) {
            $quota['penuh'] = $name;
        }
        $quota['baris'][] = [$key, date('Y-m-d H:i:s', $start + $length)];
    }
    return $quota;
}

function recordComplaintQuota(PDO $db, array $quota): void {
    $upsert = $db->prepare('INSERT INTO batas_kirim (kunci, jumlah, berakhir) VALUES (?, 1, ?) ON DUPLICATE KEY UPDATE jumlah = jumlah + 1');
    foreach ($quota['baris'] as $row) {
        $upsert->execute($row);
    }
}
