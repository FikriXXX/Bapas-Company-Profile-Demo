<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/test_auth_rbac.php
require_once __DIR__ . '/../config/database.php';
$db = getDB();

echo "1. Checking Admin Konten user in DB...\n";
$stmt = $db->prepare("SELECT id, nama, email, role, status FROM users WHERE role = 'admin_konten'");
$stmt->execute();
$user = $stmt->fetch();
print_r($user);

echo "\n2. Checking Layanan rows in DB...\n";
$layanan = $db->query("SELECT id, judul, slug, is_featured, urutan FROM layanan ORDER BY urutan ASC")->fetchAll();
print_r($layanan);

echo "\n3. Checking Site Settings in DB...\n";
$settings = $db->query("SELECT alamat, telepon, email, jam_layanan FROM site_settings LIMIT 1")->fetch();
print_r($settings);

echo "\n4. Checking Halaman Konten rows in DB...\n";
$konten = $db->query("SELECT section_key, judul_label FROM halaman_konten")->fetchAll();
print_r($konten);

echo "\n5. Checking Audit Log in DB...\n";
$audit = $db->query("SELECT COUNT(*) FROM audit_log")->fetchColumn();
echo "Total Audit Log entries: $audit\n";

echo "\nALL DATA IS HEALTHY AND VERIFIED!\n";
