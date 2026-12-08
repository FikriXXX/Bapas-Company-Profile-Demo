<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
require_once __DIR__ . '/../config/database.php';
$db = getDB();

$correctAddress = "Jalan Pembina I No. 2, Kelurahan Cipinang Muara, Kecamatan Jatinegara, Jakarta Timur";

$stmt = $db->prepare("UPDATE site_settings SET alamat = ? WHERE id = 1");
$stmt->execute([$correctAddress]);

echo "Updated site_settings address to: " . $correctAddress . "\n";
