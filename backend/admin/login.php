<?php
// admin/login.php
require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn() && empty($_SESSION['admin_2fa_pending'])) {
    header('Location: /admin/index.php');
    exit;
}

$db = getDB();
$clientIP = getClientIP();

// Akun demo hanya untuk server dev PHP (`npm run dev`) yang dibuka dari komputer
// ini. Di server lain tombolnya tersembunyi dan sandi bawaan ditolak.
$showDemoAccounts = isLocalDevRequest();
$error = '';

// Satu percobaan per alamat pada satu waktu, supaya batas percobaan tidak bisa
// dilampaui dengan mengirim banyak permintaan sekaligus.
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$lockName = 'login:' . ipLimitKey($clientIP); // IPv6 = /64
$busy = $isPost && !acquireLock($db, $lockName);

// Check Rate Limit status before processing
$rateLimit = checkLoginRateLimit($db, trim($_POST['email'] ?? ''), $clientIP);
if ($busy) {
    $error = BUSY_MESSAGE;
} elseif ($rateLimit['is_locked']) {
    $error = $rateLimit['message'];
}

if ($isPost && !$busy && !$rateLimit['is_locked']) {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    // Kiriman tanpa token atau tanpa isian tidak dihitung sebagai percobaan:
    // situs lain bisa memicunya untuk mengunci pemilik akun.
    if (!validateCSRFToken($csrfToken)) {
        $error = 'Sesi form kedaluwarsa. Silakan muat ulang halaman.';
    } elseif (empty($email) || empty($password)) {
        $error = 'Harap isi email dan kata sandi.';
    } else {
        $stmt = $db->prepare("SELECT * FROM users WHERE email = ? AND status = 'aktif' LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Constant-time-ish: always run password_verify so response timing
        // does not reveal whether the email exists.
        $hashToCheck = $user['password_hash'] ?? '$2y$10$usesomesillystringforsaltuJ0n8qkL1Xh5rVd2vQyQ7xQYgJ3pGm';
        $passwordOk = password_verify($password, $hashToCheck);

        if ($user && $passwordOk && isDefaultPassword($password) && !isLocalDevRequest()) {
            logSecurityAlert('LOGIN_DEFAULT_PASSWORD_BLOCKED', ['email' => $email]);
            $error = 'Akun ini masih memakai kata sandi bawaan sehingga ditolak. Minta pengelola server menjalankan scripts/set_password.php.';
        } elseif ($user && $passwordOk) {
            // Password is valid - reset failed attempts
            resetLoginAttempts($db, $email, $clientIP);

            // Perbarui hash ke algoritma/cost terkini (hanya setelah verifikasi sukses)
            $newHash = rehashPasswordIfNeeded($db, (int)$user['id'], $password, $user['password_hash']);
            if ($newHash !== null) {
                $user['password_hash'] = $newHash; // sidik jari sesi di bawah memakai hash baru
            }

            // Session regeneration against session fixation
            session_regenerate_id(true);

            $_SESSION['admin_user_id'] = $user['id'];
            $_SESSION['admin_user_nama'] = $user['nama'];
            $_SESSION['admin_user_email'] = $user['email'];
            $_SESSION['admin_user_role'] = $user['role'];
            $_SESSION['last_activity'] = time();
            $_SESSION['admin_pw_fp'] = passwordFingerprint($user['password_hash']);

            // Check if Super Admin requires TOTP 2FA
            if (!empty($user['totp_enabled']) && !empty($user['totp_secret'])) {
                $_SESSION['admin_2fa_pending'] = true;
                $_SESSION['admin_2fa_verified'] = false;
                header('Location: /admin/verify_2fa.php');
                exit;
            }

            // Normal login complete
            $_SESSION['admin_2fa_pending'] = false;
            $_SESSION['admin_2fa_verified'] = true;
            logAuditChange('users', (int)$user['id'], 'login_success', null, 'IP ' . $clientIP, 'update', (int)$user['id']);

            $update = $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
            $update->execute([$user['id']]);

            setFlash('success', 'Selamat datang kembali, ' . $user['nama'] . '!');
            header('Location: /admin/index.php');
            exit;
        } else {
            recordFailedLogin($db, $email, $clientIP, 'invalid_password_or_user');

            // Recheck if now locked
            $recheck = checkLoginRateLimit($db, $email, $clientIP);
            if ($recheck['is_locked']) {
                $error = $recheck['message'];
            } else {
                $error = 'Email atau kata sandi tidak valid.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="h-full bg-[#F5F6F8]">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — Panel Admin Bapas Jakarta Timur/Utara</title>
    <?php require __DIR__ . '/includes/head_assets.php'; ?>
    <script src="/admin/assets/admin-ui.js" defer></script>
    <link rel="icon" type="image/png" href="/logo.png" />
</head>
<body class="h-full flex items-center justify-center p-4 antialiased text-slate-800 bg-[#F5F6F8] font-sans text-xs">
    <div class="w-full max-w-md">
        <!-- Logo & Header -->
        <div class="text-center mb-6">
            <img alt="Bapas Logo" class="h-16 w-auto object-contain mx-auto mb-3" src="/logo.png" />
            <h1 class="text-lg font-semibold text-[#0A1E42]">CMS Bapas Jakarta Timur/Utara</h1>
            <p class="text-xs text-slate-500 mt-0.5">Sistem Pengelolaan Terpadu</p>
        </div>

        <!-- Login Card -->
        <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs space-y-4">
            <?php renderFlash(); ?>

            <?php if (!empty($error)): ?>
                <div class="p-3 rounded-lg bg-[#FEE2E2] border border-[#FECACA] text-[#B91C1C] text-xs font-semibold flex items-center gap-2">
                    <span class="material-symbols-outlined text-base">error</span>
                    <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="/admin/login.php" class="space-y-4">
                <?= csrfField() ?>

                <div>
                    <label for="email" class="block text-xs font-medium text-slate-700 mb-2">Alamat Email</label>
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3 top-2.5 text-slate-400 text-[18px]">mail</span>
                        <input type="email" id="email" name="email" required autofocus autocomplete="username"
                            value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="nama@bapas.go.id"
                            class="w-full pl-9 pr-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] transition-colors">
                    </div>
                </div>

                <div>
                    <label for="password" class="block text-xs font-medium text-slate-700 mb-2">Kata Sandi</label>
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3 top-2.5 text-slate-400 text-[18px]">lock</span>
                        <input type="password" id="password" name="password" required autocomplete="current-password"
                            placeholder="••••••••"
                            class="w-full pl-9 pr-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] transition-colors">
                    </div>
                </div>

                <div class="pt-2">
                    <button type="submit" class="w-full py-2.5 px-4 bg-[#0A1E42] hover:bg-[#061530] text-white font-semibold text-xs rounded-lg shadow-xs transition-colors flex items-center justify-center gap-2">
                        <span>Masuk ke Panel</span>
                        <span class="material-symbols-outlined text-[16px]">arrow_forward</span>
                    </button>
                </div>
            </form>

            <?php if ($showDemoAccounts): ?>
            <!-- Demo accounts: local development only (see $showDemoAccounts above) -->
            <div class="pt-4 border-t border-[#E4E7EC]">
                <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-400 text-center mb-2.5">Akun Demo — hanya tampil di localhost</p>
                <div class="grid grid-cols-1 gap-1.5 text-xs">
                    <?php foreach ([
                        ['Super Admin (Akses Penuh)', 'admin@bapas.go.id', 'Admin123!'],
                        ['Admin Konten (Beranda, Profil, Layanan, Kontak)', 'konten@bapas.go.id', 'Konten123!'],
                        ['Admin Berita (Kelola Berita Saja)', 'berita@bapas.go.id', 'Berita123!'],
                        ['Admin Pejabat (Kelola Pejabat Saja)', 'pejabat@bapas.go.id', 'Pejabat123!'],
                    ] as [$demoLabel, $demoEmail, $demoPass]): ?>
                    <button type="button" data-email="<?= $demoEmail ?>" data-pass="<?= $demoPass ?>" class="demo-fill p-2 text-left bg-[#FAFBFC] hover:bg-slate-100 rounded-lg border border-[#E4E7EC] flex items-center justify-between transition-colors">
                        <div>
                            <span class="font-semibold text-slate-800 block text-xs"><?= $demoLabel ?></span>
                            <span class="text-[11px] text-slate-500"><?= $demoEmail ?></span>
                        </div>
                        <span class="text-[10px] bg-slate-200 text-slate-700 px-2 py-0.5 rounded font-mono"><?= $demoPass ?></span>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <script nonce="<?= cspNonce() ?>">
                document.querySelectorAll('.demo-fill').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        document.getElementById('email').value = btn.dataset.email;
                        document.getElementById('password').value = btn.dataset.pass;
                    });
                });
            </script>
            <?php endif; ?>
        </div>

        <p class="text-center text-[11px] text-slate-400 mt-6">&copy; <?= date('Y') ?> Bapas Kelas I Jakarta Timur/Utara</p>
    </div>

</body>
</html>
