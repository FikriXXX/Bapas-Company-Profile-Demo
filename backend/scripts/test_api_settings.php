<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
$json = file_get_contents('http://127.0.0.1:8000/api/settings.php');
echo $json . "\n";
