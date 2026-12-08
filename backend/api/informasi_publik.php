<?php
// backend/api/informasi_publik.php - Public REST API for PPID Official Documents

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/http.php';
applyCors();
requireMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

sendSecurityHeaders();

$search = trim($_GET['search'] ?? $_GET['q'] ?? '');

$query = "SELECT id, judul, deskripsi, file_path, file_type, file_size, file_name_original, tanggal_publish, updated_at 
          FROM informasi_publik 
          WHERE status = 'published'";
$params = [];

if (!empty($search)) {
    $query .= " AND (judul LIKE ? OR deskripsi LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$query .= " ORDER BY id ASC";

try {
    $stmt = getDB()->prepare($query);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} catch (Exception $e) {
    error_log('API Informasi Publik Error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Gagal memuat daftar dokumen.']);
    exit;
}

function formatFileSize(?int $bytes): ?string {
    if (!$bytes || $bytes <= 0) return null; // ukuran tidak diketahui: jangan dikarang
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 0) . ' KB';
    }
    return $bytes . ' B';
}

$data = [];

foreach ($rows as $row) {
    $hasFile = !empty($row['file_path']);
    $fileType = strtoupper($row['file_type'] ?: 'PDF');
    $sizeFormatted = formatFileSize((int)($row['file_size'] ?? 0));

    $data[] = [
        'id' => (int)$row['id'],
        'name' => $row['judul'],
        'judul' => $row['judul'],
        'type' => $fileType,
        'size' => $sizeFormatted,
        'deskripsi' => $row['deskripsi'],
        'has_file' => $hasFile,
        'file_name_original' => $row['file_name_original'],
        'download_url' => $hasFile ? ('/api/unduh_dokumen.php?id=' . $row['id']) : null
    ];
}

echo json_encode([
    'success' => true,
    'total' => count($data),
    'data' => $data
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
