<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/purge_retention.php - Menjalankan batas retensi data pengaduan.
// Hanya menghapus laporan yang melewati retention_until DAN sudah selesai atau
// ditolak. Tanpa --apply skrip hanya melaporkan (tidak mengubah apa pun).
// Contoh cron harian: php /var/www/bapas/scripts/purge_retention.php --apply

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/schema.php';
require_once __DIR__ . '/../config/throttle.php';
require_once __DIR__ . '/../admin/includes/audit.php';

$apply = in_array('--apply', $argv ?? [], true);
$db = getDB();
purgeThrottle($db); // hitungan batas kirim yang sudah kedaluwarsa

// Retensi log keamanan. Percobaan login gagal (berisi IP dan nama yang diketik) cukup
// disimpan singkat; riwayat audit lebih lama untuk akuntabilitas. Ubah lewat .env;
// AUDIT_RETENTION_DAYS=0 berarti riwayat audit disimpan tanpa batas.
$failedDays = max(1, (int)envValue('FAILED_LOGIN_RETENTION_DAYS', '90'));
$auditDays = max(0, (int)envValue('AUDIT_RETENTION_DAYS', '730'));
$oldFailed = (int)$db->query("SELECT COUNT(*) FROM failed_logins WHERE attempted_at < NOW() - INTERVAL $failedDays DAY")->fetchColumn();
$oldAttempts = (int)$db->query("SELECT COUNT(*) FROM login_attempts WHERE last_attempt < NOW() - INTERVAL $failedDays DAY AND (locked_until IS NULL OR locked_until < NOW())")->fetchColumn();
$oldAudit = $auditDays > 0 ? (int)$db->query("SELECT COUNT(*) FROM audit_log WHERE changed_at < NOW() - INTERVAL $auditDays DAY")->fetchColumn() : 0;
echo "Log login gagal > $failedDays hari: $oldFailed baris; penghitung login: $oldAttempts baris; riwayat audit > " . ($auditDays ?: 'tanpa batas') . " hari: $oldAudit baris.
";
if ($apply) {
    $db->exec("DELETE FROM failed_logins WHERE attempted_at < NOW() - INTERVAL $failedDays DAY");
    $db->exec("DELETE FROM login_attempts WHERE last_attempt < NOW() - INTERVAL $failedDays DAY AND (locked_until IS NULL OR locked_until < NOW())");
    if ($auditDays > 0) $db->exec("DELETE FROM audit_log WHERE changed_at < NOW() - INTERVAL $auditDays DAY");
}

// Pesan formulir kontak (nama, email, telepon, isi pesan, IP). BELUM ada kebijakan resmi:
// keduanya 0 = nonaktif (tidak ada yang dihapus). Isi angka hanya setelah instansi memutuskan
// (lihat docs/KEBIJAKAN_RETENSI_DATA.md).
$kontakDays = max(0, (int)envValue('KONTAK_RETENTION_DAYS', '0'));
$kontakIpDays = max(0, (int)envValue('KONTAK_IP_CLEAR_DAYS', '0'));
if (tableExists($db, 'pesan_kontak')) {
    $oldKontak = $kontakDays > 0 ? (int)$db->query("SELECT COUNT(*) FROM pesan_kontak WHERE created_at < NOW() - INTERVAL $kontakDays DAY")->fetchColumn() : 0;
    $ipKontak = $kontakIpDays > 0 ? (int)$db->query("SELECT COUNT(*) FROM pesan_kontak WHERE ip_address <> '' AND created_at < NOW() - INTERVAL $kontakIpDays DAY")->fetchColumn() : 0;
    echo "Pesan kontak: hapus > " . ($kontakDays ?: 'nonaktif') . " hari: $oldKontak; kosongkan IP > " . ($kontakIpDays ?: 'nonaktif') . " hari: $ipKontak.
";
    if ($apply) {
        if ($kontakIpDays > 0) $db->exec("UPDATE pesan_kontak SET ip_address = '' WHERE ip_address <> '' AND created_at < NOW() - INTERVAL $kontakIpDays DAY");
        if ($kontakDays > 0) $db->exec("DELETE FROM pesan_kontak WHERE created_at < NOW() - INTERVAL $kontakDays DAY");
    }
}

$where = "retention_until < NOW()";
$rows = $db->query("SELECT id, ticket_number, status FROM pengaduan WHERE $where ORDER BY id")->fetchAll();
$done = array_values(array_filter($rows, static fn ($r) => in_array($r['status'], ['selesai', 'ditolak'], true)));
$open = count($rows) - count($done);

echo "Lewat masa retensi: " . count($rows) . " laporan (" . count($done) . " selesai/ditolak, $open belum ditutup).\n";
if ($open > 0) {
    echo "Laporan yang belum ditutup tidak dihapus; tindak lanjuti di panel admin.\n";
}
if (!$apply) {
    echo "Mode periksa. Tambahkan --apply untuk menghapus " . count($done) . " laporan.\n";
    exit(0);
}
$delete = $db->prepare("DELETE FROM pengaduan WHERE id = ?");
foreach ($done as $row) {
    $delete->execute([$row['id']]);
    logAuditChange('pengaduan', (int)$row['id'], 'retensi', $row['ticket_number'], null, 'delete');
}
echo "Dihapus: " . count($done) . " laporan.\n";
