<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/migrate_berita_slug.php - Menambah kolom berita yang belum ada, lalu
// membuat slug dari judul HANYA untuk artikel yang slug-nya masih sementara
// (berita-<id>). Slug yang sudah terbit tidak diubah.

require __DIR__ . '/migrate.php';
require_once __DIR__ . '/../config/text.php';

$db = getDB('migrate');
$rows = $db->query("SELECT id, judul, slug FROM berita ORDER BY id ASC")->fetchAll();
foreach ($rows as $row) {
    if ($row['slug'] !== 'berita-' . $row['id']) continue;
    $slug = uniqueSlug($db, 'berita', slugify($row['judul']), (int)$row['id']);
    $db->prepare("UPDATE berita SET slug = ? WHERE id = ?")->execute([$slug, $row['id']]);
    echo " - Artikel #{$row['id']} => $slug\n";
}
