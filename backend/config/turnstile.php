<?php
// config/turnstile.php - Cloudflare Turnstile (CAPTCHA) opsional untuk formulir publik.
// Aktif hanya bila TURNSTILE_SITE_KEY dan TURNSTILE_SECRET_KEY keduanya terisi.
// Dimatikan sementara tanpa menghapus kunci: TURNSTILE_ENABLED=false.
//
// Pencocokan respons siteverify (mencegah token dari situs/formulir lain dipakai di sini):
//   - hostname: harus ada di TURNSTILE_HOSTNAMES (daftar dipisah koma), atau bila kosong
//     host dari APP_URL. Bila keduanya kosong pemeriksaan dilewati (dicatat di log).
//   - action: tiap formulir mengirim action tetap ('pengaduan', 'kontak'); respons harus
//     cocok. Aksi dikunci di sisi server lewat requireTurnstile($input, '<action>').
// PERINGATAN: kunci uji Cloudflare (1x0000..., 2x0000..., 3x0000...) selalu lolos/gagal
// dan TIDAK BOLEH dipakai di produksi. Jangan menaruhnya di .env.example.
require_once __DIR__ . '/env.php';

function turnstileEnabled(): bool {
    if (in_array(strtolower(envValue('TURNSTILE_ENABLED')), ['0', 'false', 'off', 'no'], true)) return false;
    return envValue('TURNSTILE_SITE_KEY') !== '' && envValue('TURNSTILE_SECRET_KEY') !== '';
}

function turnstileSiteKey(): string {
    return turnstileEnabled() ? envValue('TURNSTILE_SITE_KEY') : '';
}

/** Host yang boleh muncul di respons siteverify. */
function turnstileExpectedHosts(): array {
    $hosts = array_map('trim', explode(',', envValue('TURNSTILE_HOSTNAMES')));
    $hosts = array_filter($hosts);
    if (!$hosts && ($appUrl = envValue('APP_URL')) !== '') {
        $h = parse_url($appUrl, PHP_URL_HOST);
        if ($h) $hosts = [$h];
    }
    return array_map('strtolower', array_values($hosts));
}

/**
 * Verifikasi token ke Cloudflare. Fail closed: bila aktif dan verifikasi gagal atau
 * Cloudflare tidak terjangkau, kiriman ditolak. Alamat IP pengunjung SENGAJA tidak
 * dikirim (laporan pengaduan tidak boleh bisa ditelusuri ke pelapor).
 * @return array{ok:bool,status:int,message:string}
 */
function verifyTurnstile(string $token, ?string $expectedAction = null): array {
    if (!turnstileEnabled()) return ['ok' => true, 'status' => 200, 'message' => ''];

    $token = trim($token);
    if ($token === '' || strlen($token) > 2048) {
        return ['ok' => false, 'status' => 400, 'message' => 'Selesaikan verifikasi keamanan terlebih dahulu.'];
    }
    if (!function_exists('curl_init')) {
        error_log('Turnstile aktif tetapi ekstensi cURL tidak tersedia.');
        return ['ok' => false, 'status' => 503, 'message' => 'Verifikasi keamanan sedang tidak tersedia. Silakan coba lagi nanti.'];
    }

    $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['secret' => envValue('TURNSTILE_SECRET_KEY'), 'response' => $token]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    $body = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    $res = is_string($body) ? json_decode($body, true) : null;
    if (!is_array($res)) {
        error_log('Turnstile siteverify gagal: ' . ($err ?: 'respons tidak valid'));
        return ['ok' => false, 'status' => 503, 'message' => 'Verifikasi keamanan sedang tidak tersedia. Silakan coba lagi nanti.'];
    }
    if (empty($res['success'])) {
        return ['ok' => false, 'status' => 400, 'message' => 'Verifikasi keamanan gagal atau kedaluwarsa. Silakan ulangi.'];
    }

    $hosts = turnstileExpectedHosts();
    if ($hosts) {
        if (!in_array(strtolower((string)($res['hostname'] ?? '')), $hosts, true)) {
            error_log('Turnstile: hostname respons tidak cocok (' . substr((string)($res['hostname'] ?? ''), 0, 100) . ').');
            return ['ok' => false, 'status' => 400, 'message' => 'Verifikasi keamanan gagal atau kedaluwarsa. Silakan ulangi.'];
        }
    } else {
        static $warned = false;
        if (!$warned) { $warned = true; error_log('Turnstile: TURNSTILE_HOSTNAMES dan APP_URL kosong, hostname tidak diperiksa.'); }
    }
    if ($expectedAction !== null && (string)($res['action'] ?? '') !== $expectedAction) {
        error_log('Turnstile: action respons tidak cocok.');
        return ['ok' => false, 'status' => 400, 'message' => 'Verifikasi keamanan gagal atau kedaluwarsa. Silakan ulangi.'];
    }
    return ['ok' => true, 'status' => 200, 'message' => ''];
}

/** Hentikan permintaan dengan JSON bila verifikasi gagal. */
function requireTurnstile(array $input, ?string $action = null): void {
    $r = verifyTurnstile((string)($input['turnstile_token'] ?? ''), $action);
    if ($r['ok']) return;
    http_response_code($r['status']);
    echo json_encode(['success' => false, 'message' => $r['message'], 'captcha_required' => true], JSON_UNESCAPED_UNICODE);
    exit;
}
