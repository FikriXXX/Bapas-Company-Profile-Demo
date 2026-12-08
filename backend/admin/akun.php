<?php
// admin/akun.php - Setiap pengguna mengganti kata sandinya sendiri.
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$pageTitle = 'Kata Sandi';
$breadcrumbs = ['Akun Saya', 'Kata Sandi'];
$db = getDB();
$currentUser = getCurrentUser();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $done = false;
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid. Silakan coba lagi.');
    } else {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        $clientIP = getClientIP();

        if (!acquireLock($db, 'login:' . ipLimitKey($clientIP))) {
            setFlash('error', BUSY_MESSAGE);
        } else {
            $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$currentUser['id']]);
            $user = $stmt->fetch();
            $rateLimit = checkLoginRateLimit($db, $user['email'], $clientIP);

            if ($rateLimit['is_locked']) {
                setFlash('error', $rateLimit['message']);
            } elseif (!password_verify($current, $user['password_hash'])) {
                recordFailedLogin($db, $user['email'], $clientIP, 'invalid_current_password');
                setFlash('error', 'Kata sandi saat ini salah.');
            } elseif (($policyError = passwordPolicyError($new)) !== null) {
                setFlash('error', $policyError);
            } elseif ($new !== $confirm) {
                setFlash('error', 'Ulangan kata sandi baru tidak sama.');
            } elseif ($new === $current) {
                setFlash('error', 'Kata sandi baru harus berbeda dari yang lama.');
            } else {
                resetLoginAttempts($db, $user['email'], $clientIP);
                $hash = hashPassword($new);
                $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$hash, $user['id']]);
                // Sesi lain terputus; sesi ini diperbarui dan diberi ID baru
                $_SESSION['admin_pw_fp'] = passwordFingerprint($hash);
                session_regenerate_id(true);
                logAuditChange('users', (int)$user['id'], 'password_hash', 'lama', 'diganti', 'update', (int)$user['id']);
                setFlash('success', 'Kata sandi berhasil diganti.');
                $done = true;
            }
            releaseLock($db, 'login:' . $clientIP);
        }
    }
    header('Location: /admin/' . ($done ? 'index.php' : 'akun.php'));
    exit;
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-md mx-auto space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-800">Ganti Kata Sandi</h1>
        <p class="text-xs text-slate-500 mt-0.5">Minimal 10 karakter. Sesi Anda di perangkat lain akan diputus.</p>
    </div>

    <form method="POST" action="/admin/akun.php" class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs space-y-4">
        <?= csrfField() ?>
        <?php foreach ([
            ['current_password', 'Kata Sandi Saat Ini', 'current-password', 1],
            ['new_password', 'Kata Sandi Baru', 'new-password', 10],
            ['confirm_password', 'Ulangi Kata Sandi Baru', 'new-password', 10],
        ] as [$field, $label, $autocomplete, $minLength]): ?>
            <div>
                <label for="<?= $field ?>" class="block text-xs font-medium text-slate-700 mb-2"><?= $label ?></label>
                <input type="password" id="<?= $field ?>" name="<?= $field ?>" required minlength="<?= $minLength ?>" autocomplete="<?= $autocomplete ?>"
                    class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
            </div>
        <?php endforeach; ?>
        <div class="pt-2">
            <button type="submit" class="px-5 py-2.5 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold shadow-xs">Simpan Kata Sandi</button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
