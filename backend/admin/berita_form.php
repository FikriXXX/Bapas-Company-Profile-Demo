<?php
// admin/berita_form.php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/upload.php';
require_once __DIR__ . '/../config/text.php';
requireAccess('berita');

$db = getDB();
$currentUser = getCurrentUser();

$id = (int)($_GET['id'] ?? 0);
$isEdit = $id > 0;
$pageTitle = $isEdit ? 'Edit Berita' : 'Tulis Berita Baru';
$breadcrumbs = ['Publikasi', 'Kelola Berita', $pageTitle];

$berita = [
    'judul' => '',
    'slug' => '',
    'kategori' => 'Kegiatan',
    'tanggal' => date('Y-m-d'),
    'foto_path' => '',
    'excerpt' => '',
    'konten' => '',
    'status' => 'published',
    'author_pk' => '',
];

if ($isEdit) {
    $stmt = $db->prepare("SELECT * FROM berita WHERE id = ?");
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        setFlash('error', 'Berita tidak ditemukan.');
        header('Location: /admin/berita.php');
        exit;
    }
    $berita = $existing;
}

$categories = ['Kegiatan', 'Kemandirian', 'Sinergi', 'Pengumuman', 'Kebijakan'];

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Isian dipertahankan di formulir bila penyimpanan ditolak
    $savedFotoPath = $berita['foto_path'];
    foreach (['judul', 'kategori', 'tanggal', 'excerpt', 'konten', 'status', 'author_pk'] as $field) {
        if (isset($_POST[$field]) && is_string($_POST[$field])) {
            $berita[$field] = $_POST[$field];
        }
    }

    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid. Silakan coba lagi.');
    } else {
        $judul = trim($_POST['judul'] ?? '');
        $kategori = trim($_POST['kategori'] ?? 'Kegiatan');
        $tanggal = trim($_POST['tanggal'] ?? date('Y-m-d'));
        $excerpt = trim(normalizeNewlines($_POST['excerpt'] ?? ''));
        $konten = trim(normalizeNewlines($_POST['konten'] ?? ''));
        $status = in_array($_POST['status'] ?? '', ['published', 'draft']) ? $_POST['status'] : 'draft';
        $author_pk = trim($_POST['author_pk'] ?? '');

        $error = null;
        if ($judul === '' || $excerpt === '' || $konten === '') {
            $error = 'Judul, ringkasan, dan konten lengkap wajib diisi.';
        } elseif (mb_strlen($judul) > 255 || mb_strlen($author_pk) > 255) {
            $error = 'Judul dan nama penulis maksimal 255 karakter.';
        } elseif (!isValidDate($tanggal)) {
            $error = 'Tanggal rilis tidak valid.';
        } elseif (!in_array($kategori, $categories, true)) {
            $error = 'Kategori berita tidak dikenal.';
        }

        // Handle Image Upload if provided
        $fotoPath = $savedFotoPath;
        if ($error === null && isset($_FILES['foto']) && $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE) {
            $uploadRes = handleImageUpload($_FILES['foto'], 'berita', 5);
            if (!$uploadRes['success']) {
                $error = $uploadRes['error'];
            } else {
                $fotoPath = $uploadRes['path'];
            }
        }

        if ($error !== null) {
            setFlash('error', $error);
        } else {
            // Slug tetap setelah artikel dibuat, supaya tautan yang sudah dibagikan tidak mati
            $slug = ($isEdit && !empty($existing['slug']))
                ? $existing['slug']
                : uniqueSlug($db, 'berita', slugify($judul), $id);

            if ($isEdit) {
                $stmt = $db->prepare("
                    UPDATE berita
                    SET judul = ?, slug = ?, kategori = ?, tanggal = ?, foto_path = ?, excerpt = ?, konten = ?, status = ?, author_pk = ?, updated_by = ?, updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([$judul, $slug, $kategori, $tanggal, $fotoPath, $excerpt, $konten, $status, $author_pk, $currentUser['id'], $id]);

                $newData = [
                    'judul' => $judul,
                    'slug' => $slug,
                    'kategori' => $kategori,
                    'status' => $status,
                    'author_pk' => $author_pk,
                ];
                $newData['foto_path'] = $fotoPath;
                logMultiFieldAudit('berita', $id, $existing, $newData, 'update', $currentUser['id']);
                if ($fotoPath !== $savedFotoPath) {
                    archiveUpload($savedFotoPath);
                }
                setFlash('success', 'Berita berhasil diperbarui.');
            } else {
                $stmt = $db->prepare("
                    INSERT INTO berita (judul, slug, kategori, tanggal, foto_path, excerpt, konten, status, views, author_pk, updated_by, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, NOW(), NOW())
                ");
                $stmt->execute([$judul, $slug, $kategori, $tanggal, $fotoPath, $excerpt, $konten, $status, $author_pk, $currentUser['id']]);
                $newId = (int)$db->lastInsertId();

                logAuditChange('berita', $newId, 'judul', null, $judul, 'create', $currentUser['id']);
                setFlash('success', $status === 'published' ? 'Berita baru berhasil diterbitkan.' : 'Draf berita berhasil disimpan.');
            }

            header('Location: /admin/berita.php');
            exit;
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-4xl mx-auto space-y-6">
    <!-- Header Title -->
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold text-slate-800"><?= $pageTitle ?></h1>
            <p class="text-xs text-slate-500 mt-0.5">Lengkapi formulir publikasi artikel berita resmi.</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="/admin/berita.php" class="px-3 py-1.5 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold flex items-center gap-1 transition-colors">
                <span class="material-symbols-outlined text-[16px]">arrow_back</span>
                <span>Kembali</span>
            </a>
            <?php if ($isEdit): ?>
                <a href="/admin/berita_preview.php?id=<?= $berita['id'] ?>" target="_blank" class="px-3 py-1.5 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold flex items-center gap-1 transition-colors">
                    <span class="material-symbols-outlined text-[16px]">visibility</span>
                    <span>Pratinjau</span>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Form Container -->
    <form method="POST" action="" enctype="multipart/form-data" class="space-y-6">
        <?= csrfField() ?>

        <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs space-y-5">
            <!-- Judul Berita -->
            <div>
                <label for="judul" class="block text-xs font-medium text-slate-700 mb-2">
                    Judul Artikel Berita <span class="text-rose-500">*</span>
                </label>
                <input type="text" id="judul" name="judul" required
                    value="<?= htmlspecialchars($berita['judul'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    placeholder="Contoh: Bapas Gelar Bimbingan Konseling Kepribadian bagi Klien"
                    class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] font-semibold text-slate-800">
                <?php if (!empty($berita['slug'])): ?>
                    <p class="text-[11px] text-slate-400 mt-1 font-mono">Slug URL: /berita/<?= htmlspecialchars($berita['slug'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
            </div>

            <!-- Row: Kategori, Tanggal, Penulis PK & Status -->
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                <div>
                    <label for="kategori" class="block text-xs font-medium text-slate-700 mb-2">
                        Kategori <span class="text-rose-500">*</span>
                    </label>
                    <select id="kategori" name="kategori" required class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42]">
                        <option value="Kegiatan" <?= ($berita['kategori'] ?? '') === 'Kegiatan' ? 'selected' : '' ?>>Kegiatan</option>
                        <option value="Kemandirian" <?= ($berita['kategori'] ?? '') === 'Kemandirian' ? 'selected' : '' ?>>Kemandirian</option>
                        <option value="Sinergi" <?= ($berita['kategori'] ?? '') === 'Sinergi' ? 'selected' : '' ?>>Sinergi</option>
                        <option value="Pengumuman" <?= ($berita['kategori'] ?? '') === 'Pengumuman' ? 'selected' : '' ?>>Pengumuman</option>
                        <option value="Kebijakan" <?= ($berita['kategori'] ?? '') === 'Kebijakan' ? 'selected' : '' ?>>Kebijakan</option>
                    </select>
                </div>

                <div>
                    <label for="tanggal" class="block text-xs font-medium text-slate-700 mb-2">
                        Tanggal Rilis <span class="text-rose-500">*</span>
                    </label>
                    <input type="date" id="tanggal" name="tanggal" required
                        value="<?= htmlspecialchars($berita['tanggal'] ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>"
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42]">
                </div>

                <div>
                    <label for="author_pk" class="block text-xs font-medium text-slate-700 mb-2">
                        Penulis / PK (Opsional)
                    </label>
                    <input type="text" id="author_pk" name="author_pk"
                        value="<?= htmlspecialchars($berita['author_pk'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="Contoh: Rian Pratama, S.Tr.Pas"
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42]">
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-2">
                        Status Publikasi
                    </label>
                    <div class="flex items-center gap-3 pt-1.5">
                        <label class="inline-flex items-center gap-1.5 cursor-pointer text-xs font-medium text-slate-700">
                            <input type="radio" name="status" value="published" <?= ($berita['status'] ?? '') === 'published' ? 'checked' : '' ?> class="text-[#0A1E42] focus:ring-[#0A1E42]">
                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-[#15803D] bg-[#DCFCE7] border border-[#BBF7D0]">Published</span>
                        </label>
                        <label class="inline-flex items-center gap-1.5 cursor-pointer text-xs font-medium text-slate-700">
                            <input type="radio" name="status" value="draft" <?= ($berita['status'] ?? '') === 'draft' ? 'checked' : '' ?> class="text-slate-400 focus:ring-slate-400">
                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-[#92400E] bg-[#FEF3C7] border border-[#FDE68A]">Draft</span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Standardized Image Upload Component -->
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-2">
                    Foto Sampul Berita (Rasio 16:9)
                </label>
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-4 items-center">
                    <div class="sm:col-span-4">
                        <div class="relative w-full aspect-[16/9] rounded-lg border border-[#E4E7EC] bg-[#FAFBFC] overflow-hidden flex items-center justify-center">
                            <?php if (!empty($berita['foto_path'])): ?>
                                <img id="newsPhotoPreview" src="<?= htmlspecialchars($berita['foto_path'], ENT_QUOTES, 'UTF-8') ?>" class="w-full h-full object-cover">
                            <?php else: ?>
                                <span id="newsPhotoPlaceholder" class="material-symbols-outlined text-slate-300 text-3xl">image</span>
                                <img id="newsPhotoPreview" src="#" class="w-full h-full object-cover hidden">
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="sm:col-span-8 space-y-2">
                        <input type="file" id="foto" name="foto" accept="image/jpeg,image/png,image/webp"
                            class="w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0A1E42] file:text-white hover:file:bg-[#061530] cursor-pointer">
                        <p class="text-[11px] text-slate-500">Format gambar: JPG, PNG, WebP (Maks. 5MB). Dianjurkan resolusi minimal 800x450px.</p>
                    </div>
                </div>
            </div>

            <!-- Excerpt / Ringkasan -->
            <div>
                <div class="flex items-center justify-between mb-2">
                    <label for="excerpt" class="block text-xs font-medium text-slate-700">
                        Ringkasan Singkat (Excerpt) <span class="text-rose-500">*</span>
                    </label>
                    <span id="excerptCount" class="text-[11px] font-medium text-slate-400">0 / 160 karakter</span>
                </div>
                <textarea id="excerpt" name="excerpt" rows="2" required maxlength="300"
                    placeholder="Tuliskan 1-2 kalimat ringkasan yang menarik untuk ditampilkan pada kartu berita..."
                    class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] leading-relaxed"><?= htmlspecialchars($berita['excerpt'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <!-- Konten Lengkap -->
            <div>
                <div class="flex items-center justify-between mb-2">
                    <label for="konten" class="block text-xs font-medium text-slate-700">
                        Konten Lengkap Berita (Mendukung Markdown / Heading / List) <span class="text-rose-500">*</span>
                    </label>
                    <button type="button"  id="previewToggleBtn" class="text-xs font-semibold text-[#0A1E42] hover:underline flex items-center gap-1">
                        <span class="material-symbols-outlined text-[15px]">visibility</span>
                        <span id="previewBtnText">Pratinjau Teks</span>
                    </button>
                </div>

                <textarea id="konten" name="konten" rows="12" required
                    placeholder="Tuliskan narasi artikel lengkap di sini..."
                    class="w-full px-3 py-2.5 text-xs font-mono bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] leading-relaxed"><?= htmlspecialchars($berita['konten'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>

                <div id="markdownPreview" class="hidden p-4 bg-[#FAFBFC] border border-[#E4E7EC] rounded-lg text-xs text-slate-800 space-y-3"></div>
            </div>
        </div>

        <!-- Sticky Form Footer -->
        <div class="sticky bottom-4 z-10 bg-white border border-[#E4E7EC] rounded-lg p-3 shadow-md flex items-center justify-end gap-2.5">
            <a href="/admin/berita.php" class="px-4 py-2 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors">
                Batal
            </a>
            <button type="submit" class="px-5 py-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold shadow-xs transition-colors flex items-center gap-1.5">
                <span class="material-symbols-outlined text-[16px]">save</span>
                <span><?= $isEdit ? 'Simpan Perubahan' : 'Terbitkan Berita' ?></span>
            </button>
        </div>
    </form>
</div>

<script nonce="<?= cspNonce() ?>">
    document.getElementById('foto')?.addEventListener('change', function () { previewNewsPhoto(this); });
    document.getElementById('excerpt')?.addEventListener('input', function () { updateExcerptCount(this); });
    document.getElementById('previewToggleBtn')?.addEventListener('click', () => toggleMarkdownPreview());

    function previewNewsPhoto(input) {
        const preview = document.getElementById('newsPhotoPreview');
        const placeholder = document.getElementById('newsPhotoPlaceholder');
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

    function updateExcerptCount(textarea) {
        const count = textarea.value.length;
        const label = document.getElementById('excerptCount');
        if (label) {
            label.textContent = `${count} / 160 karakter`;
            if (count > 180) {
                label.className = "text-[11px] font-semibold text-[#92400E]";
            } else {
                label.className = "text-[11px] font-medium text-slate-400";
            }
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const excerptInput = document.getElementById('excerpt');
        if (excerptInput) updateExcerptCount(excerptInput);
    });

    let previewMode = false;
    function toggleMarkdownPreview() {
        const textarea = document.getElementById('konten');
        const preview = document.getElementById('markdownPreview');
        const btnText = document.getElementById('previewBtnText');

        previewMode = !previewMode;
        if (previewMode) {
            // Escape HTML first so typed markup is shown as text, not executed.
            const raw = textarea.value
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
            const formatted = raw
                .replace(/\n\n/g, '<br><br>')
                .replace(/\n/g, '<br>')
                .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
                .replace(/\*(.*?)\*/g, '<em>$1</em>');

            preview.innerHTML = formatted || '<span class="text-slate-400 italic">Belum ada teks untuk dipratinjau.</span>';
            preview.classList.remove('hidden');
            textarea.classList.add('hidden');
            btnText.textContent = "Kembali ke Editor";
        } else {
            preview.classList.add('hidden');
            textarea.classList.remove('hidden');
            btnText.textContent = "Pratinjau Teks";
        }
    }
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
