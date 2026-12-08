<?php
// admin/setup_2fa.php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../config/schema.php';
require_once __DIR__ . '/../config/recovery.php';
requireLogin(); // 2FA tersedia untuk semua peran

$pageTitle = 'Pengaturan Autentikasi 2FA';
$breadcrumbs = ['Akun Saya', 'Autentikasi 2FA'];
$db = getDB();
$currentUser = getCurrentUser();

$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$currentUser['id']]);
$user = $stmt->fetch();

// Rahasia TOTP yang BELUM dikonfirmasi: terikat ke sesi DAN ke akun ini, kedaluwarsa 10 menit
// (tetap sama selama berlaku supaya QR di halaman cocok dengan yang diperiksa saat POST).
// Setelah aktif, rahasia tidak pernah dikirim lagi ke peramban.
unset($_SESSION['pending_totp_secret']); // format lama tanpa kedaluwarsa
$secret = '';
$qrUri = '';
$pendingExpired = false;
if (empty($user['totp_enabled']) || empty($user['totp_secret'])) {
    $pending = $_SESSION['pending_totp'] ?? null;
    $valid = is_array($pending) && ($pending['uid'] ?? 0) === (int)$user['id'] && ($pending['exp'] ?? 0) >= time();
    $pendingExpired = is_array($pending) && !$valid;
    if (!$valid) {
        $pending = ['secret' => TOTP::generateSecret(32), 'uid' => (int)$user['id'], 'exp' => time() + 600];
        $_SESSION['pending_totp'] = $pending;
    }
    $secret = $pending['secret'];
    $qrUri = TOTP::getQrUri($secret, $user['email']);
}

// Handle Toggle / Enable 2FA
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid.');
    } else {
        $action = $_POST['action'] ?? '';
        $back = static function (): void { header('Location: /admin/setup_2fa.php'); exit; };

        // Semua operasi 2FA (aktifkan, nonaktifkan, buat ulang kode pemulihan) wajib verifikasi
        // ulang KATA SANDI, supaya sesi curian saja tidak cukup. Dibatasi seperti login (per sumber /64)
        // dan per akun (10 kegagalan 2FA/15 menit, tidak bergantung IP).
        $clientIP = getClientIP();
        $limitKey = ipLimitKey($clientIP);
        if (in_array($action, ['enable', 'disable', 'regenerate_recovery'], true)) {
            if (!acquireLock($db, 'login:' . $limitKey)) {
                setFlash('error', BUSY_MESSAGE);
                $back();
            }
            foreach ([checkLoginRateLimit($db, $user['email'], $clientIP), twoFactorAccountLocked($db, $user['email'])] as $lim) {
                if ($lim['is_locked']) {
                    setFlash('error', $lim['message']);
                    $back();
                }
            }
            if (!password_verify((string)($_POST['current_password'] ?? ''), $user['password_hash'])) {
                recordFailedLogin($db, $user['email'], $clientIP, 'invalid_2fa_pw');
                setFlash('error', 'Kata sandi saat ini salah.');
                $back();
            }
        }

        if ($action === 'enable' && $secret !== '') {
            if ($pendingExpired) {
                setFlash('error', 'Kunci rahasia sudah kedaluwarsa (berlaku 10 menit). Pindai kode QR yang baru lalu coba lagi.');
                $back();
            }
            $code = trim($_POST['verify_code'] ?? '');
            $slice = TOTP::verifySlice($secret, $code);
            if ($slice !== null) {
                try {
                    $ready = ensureTotpColumn($db);
                } catch (Exception $ex) {
                    error_log('Kolom totp_secret belum siap: ' . $ex->getMessage());
                    $ready = false;
                }
                if (!$ready) {
                    setFlash('error', 'Database belum diperbarui. Minta pengelola server menjalankan scripts/migrate.php.');
                    $back();
                }
                resetLoginAttempts($db, $user['email'], $clientIP);
                $db->prepare("UPDATE users SET totp_secret = ?, totp_enabled = 1, totp_last_slice = ? WHERE id = ?")
                   ->execute([encryptSensitiveData($secret), $slice, $user['id']]);
                unset($_SESSION['pending_totp']);
                logAuditChange('users', $user['id'], 'totp_enabled', '0', '1', 'update', $user['id']);
                // Kode pemulihan: dibuat sekali, hanya hash yang disimpan, teks polos tampil satu kali
                $codes = generateRecoveryCodes();
                storeRecoveryCodes($db, (int)$user['id'], $codes);
                $_SESSION['recovery_codes_once'] = $codes;
                logAuditChange('users', (int)$user['id'], 'totp_recovery_generated', null, RECOVERY_CODE_COUNT . ' kode', 'update', (int)$user['id']);
                setFlash('success', 'Autentikasi Dua Faktor (2FA) berhasil diaktifkan untuk akun Anda.');
                $back();
            } else {
                recordFailedLogin($db, $user['email'], $clientIP, 'invalid_2fa_enable');
                setFlash('error', 'Kode verifikasi 6-digit salah. Pastikan waktu di ponsel Anda akurat.');
            }
        } elseif ($action === 'regenerate_recovery' && !empty($user['totp_enabled'])) {
            // Kata sandi sudah diverifikasi di atas; sekarang kode TOTP yang masih segar
            $slice = TOTP::verifySlice(totpSecretFromStored($user['totp_secret'] ?? ''), trim($_POST['verify_code'] ?? ''));
            if ($slice === null || !consumeTotpSlice($db, (int)$user['id'], $slice)) {
                recordFailedLogin($db, $user['email'], $clientIP, 'invalid_2fa_regen');
                setFlash('error', 'Kode 2FA salah atau sudah dipakai. Kode pemulihan lama tetap berlaku.');
                $back();
            }
            resetLoginAttempts($db, $user['email'], $clientIP);
            $codes = generateRecoveryCodes();
            storeRecoveryCodes($db, (int)$user['id'], $codes);
            $_SESSION['recovery_codes_once'] = $codes;
            logAuditChange('users', (int)$user['id'], 'totp_recovery_regenerated', null, RECOVERY_CODE_COUNT . ' kode baru, kode lama dicabut', 'update', (int)$user['id']);
            setFlash('success', 'Kode pemulihan baru dibuat. Kode lama tidak berlaku lagi.');
            $back();
        } elseif ($action === 'disable') {
            // Kata sandi (di atas) DAN kode TOTP saat ini: sesi curian tidak bisa mematikan 2FA diam-diam
            $slice = TOTP::verifySlice(totpSecretFromStored($user['totp_secret'] ?? ''), trim($_POST['verify_code'] ?? ''));
            if ($slice === null || !consumeTotpSlice($db, (int)$user['id'], $slice)) {
                recordFailedLogin($db, $user['email'], $clientIP, 'invalid_2fa_disable');
                setFlash('error', 'Kode 2FA salah atau sudah pernah dipakai. Tunggu kode berikutnya dari aplikasi autentikator.');
                $back();
            }
            resetLoginAttempts($db, $user['email'], $clientIP);
            $db->prepare("UPDATE users SET totp_enabled = 0, totp_secret = NULL WHERE id = ?")->execute([$user['id']]);
            deleteRecoveryCodes($db, (int)$user['id']);
            logAuditChange('users', $user['id'], 'totp_enabled', '1', '0', 'update', $user['id']);
            setFlash('warning', 'Autentikasi Dua Faktor (2FA) dinonaktifkan.');
            $back();
        }
    }
}

// Kode pemulihan baru tampil SATU kali: dibaca lalu dihapus dari sesi sebelum halaman dirender
$newRecoveryCodes = $_SESSION['recovery_codes_once'] ?? null;
unset($_SESSION['recovery_codes_once']);
if ($newRecoveryCodes) {
    header('Cache-Control: no-store');
}
$recoveryRemaining = !empty($user['totp_enabled']) ? recoveryCodesRemaining($db, (int)$user['id']) : 0;

require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-2xl mx-auto space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-800">Autentikasi Dua Faktor (2FA)</h1>
        <p class="text-xs text-slate-500 mt-0.5">Tingkatkan keamanan akun Anda dengan perlindungan kode TOTP berbasis aplikasi.</p>
    </div>

    <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs space-y-6">
        <!-- Status Indicator -->
        <div class="flex items-center justify-between p-4 rounded-lg <?= !empty($user['totp_enabled']) ? 'bg-[#DCFCE7] border border-[#BBF7D0] text-[#15803D]' : 'bg-[#FEF3C7] border border-[#FDE68A] text-[#92400E]' ?>">
            <div class="flex items-center gap-3">
                <span class="material-symbols-outlined text-2xl"><?= !empty($user['totp_enabled']) ? 'verified_user' : 'gpp_maybe' ?></span>
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider">Status 2FA Akun Anda: <?= !empty($user['totp_enabled']) ? 'Aktif' : 'Belum Aktif' ?></h3>
                    <p class="text-[11px] opacity-90"><?= !empty($user['totp_enabled']) ? 'Setiap proses login memerlukan kode dari aplikasi autentikator.' : 'Sangat disarankan, terutama untuk akun Super Admin.' ?></p>
                </div>
            </div>
            <?php if (!empty($user['totp_enabled'])): ?>
                <form method="POST" action="/admin/setup_2fa.php" class="flex items-center gap-2" data-confirm-title="Nonaktifkan 2FA" data-confirm-message="Yakin ingin menonaktifkan 2FA? Akun akan kembali hanya menggunakan kata sandi.">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="disable">
                    <input type="password" name="current_password" required autocomplete="current-password"
                        placeholder="Kata sandi" aria-label="Kata sandi saat ini"
                        class="w-32 px-2 py-1.5 text-xs bg-white border border-[#E4E7EC] rounded text-slate-800">
                    <input type="text" name="verify_code" required maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code"
                        placeholder="Kode 2FA" aria-label="Kode 2FA saat ini"
                        class="w-24 px-2 py-1.5 text-center text-xs font-mono bg-white border border-[#E4E7EC] rounded text-slate-800">
                    <button type="submit" class="px-3 py-1.5 rounded bg-[#B91C1C] hover:bg-[#991B1B] text-white text-xs font-semibold">
                        Nonaktifkan 2FA
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($newRecoveryCodes): ?>
            <div class="p-4 rounded-lg bg-[#FEF3C7] border border-[#FDE68A] text-[#92400E] space-y-3">
                <h2 class="text-sm font-bold">Simpan kode pemulihan Anda sekarang</h2>
                <p class="text-xs">Kode ini hanya ditampilkan <strong>satu kali</strong> dan tidak bisa dilihat lagi. Simpan di tempat aman (bukan di ponsel yang sama dengan aplikasi autentikator). Setiap kode hanya berlaku satu kali.</p>
                <ul class="grid grid-cols-1 sm:grid-cols-2 gap-2 font-mono text-sm font-bold text-[#0A1E42]">
                    <?php foreach ($newRecoveryCodes as $rc): ?>
                        <li class="p-2 bg-white border border-[#E4E7EC] rounded select-all text-center tracking-widest"><?= htmlspecialchars($rc, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (!empty($user['totp_enabled'])): ?>
            <div class="space-y-3 pt-2">
                <div class="pb-2 border-b border-[#E4E7EC]">
                    <h2 class="text-sm font-semibold text-slate-800">Kode Pemulihan</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Sisa kode yang belum dipakai: <strong><?= (int)$recoveryRemaining ?></strong> dari <?= RECOVERY_CODE_COUNT ?>.
                        <?php if ($recoveryRemaining <= 2): ?>
                            <span class="text-[#B91C1C] font-semibold">Segera buat kode baru.</span>
                        <?php endif; ?>
                    </p>
                </div>
                <form method="POST" action="/admin/setup_2fa.php" class="flex flex-wrap items-end gap-2" data-confirm-title="Buat kode pemulihan baru" data-confirm-message="Semua kode pemulihan lama akan dicabut dan diganti 10 kode baru. Lanjutkan?">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="regenerate_recovery">
                    <div>
                        <label for="regen_password" class="block text-xs font-medium text-slate-700 mb-1">Kata sandi saat ini</label>
                        <input type="password" id="regen_password" name="current_password" required autocomplete="current-password"
                            class="w-44 px-2 py-1.5 text-xs bg-white border border-[#E4E7EC] rounded text-slate-800">
                    </div>
                    <div>
                        <label for="regen_code" class="block text-xs font-medium text-slate-700 mb-1">Kode 2FA</label>
                        <input type="text" id="regen_code" name="verify_code" required maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code"
                            class="w-24 px-2 py-1.5 text-center text-xs font-mono bg-white border border-[#E4E7EC] rounded text-slate-800">
                    </div>
                    <button type="submit" class="px-3 py-1.5 rounded bg-[#0A1E42] hover:bg-[#061530] text-white text-xs font-semibold">
                        Buat Kode Pemulihan Baru
                    </button>
                </form>
            </div>
        <?php endif; ?>

        <?php if (empty($user['totp_enabled'])): ?>
            <!-- Setup Instructions & QR Code -->
            <div class="space-y-4">
                <div class="pb-3 border-b border-[#E4E7EC]">
                    <h2 class="text-sm font-semibold text-slate-800">Langkah 1: Pindai Kode QR atau Masukkan Kunci Rahasia</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Buka aplikasi <strong>Google Authenticator</strong> atau <strong>Authy</strong> di ponsel Anda, lalu tambahkan akun baru.</p>
                </div>

                <div class="flex flex-col sm:flex-row items-center gap-6 p-4 bg-[#FAFBFC] border border-[#E4E7EC] rounded-lg">
                    <!-- Pure Client-Side Secure Local QR Code (Zero Third-Party Leakage) -->
                    <div class="w-36 h-36 bg-white p-2 border border-[#E4E7EC] rounded-lg shrink-0 flex items-center justify-center shadow-xs">
                        <canvas id="qrcodeCanvas" class="w-full h-full max-w-[130px] max-h-[130px]"></canvas>
                    </div>

                    <div class="space-y-2 text-xs">
                        <p class="text-slate-600">Jika tidak dapat memindai QR Code, masukkan kunci rahasia teks ini secara manual ke aplikasi:</p>
                        <div class="p-2.5 bg-white border border-[#E4E7EC] rounded font-mono text-sm font-bold text-[#0A1E42] tracking-widest select-all break-all">
                            <?= htmlspecialchars($secret, ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <p class="text-[11px] text-slate-400">Tipe: Berbasis Waktu (Time-Based / TOTP)</p>
                    </div>
                </div>

                <div class="pt-2 pb-3 border-b border-[#E4E7EC]">
                    <h2 class="text-sm font-semibold text-slate-800">Langkah 2: Konfirmasi Kode dari Aplikasi</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Masukkan 6 digit angka yang muncul pada aplikasi untuk mengonfirmasi aktivasi.</p>
                </div>

                <form method="POST" action="/admin/setup_2fa.php" class="space-y-4">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="enable">

                    <div class="max-w-xs">
                        <label for="enable_password" class="block text-xs font-medium text-slate-700 mb-2">Kata Sandi Saat Ini</label>
                        <input type="password" id="enable_password" name="current_password" required autocomplete="current-password"
                            class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                        <p class="text-[11px] text-slate-400 mt-1">Kunci rahasia di atas berlaku 10 menit.</p>
                    </div>

                    <div class="max-w-xs">
                        <label for="verify_code" class="block text-xs font-medium text-slate-700 mb-2">Kode Verifikasi 6-Digit</label>
                        <input type="text" id="verify_code" name="verify_code" required maxlength="6" pattern="[0-9]{6}"
                            placeholder="000000"
                            class="w-full px-3 py-2 text-center text-lg tracking-[0.3em] font-mono bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                    </div>

                    <button type="submit" class="px-5 py-2.5 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold shadow-xs flex items-center gap-2">
                        <span class="material-symbols-outlined text-[16px]">check_circle</span>
                        <span>Aktifkan 2FA Sekarang</span>
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="/admin/includes/qrcode.min.js"></script>
<script nonce="<?= cspNonce() ?>">
    document.addEventListener('DOMContentLoaded', function() {
        var canvas = document.getElementById('qrcodeCanvas');
        if (canvas && window.QRCode) {
            window.QRCode.toCanvas(canvas, <?= json_encode($qrUri, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>, {
                width: 130,
                margin: 1,
                color: {
                    dark: '#0A1E42',
                    light: '#FFFFFF'
                }
            }, function(error) {
                if (error) console.error('QR render error:', error);
            });
        }
    });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
