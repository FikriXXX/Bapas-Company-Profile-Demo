<?php
// api/kontak_submit.php - Handle Public Contact Messages & Inquiries
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/schema.php';
require_once __DIR__ . '/../config/turnstile.php';

sendSecurityHeaders();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'message' => 'Metode request tidak diizinkan.'], JSON_UNESCAPED_UNICODE);
    exit;
}

requireSameOriginJsonPost();

// Cap body size (64 KB) to avoid memory abuse
$rawInput = (string)file_get_contents('php://input', false, null, 0, 65536);
$input = json_decode($rawInput, true);
if (!is_array($input)) {
    $input = $_POST;
}
// Drop non-scalar values (arrays/objects) to avoid TypeErrors on trim()
$input = array_map(fn($v) => is_scalar($v) ? $v : '', (array)$input);

// Honeypot check
$honeypot = trim($input['website_url'] ?? '');
if (!empty($honeypot)) {
    echo json_encode(['success' => true, 'message' => 'Pesan Anda berhasil dikirim.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// CAPTCHA (hanya bila Turnstile diaktifkan di .env); sebelum batas kirim dan DB
requireTurnstile($input, 'kontak');

$name = trim($input['name'] ?? '');
$email = trim($input['email'] ?? '');
$phone = trim($input['phone'] ?? '');
$subject = trim($input['subject'] ?? 'Pertanyaan Umum');
$message = trim(normalizeNewlines((string)($input['message'] ?? '')));

if (empty($name) || empty($email) || empty($message)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Nama, email, dan pesan wajib diisi.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (mb_strlen($name) > 150 || mb_strlen($email) > 150 || mb_strlen($phone) > 50 || mb_strlen($subject) > 150 || mb_strlen($message) > 5000) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Isian terlalu panjang. Pesan maksimal 5.000 karakter.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Format alamat email tidak valid.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $db = getDB();

    // Dibuat otomatis bila belum ada; dibaca petugas di /admin/pesan.php
    ensureContactTable($db);

    // Kunci sumber: IPv4 apa adanya, IPv6 dipotong ke /64 (berganti alamat dalam satu /64 tidak menghindari batas)
    $clientIP = clientLimitKey();

    // Rate limit: max 5 messages per hour per IP
    // Dikunci agar permintaan serentak tidak lolos dari pemeriksaan yang sama
    if (!acquireLock($db, 'kontak:' . $clientIP)) {
        http_response_code(429);
        echo json_encode(['success' => false, 'message' => BUSY_MESSAGE], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $chkStmt = $db->prepare("SELECT COUNT(*) FROM pesan_kontak WHERE ip_address = ? AND created_at > NOW() - INTERVAL 1 HOUR");
    $chkStmt->execute([$clientIP]);
    if ((int)$chkStmt->fetchColumn() >= 5) {
        http_response_code(429);
        echo json_encode(['success' => false, 'message' => 'Terlalu banyak pengiriman pesan. Silakan coba kembali dalam 1 jam.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmt = $db->prepare("INSERT INTO pesan_kontak (nama, email, telepon, subjek, pesan, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
    $stmt->execute([$name, $email, $phone, $subject, $message, $clientIP]);
    releaseLock($db, 'kontak:' . $clientIP);

    echo json_encode([
        'success' => true,
        'message' => 'Terima kasih. Pesan Anda telah berhasil terkirim ke Sekretariat Layanan Bapas Kelas I Jakarta Timur/Utara.'
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log("Kontak Submit Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Terjadi gangguan sistem. Silakan coba lagi nanti.'], JSON_UNESCAPED_UNICODE);
}

