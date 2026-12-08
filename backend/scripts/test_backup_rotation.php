<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/test_backup_rotation.php - Uji logika rotasi cadangan. Tanpa database; hanya memakai
// folder sementara dan nama berkas sintetis (tidak menyentuh BACKUP_DIR).
require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/backup.php';

$pass = 0; $fail = 0;
function check(string $n, bool $ok, string $d = ''): void {
    global $pass, $fail; $ok ? $pass++ : $fail++;
    echo ($ok ? '  [OK]    ' : '  [GAGAL] ') . $n . ($ok || $d === '' ? '' : "  -> $d") . "\n";
}
$name = static fn(string $dt): string => 'bapas_backup_' . date('Y-m-d_His', strtotime($dt)) . '.sql.enc';

// 120 hari, satu cadangan per hari pukul 02:00, ditambah dua cadangan di hari terakhir
$now = strtotime('2026-12-03 12:00:00');
$names = [];
for ($i = 0; $i < 120; $i++) $names[] = $name(date('Y-m-d', $now - $i * 86400) . ' 02:00:00');
$names[] = $name('2026-12-03 09:00:00'); $names[] = $name('2026-12-03 11:30:00');
$names[] = 'bapas_backup_lama.sql';           // bukan pola kita
$names[] = 'bapas_backup_2026-09-02_162331.sql'; // cadangan lama tanpa .enc
$keep = selectBackupsToKeep($names, 14, 8, 6);

echo "Rotasi 14/8/6\n";
check('berkas di luar pola tidak pernah masuk daftar', !in_array('bapas_backup_lama.sql', $keep, true) && !in_array('bapas_backup_2026-09-02_162331.sql', $keep, true));
check('cadangan terbaru dipertahankan', in_array($name('2026-12-03 11:30:00'), $keep, true));
check('di hari yang sama hanya yang terbaru dipertahankan (09:00 dan 02:00 dibuang)', !in_array($name('2026-12-03 09:00:00'), $keep, true) && !in_array($name('2026-12-03 02:00:00'), $keep, true));
$days = array_map(fn($n) => date('Y-m-d', backupFileTime($n)), $keep);
check('14 hari terakhir ada', count(array_filter(range(0, 13), fn($i) => in_array(date('Y-m-d', $now - $i * 86400), $days, true))) === 14);
check('jumlah total masuk akal (<= 14 + 8 + 6)', count($keep) <= 28 && count($keep) >= 14, (string)count($keep));
check('cadangan 100 hari lalu (bukan yang terbaru di bulannya) dibuang', !in_array($name(date('Y-m-d', $now - 100 * 86400) . ' 02:00:00'), $keep, true));
$months = array_unique(array_map(fn($n) => date('Y-m', backupFileTime($n)), $keep));
check('cadangan 4 bulan terakhir terwakili (bulanan)', count(array_intersect($months, ['2026-12', '2026-11', '2026-10', '2026-09'])) === 4, implode(',', $months));
check('cadangan > 7 bulan tidak ada', !array_filter($keep, fn($n) => backupFileTime($n) < strtotime('2026-04-01')));
check('semua angka 0 = tidak menghapus apa pun', count(selectBackupsToKeep($names, 0, 0, 0)) === count($names) - 2);
check('tanpa cadangan = daftar kosong', selectBackupsToKeep(['x.txt'], 14, 8, 6) === []);

echo "Rotasi pada folder nyata (sementara)\n";
$dir = sys_get_temp_dir() . '/bapas_rot_' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
foreach ($names as $n) { file_put_contents("$dir/$n", 'x'); if (backupFileTime($n)) file_put_contents("$dir/$n.json", '{}'); }
file_put_contents("$dir/catatan.txt", 'jangan hapus');
$dry = rotateBackups($dir, 14, 8, 6, false);
check('mode periksa tidak menghapus berkas', count(glob("$dir/bapas_backup_*.sql.enc")) === count($names) - 2);
$r = rotateBackups($dir, 14, 8, 6, true);
$left = array_map('basename', glob("$dir/bapas_backup_*.sql.enc"));
check('terapkan: sisa sama dengan daftar dipertahankan', count($left) === count($r['keep']) && !array_diff($left, $r['keep']));
check('manifest .json ikut dihapus bersama cadangannya', count(glob("$dir/bapas_backup_*.sql.enc.json")) === count($left));
check('catatan.txt utuh', is_file("$dir/catatan.txt"));
check('berkas .sql lama (bukan .enc) utuh', is_file("$dir/bapas_backup_2026-09-02_162331.sql"));
array_map('unlink', glob("$dir/*")); rmdir($dir);

echo "\nRingkasan: $pass lulus, $fail gagal.\n";
exit($fail === 0 ? 0 : 1);
