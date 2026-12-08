<?php
// admin/layanan.php
require_once __DIR__ . '/includes/auth.php';
requireAccess('layanan');
require_once __DIR__ . '/../config/text.php';

$pageTitle = 'Daftar Layanan';
$breadcrumbs = ['Konten Halaman', 'Daftar Layanan'];
$db = getDB();
$currentUser = getCurrentUser();

$action = $_GET['action'] ?? 'list';
$editId = (int)($_GET['id'] ?? 0);
$editLayanan = null;

// Curated 20 Material Icons for Services
$availableIcons = [
    'description', 'diversity_3', 'visibility', 'handshake', 'gavel',
    'manage_search', 'groups', 'handyman', 'shield', 'verified_user',
    'support_agent', 'psychology', 'school', 'work', 'health_and_safety',
    'badge', 'balance', 'folder_shared', 'hub', 'contact_support'
];

// Handle Reorder Action (Up / Down)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['move_up', 'move_down'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid.');
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $isUp = $_POST['action'] === 'move_up';

        // Tukar posisi dengan tetangga langsung, lalu nomori ulang 1..n agar
        // nomor urut yang kembar tidak membuat item melompat.
        $ids = array_map('intval', $db->query("SELECT id FROM layanan ORDER BY urutan ASC, id ASC")->fetchAll(PDO::FETCH_COLUMN));
        $from = array_search($id, $ids, true);
        $to = $from === false ? -1 : $from + ($isUp ? -1 : 1);

        if ($from !== false && isset($ids[$to])) {
            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            try {
                $db->beginTransaction();
                $update = $db->prepare("UPDATE layanan SET urutan = ? WHERE id = ?");
                foreach ($ids as $position => $serviceId) {
                    $update->execute([$position + 1, $serviceId]);
                }
                $db->commit();
                setFlash('success', 'Urutan tampilan layanan berhasil disesuaikan.');
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log("Reorder Error: " . $e->getMessage());
                setFlash('error', 'Gagal menyesuaikan urutan layanan.');
            }
        }
    }
    header('Location: /admin/layanan.php');
    exit;
}

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid.');
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $db->prepare("SELECT * FROM layanan WHERE id = ?");
        $stmt->execute([$id]);
        $layanan = $stmt->fetch();

        if ($layanan) {
            $del = $db->prepare("DELETE FROM layanan WHERE id = ?");
            $del->execute([$id]);

            logAuditChange('layanan', $id, 'judul', $layanan['judul'], null, 'delete', $currentUser['id']);
            setFlash('success', 'Layanan "' . $layanan['judul'] . '" berhasil dihapus.');
        }
    }
    header('Location: /admin/layanan.php');
    exit;
}

// Handle Create / Update Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['create', 'update'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF kedaluwarsa.');
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $judul = trim($_POST['judul'] ?? '');
        $icon_name = trim($_POST['icon_name'] ?? 'design_services');
        $deskripsi_singkat = trim($_POST['deskripsi_singkat'] ?? '');
        $konten_detail = trim(normalizeNewlines($_POST['konten_detail'] ?? ''));
        $is_featured = isset($_POST['is_featured']) && $_POST['is_featured'] === '1' ? 1 : 0;
        $urutan = (int)($_POST['urutan'] ?? 1);

        $oldData = null;
        if ($id > 0) {
            $oldStmt = $db->prepare("SELECT * FROM layanan WHERE id = ?");
            $oldStmt->execute([$id]);
            $oldData = $oldStmt->fetch();
        }

        if ($id > 0 && !$oldData) {
            setFlash('error', 'Layanan tidak ditemukan.');
        } elseif (empty($judul) || empty($deskripsi_singkat) || empty($konten_detail)) {
            setFlash('error', 'Judul, deskripsi singkat, dan detail layanan wajib diisi.');
        } elseif (mb_strlen($judul) > 150 || mb_strlen($deskripsi_singkat) > 255 || mb_strlen($icon_name) > 50) {
            setFlash('error', 'Judul maksimal 150 karakter dan deskripsi singkat maksimal 255 karakter.');
        } else {
            // Slug dipakai sebagai tautan (/layanan#slug): tetap saat diedit, unik saat dibuat
            $slug = ($oldData && !empty($oldData['slug']))
                ? $oldData['slug']
                : uniqueSlug($db, 'layanan', slugify($judul), $id);

            // Hanya satu layanan unggulan; reset dan simpan berhasil atau batal bersama
            $db->beginTransaction();
            if ($is_featured === 1) {
                $db->exec("UPDATE layanan SET is_featured = 0");
            }

            if ($id > 0) {
                $stmt = $db->prepare("UPDATE layanan SET judul = ?, slug = ?, icon_name = ?, deskripsi_singkat = ?, konten_detail = ?, is_featured = ?, urutan = ?, updated_by = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$judul, $slug, $icon_name, $deskripsi_singkat, $konten_detail, $is_featured, $urutan, $currentUser['id'], $id]);

                $newData = [
                    'judul' => $judul,
                    'icon_name' => $icon_name,
                    'deskripsi_singkat' => $deskripsi_singkat,
                    'is_featured' => $is_featured,
                    'urutan' => $urutan,
                ];
                logMultiFieldAudit('layanan', $id, $oldData, $newData, 'update', $currentUser['id']);
                setFlash('success', 'Data layanan berhasil diperbarui.');
            } else {
                $stmt = $db->prepare("INSERT INTO layanan (judul, slug, icon_name, deskripsi_singkat, konten_detail, is_featured, urutan, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                $stmt->execute([$judul, $slug, $icon_name, $deskripsi_singkat, $konten_detail, $is_featured, $urutan, $currentUser['id']]);
                $newId = (int)$db->lastInsertId();

                logAuditChange('layanan', $newId, 'judul', null, $judul, 'create', $currentUser['id']);
                setFlash('success', 'Layanan baru berhasil ditambahkan.');
            }
            $db->commit();

            header('Location: /admin/layanan.php');
            exit;
        }
    }

    // Gagal disimpan: tampilkan kembali formulir beserta isian
    $action = (int)($_POST['id'] ?? 0) > 0 ? 'edit' : 'create';
    $editId = 0;
    $editLayanan = array_intersect_key($_POST, array_flip(['id', 'judul', 'icon_name', 'deskripsi_singkat', 'konten_detail', 'is_featured', 'urutan']))
        + ['id' => 0];
    $editLayanan = array_filter($editLayanan, 'is_scalar');
}

// Fetch edit record
if ($action === 'edit' && $editId > 0) {
    $stmt = $db->prepare("SELECT * FROM layanan WHERE id = ?");
    $stmt->execute([$editId]);
    $editLayanan = $stmt->fetch();
    if (!$editLayanan) {
        setFlash('error', 'Layanan tidak ditemukan.');
        header('Location: /admin/layanan.php');
        exit;
    }
}

// Fetch all services
$layananList = $db->query("SELECT * FROM layanan ORDER BY urutan ASC, id ASC")->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="space-y-4">
    <!-- Header Title & Action -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-800">Daftar Modul Layanan</h1>
            <p class="text-xs text-slate-500 mt-0.5">Kelola layanan publik, alur rincian, ikon, dan tentukan layanan unggulan (featured).</p>
        </div>
        <div>
            <a href="/admin/layanan.php?action=create" class="px-3.5 py-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-colors">
                <span class="material-symbols-outlined text-[16px]">add</span>
                <span>Tambah Layanan Baru</span>
            </a>
        </div>
    </div>

    <!-- Create / Edit Form Card -->
    <?php if ($action === 'create' || $action === 'edit'): ?>
        <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs animate-fade-in mb-6">
            <div class="flex items-center justify-between pb-3 mb-4 border-b border-[#E4E7EC]">
                <h2 class="text-sm font-semibold text-slate-800 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#0A1E42]"><?= $action === 'edit' ? 'edit' : 'add_circle' ?></span>
                    <span><?= $action === 'edit' ? 'Edit Data Layanan' : 'Tambah Layanan Baru' ?></span>
                </h2>
                <a href="/admin/layanan.php" class="text-xs font-medium text-slate-400 hover:text-slate-600">Batal &amp; Tutup</a>
            </div>

            <form method="POST" action="/admin/layanan.php" class="space-y-4 max-w-3xl">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="<?= $action === 'edit' ? 'update' : 'create' ?>">
                <?php if ($action === 'edit'): ?>
                    <input type="hidden" name="id" value="<?= $editLayanan['id'] ?>">
                <?php endif; ?>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="sm:col-span-2">
                        <label for="judul" class="block text-xs font-medium text-slate-700 mb-2">Nama Layanan <span class="text-rose-500">*</span></label>
                        <input type="text" id="judul" name="judul" required
                            value="<?= htmlspecialchars($editLayanan['judul'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="Contoh: Penelitian Kemasyarakatan (Litmas)"
                            class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                    </div>

                    <div>
                        <label for="urutan" class="block text-xs font-medium text-slate-700 mb-2">Nomor Urut Tampil <span class="text-rose-500">*</span></label>
                        <input type="number" id="urutan" name="urutan" required min="1"
                            value="<?= htmlspecialchars($editLayanan['urutan'] ?? (count($layananList) + 1), ENT_QUOTES, 'UTF-8') ?>"
                            class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                    </div>
                </div>

                <!-- Icon Picker Grid -->
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-2">Pilih Ikon Layanan</label>
                    <input type="hidden" name="icon_name" id="selectedIconInput" value="<?= htmlspecialchars($editLayanan['icon_name'] ?? 'design_services', ENT_QUOTES, 'UTF-8') ?>">
                    <div class="grid grid-cols-5 sm:grid-cols-10 gap-1.5 p-2 bg-[#FAFBFC] border border-[#E4E7EC] rounded-lg">
                        <?php foreach ($availableIcons as $icon): ?>
                            <?php $isSelected = ($editLayanan['icon_name'] ?? 'design_services') === $icon; ?>
                            <button type="button"  data-icon="<?= $icon ?>"
                                class="icon-choice p-2 rounded flex items-center justify-center transition-colors <?= $isSelected ? 'bg-[#0A1E42] text-white' : 'hover:bg-slate-200 text-slate-600' ?>">
                                <span class="material-symbols-outlined text-[20px]"><?= $icon ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Short Description with Live Counter -->
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label for="deskripsi_singkat" class="block text-xs font-medium text-slate-700">
                            Deskripsi Singkat Kartu <span class="text-rose-500">*</span>
                        </label>
                        <span id="descCount" class="text-[11px] font-medium text-slate-400">0 / 80 karakter</span>
                    </div>
                    <textarea id="deskripsi_singkat" name="deskripsi_singkat" rows="2" required maxlength="150"
                        placeholder="Ringkasan 1 kalimat yang tampil pada kartu di halaman Beranda..."
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]"><?= htmlspecialchars($editLayanan['deskripsi_singkat'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>

                <!-- Full Detail Content -->
                <div>
                    <label for="konten_detail" class="block text-xs font-medium text-slate-700 mb-2">
                        Panduan &amp; Rincian Alur Lengkap <span class="text-rose-500">*</span>
                    </label>
                    <textarea id="konten_detail" name="konten_detail" rows="7" required
                        placeholder="Penjelasan lengkap mengenai prosedur, dasar hukum, dan tahapan layanan..."
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] leading-relaxed"><?= htmlspecialchars($editLayanan['konten_detail'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>

                <!-- Featured Toggle -->
                <div class="pt-2">
                    <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-medium text-slate-800 p-2.5 rounded-lg bg-[#FAFBFC] border border-[#E4E7EC]">
                        <input type="checkbox" name="is_featured" value="1" <?= !empty($editLayanan['is_featured']) ? 'checked' : '' ?> class="rounded text-[#0A1E42] focus:ring-[#0A1E42]">
                        <span>Jadikan sebagai <strong>Layanan Unggulan (Featured)</strong> di bagian atas halaman Layanan</span>
                    </label>
                </div>

                <div class="pt-4 border-t border-[#E4E7EC] flex items-center justify-end gap-2.5">
                    <a href="/admin/layanan.php" class="px-4 py-2 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold">Batal</a>
                    <button type="submit" class="px-5 py-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold shadow-xs">
                        <?= $action === 'edit' ? 'Simpan Perubahan' : 'Tambah Layanan' ?>
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- Data Table -->
    <div class="bg-white border border-[#E4E7EC] rounded-lg overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-[#FAFBFC] border-b border-[#E4E7EC] text-slate-500 uppercase tracking-wider text-[11px] font-semibold">
                    <tr>
                        <th class="px-5 py-3 w-16 text-center">Urutan</th>
                        <th class="px-5 py-3">Layanan</th>
                        <th class="px-5 py-3">Deskripsi Singkat</th>
                        <th class="px-5 py-3">Status Unggulan</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E4E7EC] text-slate-700 font-normal">
                    <?php if (empty($layananList)): ?>
                        <tr>
                            <td colspan="5" class="px-5 py-12 text-center text-slate-400">
                                <span class="material-symbols-outlined text-3xl mb-1 text-slate-300 block">design_services</span>
                                <p class="text-xs">Belum ada layanan terdaftar. Klik 'Tambah Layanan Baru' untuk menambahkan.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($layananList as $index => $l): ?>
                            <tr class="hover:bg-slate-50/50 transition-colors h-14">
                                <!-- Reorder Buttons & Position -->
                                <td class="px-5 py-2.5 text-center whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1">
                                        <form method="POST" action="/admin/layanan.php" class="inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="move_up">
                                            <input type="hidden" name="id" value="<?= $l['id'] ?>">
                                            <button type="submit" <?= $index === 0 ? 'disabled' : '' ?> class="p-0.5 rounded text-slate-400 hover:text-slate-700 disabled:opacity-20">
                                                <span class="material-symbols-outlined text-[16px]">expand_less</span>
                                            </button>
                                        </form>
                                        <span class="font-mono font-semibold text-slate-700 text-xs"><?= $l['urutan'] ?></span>
                                        <form method="POST" action="/admin/layanan.php" class="inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="move_down">
                                            <input type="hidden" name="id" value="<?= $l['id'] ?>">
                                            <button type="submit" <?= $index === count($layananList) - 1 ? 'disabled' : '' ?> class="p-0.5 rounded text-slate-400 hover:text-slate-700 disabled:opacity-20">
                                                <span class="material-symbols-outlined text-[16px]">expand_more</span>
                                            </button>
                                        </form>
                                    </div>
                                </td>

                                <!-- Title & Icon -->
                                <td class="px-5 py-2.5">
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-8 h-8 rounded bg-slate-100 border border-[#E4E7EC] flex items-center justify-center text-[#0A1E42] shrink-0">
                                            <span class="material-symbols-outlined text-[18px]"><?= htmlspecialchars($l['icon_name'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </div>
                                        <div>
                                            <span class="font-medium text-slate-800 block text-xs"><?= htmlspecialchars($l['judul'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="text-[10px] text-slate-400 font-mono">slug: #<?= htmlspecialchars($l['slug'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </div>
                                    </div>
                                </td>

                                <!-- Short Description -->
                                <td class="px-5 py-2.5 text-slate-600 max-w-xs truncate text-[11px]">
                                    <?= htmlspecialchars($l['deskripsi_singkat'], ENT_QUOTES, 'UTF-8') ?>
                                </td>

                                <!-- Featured Badge -->
                                <td class="px-5 py-2.5 whitespace-nowrap">
                                    <?php if (!empty($l['is_featured'])): ?>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-[#0A1E42] bg-[#B8901F]/20 border border-[#B8901F]/40">
                                            Featured
                                        </span>
                                    <?php else: ?>
                                        <span class="text-[11px] text-slate-400 font-normal">-</span>
                                    <?php endif; ?>
                                </td>

                                <!-- Actions -->
                                <td class="px-5 py-2.5 text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-1">
                                        <a href="/admin/layanan.php?action=edit&id=<?= $l['id'] ?>" title="Edit" class="p-1 rounded text-slate-500 hover:text-[#0A1E42] hover:bg-slate-100 transition-colors">
                                            <span class="material-symbols-outlined text-[16px]">edit</span>
                                        </a>
                                        <form method="POST" action="/admin/layanan.php" data-confirm-title="Hapus Layanan" data-confirm-message="Yakin ingin menghapus layanan '<?= htmlspecialchars($l['judul'], ENT_QUOTES, 'UTF-8') ?>'? Tindakan ini tidak dapat dibatalkan." class="inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= $l['id'] ?>">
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

<script nonce="<?= cspNonce() ?>">
    document.querySelectorAll('.icon-choice').forEach(btn => btn.addEventListener('click', () => selectIcon(btn.getAttribute('data-icon'))));
    document.getElementById('deskripsi_singkat')?.addEventListener('input', function () { updateDescCount(this); });

    function selectIcon(iconName) {
        document.getElementById('selectedIconInput').value = iconName;
        document.querySelectorAll('.icon-choice').forEach(btn => {
            if (btn.getAttribute('data-icon') === iconName) {
                btn.className = "icon-choice p-2 rounded flex items-center justify-center transition-colors bg-[#0A1E42] text-white";
            } else {
                btn.className = "icon-choice p-2 rounded flex items-center justify-center transition-colors hover:bg-slate-200 text-slate-600";
            }
        });
    }

    function updateDescCount(textarea) {
        const count = textarea.value.length;
        const label = document.getElementById('descCount');
        if (label) {
            label.textContent = `${count} / 80 karakter`;
            if (count > 80) {
                label.className = "text-[11px] font-semibold text-[#92400E]";
            } else {
                label.className = "text-[11px] font-medium text-slate-400";
            }
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const descInput = document.getElementById('deskripsi_singkat');
        if (descInput) updateDescCount(descInput);
    });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
