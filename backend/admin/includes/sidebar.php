<?php
// admin/includes/sidebar.php
$currentScript = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
$role = $currentUser['role'] ?? '';

// Jumlah pesan kontak yang belum ditindaklanjuti
$unreadMessages = 0;
if (hasRole('super_admin')) {
    try {
        $unreadMessages = (int)getDB()->query("SELECT COUNT(*) FROM pesan_kontak WHERE ditindaklanjuti_at IS NULL")->fetchColumn();
    } catch (Exception $e) {
        // Tabel belum disiapkan: dibuat saat halaman Pesan Masuk dibuka
    }
}

$navClass = fn(bool $aktif): string => 'flex items-center gap-2.5 h-8 px-3 rounded-lg text-[13px] transition-colors ' . ($aktif
    ? 'bg-white/10 text-white font-medium shadow-[inset_0_1px_0_rgba(255,255,255,0.08)] [&>span:first-child]:text-[#E8C766]'
    : 'text-slate-300 hover:bg-white/5 hover:text-white');
?>

<!-- Mobile Backdrop -->
<div id="sidebarBackdrop" class="fixed inset-0 bg-slate-900/50 z-30 hidden lg:hidden"></div>

<!-- Fixed 240px Sidebar -->
<aside id="sidebar" class="fixed lg:static inset-y-0 left-0 z-40 w-[240px] bg-[#0A1E42] text-white flex flex-col justify-between transition-transform duration-200 transform -translate-x-full lg:translate-x-0 shrink-0 shadow-lg lg:shadow-none select-none">
    <div class="flex-1 overflow-y-auto">
        <!-- Brand Header -->
        <div class="h-14 flex items-center justify-between px-5 border-b border-white/10 bg-[#061530] sticky top-0 z-10">
            <div class="flex items-center gap-2.5">
                <img alt="Bapas Logo" class="h-8 w-auto shrink-0 object-contain" src="/logo.png" />
                <div>
                    <h2 class="font-medium text-sm text-white leading-5">Panel Admin</h2>
                    <p class="text-xs text-slate-400 leading-4">Jakarta Timur/Utara</p>
                </div>
            </div>
            <button id="closeMobileSidebar" class="lg:hidden text-slate-400 hover:text-white p-1">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>

        <!-- Navigation Groups -->
        <nav class="p-3 space-y-5">
            <!-- 1. Dashboard -->
            <div>
                <a href="/admin/index.php" class="<?= $navClass($currentScript === 'index.php') ?>">
                    <span class="material-symbols-outlined">dashboard</span>
                    <span>Dashboard</span>
                </a>
            </div>

            <!-- 2. Content Management (Super Admin & Admin Konten) -->
            <?php if (canAccess('beranda') || canAccess('profil') || canAccess('layanan') || canAccess('informasi_publik') || canAccess('kontak')): ?>
                <div>
                    <div class="px-3 pb-1 text-xs text-slate-400">
                        Konten Halaman
                    </div>
                    <div class="space-y-0.5">
                        <?php if (canAccess('beranda')): ?>
                        <a href="/admin/beranda.php" class="<?= $navClass($currentScript === 'beranda.php') ?>">
                            <span class="material-symbols-outlined">home</span>
                            <span>Halaman Beranda</span>
                        </a>
                        <?php endif; ?>
                        <?php if (canAccess('profil')): ?>
                        <a href="/admin/profil.php" class="<?= $navClass($currentScript === 'profil.php') ?>">
                            <span class="material-symbols-outlined">info</span>
                            <span>Halaman Profil</span>
                        </a>
                        <?php endif; ?>
                        <?php if (canAccess('layanan')): ?>
                        <a href="/admin/layanan.php" class="<?= $navClass($currentScript === 'layanan.php') ?>">
                            <span class="material-symbols-outlined">design_services</span>
                            <span>Daftar Layanan</span>
                        </a>
                        <?php endif; ?>
                        <?php if (canAccess('informasi_publik')): ?>
                        <a href="/admin/informasi_publik.php" class="<?= $navClass(in_array($currentScript, ['informasi_publik.php', 'informasi-publik.php'])) ?>">
                            <span class="material-symbols-outlined">folder_open</span>
                            <span>Informasi Publik (PPID)</span>
                        </a>
                        <?php endif; ?>
                        <?php if (canAccess('kontak')): ?>
                        <a href="/admin/kontak.php" class="<?= $navClass($currentScript === 'kontak.php') ?>">
                            <span class="material-symbols-outlined">contact_mail</span>
                            <span>Kontak &amp; Info Situs</span>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- 3. Publikasi & Berita (Super Admin & Admin Berita) -->
            <?php if (canAccess('berita')): ?>
                <div>
                    <div class="px-3 pb-1 text-xs text-slate-400">
                        Publikasi
                    </div>
                    <div class="space-y-0.5">
                        <a href="/admin/berita.php" class="<?= $navClass(in_array($currentScript, ['berita.php', 'berita_form.php', 'berita_preview.php'])) ?>">
                            <span class="material-symbols-outlined">newspaper</span>
                            <span>Kelola Berita</span>
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <!-- 4. Struktur Organisasi (Super Admin & Admin Pejabat) -->
            <?php if (canAccess('pejabat')): ?>
                <div>
                    <div class="px-3 pb-1 text-xs text-slate-400">
                        Struktur Organisasi
                    </div>
                    <div class="space-y-0.5">
                        <a href="/admin/pejabat.php" class="<?= $navClass($currentScript === 'pejabat.php') ?>">
                            <span class="material-symbols-outlined">badge</span>
                            <span>Kelola Pimpinan</span>
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <!-- 5. Tata Kelola & Audit (Super Admin ONLY) -->
            <?php if (hasRole('super_admin')): ?>
                <div>
                    <div class="px-3 pb-1 text-xs text-slate-400">
                        Sistem &amp; Tata Kelola
                    </div>
                    <div class="space-y-0.5">
                        <a href="/admin/pengaduan.php" class="<?= $navClass($currentScript === 'pengaduan.php') ?>">
                            <span class="material-symbols-outlined">support_agent</span>
                            <span>Pengaduan Masyarakat</span>
                        </a>
                        <a href="/admin/pesan.php" class="<?= $navClass($currentScript === 'pesan.php') ?>">
                            <span class="material-symbols-outlined">mail</span>
                            <span>Pesan Masuk</span>
                            <?php if ($unreadMessages > 0): ?>
                                <span class="ml-auto font-mono tabular-nums text-xs text-[#E8C766]"><?= $unreadMessages ?></span>
                            <?php endif; ?>
                        </a>
                        <a href="/admin/users.php" class="<?= $navClass($currentScript === 'users.php') ?>">
                            <span class="material-symbols-outlined">manage_accounts</span>
                            <span>Kelola Pengguna</span>
                        </a>
                        <a href="/admin/riwayat.php" class="<?= $navClass($currentScript === 'riwayat.php') ?>">
                            <span class="material-symbols-outlined">history</span>
                            <span>Riwayat Perubahan</span>
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <!-- 6. Akun Saya (semua peran) -->
            <div>
                <div class="px-3 pb-1 text-xs text-slate-400">
                    Akun Saya
                </div>
                <div class="space-y-0.5">
                    <?php foreach ([['akun.php', 'key', 'Kata Sandi'], ['setup_2fa.php', 'security', 'Autentikasi 2FA']] as [$page, $icon, $label]): ?>
                        <a href="/admin/<?= $page ?>" class="<?= $navClass($currentScript === $page) ?>">
                            <span class="material-symbols-outlined"><?= $icon ?></span>
                            <span><?= $label ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </nav>
    </div>

    <!-- Pinned Bottom User Info & Logout -->
    <div class="p-3 border-t border-white/10 bg-[#061530]">
        <div class="flex items-center justify-between gap-2 px-2 py-1.5">
            <div class="flex items-center gap-2 min-w-0">
                <div class="w-8 h-8 rounded-lg bg-[#132C5B] text-white font-medium flex items-center justify-center text-[13px] shrink-0 border border-white/15">
                    <?= strtoupper(substr($currentUser['nama'] ?? 'A', 0, 1)) ?>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-[13px] font-medium text-white truncate leading-5"><?= htmlspecialchars($currentUser['nama'] ?? 'Admin', ENT_QUOTES, 'UTF-8') ?></p>
                    <span class="text-xs text-[#E8C766] block truncate leading-4"><?= htmlspecialchars(getRoleLabel($role), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            </div>
            <form method="POST" action="/admin/logout.php" class="shrink-0">
                <?= csrfField() ?>
                <button type="submit" title="Keluar" aria-label="Keluar" class="text-slate-400 hover:text-rose-300 p-1 rounded hover:bg-white/5 transition-colors">
                    <span class="material-symbols-outlined">logout</span>
                </button>
            </form>
        </div>
    </div>
</aside>

<script nonce="<?= cspNonce() ?>">
    const mobileBtn = document.getElementById('mobileMenuBtn');
    const closeBtn = document.getElementById('closeMobileSidebar');
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');

    if (mobileBtn && sidebar && backdrop) {
        mobileBtn.addEventListener('click', () => {
            sidebar.classList.remove('-translate-x-full');
            backdrop.classList.remove('hidden');
        });
    }

    const closeMenu = () => {
        if (sidebar && backdrop) {
            sidebar.classList.add('-translate-x-full');
            backdrop.classList.add('hidden');
        }
    };

    if (closeBtn) closeBtn.addEventListener('click', closeMenu);
    if (backdrop) backdrop.addEventListener('click', closeMenu);
</script>
