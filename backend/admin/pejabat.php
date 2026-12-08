<?php
// admin/pejabat.php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/upload.php';
requireAccess('pejabat');

$pageTitle = 'Kelola Pimpinan';
$breadcrumbs = ['Struktur Organisasi', 'Kelola Pejabat'];
$db = getDB();
$currentUser = getCurrentUser();

$action = $_GET['action'] ?? 'list';
$editId = (int)($_GET['id'] ?? 0);
$editPejabat = null;

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid.');
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $db->prepare("SELECT * FROM pejabat WHERE id = ?");
        $stmt->execute([$id]);
        $pejabat = $stmt->fetch();

        if ($pejabat) {
            deleteUpload($pejabat['foto_path']);

            $del = $db->prepare("DELETE FROM pejabat WHERE id = ?");
            $del->execute([$id]);

            logAuditChange('pejabat', $id, 'nama', $pejabat['nama'], null, 'delete', $currentUser['id']);
            setFlash('success', 'Pejabat "' . $pejabat['nama'] . '" berhasil dihapus.');
        }
    }
    header('Location: /admin/pejabat.php');
    exit;
}

// Handle Create / Update Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['create', 'update'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF kedaluwarsa.');
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $nama = trim($_POST['nama'] ?? '');
        $jabatan = trim($_POST['jabatan'] ?? '');
        $urutan = (int)($_POST['urutan'] ?? 1);

        $oldData = null;
        if ($id > 0) {
            $oldStmt = $db->prepare("SELECT * FROM pejabat WHERE id = ?");
            $oldStmt->execute([$id]);
            $oldData = $oldStmt->fetch();
        }
        $fotoPath = $oldData['foto_path'] ?? null;

        $error = null;
        if ($id > 0 && !$oldData) {
            $error = 'Data pejabat tidak ditemukan.';
        } elseif (empty($nama) || empty($jabatan)) {
            $error = 'Nama dan jabatan pejabat wajib diisi.';
        } elseif (mb_strlen($nama) > 150 || mb_strlen($jabatan) > 150) {
            $error = 'Nama dan jabatan maksimal 150 karakter.';
        } elseif (isset($_FILES['foto']) && $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE) {
            // Handle Photo Upload
            $uploadRes = handleImageUpload($_FILES['foto'], 'pejabat', 5);
            if (!$uploadRes['success']) {
                $error = $uploadRes['error'];
            } else {
                $fotoPath = $uploadRes['path'];
            }
        }

        if ($error !== null) {
            setFlash('error', $error);
        } else {
            if ($id > 0) {
                $stmt = $db->prepare("UPDATE pejabat SET nama = ?, jabatan = ?, foto_path = ?, urutan = ? WHERE id = ?");
                $stmt->execute([$nama, $jabatan, $fotoPath, $urutan, $id]);

                $newData = ['nama' => $nama, 'jabatan' => $jabatan, 'urutan' => $urutan, 'foto_path' => $fotoPath];
                logMultiFieldAudit('pejabat', $id, $oldData, $newData, 'update', $currentUser['id']);
                if ($fotoPath !== $oldData['foto_path']) {
                    archiveUpload($oldData['foto_path']);
                }
                setFlash('success', 'Data pejabat berhasil diperbarui.');
            } else {
                $stmt = $db->prepare("INSERT INTO pejabat (nama, jabatan, foto_path, urutan) VALUES (?, ?, ?, ?)");
                $stmt->execute([$nama, $jabatan, $fotoPath, $urutan]);
                $newId = (int)$db->lastInsertId();

                logAuditChange('pejabat', $newId, 'nama', null, $nama, 'create', $currentUser['id']);
                setFlash('success', 'Pejabat baru berhasil ditambahkan.');
            }

            header('Location: /admin/pejabat.php');
            exit;
        }
    }

    // Gagal disimpan: tampilkan kembali formulir beserta isian
    $failedId = (int)($_POST['id'] ?? 0);
    $action = $failedId > 0 ? 'edit' : 'create';
    $editId = 0;
    $photo = null;
    if ($failedId > 0) {
        $photoStmt = $db->prepare("SELECT foto_path FROM pejabat WHERE id = ?");
        $photoStmt->execute([$failedId]);
        $photo = $photoStmt->fetchColumn() ?: null;
    }
    $editPejabat = [
        'id' => $failedId,
        'nama' => (string)($_POST['nama'] ?? ''),
        'jabatan' => (string)($_POST['jabatan'] ?? ''),
        'urutan' => (int)($_POST['urutan'] ?? 1),
        'foto_path' => $photo,
    ];
}

// Fetch edit record
if ($action === 'edit' && $editId > 0) {
    $stmt = $db->prepare("SELECT * FROM pejabat WHERE id = ?");
    $stmt->execute([$editId]);
    $editPejabat = $stmt->fetch();
    if (!$editPejabat) {
        setFlash('error', 'Data pejabat tidak ditemukan.');
        header('Location: /admin/pejabat.php');
        exit;
    }
}

// Search & List
$search = trim($_GET['q'] ?? '');
$sql = "SELECT * FROM pejabat WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (nama LIKE ? OR jabatan LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " ORDER BY urutan ASC, id ASC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$pejabatList = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="space-y-4">
    <!-- Header Title & Action Toolbar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-800">Kelola Struktur Pimpinan</h1>
            <p class="text-xs text-slate-500 mt-0.5">Kelola susunan pimpinan institusi yang tampil pada halaman Profil website.</p>
        </div>
        <div>
            <a href="/admin/pejabat.php?action=create" class="px-3.5 py-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-colors">
                <span class="material-symbols-outlined text-[16px]">add</span>
                <span>Tambah Pimpinan</span>
            </a>
        </div>
    </div>

    <!-- Create / Edit Form Card -->
    <?php if ($action === 'create' || $action === 'edit'): ?>
        <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs animate-fade-in mb-6">
            <div class="flex items-center justify-between pb-3 mb-4 border-b border-[#E4E7EC]">
                <h2 class="text-sm font-semibold text-slate-800 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#0A1E42]"><?= $action === 'edit' ? 'edit' : 'person_add' ?></span>
                    <span><?= $action === 'edit' ? 'Edit Data Pejabat' : 'Tambah Pejabat Baru' ?></span>
                </h2>
                <a href="/admin/pejabat.php" class="text-xs font-medium text-slate-400 hover:text-slate-600">Batal &amp; Tutup</a>
            </div>

            <form method="POST" action="/admin/pejabat.php" enctype="multipart/form-data" class="space-y-4 max-w-2xl">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="<?= $action === 'edit' ? 'update' : 'create' ?>">
                <?php if ($action === 'edit'): ?>
                    <input type="hidden" name="id" value="<?= $editPejabat['id'] ?>">
                <?php endif; ?>

                <div>
                    <label for="nama" class="block text-xs font-medium text-slate-700 mb-2">Nama Lengkap &amp; Gelar <span class="text-rose-500">*</span></label>
                    <input type="text" id="nama" name="nama" required
                        value="<?= htmlspecialchars($editPejabat['nama'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="Contoh: Dra. Sri Wahyuni, M.Si."
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="sm:col-span-2">
                        <label for="jabatan" class="block text-xs font-medium text-slate-700 mb-2">Jabatan Resmi <span class="text-rose-500">*</span></label>
                        <input type="text" id="jabatan" name="jabatan" required
                            value="<?= htmlspecialchars($editPejabat['jabatan'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="Contoh: Kepala Balai Pemasyarakatan"
                            class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                    </div>
                    <div>
                        <label for="urutan" class="block text-xs font-medium text-slate-700 mb-2">Nomor Urut Tampil <span class="text-rose-500">*</span></label>
                        <input type="number" id="urutan" name="urutan" required min="1"
                            value="<?= htmlspecialchars($editPejabat['urutan'] ?? 1, ENT_QUOTES, 'UTF-8') ?>"
                            class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                    </div>
                </div>

                <!-- Standardized Image Upload -->
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-2">Foto Pejabat (Rasio 3:4 atau Potret)</label>
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-4 items-center">
                        <div class="sm:col-span-3">
                            <div class="relative w-24 h-32 rounded-lg border border-[#E4E7EC] bg-[#FAFBFC] overflow-hidden flex items-center justify-center">
                                <?php if (!empty($editPejabat['foto_path'])): ?>
                                    <img id="pejabatPhotoPreview" src="<?= htmlspecialchars($editPejabat['foto_path'], ENT_QUOTES, 'UTF-8') ?>" class="w-full h-full object-cover">
                                <?php else: ?>
                                    <span id="pejabatPhotoPlaceholder" class="material-symbols-outlined text-slate-300 text-3xl">person</span>
                                    <img id="pejabatPhotoPreview" src="#" class="w-full h-full object-cover hidden">
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="sm:col-span-9 space-y-2">
                            <input type="file" id="foto" name="foto" accept="image/jpeg,image/png,image/webp"
                                class="w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0A1E42] file:text-white hover:file:bg-[#061530] cursor-pointer">
                            <p class="text-[11px] text-slate-500">Format gambar: JPG, PNG, WebP (Maks. 5MB). Latar belakang formal disarankan.</p>
                        </div>
                    </div>
                </div>

                <div class="pt-4 border-t border-[#E4E7EC] flex items-center justify-end gap-2.5">
                    <a href="/admin/pejabat.php" class="px-4 py-2 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold">Batal</a>
                    <button type="submit" class="px-5 py-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold shadow-xs">
                        <?= $action === 'edit' ? 'Simpan Perubahan' : 'Tambah Pejabat' ?>
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- Search Toolbar -->
    <div class="bg-white border border-[#E4E7EC] rounded-lg p-3">
        <form method="GET" action="/admin/pejabat.php" class="flex items-center gap-2 max-w-md">
            <div class="relative flex-1">
                <span class="material-symbols-outlined absolute left-2.5 top-2 text-slate-400 text-[16px]">search</span>
                <input type="text" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="Cari nama atau jabatan pimpinan..." class="w-full pl-8 pr-3 py-1.5 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
            </div>
            <button type="submit" class="py-1.5 px-3 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold">
                Cari
            </button>
            <?php if (!empty($search)): ?>
                <a href="/admin/pejabat.php" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg" title="Reset">
                    <span class="material-symbols-outlined text-[16px]">close</span>
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Data Table -->
    <div class="bg-white border border-[#E4E7EC] rounded-lg overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-[#FAFBFC] border-b border-[#E4E7EC] text-slate-500 uppercase tracking-wider text-[11px] font-semibold">
                    <tr>
                        <th class="px-5 py-3 w-16 text-center">Urutan</th>
                        <th class="px-5 py-3">Pejabat Pimpinan</th>
                        <th class="px-5 py-3">Jabatan</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E4E7EC] text-slate-700 font-normal">
                    <?php if (empty($pejabatList)): ?>
                        <tr>
                            <td colspan="4" class="px-5 py-12 text-center text-slate-400">
                                <span class="material-symbols-outlined text-3xl mb-1 text-slate-300 block">badge</span>
                                <p class="text-xs">Belum ada pejabat terdaftar. Klik 'Tambah Pejabat' untuk menambahkan data pimpinan.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($pejabatList as $p): ?>
                            <tr class="hover:bg-slate-50/50 transition-colors h-14">
                                <td class="px-5 py-2.5 text-center font-mono font-semibold text-slate-500">
                                    #<?= $p['urutan'] ?>
                                </td>
                                <td class="px-5 py-2.5">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-11 rounded bg-slate-100 border border-[#E4E7EC] overflow-hidden shrink-0 flex items-center justify-center">
                                            <?php if (!empty($p['foto_path'])): ?>
                                                <img src="<?= htmlspecialchars($p['foto_path'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-full h-full object-cover">
                                            <?php else: ?>
                                                <span class="material-symbols-outlined text-slate-400 text-base">person</span>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <span class="font-medium text-slate-800 block text-xs"><?= htmlspecialchars($p['nama'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="text-[10px] text-slate-400">ID Pejabat: #<?= $p['id'] ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-5 py-2.5 font-medium text-slate-700">
                                    <?= htmlspecialchars($p['jabatan'], ENT_QUOTES, 'UTF-8') ?>
                                </td>
                                <td class="px-5 py-2.5 text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-1">
                                        <a href="/admin/pejabat.php?action=edit&id=<?= $p['id'] ?>" title="Edit" class="p-1 rounded text-slate-500 hover:text-[#0A1E42] hover:bg-slate-100 transition-colors">
                                            <span class="material-symbols-outlined text-[16px]">edit</span>
                                        </a>
                                        <form method="POST" action="/admin/pejabat.php" data-confirm-title="Hapus Pejabat" data-confirm-message="Yakin ingin menghapus data <?= htmlspecialchars($p['nama'], ENT_QUOTES, 'UTF-8') ?>? Tindakan ini tidak dapat dibatalkan." class="inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= $p['id'] ?>">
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
    document.getElementById('foto')?.addEventListener('change', function () { previewPejabatPhoto(this); });

    function previewPejabatPhoto(input) {
        const preview = document.getElementById('pejabatPhotoPreview');
        const placeholder = document.getElementById('pejabatPhotoPlaceholder');
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                if (preview) {
                    preview.src = e.target.result;
                    preview.classList.remove('hidden');
                }
                if (placeholder) placeholder.classList.add('hidden');
            }
            reader.readAsDataURL(input.files[0]);
        }
    }
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
