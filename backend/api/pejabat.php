<?php
// api/pejabat.php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/http.php';
applyCors();
requireMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

sendSecurityHeaders();

try {
    $db = getDB();
    $stmt = $db->query("SELECT id, nama, jabatan, foto_path, urutan FROM pejabat ORDER BY urutan ASC, id ASC");
    $pejabat = $stmt->fetchAll();

    echo json_encode([
        'success' => true,
        'data' => $pejabat
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    error_log("API Pejabat Error: " . $e->getMessage());
    http_response_code(500);
    $errorMsg = (defined('APP_ENV') && APP_ENV === 'production') 
        ? 'Gagal memuat data pejabat.' 
        : 'Gagal memuat data pejabat: ' . $e->getMessage();
    echo json_encode([
        'success' => false,
        'error' => $errorMsg
    ], JSON_UNESCAPED_UNICODE);
}
