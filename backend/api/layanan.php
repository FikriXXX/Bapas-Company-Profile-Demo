<?php
// api/layanan.php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/http.php';
applyCors();
requireMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

sendSecurityHeaders();

try {
    $db = getDB();
    $stmt = $db->query("SELECT id, judul, slug, icon_name, deskripsi_singkat, konten_detail, is_featured, urutan, updated_at FROM layanan ORDER BY urutan ASC, id ASC");
    $layanan = $stmt->fetchAll();

    echo json_encode([
        'success' => true,
        'data' => $layanan
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    error_log("API Layanan Error: " . $e->getMessage());
    http_response_code(500);
    $errorMsg = (defined('APP_ENV') && APP_ENV === 'production') 
        ? 'Gagal memuat daftar layanan.' 
        : 'Gagal memuat daftar layanan: ' . $e->getMessage();
    echo json_encode([
        'success' => false,
        'error' => $errorMsg
    ], JSON_UNESCAPED_UNICODE);
}
