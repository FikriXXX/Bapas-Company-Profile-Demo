<?php
// config/http.php - CORS berbasis allowlist dan validasi metode HTTP untuk endpoint publik.
require_once __DIR__ . '/env.php';

/** Origin yang boleh memanggil API dari situs lain; kosong = tidak ada header CORS sama sekali. */
function corsAllowedOrigins(): array {
    $list = array_map('trim', explode(',', envValue('CORS_ALLOWED_ORIGINS')));
    return array_values(array_filter($list, static fn($o) => $o !== '' && $o !== '*'));
}

/**
 * Pasang header CORS hanya bila Origin permintaan persis sama dengan salah satu isi
 * CORS_ALLOWED_ORIGINS (contoh: https://situs.go.id, tanpa garis miring akhir).
 * Tanpa daftar, tidak ada header CORS: hanya same-origin (frontend satu domain dengan API).
 * Preflight OPTIONS dijawab 204 dan eksekusi dihentikan.
 */
function applyCors(array $methods = ['GET', 'HEAD', 'OPTIONS'], string $headers = 'Content-Type'): void {
    $origins = corsAllowedOrigins();
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origins) {
        header('Vary: Origin');
        if ($origin !== '' && in_array($origin, $origins, true)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Access-Control-Allow-Methods: ' . implode(', ', $methods));
            header('Access-Control-Allow-Headers: ' . $headers);
            header('Access-Control-Max-Age: 600');
        }
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        header('Allow: ' . implode(', ', $methods));
        exit;
    }
}

/** Tolak metode di luar daftar dengan 405 + header Allow. OPTIONS dianggap sudah ditangani applyCors(). */
function requireMethod(array $allowed): void {
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if (in_array($method, $allowed, true) || $method === 'OPTIONS') return;
    http_response_code(405);
    header('Allow: ' . implode(', ', $allowed));
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Metode request tidak diizinkan.']);
    exit;
}
