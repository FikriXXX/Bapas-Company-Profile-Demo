<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
$dirs = [__DIR__ . '/../api', __DIR__ . '/../config', __DIR__ . '/../admin'];
$cleaned = 0;

foreach ($dirs as $dir) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
    foreach ($files as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $content = file_get_contents($file->getPathname());
            if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
                $content = substr($content, 3);
                file_put_contents($file->getPathname(), $content);
                echo "Cleaned BOM from: " . $file->getPathname() . "\n";
                $cleaned++;
            }
        }
    }
}
echo "BOM Check Complete. Files cleaned: $cleaned\n";
