<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/migrate_admupdate.php - digantikan oleh setup_complete_db.php (satu definisi skema).
require __DIR__ . '/setup_complete_db.php';
