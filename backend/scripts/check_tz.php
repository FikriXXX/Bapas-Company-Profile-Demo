<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
require_once __DIR__ . '/../config/database.php';
$db = getDB();
$mysqlNow = $db->query("SELECT NOW()")->fetchColumn();
$phpNow = date('Y-m-d H:i:s');
echo "MySQL NOW: $mysqlNow\n";
echo "PHP NOW  : $phpNow\n";
