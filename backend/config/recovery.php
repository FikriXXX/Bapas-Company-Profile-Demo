<?php
// config/recovery.php - Kode pemulihan 2FA (dipakai bila ponsel/aplikasi autentikator hilang).
//  - 10 kode acak dari random_bytes, 12 karakter (60 bit) dari alfabet Crockford base32.
//  - Disimpan HANYA sebagai hash (password_hash), sekali pakai, tampil sekali saat dibuat.
//  - Percobaan memakai limiter login yang sama (lihat verify_2fa.php).
require_once __DIR__ . '/schema.php';

const RECOVERY_CODE_COUNT = 10;
const RECOVERY_CODE_LENGTH = 12;
const RECOVERY_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ'; // 32 huruf: tanpa I, L, O, U

/** @return string[] kode teks polos berformat XXXX-XXXX-XXXX (hanya untuk ditampilkan sekali) */
function generateRecoveryCodes(): array {
    $codes = [];
    while (count($codes) < RECOVERY_CODE_COUNT) {
        $bytes = random_bytes(RECOVERY_CODE_LENGTH);
        $raw = '';
        for ($i = 0; $i < RECOVERY_CODE_LENGTH; $i++) {
            $raw .= RECOVERY_ALPHABET[ord($bytes[$i]) & 31]; // 256 habis dibagi 32: tanpa bias
        }
        $codes[$raw] = implode('-', str_split($raw, 4));
    }
    return array_values($codes);
}

/** Samakan input pengguna: huruf besar, tanpa spasi/tanda hubung, O->0, I/L->1. */
function normalizeRecoveryCode(string $input): string {
    $c = strtoupper(preg_replace('/[\s-]+/', '', $input) ?? '');
    return strtr($c, ['O' => '0', 'I' => '1', 'L' => '1']);
}

/** Ganti seluruh kode milik pengguna dengan set baru (atomik). */
function storeRecoveryCodes(PDO $db, int $userId, array $codes): void {
    ensureRecoveryCodesTable($db);
    $db->beginTransaction();
    try {
        $db->prepare('DELETE FROM totp_recovery_codes WHERE user_id = ?')->execute([$userId]);
        $ins = $db->prepare('INSERT INTO totp_recovery_codes (user_id, code_hash) VALUES (?, ?)');
        foreach ($codes as $code) {
            $ins->execute([$userId, password_hash(normalizeRecoveryCode($code), PASSWORD_DEFAULT)]);
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function recoveryCodesRemaining(PDO $db, int $userId): int {
    ensureRecoveryCodesTable($db);
    $s = $db->prepare('SELECT COUNT(*) FROM totp_recovery_codes WHERE user_id = ? AND used_at IS NULL');
    $s->execute([$userId]);
    return (int)$s->fetchColumn();
}

function deleteRecoveryCodes(PDO $db, int $userId): void {
    ensureRecoveryCodesTable($db);
    $db->prepare('DELETE FROM totp_recovery_codes WHERE user_id = ?')->execute([$userId]);
}

/**
 * Pakai satu kode. Mengembalikan sisa kode (>= 0) bila cocok, atau null bila tidak.
 * Semua kode yang belum terpakai selalu diperiksa agar waktu respons tidak membocorkan
 * kode mana yang cocok. Penandaan "terpakai" atomik: dua permintaan serentak dengan
 * kode yang sama hanya satu yang berhasil.
 */
function useRecoveryCode(PDO $db, int $userId, string $input): ?int {
    ensureRecoveryCodesTable($db);
    $code = normalizeRecoveryCode($input);
    if (strlen($code) !== RECOVERY_CODE_LENGTH || strspn($code, RECOVERY_ALPHABET) !== RECOVERY_CODE_LENGTH) {
        return null;
    }
    $s = $db->prepare('SELECT id, code_hash FROM totp_recovery_codes WHERE user_id = ? AND used_at IS NULL');
    $s->execute([$userId]);
    $matched = null;
    foreach ($s->fetchAll() as $row) {
        if (password_verify($code, $row['code_hash']) && $matched === null) $matched = (int)$row['id'];
    }
    if ($matched === null) return null;
    $u = $db->prepare('UPDATE totp_recovery_codes SET used_at = NOW() WHERE id = ? AND used_at IS NULL');
    $u->execute([$matched]);
    if ($u->rowCount() !== 1) return null;
    return recoveryCodesRemaining($db, $userId);
}
