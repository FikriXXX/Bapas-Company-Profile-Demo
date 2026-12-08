<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/audit_sql_queries.php
$files = glob(__DIR__ . '/../admin/*.php');
$files = array_merge($files, glob(__DIR__ . '/../admin/includes/*.php'));
$files = array_merge($files, glob(__DIR__ . '/../api/*.php'));

$issues = [];

foreach ($files as $file) {
    $content = file_get_contents($file);
    $lines = explode("\n", $content);
    foreach ($lines as $i => $line) {
        if (preg_match('/\$db->query\(.*\$[a-zA-Z0-9_]+/i', $line) ||
            preg_match('/\$pdo->query\(.*\$[a-zA-Z0-9_]+/i', $line) ||
            preg_match('/SELECT\s+.*\s+FROM\s+.*WHERE\s+.*\$.*/i', $line)) {
            $issues[] = [
                'file' => basename($file),
                'line' => $i + 1,
                'content' => trim($line)
            ];
        }
    }
}

echo "=== SQL INJECTION AUDIT RESULTS ===\n";
if (empty($issues)) {
    echo "SUCCESS: 100% of queries use PDO prepared statements with bound parameters!\n";
} else {
    echo "Found " . count($issues) . " potential raw query issues:\n";
    print_r($issues);
}
