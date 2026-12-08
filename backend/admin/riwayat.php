<?php
// admin/riwayat.php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/upload.php';
requireRole('super_admin');

$pageTitle = 'Riwayat Perubahan';
$breadcrumbs = ['Sistem & Tata Kelola', 'Riwayat Perubahan'];
$db = getDB();
$currentUser = getCurrentUser();

const ROLLBACK_COLUMNS = [
    'halaman_konten'   => ['konten', 'gambar_path', 'judul_label', 'halaman', 'section_key'],
    'site_settings'    => ['alamat', 'telepon', 'email', 'jam_layanan', 'google_maps_embed_url', 'link_instagram', 'link_facebook'],
    'layanan'          => ['judul', 'slug', 'icon_name', 'deskripsi_singkat', 'konten_detail', 'is_featured', 'urutan'],
    'pejabat'          => ['nama', 'jabatan', 'foto_path', 'urutan'],
    'berita'           => ['judul', 'slug', 'kategori', 'tanggal', 'foto_path', 'excerpt', 'konten', 'status', 'author_pk'],
    'informasi_publik' => ['judul'],
    'users'            => ['nama', 'email', 'role', 'status'],
];

/** Kolom yang bisa dikembalikan untuk satu catatan audit, atau null. */
function rollbackColumn(array $log): ?string {
    $table = $log['table_name'];
    if ($log['action_type'] !== 'update' || $log['old_value'] === null || !isset(ROLLBACK_COLUMNS[$table])) {
        return null;
    }
    $column = $log['field_name'];
    // Audit konten halaman mencatat section_key sebagai nama kolom
    if ($table === 'halaman_konten' && !in_array($column, ROLLBACK_COLUMNS[$table], true)) {
        $column = 'konten';
    }
    return in_array($column, ROLLBACK_COLUMNS[$table], true) ? $column : null;
}

// Handle Rollback Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'rollback') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid.');
    } else {
        $auditId = (int)($_POST['audit_id'] ?? 0);
        $stmt = $db->prepare("SELECT * FROM audit_log WHERE id = ?");
        $stmt->execute([$auditId]);
        $log = $stmt->fetch();
        $column = $log ? rollbackColumn($log) : null;

        if (!$log) {
            setFlash('error', 'Catatan log audit tidak ditemukan.');
        } elseif ($column === null) {
            setFlash('error', 'Catatan ini tidak bisa di-rollback secara otomatis.');
        } elseif ($log['table_name'] === 'users' && (int)$log['record_id'] === (int)$currentUser['id'] && in_array($column, ['role', 'status'], true)) {
            setFlash('error', 'Anda tidak dapat mengubah peran atau status akun Anda sendiri.');
        } else {
            $table = $log['table_name'];
            $recordId = (int)$log['record_id'];
            $oldValue = $log['old_value'];
            try {
                $checkStmt = $db->prepare("SELECT * FROM `$table` WHERE id = ?");
                $checkStmt->execute([$recordId]);
                $currentRecord = $checkStmt->fetch();
                $isImage = in_array($column, ['foto_path', 'gambar_path'], true);

                if (!$currentRecord) {
                    setFlash('error', 'Data asli tidak ditemukan di tabel terkait.');
                } elseif ($isImage && strpos($oldValue, '/uploads/') === 0 && !restoreUpload($oldValue)) {
                    setFlash('error', 'Berkas gambar lama sudah tidak ada di server, sehingga tidak dikembalikan.');
                } else {
                    $currentValue = $currentRecord[$column] ?? null;

                    $db->beginTransaction();
                    $updateStmt = $db->prepare("UPDATE `$table` SET `$column` = ?, updated_at = NOW() WHERE id = ?");
                    $updateStmt->execute([$oldValue, $recordId]);
                    logAuditChange($table, $recordId, $column, $currentValue, $oldValue, 'rollback', $currentUser['id']);
                    $db->commit();

                    if ($isImage && $currentValue !== $oldValue) {
                        archiveUpload($currentValue);
                    }
                    setFlash('success', "Berhasil mengembalikan nilai kolom '$column' pada $table ke versi sebelumnya.");
                }
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log("Rollback Error: " . $e->getMessage());
                setFlash('error', 'Terjadi kesalahan sistem saat proses rollback.');
            }
        }
    }
    header('Location: /admin/riwayat.php');
    exit;
}

// Search and Filter Params
$filterTable = trim($_GET['table'] ?? '');
$filterAction = trim($_GET['action_type'] ?? '');
$search = trim($_GET['q'] ?? '');

$sql = "
    SELECT a.*, u.nama as admin_nama, u.role as admin_role
    FROM audit_log a
    LEFT JOIN users u ON a.changed_by = u.id
    WHERE 1=1
";
$params = [];

if (!empty($filterTable)) {
    $sql .= " AND a.table_name = ?";
    $params[] = $filterTable;
}

if (!empty($filterAction)) {
    $sql .= " AND a.action_type = ?";
    $params[] = $filterAction;
}

if (!empty($search)) {
    $sql .= " AND (a.field_name LIKE ? OR a.old_value LIKE ? OR a.new_value LIKE ? OR u.nama LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " ORDER BY a.changed_at DESC, a.id DESC LIMIT 100";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

function formatAuditTable(string $table): string {
    return match ($table) {
        'berita' => 'Berita',
        'pejabat' => 'Pejabat',
        'layanan' => 'Layanan',
        'halaman_konten' => 'Konten Halaman',
        'informasi_publik' => 'Informasi Publik (PPID)',
        'pengaduan' => 'Pengaduan',
        'pesan_kontak' => 'Pesan Masuk',
        'site_settings' => 'Kontak / Info Situs',
        'users' => 'Pengguna',
        'roles' => 'Role',
        default => ucfirst($table),
    };
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="space-y-4">
    <!-- Header Title & Actions -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-800">Riwayat Perubahan &amp; Audit Trail</h1>
            <p class="text-xs text-slate-500 mt-0.5">Catatan seluruh riwayat pengubahan data, pembuat perubahan, nilai sebelum/sesudah, dan aksi rollback.</p>
        </div>
    </div>

    <!-- Search & Filter Toolbar -->
    <div class="bg-white border border-[#E4E7EC] rounded-lg p-3">
        <form method="GET" action="/admin/riwayat.php" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center">
            <div class="sm:col-span-5 relative">
                <span class="material-symbols-outlined absolute left-2.5 top-2 text-slate-400 text-[16px]">search</span>
                <input type="text" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="Cari nama admin, kolom, teks nilai..." class="w-full pl-8 pr-3 py-1.5 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
            </div>

            <div class="sm:col-span-3">
                <select name="table" class="w-full px-2.5 py-1.5 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:ring-2 focus:ring-[#0A1E42]">
                    <option value="">Semua Modul / Tabel</option>
                    <option value="berita" <?= $filterTable === 'berita' ? 'selected' : '' ?>>Berita</option>
                    <option value="pejabat" <?= $filterTable === 'pejabat' ? 'selected' : '' ?>>Pejabat</option>
                    <option value="layanan" <?= $filterTable === 'layanan' ? 'selected' : '' ?>>Layanan</option>
                    <option value="halaman_konten" <?= $filterTable === 'halaman_konten' ? 'selected' : '' ?>>Konten Halaman</option>
                    <option value="site_settings" <?= $filterTable === 'site_settings' ? 'selected' : '' ?>>Kontak & Info Situs</option>
                    <option value="users" <?= $filterTable === 'users' ? 'selected' : '' ?>>Pengguna</option>
                    <option value="informasi_publik" <?= $filterTable === 'informasi_publik' ? 'selected' : '' ?>>Informasi Publik (PPID)</option>
                    <option value="pengaduan" <?= $filterTable === 'pengaduan' ? 'selected' : '' ?>>Pengaduan</option>
                    <option value="pesan_kontak" <?= $filterTable === 'pesan_kontak' ? 'selected' : '' ?>>Pesan Masuk</option>
                </select>
            </div>

            <div class="sm:col-span-3">
                <select name="action_type" class="w-full px-2.5 py-1.5 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:ring-2 focus:ring-[#0A1E42]">
                    <option value="">Semua Jenis Aksi</option>
                    <option value="create" <?= $filterAction === 'create' ? 'selected' : '' ?>>Create (Tambah)</option>
                    <option value="update" <?= $filterAction === 'update' ? 'selected' : '' ?>>Update (Edit)</option>
                    <option value="delete" <?= $filterAction === 'delete' ? 'selected' : '' ?>>Delete (Hapus)</option>
                    <option value="rollback" <?= $filterAction === 'rollback' ? 'selected' : '' ?>>Rollback (Kembalikan)</option>
                </select>
            </div>

            <div class="sm:col-span-1 flex items-center gap-1.5">
                <button type="submit" class="w-full py-1.5 px-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold">
                    Cari
                </button>
                <?php if (!empty($search) || !empty($filterTable) || !empty($filterAction)): ?>
                    <a href="/admin/riwayat.php" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg" title="Reset">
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
                        <th class="px-5 py-3">Waktu &amp; Tanggal</th>
                        <th class="px-5 py-3">Administrator</th>
                        <th class="px-5 py-3">Modul / Kolom</th>
                        <th class="px-5 py-3">Perubahan Nilai (Sebelum &rarr; Sesudah)</th>
                        <th class="px-5 py-3">Aksi</th>
                        <th class="px-5 py-3 text-right">Opsi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E4E7EC] text-slate-700 font-normal">
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center text-slate-400">
                                <span class="material-symbols-outlined text-3xl mb-1 text-slate-300 block">history</span>
                                <p class="text-xs">Belum ada riwayat perubahan yang sesuai dengan pencarian.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr class="hover:bg-slate-50/50 transition-colors">
                                <!-- Waktu -->
                                <td class="px-5 py-3 text-slate-500 whitespace-nowrap align-top">
                                    <span class="font-medium text-slate-700 block"><?= date('d M Y', strtotime($log['changed_at'])) ?></span>
                                    <span class="text-[10px] text-slate-400 font-mono"><?= date('H:i:s', strtotime($log['changed_at'])) ?> WIB</span>
                                </td>

                                <!-- Admin -->
                                <td class="px-5 py-3 whitespace-nowrap align-top">
                                    <span class="font-medium text-slate-800 block"><?= htmlspecialchars($log['admin_nama'] ?? 'Sistem', ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="text-[10px] text-slate-400"><?= htmlspecialchars(getRoleLabel($log['admin_role'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                </td>

                                <!-- Modul & Kolom -->
                                <td class="px-5 py-3 whitespace-nowrap align-top">
                                    <span class="font-semibold text-slate-800 block"><?= formatAuditTable($log['table_name']) ?></span>
                                    <span class="font-mono text-[10px] text-slate-500">kolom: <?= htmlspecialchars($log['field_name'], ENT_QUOTES, 'UTF-8') ?></span>
                                </td>

                                <!-- Value Diff -->
                                <td class="px-5 py-3 max-w-md align-top">
                                    <div class="space-y-1 text-[11px] font-mono">
                                        <?php if ($log['field_name'] === 'akses_data'): ?>
                                            <div class="p-1.5 rounded bg-slate-50 text-slate-700 border border-[#E4E7EC] break-words line-clamp-2">
                                                <?= htmlspecialchars(mb_strimwidth($log['new_value'] ?? '', 0, 120, '...'), ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        <?php elseif ($log['action_type'] === 'create'): ?>
                                            <div class="p-1.5 rounded bg-[#DCFCE7] text-[#15803D] border border-[#BBF7D0] break-words line-clamp-2">
                                                + <?= htmlspecialchars(mb_strimwidth($log['new_value'] ?? '', 0, 120, '...'), ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        <?php elseif ($log['action_type'] === 'delete'): ?>
                                            <div class="p-1.5 rounded bg-[#FEE2E2] text-[#B91C1C] border border-[#FECACA] break-words line-clamp-2">
                                                - <?= htmlspecialchars(mb_strimwidth($log['old_value'] ?? '', 0, 120, '...'), ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        <?php else: ?>
                                            <div class="p-1 rounded bg-[#FEE2E2] text-[#B91C1C] line-clamp-1 truncate">
                                                <span class="opacity-60">Lama:</span> <?= htmlspecialchars(mb_strimwidth($log['old_value'] ?? '', 0, 90, '...'), ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                            <div class="p-1 rounded bg-[#DCFCE7] text-[#15803D] line-clamp-1 truncate">
                                                <span class="opacity-60">Baru:</span> <?= htmlspecialchars(mb_strimwidth($log['new_value'] ?? '', 0, 90, '...'), ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <!-- Action Badge -->
                                <td class="px-5 py-3 whitespace-nowrap align-top">
                                    <?php if ($log['field_name'] === 'akses_data'): ?>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-slate-700 bg-slate-100 border border-slate-200">Dilihat</span>
                                    <?php elseif ($log['action_type'] === 'create'): ?>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-[#15803D] bg-[#DCFCE7] border border-[#BBF7D0]">Create</span>
                                    <?php elseif ($log['action_type'] === 'update'): ?>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-[#92400E] bg-[#FEF3C7] border border-[#FDE68A]">Update</span>
                                    <?php elseif ($log['action_type'] === 'delete'): ?>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-[#B91C1C] bg-[#FEE2E2] border border-[#FECACA]">Delete</span>
                                    <?php elseif ($log['action_type'] === 'rollback'): ?>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-[#6B21A8] bg-[#F3E8FF] border border-[#E9D5FF]">Rollback</span>
                                    <?php endif; ?>
                                </td>

                                <!-- Rollback Button -->
                                <td class="px-5 py-3 text-right whitespace-nowrap align-top">
                                    <?php if (rollbackColumn($log) !== null): ?>
                                        <form method="POST" action="/admin/riwayat.php" data-confirm-title="Rollback Nilai" data-confirm-message="Yakin ingin mengembalikan nilai kolom '<?= htmlspecialchars($log['field_name'], ENT_QUOTES, 'UTF-8') ?>' ke versi sebelum perubahan ini?" data-confirm-danger="false" class="inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="rollback">
                                            <input type="hidden" name="audit_id" value="<?= $log['id'] ?>">
                                            <button type="submit" title="Kembalikan Nilai Lama (Rollback)" class="px-2 py-1 bg-slate-100 hover:bg-[#0A1E42] hover:text-white rounded text-[10px] font-semibold text-slate-700 transition-colors inline-flex items-center gap-1">
                                                <span class="material-symbols-outlined text-[13px]">replay</span>
                                                <span>Rollback</span>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-[11px] text-slate-300">-</span>
                                    <?php endif; ?>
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
