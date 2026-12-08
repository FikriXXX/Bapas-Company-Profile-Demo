<?php
// admin/kontak.php
require_once __DIR__ . '/includes/auth.php';
requireAccess('kontak');

$pageTitle = 'Kontak & Info Situs';
$breadcrumbs = ['Konten Halaman', 'Kontak & Info Situs'];
$db = getDB();
$currentUser = getCurrentUser();

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid. Silakan coba lagi.');
    } else {
        $alamat = trim(normalizeNewlines($_POST['alamat'] ?? ''));
        $telepon = trim($_POST['telepon'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $jam_layanan = trim($_POST['jam_layanan'] ?? '');
        $google_maps_embed_url = trim($_POST['google_maps_embed_url'] ?? '');
        $link_instagram = trim($_POST['link_instagram'] ?? '');
        $link_facebook = trim($_POST['link_facebook'] ?? '');

        // SECURITY: these values are rendered as <a href> / <iframe src> on the
        // public site. Reject javascript:/data: and non-Google map embeds (stored XSS).
        $urlErrors = [];
        if (!isSafeHttpUrl($link_instagram)) $urlErrors[] = 'Link Instagram';
        if (!isSafeHttpUrl($link_facebook)) $urlErrors[] = 'Link Facebook';
        if ($google_maps_embed_url !== '' && (
            !isSafeHttpUrl($google_maps_embed_url, ['www.google.com', 'maps.google.com', 'google.com'])
            || stripos(parse_url($google_maps_embed_url, PHP_URL_SCHEME), 'https') !== 0
        )) {
            $urlErrors[] = 'URL Embed Google Maps (harus https://www.google.com/maps/embed?...)';
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $urlErrors[] = 'Email';

        if (!empty($urlErrors)) {
            setFlash('error', 'Format tidak valid: ' . implode(', ', $urlErrors) . '. Gunakan URL lengkap diawali https://');
            header('Location: /admin/kontak.php');
            exit;
        }

        // Fetch existing
        $existing = $db->query("SELECT * FROM site_settings LIMIT 1")->fetch();

        if ($existing) {
            $stmt = $db->prepare("
                UPDATE site_settings 
                SET alamat = ?, telepon = ?, email = ?, jam_layanan = ?, 
                    google_maps_embed_url = ?, link_instagram = ?, link_facebook = ?, 
                    updated_at = NOW(), updated_by = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $alamat, $telepon, $email, $jam_layanan,
                $google_maps_embed_url, $link_instagram, $link_facebook,
                $currentUser['id'], $existing['id']
            ]);

            // Audit Log
            foreach (['alamat', 'telepon', 'email', 'jam_layanan', 'google_maps_embed_url', 'link_instagram', 'link_facebook'] as $field) {
                if (($existing[$field] ?? '') !== $$field) {
                    logAuditChange('site_settings', (int)$existing['id'], $field, $existing[$field] ?? '', $$field, 'update', $currentUser['id']);
                }
            }
        } else {
            $stmt = $db->prepare("
                INSERT INTO site_settings (alamat, telepon, email, jam_layanan, google_maps_embed_url, link_instagram, link_facebook, updated_at, updated_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)
            ");
            $stmt->execute([
                $alamat, $telepon, $email, $jam_layanan,
                $google_maps_embed_url, $link_instagram, $link_facebook,
                $currentUser['id']
            ]);
            $newId = (int)$db->lastInsertId();
            logAuditChange('site_settings', $newId, 'alamat', null, $alamat, 'create', $currentUser['id']);
        }

        setFlash('success', 'Informasi kontak dan pengaturan situs berhasil diperbarui.');
        header('Location: /admin/kontak.php');
        exit;
    }
}

// Fetch current values
$settings = $db->query("SELECT * FROM site_settings LIMIT 1")->fetch() ?: [
    'alamat' => '',
    'telepon' => '',
    'email' => '',
    'jam_layanan' => '',
    'google_maps_embed_url' => '',
    'link_instagram' => '',
    'link_facebook' => '',
];

require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-4xl mx-auto space-y-6">
    <!-- Header Title & Action -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-800">Pengaturan Kontak &amp; Info Situs</h1>
            <p class="text-xs text-slate-500 mt-0.5">Kelola data alamat fisik kantor, telepon, email, jam operasional, dan tautan peta.</p>
        </div>
        <div>
            <a href="/kontak" target="_blank" class="px-3 py-1.5 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold flex items-center gap-1.5 transition-colors">
                <span class="material-symbols-outlined text-[16px]">open_in_new</span>
                <span>Lihat di Situs</span>
            </a>
        </div>
    </div>

    <!-- Form Container -->
    <form method="POST" action="/admin/kontak.php" class="space-y-6">
        <?= csrfField() ?>

        <!-- Card 1: Informasi Kontak Utama -->
        <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs space-y-4">
            <div class="pb-3 border-b border-[#E4E7EC]">
                <h2 class="text-xs font-semibold text-slate-800 uppercase tracking-wider">Informasi Kontak &amp; Operasional</h2>
                <p class="text-[11px] text-slate-500">Data resmi yang tampil pada footer dan halaman Kontak publik.</p>
            </div>

            <div>
                <label for="alamat" class="block text-xs font-medium text-slate-700 mb-2">Alamat Lengkap Kantor <span class="text-rose-500">*</span></label>
                <textarea id="alamat" name="alamat" rows="3" required
                    class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] leading-relaxed"><?= htmlspecialchars($settings['alamat'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="telepon" class="block text-xs font-medium text-slate-700 mb-2">Nomor Telepon / WhatsApp <span class="text-rose-500">*</span></label>
                    <input type="text" id="telepon" name="telepon" required
                        value="<?= htmlspecialchars($settings['telepon'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="Contoh: (021) 4786-2244"
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                </div>

                <div>
                    <label for="email" class="block text-xs font-medium text-slate-700 mb-2">Alamat Email Resmi <span class="text-rose-500">*</span></label>
                    <input type="email" id="email" name="email" required
                        value="<?= htmlspecialchars($settings['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="nama@kemenkumham.go.id"
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                </div>

                <div>
                    <label for="jam_layanan" class="block text-xs font-medium text-slate-700 mb-2">Jam Layanan Operasional <span class="text-rose-500">*</span></label>
                    <input type="text" id="jam_layanan" name="jam_layanan" required
                        value="<?= htmlspecialchars($settings['jam_layanan'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="Contoh: Senin - Jumat, 08.00 - 16.00 WIB"
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                </div>
            </div>
        </div>

        <!-- Card 2: Media Sosial & Google Maps -->
        <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs space-y-4">
            <div class="pb-3 border-b border-[#E4E7EC]">
                <h2 class="text-xs font-semibold text-slate-800 uppercase tracking-wider">Tautan Media Sosial &amp; Google Maps</h2>
                <p class="text-[11px] text-slate-500">Integrasi peta lokasi Google Maps dan profil media sosial institusi.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="link_instagram" class="block text-xs font-medium text-slate-700 mb-2">Tautan Akun Instagram</label>
                    <input type="url" id="link_instagram" name="link_instagram"
                        value="<?= htmlspecialchars($settings['link_instagram'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="https://instagram.com/bapasjaktimut"
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                </div>

                <div>
                    <label for="link_facebook" class="block text-xs font-medium text-slate-700 mb-2">Tautan Akun Facebook</label>
                    <input type="url" id="link_facebook" name="link_facebook"
                        value="<?= htmlspecialchars($settings['link_facebook'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="https://facebook.com/bapasjaktimut"
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                </div>
            </div>

            <div>
                <label for="google_maps_embed_url" class="block text-xs font-medium text-slate-700 mb-2">URL Embed Google Maps</label>
                <textarea id="google_maps_embed_url" name="google_maps_embed_url" rows="3"
                    placeholder="https://www.google.com/maps/embed?pb=..."
                    class="w-full px-3 py-2 text-xs font-mono bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42] leading-relaxed"><?= htmlspecialchars($settings['google_maps_embed_url'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                <p class="text-[11px] text-slate-400 mt-1">Salin hanya URL yang ada pada parameter <code>src="..."</code> di menu Bagikan &gt; Sematkan Peta dari Google Maps.</p>
            </div>
        </div>

        <!-- Sticky Form Footer -->
        <div class="sticky bottom-4 z-10 bg-white border border-[#E4E7EC] rounded-lg p-3 shadow-md flex items-center justify-end gap-2.5">
            <a href="/admin/index.php" class="px-4 py-2 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors">
                Batal
            </a>
            <button type="submit" class="px-5 py-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold shadow-xs transition-colors flex items-center gap-1.5">
                <span class="material-symbols-outlined text-[16px]">save</span>
                <span>Simpan Pengaturan Kontak</span>
            </button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
