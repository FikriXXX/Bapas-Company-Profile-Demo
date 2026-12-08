<?php
// admin/pesan.php - Pesan dari formulir Kontak publik (Restricted to Super Admin)
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../config/schema.php';
requireRole('super_admin');

$pageTitle = 'Pesan Masuk';
$breadcrumbs = ['Sistem & Tata Kelola', 'Pesan Masuk'];
$db = getDB();
$currentUser = getCurrentUser();
ensureContactTable($db);

$view = ($_GET['view'] ?? '') === 'selesai' ? 'selesai' : (($_GET['view'] ?? '') === 'semua' ? 'semua' : 'baru');
$search = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

// Tandai sudah / belum ditindaklanjuti
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid.');
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $action = $_POST['action'] ?? '';
        if (in_array($action, ['selesai', 'buka'], true)) {
            $done = $action === 'selesai';
            $stmt = $db->prepare($done
                ? "UPDATE pesan_kontak SET ditindaklanjuti_at = NOW(), ditindaklanjuti_oleh = ? WHERE id = ? AND ditindaklanjuti_at IS NULL"
                : "UPDATE pesan_kontak SET ditindaklanjuti_at = NULL, ditindaklanjuti_oleh = ? WHERE id = ? AND ditindaklanjuti_at IS NOT NULL");
            $stmt->execute([$done ? $currentUser['id'] : null, $id]);
            if ($stmt->rowCount() > 0) {
                logAuditChange('pesan_kontak', $id, 'tindak_lanjut', $done ? 'baru' : 'selesai', $done ? 'selesai' : 'baru', 'update', $currentUser['id']);
                setFlash('success', $done ? 'Pesan ditandai sudah ditindaklanjuti.' : 'Pesan dibuka kembali.');
            }
        }
    }
    header('Location: /admin/pesan.php?view=' . $view);
    exit;
}

$where = ['1=1'];
$params = [];
if ($view === 'baru') {
    $where[] = 'p.ditindaklanjuti_at IS NULL';
} elseif ($view === 'selesai') {
    $where[] = 'p.ditindaklanjuti_at IS NOT NULL';
}
if ($search !== '') {
    $where[] = '(p.nama LIKE ? OR p.email LIKE ? OR p.pesan LIKE ?)';
    array_push($params, "%$search%", "%$search%", "%$search%");
}
$whereSql = implode(' AND ', $where);

$count = $db->prepare("SELECT COUNT(*) FROM pesan_kontak p WHERE $whereSql");
$count->execute($params);
$total = (int)$count->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);

$stmt = $db->prepare("SELECT p.*, u.nama AS petugas FROM pesan_kontak p LEFT JOIN users u ON p.ditindaklanjuti_oleh = u.id
    WHERE $whereSql ORDER BY p.created_at DESC, p.id DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
$stmt->execute($params);
$messages = $stmt->fetchAll();

$subjects = [
    'Pengaduan' => 'Pengaduan Kualitas Layanan',
    'Litmas' => 'Berkas Litmas',
    'Bimbingan' => 'Jadwal Wajib Lapor / Bimbingan',
    'Kerjasama' => 'Kemitraan Pokmas Lipas',
];
$e = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$link = static fn (array $extra): string => '/admin/pesan.php?' . http_build_query(array_merge(['view' => $view, 'q' => $search], $extra));

require_once __DIR__ . '/includes/header.php';
?>

<div class="space-y-4">
    <div>
        <h1 class="text-xl font-semibold text-slate-800">Pesan Masuk dari Halaman Kontak</h1>
        <p class="text-xs text-slate-500 mt-0.5">Pengirim dijanjikan tindak lanjut 1x24 jam hari kerja. Tandai pesan setelah dibalas.</p>
    </div>

    <div class="bg-white border border-[#E4E7EC] rounded-lg p-3 flex flex-col sm:flex-row gap-3 sm:items-center justify-between">
        <div class="flex items-center gap-1.5">
            <?php foreach (['baru' => 'Belum Ditindaklanjuti', 'selesai' => 'Sudah Ditindaklanjuti', 'semua' => 'Semua'] as $key => $label): ?>
                <a href="<?= $e($link(['view' => $key])) ?>" class="px-3 py-1.5 rounded-lg text-xs font-semibold <?= $view === $key ? 'bg-[#0A1E42] text-white' : 'border border-[#E4E7EC] text-slate-700 hover:bg-slate-50' ?>"><?= $label ?></a>
            <?php endforeach; ?>
        </div>
        <form method="GET" action="/admin/pesan.php" class="flex items-center gap-2">
            <input type="hidden" name="view" value="<?= $e($view) ?>">
            <input type="text" name="q" value="<?= $e($search) ?>" placeholder="Cari nama, email, isi pesan..." class="w-64 px-3 py-1.5 text-xs bg-white border border-[#E4E7EC] rounded-lg">
            <button type="submit" class="py-1.5 px-3 bg-[#0A1E42] text-white rounded-lg text-xs font-semibold">Cari</button>
        </form>
    </div>

    <?php if (empty($messages)): ?>
        <div class="bg-white border border-[#E4E7EC] rounded-lg p-12 text-center text-slate-400">
            <span class="material-symbols-outlined text-4xl mb-2 text-slate-300 block">mark_email_read</span>
            <p class="text-xs">Tidak ada pesan pada daftar ini.</p>
        </div>
    <?php endif; ?>

    <?php foreach ($messages as $m): ?>
        <div class="bg-white border border-[#E4E7EC] rounded-lg p-5 shadow-xs space-y-3">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-[#E4E7EC]">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold text-slate-800"><?= $e($m['nama']) ?></span>
                    <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700"><?= $e($subjects[$m['subjek']] ?? $m['subjek']) ?></span>
                </div>
                <span class="text-xs text-slate-500"><?= date('d M Y, H:i', strtotime($m['created_at'])) ?> WIB</span>
            </div>

            <div class="text-xs text-slate-600 flex flex-wrap gap-x-5 gap-y-1">
                <span>Email: <a class="font-medium text-[#0A1E42] hover:underline" href="mailto:<?= $e(rawurlencode($m['email'])) ?>"><?= $e($m['email']) ?></a></span>
                <span>Telepon: <span class="font-medium"><?= $e($m['telepon'] ?: '-') ?></span></span>
            </div>

            <div class="p-3 bg-[#FAFBFC] border border-[#E4E7EC] rounded-lg text-xs text-slate-800 leading-relaxed whitespace-pre-wrap break-words"><?= $e($m['pesan']) ?></div>

            <form method="POST" action="<?= $e($link(['page' => $page])) ?>" class="flex items-center justify-end gap-3">
                <?= csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                <?php if ($m['ditindaklanjuti_at']): ?>
                    <span class="text-[11px] text-[#15803D]">Ditindaklanjuti <?= date('d M Y, H:i', strtotime($m['ditindaklanjuti_at'])) ?> oleh <?= $e($m['petugas'] ?? '-') ?></span>
                    <button type="submit" name="action" value="buka" class="px-3 py-1.5 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold">Buka Kembali</button>
                <?php else: ?>
                    <button type="submit" name="action" value="selesai" class="px-3 py-1.5 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold">Tandai Sudah Ditindaklanjuti</button>
                <?php endif; ?>
            </form>
        </div>
    <?php endforeach; ?>

    <?php if ($pages > 1): ?>
        <div class="flex items-center justify-center gap-3 text-xs">
            <?php if ($page > 1): ?><a class="font-semibold text-[#0A1E42] hover:underline" href="<?= $e($link(['page' => $page - 1])) ?>">&larr; Sebelumnya</a><?php endif; ?>
            <span class="text-slate-500">Halaman <?= $page ?> dari <?= $pages ?></span>
            <?php if ($page < $pages): ?><a class="font-semibold text-[#0A1E42] hover:underline" href="<?= $e($link(['page' => $page + 1])) ?>">Berikutnya &rarr;</a><?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
