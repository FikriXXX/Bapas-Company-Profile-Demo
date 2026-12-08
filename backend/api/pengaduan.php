<?php
// api/pengaduan.php - Secure Public Complaint Submission (UU PDP Compliant & Hardened against Abuse)
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/throttle.php';
require_once __DIR__ . '/../config/turnstile.php';

sendSecurityHeaders();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'message' => 'Metode request tidak diizinkan.']);
    exit;
}

// Decode JSON or Form-Data
requireSameOriginJsonPost();

// Cap body size (64 KB) to avoid memory abuse
$rawInput = (string)file_get_contents('php://input', false, null, 0, 65536);
$input = json_decode($rawInput, true);
if (!is_array($input)) {
    $input = $_POST;
}
// Drop non-scalar values (arrays/objects) to avoid TypeErrors on trim()
$input = array_map(fn($v) => is_scalar($v) ? $v : '', (array)$input);

// 1. HONEYPOT ANTI-SPAM FILTER
// Real users will never fill this field because it is visually hidden
$honeypot = trim($input['website_url'] ?? ($input['hp_field'] ?? ''));
if (!empty($honeypot)) {
    logSecurityAlert('PENGADUAN_BOT_HONEYPOT_TRIGGERED', [
        'honeypot_value' => substr($honeypot, 0, 50)
    ], true);
    // Return simulated success to trick automated spam bots without storing payload
    echo json_encode([
        'success' => true,
        'message' => 'Laporan pengaduan Anda berhasil diterima.',
        'ticket_number' => 'BAPAS-' . date('ym') . '-' . strtoupper(bin2hex(random_bytes(3))),
        'is_anonymous' => false
    ]);
    exit;
}

// 2. SUBMISSION TIME-CHECK (Anti-Instant Bot Submit)
// Form submission under 2.5 seconds is typical of automated script bots
$formLoadedAt = isset($input['form_loaded_at']) ? (int)$input['form_loaded_at'] : 0;
if ($formLoadedAt > 0) {
    $elapsedMs = (int)(microtime(true) * 1000) - $formLoadedAt;
    // Only flag if non-negative (to prevent clock skew false-positives) and under 2000ms
    if ($elapsedMs >= 0 && $elapsedMs < 2000) {
        logSecurityAlert('PENGADUAN_INSTANT_BOT_DETECTED', [
            'elapsed_ms' => $elapsedMs
        ], true);
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Aktivitas otomatis terdeteksi. Silakan coba kembali secara manual.']);
        exit;
    }
}

// 2b. CAPTCHA (hanya bila Turnstile diaktifkan di .env); token tidak memuat identitas pelapor
requireTurnstile($input, 'pengaduan');

// 3. VALIDATE & SANITIZE INPUTS
$isAnonymous = !empty($input['is_anonymous']) && ($input['is_anonymous'] === true || $input['is_anonymous'] === '1' || $input['is_anonymous'] === 1) ? 1 : 0;
$nama = $isAnonymous ? null : trim($input['name'] ?? '');
$identitas = $isAnonymous ? null : trim($input['identity'] ?? '');
$kontak = $isAnonymous ? null : trim($input['phone'] ?? '');
$kategori = trim($input['category'] ?? 'Petugas');
$deskripsi = trim($input['description'] ?? '');

if (empty($deskripsi)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Uraian detail laporan wajib diisi.']);
    exit;
}

if (mb_strlen($deskripsi) > 10000 || mb_strlen((string)$nama) > 150 || mb_strlen((string)$identitas) > 32 || mb_strlen((string)$kontak) > 50) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Isian terlalu panjang. Uraian laporan maksimal 10.000 karakter.']);
    exit;
}

if (!$isAnonymous && (empty($nama) || empty($identitas) || empty($kontak))) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Nama, NIK, dan nomor kontak wajib diisi jika bukan laporan anonim.']);
    exit;
}

// Allowed categories
$allowedCategories = ['Petugas', 'Pungli', 'Fasilitas', 'Prosedur', 'Lainnya'];
if (!in_array($kategori, $allowedCategories, true)) {
    $kategori = 'Lainnya';
}

// Generate Unique Tracking Ticket Number
$ticketNumber = 'BAPAS-' . date('ym') . '-' . strtoupper(bin2hex(random_bytes(3)));

// 4. ENCRYPT SENSITIVE DATA AT REST (UU PDP Compliant AES-256-GCM)
$namaEnc = $nama ? encryptSensitiveData($nama) : null;
$identitasEnc = $identitas ? encryptSensitiveData($identitas) : null;
$kontakEnc = $kontak ? encryptSensitiveData($kontak) : null;
$deskripsiEnc = encryptSensitiveData($deskripsi);

// Retention period: Default 1 year from submission
$retentionUntil = date('Y-m-d H:i:s', strtotime('+1 year'));

// 5. BATAS KIRIM PER ALAMAT (3 per 10 menit, 10 per hari)
// Laporan tidak menyimpan alamat IP dalam bentuk apa pun; hitungannya terpisah
// dan sementara. Kunci global membuat periksa-lalu-simpan tidak bisa disalip.
$db = getDB();
if (!acquireLock($db, 'aduan', 10)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => BUSY_MESSAGE]);
    exit;
}
$quota = complaintQuota($db, clientLimitKey()) /* IPv6 = /64 */;
if ($quota['penuh'] !== null) {
    logSecurityAlert('PENGADUAN_RATE_LIMIT', ['jendela' => $quota['penuh']], true);
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => $quota['penuh'] === 'harian'
            ? 'Batas maksimal aduan harian telah tercapai. Silakan hubungi layanan pengaduan esok hari.'
            : 'Terlalu banyak laporan dikirim dalam waktu singkat. Demi keamanan, silakan tunggu 10 menit sebelum mengirim kembali.'
    ]);
    exit;
}

$stmt = $db->prepare("
    INSERT INTO pengaduan (
        ticket_number,
        nama_encrypted,
        identitas_encrypted,
        kontak_encrypted,
        kategori,
        deskripsi_encrypted,
        is_anonymous,
        status, 
        created_at,
        retention_until
    ) VALUES (?, ?, ?, ?, ?, ?, ?, 'baru', NOW(), ?)
");

$stmt->execute([
    $ticketNumber,
    $namaEnc,
    $identitasEnc,
    $kontakEnc,
    $kategori,
    $deskripsiEnc,
    $isAnonymous,
    $retentionUntil
]);
recordComplaintQuota($db, $quota);
releaseLock($db, 'aduan');

echo json_encode([
    'success' => true,
    'message' => 'Laporan pengaduan Anda berhasil diterima dan disimpan secara aman dengan enkripsi data terstandar.',
    'ticket_number' => $ticketNumber,
    'is_anonymous' => (bool)$isAnonymous,
    'retention_info' => 'Data disimpan secara terenkripsi sesuai UU Perlindungan Data Pribadi (UU PDP).'
]);