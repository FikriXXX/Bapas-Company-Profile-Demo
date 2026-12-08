<?php
// admin/profil.php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/upload.php';
requireAccess('profil');

$pageTitle = 'Pengaturan Halaman Profil';
$breadcrumbs = ['Konten Halaman', 'Halaman Profil'];
$db = getDB();
$currentUser = getCurrentUser();

// Handle Save Action
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid. Silakan muat ulang halaman.');
    } else {
        $fields = [];
        foreach (['profil_sejarah', 'profil_visi', 'profil_misi', 'profil_tugas_fungsi', 'profil_wilayah_kerja'] as $key) {
            $fields[$key] = trim(normalizeNewlines($_POST[$key] ?? ''));
        }

        // Fetch existing
        $stmtExisting = $db->query("SELECT id, section_key, konten, gambar_path FROM halaman_konten WHERE halaman = 'profil'");
        $existing = [];
        foreach ($stmtExisting->fetchAll() as $row) {
            $existing[$row['section_key']] = $row;
        }

        // Handle Images: foto Sejarah & foto latar Visi (disimpan di gambar_path baris masing-masing)
        $imageFields = [
            'profil_sejarah' => ['file' => 'gambar_sejarah', 'hapus' => 'hapus_gambar_sejarah'],
            'profil_visi'    => ['file' => 'gambar_visi',    'hapus' => 'hapus_gambar_visi'],
        ];

        // Tahap 1: unggah semua berkas baru dulu, supaya foto lama tidak terhapus bila ada unggahan yang gagal
        $uploadedPaths = [];
        foreach ($imageFields as $key => $cfg) {
            if (isset($_FILES[$cfg['file']]) && $_FILES[$cfg['file']]['error'] !== UPLOAD_ERR_NO_FILE) {
                $uploadRes = handleImageUpload($_FILES[$cfg['file']], 'profil', 5);
                if (!$uploadRes['success']) {
                    foreach ($uploadedPaths as $path) {
                        $newFile = __DIR__ . '/..' . $path;
                        if (file_exists($newFile)) @unlink($newFile);
                    }
                    setFlash('error', $uploadRes['error']);
                    header('Location: /admin/profil.php');
                    exit;
                }
                $uploadedPaths[$key] = $uploadRes['path'];
            }
        }

        // Tahap 2: tentukan path baru
        $newGambarPaths = [];
        foreach ($imageFields as $key => $cfg) {
            $currentPath = $existing[$key]['gambar_path'] ?? null;
            $newPath = $currentPath;

            if (isset($uploadedPaths[$key])) {
                $newPath = $uploadedPaths[$key];
            } elseif (($_POST[$cfg['hapus']] ?? '') === '1') {
                $newPath = null;
            }

            $newGambarPaths[$key] = $newPath;
        }

        $stmtUpdate = $db->prepare("UPDATE halaman_konten SET konten = ?, updated_by = ?, updated_at = NOW() WHERE section_key = ?");

        foreach ($fields as $key => $val) {
            if (isset($existing[$key])) {
                $oldVal = $existing[$key]['konten'];
                if ($oldVal !== $val) {
                    $stmtUpdate->execute([$val, $currentUser['id'], $key]);
                    logAuditChange('halaman_konten', $existing[$key]['id'], $key, $oldVal, $val, 'update', $currentUser['id']);
                }
            }
        }

        // Update gambar_path (Sejarah & Visi)
        $stmtGambar = $db->prepare("UPDATE halaman_konten SET gambar_path = ?, updated_by = ?, updated_at = NOW() WHERE section_key = ?");
        foreach ($newGambarPaths as $key => $newPath) {
            if (isset($existing[$key]) && $existing[$key]['gambar_path'] !== $newPath) {
                $stmtGambar->execute([$newPath, $currentUser['id'], $key]);
                // Foto lama diarsipkan (bukan dihapus) agar rollback tetap berfungsi
                archiveUpload($existing[$key]['gambar_path']);
                logAuditChange('halaman_konten', $existing[$key]['id'], 'gambar_path', $existing[$key]['gambar_path'] ?? '', $newPath ?? '', 'update', $currentUser['id']);
            }
        }

        setFlash('success', 'Konten & Foto Halaman Profil berhasil diperbarui.');
        header('Location: /admin/profil.php');
        exit;
    }
}

// Fetch current values
$contentRows = [];
$stmt = $db->query("SELECT section_key, konten, gambar_path FROM halaman_konten WHERE halaman = 'profil'");
while ($r = $stmt->fetch()) {
    $contentRows[$r['section_key']] = $r['konten'];
    if (!empty($r['gambar_path'])) {
        $contentRows[$r['section_key'] . '_gambar'] = $r['gambar_path'];
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-4xl mx-auto space-y-6">
    <!-- Header Title & Action -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-800">Pengaturan Teks &amp; Foto Profil</h1>
            <p class="text-xs text-slate-500 mt-0.5">Kelola narasi sejarah, visi, misi, tugas pokok, dan wilayah kerja institusi.</p>
        </div>
        <div>
            <a href="/profil" target="_blank" class="px-3 py-1.5 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold flex items-center gap-1.5 transition-colors">
                <span class="material-symbols-outlined text-[16px]">open_in_new</span>
                <span>Lihat di Situs</span>
            </a>
        </div>
    </div>

    <!-- Org Chart Link Callout -->
    <div class="bg-white border border-[#E4E7EC] rounded-lg p-4 flex items-center justify-between gap-4 shadow-xs">
        <div class="flex items-center gap-3">
            <div class="w-8 h-8 rounded bg-slate-100 border border-[#E4E7EC] flex items-center justify-center text-[#0A1E42] shrink-0">
                <span class="material-symbols-outlined text-[18px]">badge</span>
            </div>
            <div>
                <h4 class="text-xs font-semibold text-slate-800">Ingin Mengubah Foto atau Nama Pejabat Pimpinan?</h4>
                <p class="text-[11px] text-slate-500">Struktur nama, foto, dan jabatan pimpinan dikelola secara khusus pada modul Kelola Pejabat.</p>
            </div>
        </div>
        <a href="/admin/pejabat.php" class="px-3 py-1.5 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold shrink-0 transition-colors flex items-center gap-1">
            <span>Buka Kelola Pejabat</span>
            <span class="material-symbols-outlined text-[14px]">arrow_forward</span>
        </a>
    </div>

    <!-- Form Container -->
    <form method="POST" action="/admin/profil.php" enctype="multipart/form-data" class="space-y-6">
        <?= csrfField() ?>

        <!-- Card 1: Sejarah & Kedudukan -->
        <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs space-y-4">
            <div class="pb-3 border-b border-[#E4E7EC]">
                <h2 class="text-xs font-semibold text-slate-800 uppercase tracking-wider">Sejarah &amp; Kedudukan Institusi</h2>
                <p class="text-[11px] text-slate-500">Uraian sejarah pembentukan Bapas dan foto dokumentasi kegiatan / gedung.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-12 gap-6 items-start">
                <!-- Text Area (7 Cols) -->
                <div class="sm:col-span-7 space-y-2">
                    <label for="profil_sejarah" class="block text-xs font-medium text-slate-700">
                        Uraian Narasi Sejarah <span class="text-rose-500">*</span>
                    </label>
                    <textarea id="profil_sejarah" name="profil_sejarah" rows="9" required
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] leading-relaxed"><?= htmlspecialchars($contentRows['profil_sejarah'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                    <p class="text-[11px] text-slate-400">Gunakan spasi baris ganda (Enter 2x) untuk memisahkan antar-paragraf.</p>
                </div>

                <!-- Image Upload (5 Cols) -->
                <div class="sm:col-span-5 space-y-3 bg-[#FAFBFC] p-4 rounded-lg border border-[#E4E7EC]">
                    <label class="block text-xs font-medium text-slate-700">
                        Foto Dokumentasi / Gedung (4:3)
                    </label>

                    <div class="relative w-full aspect-[4/3] rounded-lg border border-[#E4E7EC] bg-white overflow-hidden flex items-center justify-center">
                        <?php if (!empty($contentRows['profil_sejarah_gambar'])): ?>
                            <img id="sejarahPhotoPreview" src="<?= htmlspecialchars($contentRows['profil_sejarah_gambar'], ENT_QUOTES, 'UTF-8') ?>" class="w-full h-full object-cover">
                        <?php else: ?>
                            <div id="sejarahPhotoPlaceholder" class="text-center p-4 text-slate-400">
                                <span class="material-symbols-outlined text-3xl mb-1 text-slate-300">image</span>
                                <p class="text-[11px]">Belum ada foto</p>
                            </div>
                            <img id="sejarahPhotoPreview" src="#" class="w-full h-full object-cover hidden">
                        <?php endif; ?>
                    </div>

                    <input type="file" id="gambar_sejarah" name="gambar_sejarah" accept="image/jpeg,image/png,image/webp"
                        class="w-full text-xs text-slate-500 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0A1E42] file:text-white hover:file:bg-[#061530] cursor-pointer">

                    <?php if (!empty($contentRows['profil_sejarah_gambar'])): ?>
                        <div class="pt-1">
                            <label class="inline-flex items-center gap-1.5 text-xs text-[#B91C1C] font-medium cursor-pointer">
                                <input type="checkbox" name="hapus_gambar_sejarah" value="1" class="rounded text-[#B91C1C] focus:ring-[#B91C1C]">
                                <span>Hapus Foto (Kembalikan ke Default)</span>
                            </label>
                        </div>
                    <?php endif; ?>

                    <p class="text-[11px] text-slate-500 leading-relaxed">
                        Format JPG/PNG/WebP, maks. 5MB. Rasio disarankan 4:3.
                    </p>
                </div>
            </div>
        </div>

        <!-- Card 2: Visi & Misi -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
            <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs space-y-3">
                <div class="pb-2 border-b border-[#E4E7EC]">
                    <h2 class="text-xs font-semibold text-slate-800 uppercase tracking-wider">Visi Institusi</h2>
                </div>
                <textarea id="profil_visi" name="profil_visi" rows="5" required
                    class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] leading-relaxed"><?= htmlspecialchars($contentRows['profil_visi'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                <p class="text-[11px] text-slate-400">Tampil sebagai kalimat besar di atas foto latar pada blok biru Visi &amp; Misi.</p>

                <!-- Foto latar panel Visi -->
                <div class="space-y-3 bg-[#FAFBFC] p-4 rounded-lg border border-[#E4E7EC]">
                    <label for="gambar_visi" class="block text-xs font-medium text-slate-700">
                        Foto Latar Panel Visi
                    </label>

                    <div class="relative w-full aspect-[4/3] rounded-lg border border-[#E4E7EC] bg-white overflow-hidden flex items-center justify-center">
                        <?php if (!empty($contentRows['profil_visi_gambar'])): ?>
                            <img id="visiPhotoPreview" src="<?= htmlspecialchars($contentRows['profil_visi_gambar'], ENT_QUOTES, 'UTF-8') ?>" alt="Foto latar panel Visi" class="w-full h-full object-cover">
                        <?php else: ?>
                            <div id="visiPhotoPlaceholder" class="text-center p-4 text-slate-400">
                                <span class="material-symbols-outlined text-3xl mb-1 text-slate-300">image</span>
                                <p class="text-[11px]">Memakai foto gedung bawaan</p>
                            </div>
                            <img id="visiPhotoPreview" src="#" alt="Foto latar panel Visi" class="w-full h-full object-cover hidden">
                        <?php endif; ?>
                    </div>

                    <input type="file" id="gambar_visi" name="gambar_visi" accept="image/jpeg,image/png,image/webp"
                        class="w-full text-xs text-slate-500 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0A1E42] file:text-white hover:file:bg-[#061530] cursor-pointer">

                    <?php if (!empty($contentRows['profil_visi_gambar'])): ?>
                        <div class="pt-1">
                            <label class="inline-flex items-center gap-1.5 text-xs text-[#B91C1C] font-medium cursor-pointer">
                                <input type="checkbox" name="hapus_gambar_visi" value="1" class="rounded text-[#B91C1C] focus:ring-[#B91C1C]">
                                <span>Hapus Foto (Kembalikan ke Foto Gedung Bawaan)</span>
                            </label>
                        </div>
                    <?php endif; ?>

                    <p class="text-[11px] text-slate-500 leading-relaxed">
                        Format JPG/PNG/WebP, maks. 5MB. Foto tegak atau 4:3 paling pas. Tepi atas dan bawah foto otomatis melebur ke warna biru, jadi letakkan objek utama di tengah.
                    </p>
                </div>
            </div>

            <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs space-y-3">
                <div class="pb-2 border-b border-[#E4E7EC]">
                    <h2 class="text-xs font-semibold text-slate-800 uppercase tracking-wider">Misi Institusi (Poin Bernomor)</h2>
                </div>
                <textarea id="profil_misi" name="profil_misi" rows="12" required
                    class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] leading-relaxed"><?= htmlspecialchars($contentRows['profil_misi'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                <p class="text-[11px] text-slate-400">Tulis satu misi per baris. Nomor urut ditampilkan otomatis di situs, jadi awalan "1." boleh ditulis atau tidak.</p>
            </div>
        </div>

        <!-- Card 3: Tugas Fungsi & Wilayah Kerja -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs space-y-3">
                <div class="pb-2 border-b border-[#E4E7EC]">
                    <h2 class="text-xs font-semibold text-slate-800 uppercase tracking-wider">Tugas Pokok &amp; Fungsi</h2>
                </div>
                <textarea id="profil_tugas_fungsi" name="profil_tugas_fungsi" rows="5" required
                    class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] leading-relaxed"><?= htmlspecialchars($contentRows['profil_tugas_fungsi'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs space-y-3">
                <div class="pb-2 border-b border-[#E4E7EC]">
                    <h2 class="text-xs font-semibold text-slate-800 uppercase tracking-wider">Wilayah Kerja Administratif</h2>
                </div>
                <textarea id="profil_wilayah_kerja" name="profil_wilayah_kerja" rows="5" required
                    class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] leading-relaxed"><?= htmlspecialchars($contentRows['profil_wilayah_kerja'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>
        </div>

        <!-- Sticky Form Footer -->
        <div class="sticky bottom-4 z-10 bg-white border border-[#E4E7EC] rounded-lg p-3 shadow-md flex items-center justify-end gap-2.5">
            <a href="/admin/index.php" class="px-4 py-2 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors">
                Batal
            </a>
            <button type="submit" class="px-5 py-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold shadow-xs transition-colors flex items-center gap-1.5">
                <span class="material-symbols-outlined text-[16px]">save</span>
                <span>Simpan Konten Profil</span>
            </button>
        </div>
    </form>
</div>

<script nonce="<?= cspNonce() ?>">
    document.getElementById('gambar_sejarah')?.addEventListener('change', function () { previewSejarahPhoto(this); });
    document.getElementById('gambar_visi')?.addEventListener('change', function () { previewPhoto(this, 'visiPhotoPreview', 'visiPhotoPlaceholder'); });

    function previewPhoto(input, previewId, placeholderId) {
        const preview = document.getElementById(previewId);
        const placeholder = document.getElementById(placeholderId);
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

    function previewSejarahPhoto(input) {
        const preview = document.getElementById('sejarahPhotoPreview');
        const placeholder = document.getElementById('sejarahPhotoPlaceholder');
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
