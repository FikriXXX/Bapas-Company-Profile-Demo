<?php
// backend/api/unduh_dokumen.php - Secure Document Download Handler with Original Filename

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/access.php';

sendSecurityHeaders();

require_once __DIR__ . '/../config/http.php';
requireMethod(['GET', 'HEAD']);

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(400);
    die("Parameter ID dokumen tidak valid.");
}

$db = getDB();

// Only a fully authenticated, still-valid admin session may download unpublished drafts.
$isAdmin = adminSessionCan($db, 'informasi_publik'); // draf hanya untuk yang berhak modul PPID

if ($isAdmin) {
    $stmt = $db->prepare("SELECT * FROM informasi_publik WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
} else {
    $stmt = $db->prepare("SELECT * FROM informasi_publik WHERE id = ? AND status = 'published' LIMIT 1");
    $stmt->execute([$id]);
}

$doc = $stmt->fetch();
if (!$doc) {
    http_response_code(404);
    die("Dokumen tidak ditemukan atau belum dipublikasikan.");
}

if (empty($doc['file_path'])) {
    http_response_code(404);
    die("Informasi publik ini tidak memiliki berkas lampiran yang dapat diunduh.");
}

// Path-traversal guard: the resolved file must live inside /uploads.
$uploadsRoot = realpath(__DIR__ . '/../uploads');
$filePath = realpath(__DIR__ . '/..' . $doc['file_path']);
if ($filePath === false || $uploadsRoot === false || strpos($filePath, $uploadsRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($filePath)) {
    http_response_code(404);
    die("Berkas fisik dokumen tidak ditemukan di server.");
}

// Content-Type mapping
// Tipe mengikuti berkas sebenarnya, bukan isian formulir
$ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
$contentTypes = [
    'pdf' => 'application/pdf',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
];
$contentType = $contentTypes[$ext] ?? 'application/octet-stream';

$downloadName = $doc['file_name_original'] ?: basename($filePath);
$downloadName = str_replace(['"', "\r", "\n"], '', $downloadName);

// Unduhan oleh ADMIN dicatat (siapa dan dokumen mana, tanpa isi berkas). Unduhan
// publik atas dokumen terbit tidak dicatat.
if ($isAdmin && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    require_once __DIR__ . '/../admin/includes/audit.php';
    logAuditChange('informasi_publik', (int)$doc['id'], 'unduh_admin', null, 'status ' . $doc['status'], 'update', (int)($_SESSION['admin_user_id'] ?? 0) ?: null);
}

if (ob_get_level()) {
    ob_end_clean();
}

header('Content-Description: File Transfer');
header('Content-Type: ' . $contentType);
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Transfer-Encoding: binary');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($filePath));

readfile($filePath);
exit;
