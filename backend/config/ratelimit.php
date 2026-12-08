<?php
// config/ratelimit.php - Penghitung batas laju serba guna (jendela tetap).
// Kunci disimpan sebagai HMAC (tanpa alamat IP mentah). Pemanggil memberi kunci yang SUDAH
// dinormalisasi (mis. clientLimitKey(): IPv6 = /64).
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/schema.php';

/**
 * Catat satu kejadian lalu kembalikan true bila masih di bawah/pada batas.
 * Jendela tetap: di batas jendela bisa lolos hingga 2x $limit sesaat.
 */
function rateLimitHit(PDO $db, string $bucket, string $key, int $limit, int $windowSec): bool {
    ensureRateLimitTable($db);
    $start = intdiv(time(), $windowSec) * $windowSec;
    $hash = hash_hmac('sha256', $bucket . '|' . $key, APP_ENCRYPTION_KEY);
    $db->prepare('INSERT INTO rate_limit (bucket, key_hash, window_start, hits) VALUES (?, ?, ?, 1)
                  ON DUPLICATE KEY UPDATE hits = hits + 1')->execute([$bucket, $hash, $start]);
    $s = $db->prepare('SELECT hits FROM rate_limit WHERE bucket = ? AND key_hash = ? AND window_start = ?');
    $s->execute([$bucket, $hash, $start]);
    $hits = (int)$s->fetchColumn();
    if (random_int(1, 200) === 1) { // pembersihan sesekali, di luar jalur kritis
        $db->prepare('DELETE FROM rate_limit WHERE window_start < ?')->execute([time() - 86400]);
    }
    return $hits <= $limit;
}
