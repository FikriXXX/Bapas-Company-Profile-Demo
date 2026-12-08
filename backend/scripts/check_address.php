<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
require_once __DIR__ . '/../config/database.php';
$db = getDB();
$rows = $db->query("SELECT id, alamat FROM site_settings")->fetchAll();
print_r($rows);
