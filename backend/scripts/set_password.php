<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/set_password.php - Mengganti kata sandi akun admin dari server.
//
// Pemakaian: php scripts/set_password.php email@instansi.go.id [--reset-2fa]
// Kata sandi acak ditampilkan SEKALI. Untuk menentukan sendiri, isi variabel
// lingkungan ADMIN_NEW_PASSWORD (tidak ditulis di baris perintah agar tidak
// tersimpan di riwayat shell).

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/recovery.php';

$args = array_slice($argv, 1);
$reset2fa = in_array('--reset-2fa', $args, true);
$emails = array_values(array_filter($args, static fn ($a) => strpos($a, '--') !== 0));
if (count($emails) !== 1) {
    fwrite(STDERR, "Pemakaian: php scripts/set_password.php email [--reset-2fa]\n");
    exit(1);
}

$db = getDB();
$stmt = $db->prepare('SELECT id, email FROM users WHERE email = ?');
$stmt->execute([$emails[0]]);
$user = $stmt->fetch();
if (!$user) {
    fwrite(STDERR, "Akun tidak ditemukan: {$emails[0]}\n");
    exit(1);
}

$password = (string)getenv('ADMIN_NEW_PASSWORD');
$generated = $password === '';
if ($generated) {
    $password = rtrim(strtr(base64_encode(random_bytes(15)), '+/', '-_'), '=');
}
$error = passwordPolicyError($password);
if ($error !== null) {
    fwrite(STDERR, $error . "\n");
    exit(1);
}

$db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([hashPassword($password), $user['id']]);
if ($reset2fa) {
    $db->prepare('UPDATE users SET totp_enabled = 0, totp_secret = NULL WHERE id = ?')->execute([$user['id']]);
    deleteRecoveryCodes($db, (int)$user['id']);
}
$db->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$user['email']]);
$db->prepare('DELETE FROM failed_logins WHERE email = ?')->execute([$user['email']]);
$db->prepare("INSERT INTO audit_log (table_name, record_id, field_name, old_value, new_value, action_type, changed_by, changed_at) VALUES ('users', ?, 'password_hash', 'lama', ?, 'update', NULL, NOW())")
   ->execute([$user['id'], $reset2fa ? 'diganti lewat CLI, 2FA direset' : 'diganti lewat CLI']);

echo "Kata sandi {$user['email']} diganti." . ($reset2fa ? ' 2FA dinonaktifkan.' : '') . "\n";
if ($generated) {
    echo "Kata sandi baru: $password\n";
}
