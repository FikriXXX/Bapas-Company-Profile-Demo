<?php
// admin/pengaduan.php - Secure Complaint Review Panel (Restricted to Super Admin)
require_once __DIR__ . '/includes/auth.php';
requireRole('super_admin');

$pageTitle = 'Kelola Pengaduan & Whistleblowing';
$breadcrumbs = ['Sistem & Tata Kelola', 'Kelola Pengaduan'];
$db = getDB();
$currentUser = getCurrentUser();

// Handle Status & Response Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid.');
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $newStatus = $_POST['status'] ?? 'baru';
        $tanggapan = trim(normalizeNewlines($_POST['tanggapan'] ?? ''));

        $allowedStatuses = ['baru', 'diproses', 'selesai', 'ditolak'];
        if (in_array($newStatus, $allowedStatuses)) {
            $stmt = $db->prepare("SELECT * FROM pengaduan WHERE id = ?");
            $stmt->execute([$id]);
            $aduan = $stmt->fetch();

            if ($aduan) {
                $db->prepare("
                    UPDATE pengaduan
                    SET status = ?, tanggapan = ?, handled_by = ?, handled_at = NOW()
                    WHERE id = ?
                ")->execute([$newStatus, $tanggapan, $currentUser['id'], $id]);

                logAuditChange('pengaduan', $id, 'status', $aduan['status'], $newStatus, 'update', $currentUser['id']);
                setFlash('success', 'Status pengaduan ' . $aduan['ticket_number'] . ' berhasil diperbarui.');
            }
        }
    }
    header('Location: /admin/pengaduan.php');
    exit;
}

// Handle Archive / Unarchive
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['archive', 'unarchive'], true)) {
    $archive = $_POST['action'] === 'archive' ? 1 : 0;
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid.');
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $db->prepare("UPDATE pengaduan SET is_archived = ? WHERE id = ? AND is_archived != ?");
        $stmt->execute([$archive, $id, $archive]);
        if ($stmt->rowCount() > 0) {
            logAuditChange('pengaduan', $id, 'is_archived', (string)(1 - $archive), (string)$archive, 'update', $currentUser['id']);
            setFlash('success', $archive ? 'Laporan aduan berhasil diarsipkan.' : 'Laporan aduan dikeluarkan dari arsip.');
        }
    }
    header('Location: /admin/pengaduan.php' . ($archive ? '' : '?archived=1'));
    exit;
}

// Search & Filter
$filterStatus = trim($_GET['status'] ?? '');
$filterCategory = trim($_GET['kategori'] ?? '');
$showArchived = isset($_GET['archived']) && $_GET['archived'] === '1' ? 1 : 0;

$sql = "SELECT * FROM pengaduan WHERE is_archived = ?";
$params = [$showArchived];

if (!empty($filterStatus)) {
    $sql .= " AND status = ?";
    $params[] = $filterStatus;
}

if (!empty($filterCategory)) {
    $sql .= " AND kategori = ?";
    $params[] = $filterCategory;
}

$sql .= " ORDER BY created_at DESC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$complaints = $stmt->fetchAll();

// Jejak akses data pribadi: siapa membuka laporan mana, dan kapan
if ($complaints) {
    $tickets = implode(', ', array_column($complaints, 'ticket_number'));
    logAuditChange('pengaduan', 0, 'akses_data', null, 'Membuka ' . count($complaints) . ' laporan: ' . $tickets, 'update', (int)getCurrentUser()['id']);
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="space-y-4">
    <!-- Header Title -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-800">Pengaduan Masyarakat (UU PDP Enkripsi)</h1>
            <p class="text-xs text-slate-500 mt-0.5">Seluruh data identitas pelapor disimpan dengan enkripsi AES-256 dan hanya dapat diakses oleh Super Admin.</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="/admin/pengaduan.php?archived=<?= $showArchived ? '0' : '1' ?>" class="px-3 py-1.5 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold flex items-center gap-1.5 transition-colors">
                <span class="material-symbols-outlined text-[16px]"><?= $showArchived ? 'inbox' : 'archive' ?></span>
                <span><?= $showArchived ? 'Lihat Aduan Aktif' : 'Lihat Arsip' ?></span>
            </a>
        </div>
    </div>

    <!-- Filter Toolbar -->
    <div class="bg-white border border-[#E4E7EC] rounded-lg p-3">
        <form method="GET" action="/admin/pengaduan.php" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center">
            <input type="hidden" name="archived" value="<?= $showArchived ?>">

            <div class="sm:col-span-5">
                <select name="status" class="w-full px-2.5 py-1.5 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:ring-2 focus:ring-[#0A1E42]">
                    <option value="">Semua Status Aduan</option>
                    <option value="baru" <?= $filterStatus === 'baru' ? 'selected' : '' ?>>Baru (Belum Ditindaklanjuti)</option>
                    <option value="diproses" <?= $filterStatus === 'diproses' ? 'selected' : '' ?>>Sedang Diproses</option>
                    <option value="selesai" <?= $filterStatus === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                    <option value="ditolak" <?= $filterStatus === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                </select>
            </div>

            <div class="sm:col-span-5">
                <select name="kategori" class="w-full px-2.5 py-1.5 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:ring-2 focus:ring-[#0A1E42]">
                    <option value="">Semua Kategori Pelanggaran</option>
                    <option value="Petugas" <?= $filterCategory === 'Petugas' ? 'selected' : '' ?>>Pelanggaran Kode Etik Petugas</option>
                    <option value="Pungli" <?= $filterCategory === 'Pungli' ? 'selected' : '' ?>>Dugaan Pungutan Liar (Pungli)</option>
                    <option value="Fasilitas" <?= $filterCategory === 'Fasilitas' ? 'selected' : '' ?>>Ketidaksesuaian Fasilitas</option>
                    <option value="Prosedur" <?= $filterCategory === 'Prosedur' ? 'selected' : '' ?>>Ketidakpatuhan Prosedur</option>
                    <option value="Lainnya" <?= $filterCategory === 'Lainnya' ? 'selected' : '' ?>>Lainnya</option>
                </select>
            </div>

            <div class="sm:col-span-2 flex items-center gap-1.5">
                <button type="submit" class="w-full py-1.5 px-3 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold">
                    Filter
                </button>
                <?php if (!empty($filterStatus) || !empty($filterCategory)): ?>
                    <a href="/admin/pengaduan.php?archived=<?= $showArchived ?>" class="p-1.5 text-slate-400 hover:text-slate-600 rounded" title="Reset">
                        <span class="material-symbols-outlined text-[16px]">close</span>
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Complaint Cards / Accordion -->
    <div class="space-y-3">
        <?php if (empty($complaints)): ?>
            <div class="bg-white border border-[#E4E7EC] rounded-lg p-12 text-center text-slate-400">
                <span class="material-symbols-outlined text-4xl mb-2 text-slate-300 block">mark_email_read</span>
                <p class="text-xs">Belum ada pengaduan yang masuk dalam daftar ini.</p>
            </div>
        <?php else: ?>
            <?php foreach ($complaints as $c): ?>
                <?php
                // Decrypt personal data safely
                $nama = decryptSensitiveData($c['nama_encrypted']);
                $identitas = decryptSensitiveData($c['identitas_encrypted']);
                $kontak = decryptSensitiveData($c['kontak_encrypted']);
                $deskripsi = decryptSensitiveData($c['deskripsi_encrypted']);
                ?>
                <div class="bg-white border border-[#E4E7EC] rounded-lg p-5 shadow-xs space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-[#E4E7EC]">
                        <div class="flex items-center gap-3">
                            <span class="font-mono text-xs font-bold text-[#0A1E42] bg-slate-100 px-2 py-0.5 rounded border border-slate-200">
                                <?= htmlspecialchars($c['ticket_number'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700">
                                <?= htmlspecialchars($c['kategori'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                            <?php if (!empty($c['is_anonymous'])): ?>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-purple-100 text-purple-800 border border-purple-200 flex items-center gap-1">
                                    <span class="material-symbols-outlined text-[12px]">visibility_off</span>
                                    <span>Anonim</span>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="flex items-center gap-3 text-xs text-slate-500">
                            <span><?= date('d M Y, H:i', strtotime($c['created_at'])) ?> WIB</span>
                            <?php if (strtotime($c['retention_until']) < time()): ?>
                                <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-[#92400E] bg-[#FEF3C7] border border-[#FDE68A]">Lewat masa retensi</span>
                            <?php endif; ?>
                            <?php if ($c['status'] === 'baru'): ?>
                                <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-[#B91C1C] bg-[#FEE2E2] border border-[#FECACA]">Baru</span>
                            <?php elseif ($c['status'] === 'diproses'): ?>
                                <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-[#92400E] bg-[#FEF3C7] border border-[#FDE68A]">Diproses</span>
                            <?php elseif ($c['status'] === 'selesai'): ?>
                                <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-[#15803D] bg-[#DCFCE7] border border-[#BBF7D0]">Selesai</span>
                            <?php elseif ($c['status'] === 'ditolak'): ?>
                                <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-slate-700 bg-slate-100 border border-slate-200">Ditolak</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Decrypted Complainant Info -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-3 bg-[#FAFBFC] border border-[#E4E7EC] rounded-lg text-xs">
                        <div>
                            <span class="text-[10px] text-slate-400 font-semibold uppercase block">Nama Pelapor:</span>
                            <span class="font-medium text-slate-800"><?= $c['is_anonymous'] ? '<em>Dirahasiakan (Anonim)</em>' : htmlspecialchars($nama ?: '-', ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div>
                            <span class="text-[10px] text-slate-400 font-semibold uppercase block">NIK / Identitas:</span>
                            <span class="font-mono text-slate-700"><?= $c['is_anonymous'] ? '<em>Dirahasiakan</em>' : htmlspecialchars($identitas ?: '-', ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div>
                            <span class="text-[10px] text-slate-400 font-semibold uppercase block">Kontak Pelapor:</span>
                            <span class="text-slate-700"><?= htmlspecialchars($kontak ?: '-', ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    </div>

                    <!-- Complaint Body -->
                    <div>
                        <span class="text-[10px] text-slate-400 font-semibold uppercase block mb-1">Kronologi &amp; Uraian Pengaduan:</span>
                        <div class="p-3 bg-white border border-[#E4E7EC] rounded-lg text-xs text-slate-800 leading-relaxed whitespace-pre-wrap"><?= htmlspecialchars($deskripsi ?: '', ENT_QUOTES, 'UTF-8') ?></div>
                    </div>

                    <!-- Tanggapan & Tindak Lanjut Form -->
                    <form method="POST" action="/admin/pengaduan.php" class="pt-3 border-t border-[#E4E7EC] space-y-3">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="update_status">
                        <input type="hidden" name="id" value="<?= $c['id'] ?>">

                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-start">
                            <div class="sm:col-span-3">
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Status Tindak Lanjut:</label>
                                <select name="status" class="w-full px-2.5 py-1.5 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:ring-2 focus:ring-[#0A1E42]">
                                    <option value="baru" <?= $c['status'] === 'baru' ? 'selected' : '' ?>>Baru</option>
                                    <option value="diproses" <?= $c['status'] === 'diproses' ? 'selected' : '' ?>>Diproses</option>
                                    <option value="selesai" <?= $c['status'] === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                                    <option value="ditolak" <?= $c['status'] === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                                </select>
                            </div>
                            <div class="sm:col-span-7">
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Catatan Tindak Lanjut / Tanggapan Petugas:</label>
                                <textarea name="tanggapan" rows="1" placeholder="Catat hasil verifikasi internal atau nomor disposisi..." class="w-full px-2.5 py-1.5 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:ring-2 focus:ring-[#0A1E42]"><?= htmlspecialchars($c['tanggapan'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                            </div>
                            <div class="sm:col-span-2 pt-5 flex items-center gap-1.5">
                                <button type="submit" class="w-full py-1.5 px-3 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold">
                                    Simpan
                                </button>
                            </div>
                        </div>
                    </form>

                    <form method="POST" action="/admin/pengaduan.php" class="flex justify-end">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="<?= $showArchived ? 'unarchive' : 'archive' ?>">
                        <input type="hidden" name="id" value="<?= $c['id'] ?>">
                        <button type="submit" class="px-3 py-1.5 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-[14px]"><?= $showArchived ? 'unarchive' : 'archive' ?></span>
                            <span><?= $showArchived ? 'Keluarkan dari Arsip' : 'Arsipkan' ?></span>
                        </button>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
