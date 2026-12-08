<?php
// admin/includes/auth.php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/security.php';
require_once __DIR__ . '/../../config/access.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/flash.php';
require_once __DIR__ . '/audit.php';

// Send security headers on all admin pages
sendSecurityHeaders();

// IP Allowlist Defense-in-Depth Check
if (!checkAdminIpAllowed()) {
    http_response_code(403);
    $cssV = (int)@filemtime(__DIR__ . '/../assets/admin.css');
    die("<!DOCTYPE html><html lang='id'><head><meta charset='UTF-8'><title>403 Akses Dibatasi - Admin Page</title><link rel='stylesheet' href='/admin/assets/admin.css?v=$cssV'></head><body class='ip-blocked-body'><div class='ip-blocked-card'><h2>403 Akses Dibatasi</h2><p>Alamat IP Anda tidak memiliki izin untuk mengakses portal administrasi ini.</p></div></body></html>");
}
// 1. Secure Session Cookie Configuration
startSecureSession();

// Session timeout duration: 30 minutes (1800 seconds)
define('SESSION_TIMEOUT', 1800);

function checkSessionTimeout(): void {
    if (isset($_SESSION['admin_user_id'])) {
        if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > SESSION_TIMEOUT)) {
            // Session expired due to 30 mins inactivity
            $userId = $_SESSION['admin_user_id'] ?? null;
            session_unset();
            session_destroy();
            
            // Restart clean session for flash message
            startSecureSession();
            setFlash('warning', 'Sesi Anda telah kedaluwarsa setelah 30 menit tidak aktif. Silakan masuk kembali.');
            header('Location: /admin/login.php');
            exit;
        }
        $_SESSION['last_activity'] = time();
    }
}

// Run timeout check automatically on every request
checkSessionTimeout();

// Re-validate the logged-in account against the database on every request so
// that deactivating a user, changing their role or changing their password
// takes effect immediately (otherwise a stale session keeps the old access).
function refreshSessionUser(): void {
    if (empty($_SESSION['admin_user_id'])) return;
    try {
        $u = findSessionUser(getDB());
    } catch (Exception $e) {
        error_log('refreshSessionUser failed: ' . $e->getMessage());
        return;
    }
    if ($u === null) {
        session_unset();
        session_destroy();
        startSecureSession();
        setFlash('warning', 'Sesi Anda berakhir karena akun atau kata sandi berubah. Silakan masuk kembali.');
        header('Location: /admin/login.php');
        exit;
    }
    $_SESSION['admin_user_id'] = (int)$u['id'];
    $_SESSION['admin_user_nama'] = $u['nama'];
    $_SESSION['admin_user_email'] = $u['email'];
    $_SESSION['admin_user_role'] = $u['role'];
}
refreshSessionUser();

function isLoggedIn(): bool {
    return !empty($_SESSION['admin_user_id']);
}

// Fully authenticated = password OK and (if enabled) 2FA completed.
function isFullyAuthenticated(): bool {
    return isLoggedIn() && empty($_SESSION['admin_2fa_pending']);
}

function getCurrentUser(): ?array {
    if (!isLoggedIn()) {
        return null;
    }
    return [
        'id' => $_SESSION['admin_user_id'],
        'nama' => $_SESSION['admin_user_nama'] ?? '',
        'email' => $_SESSION['admin_user_email'] ?? '',
        'role' => $_SESSION['admin_user_role'] ?? '',
        'totp_verified' => $_SESSION['admin_2fa_verified'] ?? false,
    ];
}

function hasRole($roles): bool {
    if (!isFullyAuthenticated()) return false;
    $currentRole = $_SESSION['admin_user_role'] ?? '';
    if (is_string($roles)) {
        return $currentRole === $roles;
    }
    if (is_array($roles)) {
        return in_array($currentRole, $roles, true);
    }
    return false;
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        setFlash('warning', 'Silakan masuk ke panel admin terlebih dahulu.');
        header('Location: /admin/login.php');
        exit;
    }

    // Sesi yang menunggu 2FA hanya boleh sampai di halaman yang DENGAN SENGAJA menyatakannya
    // (verify_2fa.php, logout.php mendefinisikan ADMIN_ALLOW_PENDING_2FA sebelum memuat auth.php).
    // Tidak memakai SCRIPT_NAME/PATH_INFO/URL: perilakunya berbeda antar server dan bisa dimanipulasi.
    if (!empty($_SESSION['admin_2fa_pending']) && !defined('ADMIN_ALLOW_PENDING_2FA')) {
        header('Location: /admin/verify_2fa.php');
        exit;
    }
}

function requireRole($roles): void {
    requireLogin();
    
    if (!hasRole($roles)) {
        // Enforce strict 403 Forbidden status code
        http_response_code(403);
        
        $currentUser = getCurrentUser();
        // Log unauthorized attempt to audit log
        if ($currentUser) {
            logAuditChange(
                'authorization', 
                (int)$currentUser['id'], 
                'unauthorized_access_attempt', 
                $currentUser['role'], 
                'URL: ' . ($_SERVER['REQUEST_URI'] ?? ''), 
                'update', 
                (int)$currentUser['id']
            );
        }

        // Render explicit styled 403 error page
        ?>
        <!DOCTYPE html>
        <html lang="id" class="h-full bg-[#F5F6F8]">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>403 Akses Ditolak — Admin Page</title>
            <?php require __DIR__ . '/head_assets.php'; ?>
        </head>
        <body class="h-full flex items-center justify-center p-4 bg-[#F5F6F8] text-slate-800 text-xs">
            <div class="max-w-md w-full bg-white border border-[#E4E7EC] rounded-lg p-8 shadow-sm text-center space-y-4">
                <div class="w-12 h-12 rounded-lg bg-[#FEE2E2] text-[#B91C1C] flex items-center justify-center mx-auto">
                    <span class="material-symbols-outlined text-2xl">gpp_bad</span>
                </div>
                <h1 class="text-xl font-bold text-slate-800">403 — Akses Ditolak</h1>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Peran akun Anda (<strong><?= htmlspecialchars(getRoleLabel($currentUser['role'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>) tidak memiliki wewenang untuk mengakses halaman ini. Percobaan akses telah dicatat ke sistem audit keamanan.
                </p>
                <div class="pt-4 border-t border-[#E4E7EC] flex items-center justify-center gap-2">
                    <a href="/admin/index.php" class="px-4 py-2 bg-[#0A1E42] text-white font-semibold rounded-lg hover:bg-[#061530] transition-colors">
                        Kembali ke Dashboard
                    </a>
                </div>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}

function canAccess(string $modul): bool {
    // Aturan di config/access.php (dipakai juga oleh API admin); deny by default
    return isFullyAuthenticated() && roleCanAccess((string)($_SESSION['admin_user_role'] ?? ''), $modul);
}

function requireAccess(string $modul): void {
    // requireRole menangani belum login, 2FA tertunda, halaman 403, dan catatan audit
    if (!canAccess($modul)) requireRole('super_admin');
}

function getRoleLabel(string $role): string {
    return match ($role) {
        'super_admin' => 'Super Admin',
        'admin_konten' => 'Admin Konten',
        'admin_berita' => 'Admin Berita',
        'admin_pejabat' => 'Admin Pejabat',
        default => customRoles()[$role]['nama'] ?? ucfirst($role), // teks dari database: escape saat dicetak
    };
}
