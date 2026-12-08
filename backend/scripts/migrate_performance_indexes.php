<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/migrate_performance_indexes.php - digantikan oleh migrate.php (satu definisi skema).
require __DIR__ . '/migrate.php';
