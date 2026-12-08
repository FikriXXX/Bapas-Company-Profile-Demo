<?php
// admin/berita.php
require_once __DIR__ . '/includes/auth.php';
requireAccess('berita');

$pageTitle = 'Kelola Berita';
$breadcrumbs = ['Publikasi', 'Kelola Berita'];
$db = getDB();
$currentUser = getCurrentUser();

// Handle Delete Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid.');
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $db->prepare("SELECT * FROM berita WHERE id = ?");
        $stmt->execute([$id]);
        $berita = $stmt->fetch();

        if ($berita) {
            $del = $db->prepare("DELETE FROM berita WHERE id = ?");
            $del->execute([$id]);

            logAuditChange('berita', $id, 'judul', $berita['judul'], null, 'delete', $currentUser['id']);
            setFlash('success', 'Berita "' . $berita['judul'] . '" berhasil dihapus.');
        }
    }
    header('Location: /admin/berita.php');
    exit;
}

// Search and Filter Params
$search = trim($_GET['q'] ?? '');
$filterKategori = trim($_GET['kategori'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');

$sql = "SELECT b.*, u.nama as author_nama FROM berita b LEFT JOIN users u ON b.updated_by = u.id WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (b.judul LIKE ? OR b.excerpt LIKE ? OR b.author_pk LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($filterKategori)) {
    $sql .= " AND b.kategori = ?";
    $params[] = $filterKategori;
}

if (!empty($filterStatus)) {
    $sql .= " AND b.status = ?";
    $params[] = $filterStatus;
}

$sql .= " ORDER BY b.tanggal DESC, b.id DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$beritaList = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="space-y-4">
    <!-- Header Title & Action Toolbar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-800">Daftar Berita &amp; Artikel</h1>
            <p class="text-xs text-slate-500 mt-0.5">Kelola berita kegiatan, kebijakan, dan pengumuman resmi instansi.</p>
        </div>
        <a href="/admin/berita_form.php" class="px-3.5 py-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-colors self-start sm:self-auto">
            <span class="material-symbols-outlined text-[16px]">add</span>
            <span>Tulis Berita Baru</span>
        </a>
    </div>

    <!-- Search & Filter Toolbar -->
    <div class="bg-white border border-[#E4E7EC] rounded-lg p-3">
        <form method="GET" action="/admin/berita.php" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center">
            <!-- Search Query -->
            <div class="sm:col-span-6 relative">
                <span class="material-symbols-outlined absolute left-2.5 top-2 text-slate-400 text-[16px]">search</span>
                <input type="text" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="Cari judul artikel, ringkasan, atau nama penulis PK..." class="w-full pl-8 pr-3 py-1.5 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
            </div>

            <!-- Kategori Filter -->
            <div class="sm:col-span-3">
                <select name="kategori" class="w-full px-2.5 py-1.5 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:ring-2 focus:ring-[#0A1E42]">
                    <option value="">Semua Kategori</option>
                    <option value="Kegiatan" <?= $filterKategori === 'Kegiatan' ? 'selected' : '' ?>>Kegiatan</option>
                    <option value="Kemandirian" <?= $filterKategori === 'Kemandirian' ? 'selected' : '' ?>>Kemandirian</option>
                    <option value="Sinergi" <?= $filterKategori === 'Sinergi' ? 'selected' : '' ?>>Sinergi</option>
                    <option value="Pengumuman" <?= $filterKategori === 'Pengumuman' ? 'selected' : '' ?>>Pengumuman</option>
                    <option value="Kebijakan" <?= $filterKategori === 'Kebijakan' ? 'selected' : '' ?>>Kebijakan</option>
                </select>
            </div>

            <!-- Status Filter -->
            <div class="sm:col-span-2">
                <select name="status" class="w-full px-2.5 py-1.5 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:ring-2 focus:ring-[#0A1E42]">
                    <option value="">Semua Status</option>
                    <option value="published" <?= $filterStatus === 'published' ? 'selected' : '' ?>>Published</option>
                    <option value="draft" <?= $filterStatus === 'draft' ? 'selected' : '' ?>>Draft</option>
                </select>
            </div>

            <!-- Filter Buttons -->
            <div class="sm:col-span-1 flex items-center gap-1.5">
                <button type="submit" class="w-full py-1.5 px-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold transition-colors text-center">
                    Cari
                </button>
                <?php if (!empty($search) || !empty($filterKategori) || !empty($filterStatus)): ?>
                    <a href="/admin/berita.php" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg" title="Reset Filter">
                        <span class="material-symbols-outlined text-[16px]">close</span>
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Data Table -->
    <div class="bg-white border border-[#E4E7EC] rounded-lg overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-[#FAFBFC] border-b border-[#E4E7EC] text-slate-500 uppercase tracking-wider text-[11px] font-semibold">
                    <tr>
                        <th class="px-5 py-3">Artikel Berita</th>
                        <th class="px-5 py-3">Kategori</th>
                        <th class="px-5 py-3">Tanggal</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-center">Pembaca</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E4E7EC] text-slate-700">
                    <?php if (empty($beritaList)): ?>
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center text-slate-400">
                                <span class="material-symbols-outlined text-3xl mb-1 text-slate-300 block">newspaper</span>
                                <p class="text-xs">Belum ada berita yang sesuai dengan filter atau pencarian Anda.</p>
                                <a href="/admin/berita_form.php" class="inline-block mt-2 text-xs font-semibold text-[#0A1E42] hover:underline">
                                    + Tulis Berita Baru
                                </a>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($beritaList as $b): ?>
                            <tr class="hover:bg-slate-50/50 transition-colors h-14">
                                <!-- Photo & Title -->
                                <td class="px-5 py-2.5 max-w-md">
                                    <div class="flex items-center gap-3">
                                        <div class="w-12 h-9 rounded bg-slate-100 border border-[#E4E7EC] overflow-hidden shrink-0 flex items-center justify-center">
                                            <?php if (!empty($b['foto_path'])): ?>
                                                <img src="<?= htmlspecialchars($b['foto_path'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-full h-full object-cover">
                                            <?php else: ?>
                                                <span class="material-symbols-outlined text-slate-400 text-base">image</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="min-w-0">
                                            <a href="/admin/berita_form.php?id=<?= $b['id'] ?>" class="font-medium text-slate-800 hover:text-[#0A1E42] line-clamp-1 block">
                                                <?= htmlspecialchars($b['judul'], ENT_QUOTES, 'UTF-8') ?>
                                            </a>
                                            <div class="flex items-center gap-2 text-[11px] text-slate-400 mt-0.5">
                                                <span class="font-mono">/berita/<?= htmlspecialchars($b['slug'], ENT_QUOTES, 'UTF-8') ?></span>
                                                <?php if (!empty($b['author_pk'])): ?>
                                                    <span class="text-slate-300">•</span>
                                                    <span class="text-slate-600">PK: <?= htmlspecialchars($b['author_pk'], ENT_QUOTES, 'UTF-8') ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Kategori -->
                                <td class="px-5 py-2.5 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                        <?= htmlspecialchars($b['kategori'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>

                                <!-- Tanggal -->
                                <td class="px-5 py-2.5 text-slate-500 whitespace-nowrap">
                                    <?= date('d M Y', strtotime($b['tanggal'])) ?>
                                </td>

                                <!-- Status Badge -->
                                <td class="px-5 py-2.5 whitespace-nowrap">
                                    <?php if ($b['status'] === 'published'): ?>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-[#15803D] bg-[#DCFCE7] border border-[#BBF7D0]">
                                            Published
                                        </span>
                                    <?php else: ?>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-[#92400E] bg-[#FEF3C7] border border-[#FDE68A]">
                                            Draft
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <!-- Views Count -->
                                <td class="px-5 py-2.5 text-center whitespace-nowrap text-slate-600 font-mono text-xs">
                                    <?= number_format((int)($b['views'] ?? 0), 0, ',', '.') ?>
                                </td>

                                <!-- Action Buttons -->
                                <td class="px-5 py-2.5 text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-1">
                                        <?php if ($b['status'] === 'published'): ?>
                                            <a href="/berita/<?= htmlspecialchars($b['slug'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" title="Lihat di Situs" class="p-1 rounded text-slate-500 hover:text-[#0A1E42] hover:bg-slate-100 transition-colors">
                                                <span class="material-symbols-outlined text-[16px]">open_in_new</span>
                                            </a>
                                        <?php endif; ?>

                                        <a href="/admin/berita_preview.php?id=<?= $b['id'] ?>" target="_blank" title="Pratinjau" class="p-1 rounded text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition-colors">
                                            <span class="material-symbols-outlined text-[16px]">visibility</span>
                                        </a>

                                        <a href="/admin/berita_form.php?id=<?= $b['id'] ?>" title="Edit" class="p-1 rounded text-slate-500 hover:text-[#0A1E42] hover:bg-slate-100 transition-colors">
                                            <span class="material-symbols-outlined text-[16px]">edit</span>
                                        </a>

                                        <form method="POST" action="/admin/berita.php" data-confirm-title="Hapus Berita" data-confirm-message="Yakin ingin menghapus artikel '<?= htmlspecialchars($b['judul'], ENT_QUOTES, 'UTF-8') ?>'? Tindakan ini tidak dapat dibatalkan." class="inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= $b['id'] ?>">
                                            <button type="submit" title="Hapus" class="p-1 rounded text-slate-400 hover:text-[#B91C1C] hover:bg-rose-50 transition-colors">
                                                <span class="material-symbols-outlined text-[16px]">delete</span>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
