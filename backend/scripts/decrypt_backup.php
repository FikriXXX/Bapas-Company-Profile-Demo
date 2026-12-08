<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/decrypt_backup.php - Membuka cadangan database terenkripsi untuk dipulihkan.
//
// Pemakaian: php scripts/decrypt_backup.php berkas.sql.enc [hasil.sql]
// Hasilnya berisi data asli: hapus segera setelah diimpor.

require_once __DIR__ . '/../config/security.php';

$source = $argv[1] ?? '';
if ($source === '' || !is_file($source)) {
    fwrite(STDERR, "Pemakaian: php scripts/decrypt_backup.php berkas.sql.enc [hasil.sql]\n");
    exit(1);
}
$target = $argv[2] ?? preg_replace('/\.enc$/', '', $source);
if ($target === $source || file_exists($target)) {
    fwrite(STDERR, "Berkas tujuan sudah ada, tidak ditimpa: $target\n");
    exit(1);
}

$data = (string)file_get_contents($source);
$sql = strncmp($data, 'BAPASBK1', 8) === 0 ? decryptBytes(substr($data, 8), base64_decode(APP_ENCRYPTION_KEY)) : null;
if ($sql === null) {
    fwrite(STDERR, "Gagal: bukan cadangan terenkripsi, berkas rusak, atau kunci berbeda dari saat cadangan dibuat.\n");
    exit(1);
}
file_put_contents($target, $sql);
echo "Cadangan dibuka: $target\nHapus berkas ini setelah selesai dipulihkan.\n";
