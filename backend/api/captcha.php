<?php
// api/captcha.php - Memberi tahu frontend apakah Turnstile aktif (site key bersifat publik).
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/http.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/turnstile.php';

applyCors();
sendSecurityHeaders();
requireMethod(['GET', 'HEAD']);

// Pembatas ringan per sumber (/64); gagal-buka bila penghitung bermasalah (endpoint ini tidak sensitif)
require_once __DIR__ . '/../config/ratelimit.php';
try {
    if (!rateLimitHit(getDB(), 'captcha', clientLimitKey(), 60, 60)) {
        http_response_code(429);
        header('Retry-After: 60');
        echo json_encode(['success' => false, 'message' => 'Terlalu banyak permintaan.']);
        exit;
    }
} catch (PDOException $e) {
    error_log('captcha rate limit: ' . $e->getMessage());
}

header('Cache-Control: public, max-age=300');
echo json_encode(['success' => true, 'enabled' => turnstileEnabled(), 'site_key' => turnstileSiteKey()]);
