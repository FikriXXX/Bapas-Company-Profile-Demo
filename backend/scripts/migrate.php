<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/migrate.php - Memperbarui database yang sudah ada tanpa menghapus data.
// Pemakaian: php scripts/backup_db.php  lalu  php scripts/migrate.php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/schema.php';

/** Mengenkripsi ulang data lama ke format yang mendeteksi perubahan (v2). */
function upgradeStoredSecrets(PDO $db, callable $log): void {
    $columns = ['nama_encrypted', 'identitas_encrypted', 'kontak_encrypted', 'deskripsi_encrypted'];
    $converted = 0;
    $unreadable = 0;
    $db->beginTransaction();
    try {
        $rows = $db->query('SELECT id, ' . implode(', ', $columns) . ' FROM pengaduan')->fetchAll();
        foreach ($rows as $row) {
            foreach ($columns as $column) {
                $old = $row[$column];
                if ($old === null || $old === '' || strncmp($old, CIPHER_PREFIX, 3) === 0) continue;
                $plain = decryptSensitiveData($old);
                $new = $plain === null ? null : encryptSensitiveData($plain);
                // Data yang tidak terbaca dibiarkan apa adanya
                if ($new === null || decryptSensitiveData($new) !== $plain) {
                    $unreadable++;
                    continue;
                }
                $db->prepare("UPDATE pengaduan SET $column = ? WHERE id = ?")->execute([$new, $row['id']]);
                $converted++;
            }
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    if ($converted) $log("Isian pengaduan dikonversi ke enkripsi baru: $converted.");
    if ($unreadable) $log("PERINGATAN: $unreadable isian pengaduan tidak bisa dibuka dengan kunci ini dan tidak diubah.");

    // Rahasia 2FA yang masih polos
    if (ensureTotpColumn($db)) {
        $users = $db->query("SELECT id, totp_secret FROM users WHERE totp_secret IS NOT NULL AND totp_secret <> ''")->fetchAll();
        $secured = 0;
        foreach ($users as $user) {
            if (strncmp($user['totp_secret'], CIPHER_PREFIX, 3) === 0) continue;
            $db->prepare('UPDATE users SET totp_secret = ?, updated_at = updated_at WHERE id = ?')
               ->execute([encryptSensitiveData($user['totp_secret']), $user['id']]);
            $secured++;
        }
        if ($secured) $log("Rahasia 2FA dienkripsi: $secured akun.");
    }

    // Jejak alamat IP pada laporan lama tidak dibutuhkan lagi
    $cleared = $db->exec('UPDATE pengaduan SET ip_hash = NULL WHERE ip_hash IS NOT NULL');
    if ($cleared) $log("Jejak IP dihapus dari $cleared laporan pengaduan.");
}

try {
    $log = static function (string $m): void { echo " - $m\n"; };
    $db = getDB('migrate'); // hak DDL; user aplikasi (runtime) tidak punya CREATE/ALTER
    applySchema($db, $log);
    upgradeStoredSecrets($db, $log);
    echo "Migrasi selesai.\n";
} catch (Exception $e) {
    echo "Migrasi gagal: " . $e->getMessage() . "\n";
    exit(1);
}
