<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
require_once __DIR__ . '/../config/database.php';
$db = getDB();
$cols = $db->query("SHOW COLUMNS FROM site_settings")->fetchAll();
print_r($cols);
$data = $db->query("SELECT * FROM site_settings")->fetchAll();
print_r($data);
