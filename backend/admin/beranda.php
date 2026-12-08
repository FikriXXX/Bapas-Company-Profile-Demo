<?php
// admin/beranda.php
require_once __DIR__ . '/includes/auth.php';
requireAccess('beranda');

$pageTitle = 'Pengaturan Halaman Beranda';
$breadcrumbs = ['Konten Halaman', 'Halaman Beranda'];
$db = getDB();
$currentUser = getCurrentUser();

// Handle Save Action
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid. Silakan muat ulang halaman.');
    } else {
        $fields = [
            'hero_headline' => trim($_POST['hero_headline'] ?? ''),
            'hero_subheadline' => trim(normalizeNewlines($_POST['hero_subheadline'] ?? '')),
            'hero_cta_text' => trim($_POST['hero_cta_text'] ?? ''),
            'cta_banner_judul' => trim($_POST['cta_banner_judul'] ?? ''),
            'cta_banner_teks' => trim(normalizeNewlines($_POST['cta_banner_teks'] ?? '')),
            'cta_banner_button_text' => trim($_POST['cta_banner_button_text'] ?? ''),
            'footer_deskripsi' => trim(normalizeNewlines($_POST['footer_deskripsi'] ?? '')),
        ];

        // Fetch existing
        $stmtExisting = $db->query("SELECT id, section_key, konten FROM halaman_konten WHERE halaman IN ('beranda', 'global')");
        $existing = [];
        foreach ($stmtExisting->fetchAll() as $row) {
            $existing[$row['section_key']] = $row;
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

        setFlash('success', 'Konten Halaman Beranda berhasil diperbarui.');
        header('Location: /admin/beranda.php');
        exit;
    }
}

// Fetch current values
$contentRows = [];
$stmt = $db->query("SELECT section_key, konten FROM halaman_konten WHERE halaman IN ('beranda', 'global')");
while ($r = $stmt->fetch()) {
    $contentRows[$r['section_key']] = $r['konten'];
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-4xl mx-auto space-y-6">
    <!-- Header Title & Action -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-800">Pengaturan Teks Halaman Beranda</h1>
            <p class="text-xs text-slate-500 mt-0.5">Kelola narasi hero header, banner ajakan, dan deskripsi footer.</p>
        </div>
        <div>
            <a href="/" target="_blank" class="px-3 py-1.5 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold flex items-center gap-1.5 transition-colors">
                <span class="material-symbols-outlined text-[16px]">open_in_new</span>
                <span>Lihat di Situs</span>
            </a>
        </div>
    </div>

    <!-- Form Container -->
    <form method="POST" action="/admin/beranda.php" class="space-y-6">
        <?= csrfField() ?>

        <!-- Card 1: Hero Banner Section -->
        <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs space-y-4">
            <div class="pb-3 border-b border-[#E4E7EC]">
                <h2 class="text-xs font-semibold text-slate-800 uppercase tracking-wider">Bagian Hero Banner Utama</h2>
                <p class="text-[11px] text-slate-500">Teks pembuka pertama yang dibaca pengunjung di bagian teratas website.</p>
            </div>

            <div>
                <label for="hero_headline" class="block text-xs font-medium text-slate-700 mb-2">Headline Utama <span class="text-rose-500">*</span></label>
                <input type="text" id="hero_headline" name="hero_headline" required
                    value="<?= htmlspecialchars($contentRows['hero_headline'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] font-semibold text-slate-800">
            </div>

            <div>
                <label for="hero_subheadline" class="block text-xs font-medium text-slate-700 mb-2">Sub-headline / Deskripsi Pendukung <span class="text-rose-500">*</span></label>
                <textarea id="hero_subheadline" name="hero_subheadline" rows="3" required
                    class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] leading-relaxed"><?= htmlspecialchars($contentRows['hero_subheadline'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <div>
                <label for="hero_cta_text" class="block text-xs font-medium text-slate-700 mb-2">Teks Tombol Aksi Hero <span class="text-rose-500">*</span></label>
                <input type="text" id="hero_cta_text" name="hero_cta_text" required
                    value="<?= htmlspecialchars($contentRows['hero_cta_text'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    class="w-full max-w-sm px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
            </div>

            <!-- Mini Live Preview -->
            <div class="pt-3 border-t border-[#E4E7EC]">
                <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-400 block mb-2">Pratinjau Hero Banner</span>
                <div class="p-5 bg-[#0A1E42] text-white rounded-lg space-y-2.5">
                    <span class="text-[#E8C766] text-[10px] font-semibold tracking-wider uppercase block">KEMENTERIAN IMIGRASI DAN PEMASYARAKATAN</span>
                    <h3 id="previewHeadline" class="text-base sm:text-lg font-bold text-white leading-tight">
                        <?= htmlspecialchars($contentRows['hero_headline'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                    </h3>
                    <p id="previewSubheadline" class="text-xs text-white/80 max-w-xl leading-relaxed">
                        <?= htmlspecialchars($contentRows['hero_subheadline'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                    </p>
                    <div class="pt-1">
                        <span id="previewCta" class="inline-block px-3 py-1.5 rounded bg-[#B8901F] text-[#0A1E42] text-[11px] font-semibold shadow-xs">
                            <?= htmlspecialchars($contentRows['hero_cta_text'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 2: CTA Banner Section -->
        <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs space-y-4">
            <div class="pb-3 border-b border-[#E4E7EC]">
                <h2 class="text-xs font-semibold text-slate-800 uppercase tracking-wider">Bagian Banner Ajakan &amp; Konsultasi (CTA)</h2>
                <p class="text-[11px] text-slate-500">Banner kontak yang berada di atas footer halaman Beranda.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="cta_banner_judul" class="block text-xs font-medium text-slate-700 mb-2">Judul Banner <span class="text-rose-500">*</span></label>
                    <input type="text" id="cta_banner_judul" name="cta_banner_judul" required
                        value="<?= htmlspecialchars($contentRows['cta_banner_judul'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                </div>

                <div>
                    <label for="cta_banner_button_text" class="block text-xs font-medium text-slate-700 mb-2">Teks Tombol Banner <span class="text-rose-500">*</span></label>
                    <input type="text" id="cta_banner_button_text" name="cta_banner_button_text" required
                        value="<?= htmlspecialchars($contentRows['cta_banner_button_text'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                </div>
            </div>

            <div>
                <label for="cta_banner_teks" class="block text-xs font-medium text-slate-700 mb-2">Deskripsi Banner <span class="text-rose-500">*</span></label>
                <textarea id="cta_banner_teks" name="cta_banner_teks" rows="3" required
                    class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] leading-relaxed"><?= htmlspecialchars($contentRows['cta_banner_teks'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>
        </div>

        <!-- Card 3: Footer Description -->
        <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs space-y-4">
            <div class="pb-3 border-b border-[#E4E7EC]">
                <h2 class="text-xs font-semibold text-slate-800 uppercase tracking-wider">Deskripsi Singkat Footer</h2>
                <p class="text-[11px] text-slate-500">Teks profil singkat institusi pada bagian bawah seluruh halaman website.</p>
            </div>

            <div>
                <label for="footer_deskripsi" class="block text-xs font-medium text-slate-700 mb-2">Paragraf Deskripsi Footer <span class="text-rose-500">*</span></label>
                <textarea id="footer_deskripsi" name="footer_deskripsi" rows="3" required
                    class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] leading-relaxed"><?= htmlspecialchars($contentRows['footer_deskripsi'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>
        </div>

        <!-- Sticky Form Footer -->
        <div class="sticky bottom-4 z-10 bg-white border border-[#E4E7EC] rounded-lg p-3 shadow-md flex items-center justify-end gap-2.5">
            <a href="/admin/index.php" class="px-4 py-2 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors">
                Batal
            </a>
            <button type="submit" class="px-5 py-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold shadow-xs transition-colors flex items-center gap-1.5">
                <span class="material-symbols-outlined text-[16px]">save</span>
                <span>Simpan Perubahan Beranda</span>
            </button>
        </div>
    </form>
</div>

<script nonce="<?= cspNonce() ?>">
    ['hero_headline', 'hero_subheadline', 'hero_cta_text'].forEach(id => document.getElementById(id)?.addEventListener('input', updateHeroPreview));

    function updateHeroPreview() {
        const headline = document.getElementById('hero_headline').value;
        const subheadline = document.getElementById('hero_subheadline').value;
        const cta = document.getElementById('hero_cta_text').value;

        document.getElementById('previewHeadline').textContent = headline || 'Headline Hero';
        document.getElementById('previewSubheadline').textContent = subheadline || 'Deskripsi pendukung hero...';
        document.getElementById('previewCta').textContent = cta || 'Tombol Aksi';
    }
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
