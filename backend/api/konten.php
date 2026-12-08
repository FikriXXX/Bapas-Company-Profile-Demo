<?php
// api/konten.php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/http.php';
applyCors();
requireMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

sendSecurityHeaders();

try {
    $db = getDB();
    $halaman = trim($_GET['halaman'] ?? '');

    $sql = "SELECT section_key, judul_label, konten, gambar_path, halaman, updated_at FROM halaman_konten";
    $params = [];

    if (!empty($halaman)) {
        $sql .= " WHERE halaman = ? OR halaman = 'global'";
        $params[] = $halaman;
    }

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // Map by section_key for easy key-value frontend consumption
    $mapped = [];
    foreach ($rows as $r) {
        $mapped[$r['section_key']] = $r['konten'];
        if (!empty($r['gambar_path'])) {
            $mapped[$r['section_key'] . '_gambar'] = $r['gambar_path'];
        }
    }

    echo json_encode([
        'success' => true,
        'data' => $mapped,
        'raw' => $rows
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    error_log("API Konten Error: " . $e->getMessage());
    http_response_code(500);
    $errorMsg = (defined('APP_ENV') && APP_ENV === 'production') 
        ? 'Gagal memuat konten halaman.' 
        : 'Gagal memuat konten halaman: ' . $e->getMessage();
    echo json_encode([
        'success' => false,
        'error' => $errorMsg
    ], JSON_UNESCAPED_UNICODE);
}
