<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
$files = [
    __DIR__ . '/../scripts/setup_complete_db.php',
    __DIR__ . '/../scripts/migrate_seed.php',
    __DIR__ . '/../scripts/migrate_admupdate.php',
];

$oldAddr = 'Jl. Cipinang Baru Raya No. 22, RT.08/RW.02, Cipinang, Kec. Pulo Gadung, Kota Jakarta Timur, DKI Jakarta 13240';
$correctAddr = 'Jalan Pembina I No. 2, Kelurahan Cipinang Muara, Kecamatan Jatinegara, Jakarta Timur';

foreach ($files as $file) {
    if (file_exists($file)) {
        $content = file_get_contents($file);
        if (strpos($content, 'Cipinang Baru') !== false) {
            $content = str_replace($oldAddr, $correctAddr, $content);
            $content = str_replace('Jl. Cipinang Baru Raya No. 22, Cipinang, Pulo Gadung, Jakarta Timur', $correctAddr, $content);
            file_put_contents($file, $content);
            echo "Updated " . basename($file) . "\n";
        }
    }
}
echo "Migration seed scripts checked.\n";
