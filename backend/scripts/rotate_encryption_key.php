<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/rotate_encryption_key.php
// Generates a fresh APP_ENCRYPTION_KEY, re-encrypts every encrypted column in
// `pengaduan` inside one transaction, verifies the result, then stores the new
// key in config/security_keys.php. The previous file is kept as
// config/security_keys.php.old until you delete it.
//
// Usage: php scripts/rotate_encryption_key.php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/schema.php';

$columns = ['nama_encrypted', 'identitas_encrypted', 'kontak_encrypted', 'deskripsi_encrypted'];

/** Teks asli; false bila isinya tidak bisa dibuka dengan kunci tersebut. */
function decWith(string $key, ?string $c) {
    if ($c === null || $c === '') return null;
    return decryptWithKey($c, $key) ?? false;
}
function encWith(string $key, ?string $p): ?string {
    return encryptWithKey($p, $key);
}

$keysFile = securityKeysFile();
if (envEncryptionKey() !== '') {
    exit("APP_ENCRYPTION_KEY berasal dari .env. Rotasi manual: ganti nilainya di .env setelah re-enkripsi.\n");
}
if (!is_file($keysFile) || !is_writable($keysFile)) {
    exit("config/security_keys.php tidak ditemukan / tidak bisa ditulis.\n");
}

$oldKey = base64_decode(APP_ENCRYPTION_KEY, true);
$newKeyB64 = base64_encode(random_bytes(32));
$newKey = base64_decode($newKeyB64);

$db = getDB('migrate'); // juga memperlebar kolom bila perlu (ALTER)
// DDL dilakukan sebelum transaksi dimulai
ensureTotpColumn($db);
$rows = $db->query('SELECT id, ' . implode(', ', $columns) . ' FROM pengaduan')->fetchAll();

$db->beginTransaction();
try {
    $upd = $db->prepare('UPDATE pengaduan SET ' . implode(' = ?, ', $columns) . ' = ? WHERE id = ?');
    foreach ($rows as $r) {
        $vals = [];
        foreach ($columns as $col) {
            $plain = decWith($oldKey, $r[$col]);
            if ($plain === false) {
                throw new RuntimeException("Baris #{$r['id']} kolom $col tidak bisa didekripsi dengan kunci lama. Dibatalkan.");
            }
            $new = encWith($newKey, $plain);
            if (decWith($newKey, $new) !== $plain) {
                throw new RuntimeException("Verifikasi gagal pada baris #{$r['id']}. Dibatalkan.");
            }
            $vals[] = $new;
        }
        $vals[] = $r['id'];
        $upd->execute($vals);
    }

    // Rahasia 2FA juga terenkripsi dengan kunci ini
    $secrets = $db->query("SELECT id, totp_secret FROM users WHERE totp_secret IS NOT NULL AND totp_secret <> ''")->fetchAll();
    if ($secrets && !ensureTotpColumn($db)) {
        throw new RuntimeException('Kolom users.totp_secret terlalu sempit. Jalankan scripts/migrate.php dulu.');
    }
    // ALTER TABLE mengakhiri transaksi, jadi pastikan masih berada di dalamnya
    if (!$db->inTransaction()) $db->beginTransaction();
    foreach ($secrets as $u) {
        $stored = $u['totp_secret'];
        $plain = strncmp($stored, CIPHER_PREFIX, 3) === 0 ? decWith($oldKey, $stored) : $stored;
        if ($plain === false) {
            throw new RuntimeException("Rahasia 2FA pengguna #{$u['id']} tidak bisa dibuka. Dibatalkan.");
        }
        $db->prepare('UPDATE users SET totp_secret = ? WHERE id = ?')->execute([encWith($newKey, $plain), $u['id']]);
    }

    // Persist the new key BEFORE committing; restore the old file if anything fails.
    $oldContents = file_get_contents($keysFile);
    if (!copy($keysFile, $keysFile . '.old')) {
        throw new RuntimeException('Gagal membuat cadangan security_keys.php.old');
    }
    $newContents = preg_replace(
        "/define\\('APP_ENCRYPTION_KEY',\\s*'[^']*'\\);/",
        "define('APP_ENCRYPTION_KEY', '" . $newKeyB64 . "');",
        $oldContents,
        1,
        $count
    );
    if ($count !== 1 || file_put_contents($keysFile, $newContents, LOCK_EX) === false) {
        throw new RuntimeException('Gagal menulis kunci baru ke security_keys.php');
    }

    $db->commit();
    echo "Berhasil: " . count($rows) . " baris pengaduan dienkripsi ulang dengan kunci baru.\n";
    echo "Kunci baru disimpan di $keysFile. Cadangan kunci lama: $keysFile.old\n";
    echo "Hapus file .old setelah memastikan panel Pengaduan terbaca normal.\n";
    echo "Cadangan database lama (.sql.enc) hanya bisa dibuka dengan kunci lama. Buat cadangan baru sekarang.\n";
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    if (isset($oldContents)) file_put_contents($keysFile, $oldContents, LOCK_EX);
    fwrite(STDERR, 'GAGAL: ' . $e->getMessage() . "\n");
    exit(1);
}
