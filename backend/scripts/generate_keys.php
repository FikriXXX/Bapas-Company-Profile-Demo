<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/generate_keys.php - Membuat kunci enkripsi PERTAMA KALI.
// Menimpa kunci membuat seluruh data pengaduan tidak bisa dibaca lagi, karena
// itu skrip menolak bila kunci sudah ada. Gunakan rotate_encryption_key.php.
require_once __DIR__ . '/../config/env.php';

$keysFile = securityKeysTarget();
if (file_exists($keysFile) || file_exists(securityKeysFile()) || envEncryptionKey() !== '') {
    fwrite(STDERR, "Kunci enkripsi sudah ada (security_keys.php atau .env). Tidak ada yang diubah.\nUntuk mengganti kunci: php scripts/rotate_encryption_key.php\n");
    exit(1);
}
$key = base64_encode(random_bytes(32));
$fileContent = "<?php\n// config/security_keys.php - Sensitive Encryption Master Key (Do NOT commit to public repos)\ndefine('APP_ENCRYPTION_KEY', '$key');\ndefine('APP_ENV', 'production');\n";
// Mode 'x' gagal bila berkas sudah dibuat proses lain
$handle = @fopen($keysFile, 'x');
if ($handle === false || fwrite($handle, $fileContent) === false) {
    fwrite(STDERR, "Gagal menulis config/security_keys.php\n");
    exit(1);
}
fclose($handle);
if (!is_dir(__DIR__ . '/../logs')) {
    mkdir(__DIR__ . '/../logs', 0755, true);
}
echo "Key generated successfully ($keysFile). Cadangkan $keysFile di tempat terpisah.\n";
