<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/strip_upload_metadata.php - Membuang metadata (lokasi GPS dll.) dari
// gambar yang SUDAH terunggah. Tanpa --apply hanya melaporkan.

require_once __DIR__ . '/../admin/includes/upload.php';

$apply = in_array('--apply', $argv ?? [], true);
$root = realpath(__DIR__ . '/../uploads');
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
$count = 0;
foreach ($files as $file) {
    $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][strtolower($file->getExtension())] ?? null;
    if (!$mime) continue;
    $original = file_get_contents($file->getPathname());
    $clean = stripImageMetadata($original, $mime);
    if ($clean === null || $clean === $original) continue;
    $count++;
    echo ($apply ? "Dibersihkan: " : "Mengandung metadata: ") . substr($file->getPathname(), strlen($root) + 1) . "\n";
    if ($apply) file_put_contents($file->getPathname(), $clean, LOCK_EX);
}
echo "$count berkas" . ($apply ? " diperbarui." : ". Tambahkan --apply untuk membersihkan.") . "\n";
