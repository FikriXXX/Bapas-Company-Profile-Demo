<?php
// admin/logout.php
define('ADMIN_ALLOW_PENDING_2FA', true); // sesi yang menunggu 2FA boleh keluar
require_once __DIR__ . '/includes/auth.php';

// Logout must be a CSRF-protected POST; a plain GET (e.g. an <img> tag on a
// third-party site) must not be able to end the admin's session.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !validateCSRFToken($_POST['csrf_token'] ?? '')) {
    header('Location: ' . (isLoggedIn() ? '/admin/index.php' : '/admin/login.php'));
    exit;
}

$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => 'Strict',
    ]);
}
session_destroy();

startSecureSession();
setFlash('info', 'Anda telah berhasil keluar dari panel admin.');
header('Location: /admin/login.php');
exit;
