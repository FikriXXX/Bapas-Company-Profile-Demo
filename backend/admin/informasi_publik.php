<?php
// backend/admin/informasi_publik.php - PPID & Dokumen Kedinasan Management
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/upload.php';
requireAccess('informasi_publik');

$pageTitle = 'Informasi Publik & PPID';
$breadcrumbs = ['Konten Halaman', 'Informasi Publik & PPID'];
$db = getDB();
$currentUser = getCurrentUser();

function formatDocSize(?int $bytes): string {
    if (!$bytes || $bytes <= 0) return '0 B';
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 0) . ' KB';
    }
    return $bytes . ' B';
}

/** "1,5 MB" / "950 KB" -> byte. Kosong = 0, format tak dikenal = null. */
function parseManualSize(string $input): ?int {
    $input = trim($input);
    if ($input === '') return 0;
    if (!preg_match('/^(\d+(?:[.,]\d+)?)\s*(b|kb|mb|gb)$/i', $input, $m)) return null;
    $unit = ['b' => 1, 'kb' => 1024, 'mb' => 1048576, 'gb' => 1073741824][strtolower($m[2])];
    $bytes = (float)str_replace(',', '.', $m[1]) * $unit;
    return $bytes <= 2147483647 ? (int)round($bytes) : null;
}

// Handle Delete Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid.');
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $db->prepare("SELECT * FROM informasi_publik WHERE id = ?");
        $stmt->execute([$id]);
        $doc = $stmt->fetch();

        if ($doc) {
            $del = $db->prepare("DELETE FROM informasi_publik WHERE id = ?");
            $del->execute([$id]);
            deleteUpload($doc['file_path']);

            logAuditChange('informasi_publik', $id, 'judul', $doc['judul'], null, 'delete', $currentUser['id']);
            setFlash('success', 'Dokumen "' . $doc['judul'] . '" berhasil dihapus.');
        } else {
            setFlash('error', 'Dokumen tidak ditemukan.');
        }
    }
    header('Location: /admin/informasi_publik.php');
    exit;
}

// Handle Create & Update Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['create', 'update'], true)) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid. Silakan coba lagi.');
    } else {
        $action = $_POST['action'];
        $id = (int)($_POST['id'] ?? 0);
        $judul = trim($_POST['judul'] ?? '');
        $deskripsi = trim(normalizeNewlines($_POST['deskripsi'] ?? ''));
        $fileTypeInput = strtolower(trim($_POST['file_type'] ?? 'pdf'));
        if (!in_array($fileTypeInput, ['pdf', 'doc', 'docx', 'xls', 'xlsx'], true)) {
            $fileTypeInput = 'pdf';
        }
        $manualSize = parseManualSize((string)($_POST['manual_size'] ?? ''));
        $status = in_array($_POST['status'] ?? '', ['draft', 'published'], true) ? $_POST['status'] : 'published';
        $attachOption = ($_POST['attach_option'] ?? 'with_file') === 'no_file' ? 'no_file' : 'with_file';
        $hasUpload = $attachOption === 'with_file'
            && isset($_FILES['file_dokumen'])
            && $_FILES['file_dokumen']['error'] !== UPLOAD_ERR_NO_FILE;

        $existing = null;
        if ($action === 'update') {
            $stmt = $db->prepare("SELECT * FROM informasi_publik WHERE id = ?");
            $stmt->execute([$id]);
            $existing = $stmt->fetch() ?: null;
        }

        // Berkas yang sudah ada dipertahankan kecuali pengguna memilih "Tanpa File"
        // atau unggahan penggantinya berhasil.
        $keepsFile = $attachOption === 'with_file' && !empty($existing['file_path']);

        if ($action === 'update' && !$existing) {
            setFlash('error', 'Dokumen tidak ditemukan.');
        } elseif ($judul === '' || mb_strlen($judul) > 255) {
            setFlash('error', 'Nama dokumen wajib diisi (maksimal 255 karakter).');
        } elseif (!$hasUpload && !$keepsFile && $manualSize === null) {
            setFlash('error', 'Perkiraan ukuran tidak dikenali. Contoh: 1,5 MB atau 950 KB.');
        } else {
            $upload = null;
            if ($hasUpload) {
                $upload = handleDocumentUpload($_FILES['file_dokumen'], 'informasi-publik', 20);
                if (!$upload['success']) {
                    // Belum ada yang diubah: berkas lama tetap utuh
                    setFlash('error', $upload['error']);
                    header('Location: /admin/informasi_publik.php');
                    exit;
                }
            }

            if ($upload) {
                $filePath = $upload['path'];
                $fileNameOriginal = $upload['filename_original'];
                $fileType = $upload['file_type'];
                $fileSize = $upload['file_size'];
            } elseif ($keepsFile) {
                $filePath = $existing['file_path'];
                $fileNameOriginal = $existing['file_name_original'];
                // Format mengikuti berkas sebenarnya, bukan pilihan dropdown
                $fileType = strtolower(pathinfo($existing['file_path'], PATHINFO_EXTENSION)) ?: $existing['file_type'];
                $fileSize = (int)$existing['file_size'];
            } else {
                $filePath = null;
                $fileNameOriginal = null;
                $fileType = $fileTypeInput;
                $fileSize = $manualSize ?? 0;
                // Pembulatan "1.5 MB" pada formulir tidak menggeser ukuran yang tersimpan
                $oldSize = (int)($existing['file_size'] ?? 0);
                if (empty($existing['file_path']) && $oldSize > 0 && abs($fileSize - $oldSize) < $oldSize * 0.05) {
                    $fileSize = $oldSize;
                }
            }

            if ($action === 'create') {
                $stmt = $db->prepare("
                    INSERT INTO informasi_publik (
                        judul, kategori, deskripsi, file_path, file_name_original, file_type, file_size, tahun, tanggal_publish, status, updated_by
                    ) VALUES (?, 'dokumen_kedinasan', ?, ?, ?, ?, ?, ?, CURRENT_DATE(), ?, ?)
                ");
                $stmt->execute([
                    $judul, $deskripsi, $filePath, $fileNameOriginal, $fileType, $fileSize,
                    (int)date('Y'), $status, $currentUser['id']
                ]);
                $newId = (int)$db->lastInsertId();
                logAuditChange('informasi_publik', $newId, 'judul', null, $judul, 'create', $currentUser['id']);
                setFlash('success', 'Dokumen kedinasan "' . $judul . '" berhasil ditambahkan.');
            } else {
                $upStmt = $db->prepare("
                    UPDATE informasi_publik SET
                        judul = ?,
                        deskripsi = ?,
                        file_path = ?,
                        file_name_original = ?,
                        file_type = ?,
                        file_size = ?,
                        status = ?,
                        updated_by = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $upStmt->execute([
                    $judul, $deskripsi, $filePath, $fileNameOriginal, $fileType, $fileSize,
                    $status, $currentUser['id'], $id
                ]);

                // Berkas lama baru dihapus setelah database berhasil diperbarui
                if (!empty($existing['file_path']) && $existing['file_path'] !== $filePath) {
                    deleteUpload($existing['file_path']);
                    logAuditChange('informasi_publik', $id, 'file_path', $existing['file_path'], $filePath, 'update', $currentUser['id']);
                }

                logAuditChange('informasi_publik', $id, 'judul', $existing['judul'], $judul, 'update', $currentUser['id']);
                setFlash('success', 'Dokumen "' . $judul . '" berhasil diperbarui.');
            }
        }
    }
    header('Location: /admin/informasi_publik.php');
    exit;
}

// Filters
$search = trim($_GET['q'] ?? '');
$filterType = trim($_GET['type'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');
$filterHasFile = trim($_GET['has_file'] ?? '');

$where = ["1=1"];
$params = [];

if ($search !== '') {
    $where[] = "(ip.judul LIKE ? OR ip.deskripsi LIKE ? OR ip.file_name_original LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$typeGroups = ['pdf' => ['pdf'], 'doc' => ['doc', 'docx'], 'xls' => ['xls', 'xlsx']];
if (isset($typeGroups[$filterType])) {
    $where[] = "ip.file_type IN (" . implode(',', array_fill(0, count($typeGroups[$filterType]), '?')) . ")";
    array_push($params, ...$typeGroups[$filterType]);
}

if (in_array($filterStatus, ['draft', 'published'], true)) {
    $where[] = "ip.status = ?";
    $params[] = $filterStatus;
}

if ($filterHasFile === 'yes') {
    $where[] = "ip.file_path IS NOT NULL AND ip.file_path != ''";
} elseif ($filterHasFile === 'no') {
    $where[] = "(ip.file_path IS NULL OR ip.file_path = '')";
}

$whereSql = implode(' AND ', $where);

$query = "
    SELECT ip.*, u.nama as updated_by_name
    FROM informasi_publik ip
    LEFT JOIN users u ON ip.updated_by = u.id
    WHERE $whereSql
    ORDER BY ip.id ASC
";

$stmt = $db->prepare($query);
$stmt->execute($params);
$documents = $stmt->fetchAll();

// Summary stats
$totalDocs = (int)$db->query("SELECT COUNT(*) FROM informasi_publik")->fetchColumn();
$countPdf = (int)$db->query("SELECT COUNT(*) FROM informasi_publik WHERE file_type = 'pdf'")->fetchColumn();
$countOffice = (int)$db->query("SELECT COUNT(*) FROM informasi_publik WHERE file_type IN ('doc', 'docx', 'xls', 'xlsx')")->fetchColumn();
$countWithFile = (int)$db->query("SELECT COUNT(*) FROM informasi_publik WHERE file_path IS NOT NULL AND file_path != ''")->fetchColumn();

require_once __DIR__ . '/includes/header.php';
?>

<!-- Header -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
        <h1 class="text-xl font-semibold text-slate-800">Informasi Publik &amp; PPID</h1>
        <p class="text-xs text-slate-500 mt-0.5">Kelola daftar Dokumen &amp; Laporan Kedinasan yang ditampilkan pada halaman Informasi Publik situs.</p>
    </div>
    <div class="flex items-center gap-2">
        <button type="button" data-doc-create class="px-3 py-1.5 bg-[#0A1E42] hover:bg-[#061530] text-white rounded text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-colors cursor-pointer">
            <span class="material-symbols-outlined text-[16px]">add_circle</span>
            <span>Tambah Dokumen</span>
        </button>
    </div>
</div>

<!-- Quick Stats Row -->
<div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-5">
    <div class="bg-white border border-[#E4E7EC] rounded-lg p-3.5 shadow-xs flex items-center gap-3">
        <div class="w-9 h-9 rounded-lg bg-blue-50 text-blue-700 flex items-center justify-center shrink-0">
            <span class="material-symbols-outlined text-[20px]">folder</span>
        </div>
        <div>
            <span class="text-[11px] font-medium text-slate-500 block">Total Dokumen</span>
            <div class="text-base font-bold text-slate-800"><?= $totalDocs ?> <span class="text-[11px] font-normal text-slate-400">dokumen</span></div>
        </div>
    </div>
    <div class="bg-white border border-[#E4E7EC] rounded-lg p-3.5 shadow-xs flex items-center gap-3">
        <div class="w-9 h-9 rounded-lg bg-rose-50 text-rose-700 flex items-center justify-center shrink-0">
            <span class="material-symbols-outlined text-[20px]">picture_as_pdf</span>
        </div>
        <div>
            <span class="text-[11px] font-medium text-slate-500 block">Format PDF</span>
            <div class="text-base font-bold text-slate-800"><?= $countPdf ?> <span class="text-[11px] font-normal text-slate-400">berkas</span></div>
        </div>
    </div>
    <div class="bg-white border border-[#E4E7EC] rounded-lg p-3.5 shadow-xs flex items-center gap-3">
        <div class="w-9 h-9 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0">
            <span class="material-symbols-outlined text-[20px]">table_view</span>
        </div>
        <div>
            <span class="text-[11px] font-medium text-slate-500 block">Format Word / Excel</span>
            <div class="text-base font-bold text-slate-800"><?= $countOffice ?> <span class="text-[11px] font-normal text-slate-400">berkas</span></div>
        </div>
    </div>
    <div class="bg-white border border-[#E4E7EC] rounded-lg p-3.5 shadow-xs flex items-center gap-3">
        <div class="w-9 h-9 rounded-lg bg-amber-50 text-amber-700 flex items-center justify-center shrink-0">
            <span class="material-symbols-outlined text-[20px]">cloud_done</span>
        </div>
        <div>
            <span class="text-[11px] font-medium text-slate-500 block">File Fisik Terunggah</span>
            <div class="text-base font-bold text-slate-800"><?= $countWithFile ?> / <?= $totalDocs ?></div>
        </div>
    </div>
</div>

<!-- Filters Bar -->
<div class="bg-white border border-[#E4E7EC] rounded-lg p-3 mt-4 shadow-xs">
    <form method="GET" action="/admin/informasi_publik.php" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center">
        <!-- Search Box -->
        <div class="sm:col-span-5 relative">
            <span class="material-symbols-outlined absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]">search</span>
            <input type="text" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="Cari nama dokumen atau berkas..." class="w-full pl-8 pr-3 py-1.5 text-xs bg-slate-50 border border-[#E4E7EC] rounded focus:bg-white focus:outline-hidden focus:border-[#0A1E42] transition-colors">
        </div>

        <!-- Filter Format -->
        <div class="sm:col-span-3">
            <select name="type" class="w-full px-2.5 py-1.5 text-xs bg-slate-50 border border-[#E4E7EC] rounded focus:bg-white focus:outline-hidden focus:border-[#0A1E42]">
                <option value="">-- Semua Format Berkas --</option>
                <option value="pdf" <?= $filterType === 'pdf' ? 'selected' : '' ?>>PDF (.pdf)</option>
                <option value="doc" <?= $filterType === 'doc' ? 'selected' : '' ?>>Word (.doc / .docx)</option>
                <option value="xls" <?= $filterType === 'xls' ? 'selected' : '' ?>>Excel (.xls / .xlsx)</option>
            </select>
        </div>

        <!-- Filter File Status -->
        <div class="sm:col-span-3">
            <select name="has_file" class="w-full px-2.5 py-1.5 text-xs bg-slate-50 border border-[#E4E7EC] rounded focus:bg-white focus:outline-hidden focus:border-[#0A1E42]">
                <option value="">-- Status File Unggahan --</option>
                <option value="yes" <?= $filterHasFile === 'yes' ? 'selected' : '' ?>>Ada Berkas Terunggah</option>
                <option value="no" <?= $filterHasFile === 'no' ? 'selected' : '' ?>>Tanpa Berkas Fisik</option>
            </select>
        </div>

        <!-- Action Button -->
        <div class="sm:col-span-1 flex items-center gap-1">
            <button type="submit" class="w-full py-1.5 bg-slate-800 hover:bg-slate-900 text-white rounded text-xs font-semibold transition-colors flex items-center justify-center cursor-pointer" title="Terapkan Filter">
                <span class="material-symbols-outlined text-[16px]">filter_alt</span>
            </button>
            <?php if ($search !== '' || $filterType !== '' || $filterStatus !== '' || $filterHasFile !== ''): ?>
                <a href="/admin/informasi_publik.php" class="p-1.5 text-slate-500 hover:text-slate-800 hover:bg-slate-100 rounded transition-colors" title="Reset Filter">
                    <span class="material-symbols-outlined text-[16px]">restart_alt</span>
                </a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Table Card -->
<div class="bg-white border border-[#E4E7EC] rounded-lg shadow-xs overflow-hidden mt-4">
    <div class="px-4 py-3 bg-slate-50/70 border-b border-[#E4E7EC] flex items-center justify-between">
        <div class="flex items-center gap-2">
            <span class="material-symbols-outlined text-slate-500 text-[18px]">download</span>
            <h2 class="text-xs font-bold text-slate-700 uppercase tracking-wider">Dokumen &amp; Laporan Kedinasan</h2>
        </div>
        <span class="text-[11px] text-slate-400 font-mono"><?= count($documents) ?> data</span>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
            <thead>
                <tr class="bg-slate-50 border-b border-[#E4E7EC] text-slate-600 font-semibold">
                    <th class="px-4 py-3 w-12 text-center">Tipe</th>
                    <th class="px-4 py-3 min-w-[280px]">Nama Dokumen Kedinasan</th>
                    <th class="px-4 py-3">Format &amp; Ukuran</th>
                    <th class="px-4 py-3">File Fisik Server</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#E4E7EC] text-slate-700">
                <?php if (empty($documents)): ?>
                    <tr>
                        <td colspan="6" class="px-4 py-12 text-center text-slate-400">
                            <span class="material-symbols-outlined text-4xl block mb-2 text-slate-300">folder_off</span>
                            <p class="font-medium">Tidak ada data dokumen yang sesuai.</p>
                            <p class="text-[11px] mt-0.5">Klik "Tambah Dokumen" untuk menambahkan dokumen baru.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($documents as $doc): ?>
                        <?php
                            $hasFile = !empty($doc['file_path']);
                            $ext = strtolower($doc['file_type'] ?? 'pdf');
                            $iconColor = match($ext) {
                                'pdf' => 'text-rose-600 bg-rose-50 border-rose-200',
                                'doc', 'docx' => 'text-blue-600 bg-blue-50 border-blue-200',
                                'xls', 'xlsx' => 'text-emerald-600 bg-emerald-50 border-emerald-200',
                                default => 'text-slate-600 bg-slate-50 border-slate-200',
                            };
                            $iconName = match($ext) {
                                'pdf' => 'picture_as_pdf',
                                'doc', 'docx' => 'description',
                                'xls', 'xlsx' => 'table_view',
                                default => 'article',
                            };
                            $sizeLabel = formatDocSize((int)$doc['file_size']);
                        ?>
                        <tr class="hover:bg-slate-50/75 transition-colors">
                            <!-- Icon -->
                            <td class="px-4 py-3 text-center">
                                <div class="w-8 h-8 mx-auto rounded border <?= $iconColor ?> flex items-center justify-center font-bold text-[10px] tracking-tighter" title="Format: <?= strtoupper($ext) ?>">
                                    <span class="material-symbols-outlined text-[18px]"><?= $iconName ?></span>
                                </div>
                            </td>

                            <!-- Title & Description -->
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900 text-xs sm:text-[13px] leading-snug">
                                    <?= htmlspecialchars($doc['judul'], ENT_QUOTES, 'UTF-8') ?>
                                </div>
                                <?php if (!empty($doc['deskripsi'])): ?>
                                    <p class="text-[11px] text-slate-500 mt-0.5 line-clamp-1">
                                        <?= htmlspecialchars($doc['deskripsi'], ENT_QUOTES, 'UTF-8') ?>
                                    </p>
                                <?php endif; ?>
                            </td>

                            <!-- Format & Ukuran (Selaras dengan format frontend) -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-100 border border-slate-200 text-slate-700 font-mono text-[11px]">
                                    <span class="font-bold text-slate-800"><?= strtoupper($ext) ?></span>
                                    <span class="text-slate-400">|</span>
                                    <span><?= $sizeLabel ?></span>
                                </div>
                            </td>

                            <!-- File Fisik -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <?php if ($hasFile): ?>
                                    <div class="flex items-center gap-1 text-[11px] text-slate-600 font-mono">
                                        <span class="material-symbols-outlined text-emerald-600 text-[14px]">check_circle</span>
                                        <span class="truncate max-w-[180px]"><?= htmlspecialchars($doc['file_name_original'] ?: basename($doc['file_path']), ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1 text-[10px] text-slate-400">
                                        <span class="material-symbols-outlined text-[14px]">info</span>
                                        Tanpa file upload
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Status -->
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <?php if ($doc['status'] === 'published'): ?>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Published
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-300">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                        Draft
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Action Buttons -->
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-1">
                                    <?php if ($hasFile): ?>
                                        <a href="/api/unduh_dokumen.php?id=<?= $doc['id'] ?>" target="_blank" title="Unduh Berkas" class="p-1 rounded text-slate-500 hover:text-[#0A1E42] hover:bg-slate-100 transition-colors">
                                            <span class="material-symbols-outlined text-[16px]">download</span>
                                        </a>
                                    <?php endif; ?>

                                    <button type="button" data-doc="<?= htmlspecialchars((string)json_encode($doc), ENT_QUOTES, 'UTF-8') ?>" title="Edit Dokumen" class="p-1 rounded text-slate-500 hover:text-[#0A1E42] hover:bg-slate-100 transition-colors cursor-pointer">
                                        <span class="material-symbols-outlined text-[16px]">edit</span>
                                    </button>

                                    <form method="POST" action="/admin/informasi_publik.php" data-confirm-title="Hapus Dokumen" data-confirm-message="Yakin ingin menghapus dokumen <?= htmlspecialchars($doc['judul'], ENT_QUOTES, 'UTF-8') ?>? Tindakan ini tidak dapat dibatalkan." class="inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $doc['id'] ?>">
                                        <button type="submit" title="Hapus Dokumen" class="p-1 rounded text-slate-400 hover:text-[#B91C1C] hover:bg-rose-50 transition-colors cursor-pointer">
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

<!-- Modal Form (Tambah / Edit Dokumen Kedinasan) -->
<div id="docModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs hidden">
    <div class="bg-white rounded-xl shadow-xl border border-slate-200 w-full max-w-xl overflow-hidden animate-in fade-in zoom-in-95 duration-150 max-h-[92vh] flex flex-col">
        <!-- Modal Header -->
        <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-[#0A1E42] text-[20px]" id="modalHeaderIcon">post_add</span>
                <h3 class="font-semibold text-sm text-slate-800" id="modalTitle">Tambah Dokumen Kedinasan</h3>
            </div>
            <button type="button" data-doc-close class="text-slate-400 hover:text-slate-600 rounded p-1 hover:bg-slate-200/50 transition-colors cursor-pointer">
                <span class="material-symbols-outlined text-[18px]">close</span>
            </button>
        </div>

        <!-- Modal Form -->
        <form method="POST" action="/admin/informasi_publik.php" enctype="multipart/form-data" class="flex-1 overflow-y-auto p-5 space-y-4" id="docForm">
            <?= csrfField() ?>
            <input type="hidden" name="action" id="formAction" value="create">
            <input type="hidden" name="id" id="formId" value="">

            <!-- Nama Dokumen (Judul) -->
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Dokumen Kedinasan <span class="text-rose-500">*</span></label>
                <input type="text" name="judul" id="inputJudul" required placeholder="Contoh: Maklumat Pelayanan Bapas Kelas I Jakarta Timur/Utara" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:bg-white focus:outline-hidden focus:border-[#0A1E42] focus:ring-1 focus:ring-[#0A1E42]">
            </div>

            <!-- Tipe Format & Ukuran Tampilan -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Format Dokumen <span class="text-rose-500">*</span></label>
                    <select name="file_type" id="inputFileType" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:bg-white focus:outline-hidden focus:border-[#0A1E42]">
                        <option value="pdf">PDF (Dokumen PDF)</option>
                        <option value="doc">DOC (Microsoft Word)</option>
                        <option value="docx">DOCX (Microsoft Word)</option>
                        <option value="xls">XLS (Microsoft Excel)</option>
                        <option value="xlsx">XLSX (Microsoft Excel)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Perkiraan Ukuran <span class="text-slate-400 font-normal">(cth: 1.2 MB / 950 KB)</span></label>
                    <input type="text" name="manual_size" id="inputManualSize" placeholder="Otomatis saat upload file" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:bg-white focus:outline-hidden focus:border-[#0A1E42]">
                </div>
            </div>

            <!-- Ringkasan / Deskripsi -->
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Deskripsi Ringkas Dokumen <span class="text-slate-400 font-normal">(Opsional)</span></label>
                <textarea name="deskripsi" id="inputDeskripsi" rows="2" placeholder="Keterangan singkat mengenai isi dokumen..." class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:bg-white focus:outline-hidden focus:border-[#0A1E42] focus:ring-1 focus:ring-[#0A1E42]"></textarea>
            </div>

            <!-- Pengaturan Upload Berkas (Bisa Upload atau Tanpa File) -->
            <div class="border border-slate-200 rounded-xl p-3.5 bg-slate-50/50 space-y-3">
                <label class="block text-xs font-semibold text-slate-800">
                    Pengaturan Berkas Unduhan <span class="text-[11px] font-normal text-slate-500">(Pilih unggah berkas atau tanpa berkas)</span>
                </label>

                <!-- Radio Pilihan Berkas -->
                <div class="grid grid-cols-2 gap-2">
                    <label class="flex items-center gap-2 p-2.5 rounded-lg border border-slate-200 bg-white cursor-pointer hover:border-[#0A1E42] transition-colors has-[:checked]:border-[#0A1E42] has-[:checked]:bg-blue-50/30">
                        <input type="radio" name="attach_option" id="optWithFile" value="with_file" checked  class="text-[#0A1E42] focus:ring-[#0A1E42]">
                        <div class="min-w-0">
                            <span class="text-xs font-semibold text-slate-800 block">Unggah Berkas</span>
                            <span class="text-[10px] text-slate-400 block">File PDF/DOC/XLS</span>
                        </div>
                    </label>
                    <label class="flex items-center gap-2 p-2.5 rounded-lg border border-slate-200 bg-white cursor-pointer hover:border-[#0A1E42] transition-colors has-[:checked]:border-[#0A1E42] has-[:checked]:bg-blue-50/30">
                        <input type="radio" name="attach_option" id="optNoFile" value="no_file"  class="text-[#0A1E42] focus:ring-[#0A1E42]">
                        <div class="min-w-0">
                            <span class="text-xs font-semibold text-slate-800 block">Tanpa File Fisik</span>
                            <span class="text-[10px] text-slate-400 block">Hanya entri data</span>
                        </div>
                    </label>
                </div>

                <!-- File Upload Box -->
                <div id="fileUploadWrapper" class="space-y-2 pt-1">
                    <div id="currentFileNotice" class="hidden p-2.5 rounded-lg bg-white border border-slate-200 flex items-center justify-between text-xs">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="material-symbols-outlined text-blue-600 text-[18px]">attachment</span>
                            <div class="min-w-0">
                                <span class="text-[10px] text-slate-400 block">Berkas saat ini:</span>
                                <span class="font-semibold text-slate-800 truncate block text-xs" id="currentFileName">file.pdf</span>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <span class="text-[10px] px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono" id="currentFileSize">2.4 MB</span>
                            <button type="button" id="removeFileBtn"  class="text-[10px] text-rose-600 hover:text-rose-800 hover:underline font-semibold cursor-pointer">Hapus File</button>
                        </div>
                    </div>

                    <div class="border-2 border-dashed border-slate-300 hover:border-[#0A1E42] rounded-xl p-4 text-center cursor-pointer transition-colors bg-white hover:bg-slate-50 relative" id="dropZone">
                        <input type="file" name="file_dokumen" id="fileInput" accept=".pdf,.doc,.docx,.xls,.xlsx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="hidden">

                        <div id="uploadPrompt" class="space-y-1">
                            <span class="material-symbols-outlined text-3xl text-slate-400">cloud_upload</span>
                            <p class="text-xs font-medium text-slate-700">Pilih berkas dokumen atau seret ke sini</p>
                            <p class="text-[10px] text-slate-400">Format: PDF, DOC, DOCX, XLS, XLSX (Maksimal 20MB)</p>
                        </div>

                        <div id="uploadSuccess" class="hidden space-y-1">
                            <span class="material-symbols-outlined text-3xl text-emerald-600">check_circle</span>
                            <p class="text-xs font-semibold text-slate-800 truncate px-4" id="selectedFileName">filename.pdf</p>
                            <p class="text-[11px] text-slate-500 font-mono" id="selectedFileSize">0 KB</p>
                            <button type="button" id="changeFileBtn"  class="text-[10px] text-rose-600 hover:underline font-semibold mt-1 cursor-pointer">Ganti Berkas</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Status -->
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Status Publikasi</label>
                <div class="flex items-center gap-4">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="radio" name="status" id="statusPublished" value="published" checked class="text-[#0A1E42] focus:ring-[#0A1E42]">
                        <span class="text-xs font-medium text-slate-800">Published <span class="text-[10px] text-slate-400">(Tampil di web)</span></span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="radio" name="status" id="statusDraft" value="draft" class="text-[#0A1E42] focus:ring-[#0A1E42]">
                        <span class="text-xs font-medium text-slate-800">Draft <span class="text-[10px] text-slate-400">(Disembunyikan)</span></span>
                    </label>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="pt-3 border-t border-slate-200 flex items-center justify-end gap-2">
                <button type="button" data-doc-close class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-lg transition-colors cursor-pointer">
                    Batal
                </button>
                <button type="submit" class="px-4 py-2 text-xs font-semibold text-white bg-[#0A1E42] hover:bg-[#061530] rounded-lg shadow-xs transition-colors flex items-center gap-1.5 cursor-pointer" id="btnSubmitDoc">
                    <span class="material-symbols-outlined text-[16px]">save</span>
                    <span id="btnSubmitText">Simpan Dokumen</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
    let docHasFile = false;

    document.querySelectorAll('[data-doc-create]').forEach(btn => btn.addEventListener('click', () => openDocModal('create')));
    document.querySelectorAll('[data-doc]').forEach(btn => btn.addEventListener('click', () => openDocModal('edit', JSON.parse(btn.dataset.doc))));
    document.querySelectorAll('[data-doc-close]').forEach(btn => btn.addEventListener('click', () => closeDocModal()));
    ['optWithFile', 'optNoFile'].forEach(id => document.getElementById(id)?.addEventListener('change', () => toggleAttachOption()));
    document.getElementById('removeFileBtn')?.addEventListener('click', () => removeExistingFileAction());
    document.getElementById('dropZone')?.addEventListener('click', () => document.getElementById('fileInput').click());
    document.getElementById('fileInput')?.addEventListener('change', function () { handleFileSelect(this); });
    document.getElementById('changeFileBtn')?.addEventListener('click', event => { event.stopPropagation(); resetFileInput(); });

    function toggleAttachOption() {
        const isWithFile = document.getElementById('optWithFile').checked;
        const wrapper = document.getElementById('fileUploadWrapper');
        if (isWithFile && docHasFile) {
            document.getElementById('currentFileNotice').classList.remove('hidden');
        }
        if (wrapper) {
            if (isWithFile) {
                wrapper.classList.remove('hidden');
            } else {
                wrapper.classList.add('hidden');
                resetFileInput();
            }
        }
    }

    function removeExistingFileAction() {
        document.getElementById('currentFileNotice').classList.add('hidden');
        document.getElementById('optNoFile').checked = true;
        toggleAttachOption();
    }

    function openDocModal(mode, data = null) {
        const modal = document.getElementById('docModal');
        const form = document.getElementById('docForm');
        const title = document.getElementById('modalTitle');
        const headerIcon = document.getElementById('modalHeaderIcon');
        const formAction = document.getElementById('formAction');
        const formId = document.getElementById('formId');
        const currentFileNotice = document.getElementById('currentFileNotice');
        const btnSubmitText = document.getElementById('btnSubmitText');

        resetFileInput();
        docHasFile = !!(data && data.file_path);

        if (mode === 'create') {
            title.innerText = 'Tambah Dokumen Kedinasan';
            headerIcon.innerText = 'post_add';
            formAction.value = 'create';
            formId.value = '';
            btnSubmitText.innerText = 'Simpan Dokumen';
            currentFileNotice.classList.add('hidden');

            document.getElementById('inputJudul').value = '';
            document.getElementById('inputFileType').value = 'pdf';
            document.getElementById('inputManualSize').value = '';
            document.getElementById('inputDeskripsi').value = '';
            document.getElementById('statusPublished').checked = true;
            document.getElementById('optWithFile').checked = true;
            toggleAttachOption();
        } else if (mode === 'edit' && data) {
            title.innerText = 'Edit Dokumen Kedinasan';
            headerIcon.innerText = 'edit_document';
            formAction.value = 'update';
            formId.value = data.id;
            btnSubmitText.innerText = 'Simpan Perubahan';

            document.getElementById('inputJudul').value = data.judul || '';
            document.getElementById('inputFileType').value = (data.file_type || 'pdf').toLowerCase();
            document.getElementById('inputManualSize').value = formatBytesJs(data.file_size);
            document.getElementById('inputDeskripsi').value = data.deskripsi || '';

            if (data.status === 'draft') {
                document.getElementById('statusDraft').checked = true;
            } else {
                document.getElementById('statusPublished').checked = true;
            }

            if (data.file_path) {
                document.getElementById('optWithFile').checked = true;
                document.getElementById('currentFileName').innerText = data.file_name_original || data.file_path.split('/').pop();
                document.getElementById('currentFileSize').innerText = formatBytesJs(data.file_size);
                currentFileNotice.classList.remove('hidden');
            } else {
                document.getElementById('optNoFile').checked = true;
                currentFileNotice.classList.add('hidden');
            }

            toggleAttachOption();
        }

        modal.classList.remove('hidden');
    }

    function closeDocModal() {
        document.getElementById('docModal').classList.add('hidden');
    }

    function handleFileSelect(input) {
        if (input.files && input.files[0]) {
            const file = input.files[0];
            const maxBytes = 20 * 1024 * 1024;

            if (file.size > maxBytes) {
                alert('Ukuran berkas terlalu besar (' + formatBytesJs(file.size) + '). Maksimal ukuran adalah 20MB.');
                resetFileInput();
                return;
            }

            const validExts = ['pdf', 'doc', 'docx', 'xls', 'xlsx'];
            const fileExt = file.name.split('.').pop().toLowerCase();
            if (!validExts.includes(fileExt)) {
                alert('Format berkas .' + fileExt.toUpperCase() + ' tidak didukung. Harap pilih berkas PDF, DOC, DOCX, XLS, atau XLSX.');
                resetFileInput();
                return;
            }

            // Auto select format dropdown
            if (['pdf', 'doc', 'docx', 'xls', 'xlsx'].includes(fileExt)) {
                document.getElementById('inputFileType').value = fileExt;
            }

            document.getElementById('inputManualSize').value = formatBytesJs(file.size);
            document.getElementById('selectedFileName').innerText = file.name;
            document.getElementById('selectedFileSize').innerText = formatBytesJs(file.size);
            document.getElementById('uploadPrompt').classList.add('hidden');
            document.getElementById('uploadSuccess').classList.remove('hidden');
        }
    }

    function resetFileInput() {
        const fileInput = document.getElementById('fileInput');
        if (fileInput) fileInput.value = '';
        const uploadPrompt = document.getElementById('uploadPrompt');
        const uploadSuccess = document.getElementById('uploadSuccess');
        if (uploadPrompt) uploadPrompt.classList.remove('hidden');
        if (uploadSuccess) uploadSuccess.classList.add('hidden');
    }

    function formatBytesJs(bytes) {
        if (!bytes || bytes === 0) return '0 B';
        const k = 1024;
        const sizes = ['B', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
    }

    // Drag & Drop
    const dropZone = document.getElementById('dropZone');
    if (dropZone) {
        ['dragenter', 'dragover'].forEach(eventName => {
            dropZone.addEventListener(eventName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropZone.classList.add('border-[#0A1E42]', 'bg-blue-50/30');
            }, false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            dropZone.addEventListener(eventName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropZone.classList.remove('border-[#0A1E42]', 'bg-blue-50/30');
            }, false);
        });

        dropZone.addEventListener('drop', (e) => {
            const dt = e.dataTransfer;
            const files = dt.files;
            if (files && files.length > 0) {
                const fileInput = document.getElementById('fileInput');
                fileInput.files = files;
                handleFileSelect(fileInput);
            }
        });
    }
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
