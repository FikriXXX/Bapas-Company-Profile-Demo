<?php
// admin/index.php
$pageTitle = 'Dashboard';
$breadcrumbs = ['Dashboard'];
require_once __DIR__ . '/includes/header.php';

$db = getDB();
$role = $currentUser['role'] ?? '';

// Fetch stats based on role
$stats = [
    'berita_published' => 0,
    'berita_draft' => 0,
    'pejabat_total' => 0,
    'layanan_total' => 0,
    'users_active' => 0,
    'total_views' => 0,
    'dokumen_total' => 0,
    'dokumen_published' => 0,
];

$contentTimestamps = [];

if (canAccess('berita')) {
    $stats['berita_published'] = (int) $db->query("SELECT COUNT(*) FROM berita WHERE status = 'published'")->fetchColumn();
    $stats['berita_draft'] = (int) $db->query("SELECT COUNT(*) FROM berita WHERE status = 'draft'")->fetchColumn();
    $stats['total_views'] = (int) $db->query("SELECT SUM(views) FROM berita")->fetchColumn();
}

if (canAccess('pejabat')) {
    $stats['pejabat_total'] = (int) $db->query("SELECT COUNT(*) FROM pejabat")->fetchColumn();
}

if (canAccess('informasi_publik')) {
    $stats['layanan_total'] = (int) $db->query("SELECT COUNT(*) FROM layanan")->fetchColumn();
    $stats['dokumen_total'] = (int) $db->query("SELECT COUNT(*) FROM informasi_publik")->fetchColumn();
    $stats['dokumen_published'] = (int) $db->query("SELECT COUNT(*) FROM informasi_publik WHERE status = 'published'")->fetchColumn();

    $contentTimestamps['beranda'] = $db->query("SELECT MAX(updated_at) FROM halaman_konten WHERE halaman = 'beranda'")->fetchColumn();
    $contentTimestamps['profil'] = $db->query("SELECT MAX(updated_at) FROM halaman_konten WHERE halaman = 'profil'")->fetchColumn();
    $contentTimestamps['layanan'] = $db->query("SELECT MAX(updated_at) FROM layanan")->fetchColumn();
    $contentTimestamps['informasi_publik'] = $db->query("SELECT MAX(updated_at) FROM informasi_publik")->fetchColumn();
    $contentTimestamps['kontak'] = $db->query("SELECT MAX(updated_at) FROM site_settings")->fetchColumn();
}

if (hasRole('super_admin')) {
    $stats['users_active'] = (int) $db->query("SELECT COUNT(*) FROM users WHERE status = 'aktif'")->fetchColumn();
}

// Fetch last 10 audit activity logs for recent activity table
$recentAudit = $db->query("
    SELECT a.*, u.nama as admin_nama, u.role as admin_role 
    FROM audit_log a 
    LEFT JOIN users u ON a.changed_by = u.id 
    ORDER BY a.changed_at DESC, a.id DESC 
    LIMIT 10
")->fetchAll();

// date() hanya mengenal nama bulan Inggris
function tanggalDashboard(string $waktu, string $format = 'd M Y, H:i'): string {
    return strtr(date($format, strtotime($waktu)), ['May' => 'Mei', 'Aug' => 'Agu', 'Oct' => 'Okt', 'Dec' => 'Des']);
}

// Quick mapping for friendly table names
function formatAuditTable(string $table): string {
    return match ($table) {
        'berita' => 'Berita',
        'pejabat' => 'Pejabat',
        'layanan' => 'Layanan',
        'informasi_publik' => 'Informasi Publik (PPID)',
        'halaman_konten' => 'Konten Halaman',
        'pengaduan' => 'Pengaduan',
        'pesan_kontak' => 'Pesan Masuk',
        'site_settings' => 'Kontak / Info Situs',
        'users' => 'Pengguna',
        'roles' => 'Role',
        default => ucfirst($table),
    };
}
?>

<!-- Page Title & Quick Actions -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
        <h1 class="text-[28px] leading-8 font-medium text-slate-900">Dashboard</h1>
        <p class="text-sm text-slate-500 mt-1">Data situs dan aktivitas pengelolaan Bapas Jakarta Timur/Utara</p>
    </div>
    <div class="flex items-center gap-2">
        <?php if (canAccess('berita')): ?>
            <a href="/admin/berita_form.php" class="h-9 px-4 rounded-lg text-[13px] font-medium flex items-center gap-2 transition-colors bg-[#0A1E42] hover:bg-[#061530] text-white">
                <span class="material-symbols-outlined">add</span>
                <span>Tulis Berita</span>
            </a>
        <?php endif; ?>
        <?php if (canAccess('informasi_publik')): ?>
            <a href="/admin/informasi_publik.php" class="h-9 px-4 rounded-lg text-[13px] font-medium flex items-center gap-2 transition-colors <?= !canAccess('berita') ? 'bg-[#0A1E42] hover:bg-[#061530] text-white' : 'bg-white border border-[#E4E7EC] hover:bg-slate-50 text-slate-700' ?>">
                <span class="material-symbols-outlined">folder_open</span>
                <span>Kelola PPID</span>
            </a>
        <?php endif; ?>
        <?php if (canAccess('beranda')): ?>
            <a href="/admin/beranda.php" class="h-9 px-4 rounded-lg text-[13px] font-medium flex items-center gap-2 transition-colors bg-white border border-[#E4E7EC] hover:bg-slate-50 text-slate-700">
                <span class="material-symbols-outlined">edit_note</span>
                <span>Edit Beranda</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Key Stat Cards Grid -->
<?php if ($role === 'admin_konten'): ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Beranda Timestamp -->
        <div class="bg-white border border-[#E4E7EC] rounded-[12px] p-5">
            <p class="text-[13px] text-slate-500">Halaman Beranda</p>
            <p class="font-mono tabular-nums text-[28px] leading-8 font-medium text-[#0A1E42] mt-2">
                <?= $contentTimestamps['beranda'] ? tanggalDashboard($contentTimestamps['beranda'], 'd M') : '&ndash;' ?>
            </p>
            <span class="text-xs text-slate-500 mt-2 block"><?= $contentTimestamps['beranda'] ? 'Diperbarui pukul ' . tanggalDashboard($contentTimestamps['beranda'], 'H:i · Y') : 'Belum pernah diedit' ?></span>
        </div>

        <!-- Layanan Total -->
        <div class="bg-white border border-[#E4E7EC] rounded-[12px] p-5">
            <p class="text-[13px] text-slate-500">Modul Layanan</p>
            <p class="font-mono tabular-nums text-[28px] leading-8 font-medium text-[#0A1E42] mt-2"><?= $stats['layanan_total'] ?></p>
            <span class="text-xs text-slate-500 mt-2 block">Layanan aktif di situs</span>
        </div>

        <!-- Informasi Publik (PPID) -->
        <div class="bg-white border border-[#E4E7EC] rounded-[12px] p-5">
            <p class="text-[13px] text-slate-500">Informasi Publik (PPID)</p>
            <p class="font-mono tabular-nums text-[28px] leading-8 font-medium text-[#0A1E42] mt-2"><?= $stats['dokumen_published'] ?> <span class="text-sm font-normal text-slate-500">/ <?= $stats['dokumen_total'] ?></span></p>
            <span class="text-xs text-slate-500 mt-2 block">Item aktif dipublikasikan</span>
        </div>

        <!-- Kontak Settings Timestamp -->
        <div class="bg-white border border-[#E4E7EC] rounded-[12px] p-5">
            <p class="text-[13px] text-slate-500">Kontak &amp; Info Situs</p>
            <p class="font-mono tabular-nums text-[28px] leading-8 font-medium text-[#0A1E42] mt-2">
                <?= $contentTimestamps['kontak'] ? tanggalDashboard($contentTimestamps['kontak'], 'd M') : '&ndash;' ?>
            </p>
            <span class="text-xs text-slate-500 mt-2 block"><?= $contentTimestamps['kontak'] ? 'Diperbarui pukul ' . tanggalDashboard($contentTimestamps['kontak'], 'H:i · Y') : 'Belum ada pembaruan' ?></span>
        </div>
    </div>
<?php else: ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 <?= $role === 'super_admin' ? 'lg:grid-cols-5 sm:max-lg:[&>*:last-child]:col-span-2' : 'lg:grid-cols-4' ?> gap-4">
        <?php if (canAccess('berita')): ?>
            <div class="bg-white border border-[#E4E7EC] rounded-[12px] p-5">
                <p class="text-[13px] text-slate-500">Berita Diterbitkan</p>
                <p class="font-mono tabular-nums text-[28px] leading-8 font-medium text-[#0A1E42] mt-2"><?= $stats['berita_published'] ?></p>
                <span class="text-xs text-slate-500 mt-2 block"><?= $stats['berita_draft'] ?> draf tersimpan</span>
            </div>

            <div class="bg-white border border-[#E4E7EC] rounded-[12px] p-5">
                <p class="text-[13px] text-slate-500">Total Pembaca Berita</p>
                <p class="font-mono tabular-nums text-[28px] leading-8 font-medium text-[#0A1E42] mt-2"><?= number_format($stats['total_views'], 0, ',', '.') ?></p>
                <span class="text-xs text-slate-500 mt-2 block">Total klik artikel publik</span>
            </div>
        <?php endif; ?>

        <?php if (canAccess('informasi_publik')): ?>
            <div class="bg-white border border-[#E4E7EC] rounded-[12px] p-5">
                <p class="text-[13px] text-slate-500">Item PPID Aktif</p>
                <p class="font-mono tabular-nums text-[28px] leading-8 font-medium text-[#0A1E42] mt-2"><?= $stats['dokumen_published'] ?></p>
                <span class="text-xs text-slate-500 mt-2 block"><?= $stats['dokumen_total'] ?> total informasi terdaftar</span>
            </div>
        <?php endif; ?>

        <?php if (canAccess('pejabat')): ?>
            <div class="bg-white border border-[#E4E7EC] rounded-[12px] p-5">
                <p class="text-[13px] text-slate-500">Struktur Pejabat</p>
                <p class="font-mono tabular-nums text-[28px] leading-8 font-medium text-[#0A1E42] mt-2"><?= $stats['pejabat_total'] ?></p>
                <span class="text-xs text-slate-500 mt-2 block">Pimpinan terdaftar</span>
            </div>
        <?php endif; ?>

        <?php if (hasRole('super_admin')): ?>
            <div class="bg-white border border-[#E4E7EC] rounded-[12px] p-5">
                <p class="text-[13px] text-slate-500">Administrator Aktif</p>
                <p class="font-mono tabular-nums text-[28px] leading-8 font-medium text-[#0A1E42] mt-2"><?= $stats['users_active'] ?></p>
                <span class="text-xs text-slate-500 mt-2 block">Akun pengelola sistem</span>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- Activity & Overview Tables -->
<div class="bg-white border border-[#E4E7EC] rounded-[12px] overflow-hidden">
    <div class="px-5 py-4 border-b border-[#E4E7EC] flex items-center justify-between gap-4">
        <div>
            <h2 class="text-base font-medium text-slate-900">Aktivitas Terbaru</h2>
            <p class="text-[13px] text-slate-500 mt-1">10 perubahan data terakhir</p>
        </div>
        <?php if (hasRole('super_admin')): ?>
            <a href="/admin/riwayat.php" class="text-[13px] font-medium text-[#0A1E42] hover:underline flex items-center gap-1 whitespace-nowrap">
                <span>Lihat semua riwayat</span>
                <span class="material-symbols-outlined">arrow_forward</span>
            </a>
        <?php endif; ?>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left text-[13px]">
            <thead class="bg-[#FAFBFC] border-b border-[#E4E7EC] text-slate-500 text-xs">
                <tr>
                    <th class="px-5 py-3 font-medium">Waktu</th>
                    <th class="px-5 py-3 font-medium">Administrator</th>
                    <th class="px-5 py-3 font-medium">Bagian &amp; Kolom</th>
                    <th class="px-5 py-3 font-medium">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#E4E7EC] text-slate-700 font-normal">
                <?php if (empty($recentAudit)): ?>
                    <tr>
                        <td colspan="4" class="px-5 py-10 text-center text-slate-500">
                            <span class="material-symbols-outlined !text-[32px] mb-2 text-slate-300 block">history</span>
                            <span>Belum ada aktivitas yang tercatat.</span>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentAudit as $log): ?>
                        <tr class="hover:bg-slate-50 transition-colors">
                            <!-- Waktu -->
                            <td class="px-5 py-3 font-mono tabular-nums text-xs text-slate-600 whitespace-nowrap">
                                <?= tanggalDashboard($log['changed_at']) ?>
                            </td>

                            <!-- Administrator -->
                            <td class="px-5 py-3 whitespace-nowrap">
                                <span class="font-medium text-slate-800"><?= htmlspecialchars($log['admin_nama'] ?? 'Sistem', ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="text-xs text-slate-500 block"><?= htmlspecialchars(getRoleLabel($log['admin_role'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                            </td>

                            <!-- Bagian -->
                            <td class="px-5 py-3">
                                <span class="font-medium text-slate-800"><?= formatAuditTable($log['table_name']) ?></span>
                                <span class="font-mono text-xs text-slate-500">/ <?= htmlspecialchars($log['field_name'], ENT_QUOTES, 'UTF-8') ?></span>
                            </td>

                            <!-- Aksi -->
                            <td class="px-5 py-3 whitespace-nowrap">
                                <?php [$aksi, $titik] = match ($log['action_type']) {
                                    'create', 'insert' => ['Dibuat', 'bg-[#15803D]'],
                                    'update' => ['Diubah', 'bg-[#B8901F]'],
                                    'delete' => ['Dihapus', 'bg-[#B91C1C]'],
                                    'rollback' => ['Dipulihkan', 'bg-[#0A1E42]'],
                                    default => [ucfirst((string) $log['action_type']), 'bg-slate-400'],
                                }; ?>
                                <span class="inline-flex items-center gap-2 text-slate-700">
                                    <span class="w-1.5 h-1.5 rounded-full <?= $titik ?>"></span><?= htmlspecialchars($aksi, ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
