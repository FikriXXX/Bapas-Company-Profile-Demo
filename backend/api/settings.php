<?php
// api/settings.php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/http.php';
applyCors();
requireMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

sendSecurityHeaders();

try {
    $db = getDB();
    $stmt = $db->query("SELECT alamat, telepon, email, jam_layanan, google_maps_embed_url, link_instagram, link_facebook, updated_at FROM site_settings LIMIT 1");
    $settings = $stmt->fetch() ?: [];

    echo json_encode([
        'success' => true,
        'data' => $settings
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    error_log("API Settings Error: " . $e->getMessage());
    http_response_code(500);
    $errorMsg = (defined('APP_ENV') && APP_ENV === 'production') 
        ? 'Gagal memuat pengaturan situs.' 
        : 'Gagal memuat pengaturan situs: ' . $e->getMessage();
    echo json_encode([
        'success' => false,
        'error' => $errorMsg
    ], JSON_UNESCAPED_UNICODE);
}
