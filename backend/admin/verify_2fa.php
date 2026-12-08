<?php
// admin/verify_2fa.php
define('ADMIN_ALLOW_PENDING_2FA', true); // halaman ini sah untuk sesi yang menunggu 2FA
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../config/recovery.php';

if (!isLoggedIn()) {
    header('Location: /admin/login.php');
    exit;
}

if (empty($_SESSION['admin_2fa_pending'])) {
    header('Location: /admin/index.php');
    exit;
}

$db = getDB();
$userId = (int)$_SESSION['admin_user_id'];
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

$clientIP = getClientIP();
$error = '';

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$busy = $isPost && !acquireLock($db, 'login:' . ipLimitKey($clientIP)); // satu kunci per sumber (IPv6 = /64)

// Check Rate Limit status before processing
$rateLimit = checkLoginRateLimit($db, $user['email'] ?? '', $clientIP);
if ($busy) {
    $error = BUSY_MESSAGE;
} elseif ($rateLimit['is_locked']) {
    $error = $rateLimit['message'];
} elseif (($acctLock = twoFactorAccountLocked($db, $user['email'] ?? ''))['is_locked']) {
    // Batas per AKUN untuk langkah ini, tidak bergantung IP: berganti alamat tidak membantu
    $error = $acctLock['message'];
    $rateLimit['is_locked'] = true;
}

/** Kode salah: setelah 5 kali pada satu sesi, sesi "menunggu 2FA" dihancurkan (harus login ulang). */
$twofaFailed = static function () use ($db, $user): void {
    $_SESSION['twofa_fail'] = (int)($_SESSION['twofa_fail'] ?? 0) + 1;
    if ($_SESSION['twofa_fail'] >= 5) {
        auditSecurityEvent($db, (int)$user['id'], 'twofa_session_killed', '5 kode 2FA/pemulihan salah pada satu sesi; sesi dihancurkan');
        $_SESSION = [];
        session_destroy();
        startSecureSession();
        setFlash('error', 'Terlalu banyak kode salah. Sesi dihentikan, silakan masuk kembali.');
        header('Location: /admin/login.php');
        exit;
    }
};

$usingRecovery = $isPost && isset($_POST['recovery_code']);

if ($isPost && !$busy && !$rateLimit['is_locked']) {
    $csrfToken = $_POST['csrf_token'] ?? '';

    // Kode 2FA maupun kode pemulihan memakai batas percobaan login yang sama
    $completeLogin = static function (string $how) use ($db, $user, $clientIP): void {
        resetLoginAttempts($db, $user['email'], $clientIP);
        // New privilege level -> new session ID (prevents session fixation across the 2FA step)
        session_regenerate_id(true);
        $_SESSION['admin_2fa_pending'] = false;
        $_SESSION['admin_2fa_verified'] = true;
        $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
        logAuditChange('users', (int)$user['id'], 'login_success', null, 'IP ' . $clientIP . ' (' . $how . ')', 'update', (int)$user['id']);
    };

    if (!validateCSRFToken($csrfToken)) {
        $error = 'Sesi form kedaluwarsa. Silakan muat ulang.';
    } elseif ($usingRecovery) {
        $input = trim($_POST['recovery_code'] ?? '');
        if ($input === '') {
            $error = 'Masukkan kode pemulihan Anda.';
        } else {
            $remaining = useRecoveryCode($db, (int)$user['id'], $input);
            if ($remaining !== null) {
                $completeLogin('kode pemulihan');
                // Tanpa nilai kode: hanya fakta pemakaian dan sisa
                logAuditChange('users', (int)$user['id'], 'totp_recovery_used', null, "sisa $remaining kode", 'update', (int)$user['id']);
                $hint = $remaining <= 2 ? ' Segera buat kode pemulihan baru di menu Autentikasi 2FA.' : '';
                setFlash($remaining <= 2 ? 'warning' : 'info', "Masuk dengan kode pemulihan. Sisa kode pemulihan: $remaining.$hint");
                header('Location: /admin/index.php');
                exit;
            }
            recordFailedLogin($db, $user['email'], $clientIP, 'invalid_2fa_recovery');
            $twofaFailed();
            $recheck = checkLoginRateLimit($db, $user['email'], $clientIP);
            $error = $recheck['is_locked'] ? $recheck['message'] : 'Kode pemulihan tidak valid atau sudah dipakai.';
        }
    } else {
        $code = trim($_POST['totp_code'] ?? '');
        if (empty($code)) {
            $error = 'Masukkan kode 6 digit dari aplikasi autentikator Anda.';
        } else {
            $secret = totpSecretFromStored($user['totp_secret'] ?? '');
            $slice = TOTP::verifySlice($secret, $code);
            if ($slice !== null && consumeTotpSlice($db, (int)$user['id'], $slice)) {
                $completeLogin('2FA');
                setFlash('success', 'Verifikasi 2FA berhasil. Selamat datang di panel admin.');
                header('Location: /admin/index.php');
                exit;
            }
            recordFailedLogin($db, $user['email'], $clientIP, 'invalid_2fa_code');
            $twofaFailed();
            $recheck = checkLoginRateLimit($db, $user['email'], $clientIP);
            $error = $recheck['is_locked'] ? $recheck['message'] : 'Kode autentikasi 2FA tidak valid atau sudah kedaluwarsa.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="h-full bg-[#F5F6F8]">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi 2FA — Panel Admin Bapas Jakarta Timur/Utara</title>
    <?php require __DIR__ . '/includes/head_assets.php'; ?>
    <script src="/admin/assets/admin-ui.js" defer></script>
</head>
<body class="h-full flex items-center justify-center p-4 antialiased text-slate-800 bg-[#F5F6F8] font-sans text-xs">
    <div class="w-full max-w-md">
        <div class="text-center mb-6">
            <div class="inline-flex items-center justify-center p-3 rounded-lg bg-white border border-[#E4E7EC] shadow-xs mb-3 text-[#0A1E42]">
                <span class="material-symbols-outlined text-3xl">lock_clock</span>
            </div>
            <h1 class="text-lg font-semibold text-[#0A1E42]">Autentikasi Dua Faktor (2FA)</h1>
            <p class="text-xs text-slate-500 mt-0.5">Masukkan kode 6 digit dari Google Authenticator</p>
        </div>

        <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs space-y-4">
            <?php renderFlash(); ?>

            <?php if (!empty($error)): ?>
                <div class="p-3 rounded-lg bg-[#FEE2E2] border border-[#FECACA] text-[#B91C1C] text-xs font-semibold flex items-center gap-2">
                    <span class="material-symbols-outlined text-base">error</span>
                    <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="/admin/verify_2fa.php" class="space-y-4">
                <?= csrfField() ?>

                <div>
                    <label for="totp_code" class="block text-xs font-medium text-slate-700 mb-2">Kode Autentikasi 6-Digit</label>
                    <input type="text" id="totp_code" name="totp_code" required autofocus maxlength="6" pattern="[0-9]{6}"
                        placeholder="000000"
                        class="w-full px-3 py-3 text-center text-xl tracking-[0.5em] font-mono bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                </div>

                <div class="pt-2">
                    <button type="submit" class="w-full py-2.5 px-4 bg-[#0A1E42] hover:bg-[#061530] text-white font-semibold text-xs rounded-lg shadow-xs transition-colors flex items-center justify-center gap-2">
                        <span>Verifikasi &amp; Lanjutkan</span>
                        <span class="material-symbols-outlined text-[16px]">verified_user</span>
                    </button>
                </div>
            </form>

            <details class="pt-4 border-t border-[#E4E7EC]"<?= $usingRecovery ? ' open' : '' ?>>
                <summary class="text-xs text-slate-600 font-medium cursor-pointer">Tidak bisa memakai aplikasi autentikator? Gunakan kode pemulihan</summary>
                <form method="POST" action="/admin/verify_2fa.php" class="space-y-3 mt-3">
                    <?= csrfField() ?>
                    <label for="recovery_code" class="block text-xs font-medium text-slate-700">Kode Pemulihan</label>
                    <input type="text" id="recovery_code" name="recovery_code" required maxlength="20" autocomplete="off" spellcheck="false"
                        placeholder="XXXX-XXXX-XXXX"
                        class="w-full px-3 py-2 text-center text-sm tracking-widest font-mono bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                    <p class="text-[11px] text-slate-500">Setiap kode hanya berlaku satu kali.</p>
                    <button type="submit" class="w-full py-2 px-4 bg-white hover:bg-slate-50 border border-[#E4E7EC] text-slate-800 font-semibold text-xs rounded-lg">
                        Masuk dengan Kode Pemulihan
                    </button>
                </form>
            </details>

            <div class="pt-4 border-t border-[#E4E7EC] text-center">
                <form method="POST" action="/admin/logout.php" class="inline">
                    <?= csrfField() ?>
                    <button type="submit" class="text-xs text-slate-500 hover:text-rose-600 font-medium transition-colors inline-flex items-center gap-1">
                        <span class="material-symbols-outlined text-sm">logout</span>
                        <span>Batal dan Keluar</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
