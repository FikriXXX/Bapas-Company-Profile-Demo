<?php
// admin/users.php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../config/recovery.php';
requireRole('super_admin');
require_once __DIR__ . '/../config/schema.php';

$pageTitle = 'Kelola Pengguna';
$breadcrumbs = ['Sistem & Tata Kelola', 'Kelola Pengguna'];
$db = getDB();
$currentUser = getCurrentUser();

$action = $_GET['action'] ?? 'list';
$editId = (int)($_GET['id'] ?? 0);
$editUser = null;
$editRole = null;
$builtinRoles = ['super_admin', 'admin_berita', 'admin_pejabat', 'admin_konten'];

try {
    ensureRoleSchema($db);
} catch (PDOException $e) {
    error_log('ensureRoleSchema: ' . $e->getMessage());
    setFlash('error', 'Fitur role belum siap. Jalankan php scripts/migrate.php dari folder backend.');
}

// Tambah / ubah role buatan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_role') {
    $id = (int)($_POST['id'] ?? 0);
    $nama = trim((string)($_POST['nama_role'] ?? ''));
    // Satu isian per menu: security.php membuang nilai POST berbentuk array
    $wewenang = array_values(array_filter(array_keys(MODUL_AKSES), fn($m) => isset($_POST["akses_$m"])));
    $old = null;
    foreach (customRoles() as $r) {
        if ((int)$r['id'] === $id) $old = $r;
    }
    $dipakai = array_map('mb_strtolower', array_merge(
        array_map('getRoleLabel', $builtinRoles),
        array_column(array_filter(customRoles(), fn($r) => (int)$r['id'] !== $id), 'nama')
    ));

    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF kedaluwarsa.');
    } elseif ($id > 0 && !$old) {
        setFlash('error', 'Role tidak ditemukan.');
    } elseif ($nama === '' || mb_strlen($nama) > 100) {
        setFlash('error', 'Nama role wajib diisi (maks. 100 karakter).');
    } elseif (in_array(mb_strtolower($nama), $dipakai, true)) {
        setFlash('error', 'Nama role sudah dipakai.');
    } elseif (!$wewenang) {
        setFlash('error', 'Pilih minimal satu wewenang.');
    } else {
        $akses = implode(',', $wewenang);
        if ($old) {
            $db->prepare("UPDATE roles SET nama = ?, wewenang = ? WHERE id = ?")->execute([$nama, $akses, $id]);
            logMultiFieldAudit('roles', $id, ['nama' => $old['nama'], 'wewenang' => implode(',', $old['wewenang'])], ['nama' => $nama, 'wewenang' => $akses], 'update', $currentUser['id']);
            setFlash('success', 'Role berhasil diperbarui.');
        } else {
            // Akhiran acak: kode role yang pernah dihapus tidak terpakai ulang
            $slug = substr(trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($nama)), '_'), 0, 30);
            $kode = 'role_' . $slug . '_' . bin2hex(random_bytes(4));
            $db->prepare("INSERT INTO roles (kode, nama, wewenang) VALUES (?, ?, ?)")->execute([$kode, $nama, $akses]);
            logMultiFieldAudit('roles', (int)$db->lastInsertId(), [], ['nama' => $nama, 'wewenang' => $akses], 'create', $currentUser['id']);
            setFlash('success', 'Role baru ditambahkan. Pilih role ini saat menambah atau mengedit pengguna.');
        }
        header('Location: /admin/users.php');
        exit;
    }

    // Gagal disimpan: tampilkan kembali formulir beserta isian
    $action = 'role';
    $editRole = ['id' => $id, 'nama' => $nama, 'wewenang' => $wewenang];
}

// Hapus role buatan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_role') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid.');
    } else {
        $stmt = $db->prepare("SELECT r.*, (SELECT COUNT(*) FROM users u WHERE u.role = r.kode) AS jumlah FROM roles r WHERE r.id = ?");
        $stmt->execute([(int)($_POST['id'] ?? 0)]);
        $role = $stmt->fetch();
        if (!$role) {
            setFlash('error', 'Role tidak ditemukan.');
        } elseif ($role['jumlah'] > 0) {
            setFlash('error', 'Role "' . $role['nama'] . '" masih dipakai ' . $role['jumlah'] . ' pengguna. Pindahkan mereka ke role lain dulu.');
        } else {
            $db->prepare("DELETE FROM roles WHERE id = ?")->execute([$role['id']]);
            logAuditChange('roles', (int)$role['id'], 'nama', $role['nama'], null, 'delete', $currentUser['id']);
            setFlash('success', 'Role "' . $role['nama'] . '" dihapus.');
        }
    }
    header('Location: /admin/users.php');
    exit;
}

// Handle Toggle Status (Aktif / Nonaktif)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_status') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid.');
    } else {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$currentUser['id']) {
            setFlash('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        } else {
            $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$id]);
            $user = $stmt->fetch();

            if ($user) {
                $newStatus = $user['status'] === 'aktif' ? 'nonaktif' : 'aktif';
                $db->prepare("UPDATE users SET status = ? WHERE id = ?")->execute([$newStatus, $id]);

                logAuditChange('users', $id, 'status', $user['status'], $newStatus, 'update', $currentUser['id']);
                setFlash('success', 'Status akun "' . $user['nama'] . '" diubah menjadi ' . $newStatus . '.');
            }
        }
    }
    header('Location: /admin/users.php');
    exit;
}

// Handle Reset Password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reset_password') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid.');
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $newPass = $_POST['new_password'] ?? '';

        if ($id === (int)$currentUser['id']) {
            setFlash('error', 'Ganti kata sandi Anda sendiri lewat menu Kata Sandi.');
        } elseif (($policyError = passwordPolicyError($newPass)) !== null) {
            setFlash('error', $policyError);
        } else {
            $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$id]);
            $user = $stmt->fetch();

            if ($user) {
                $hash = hashPassword($newPass);
                $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$hash, $id]);

                logAuditChange('users', $id, 'password_hash', 'lama', 'diganti', 'update', $currentUser['id']);
                setFlash('success', 'Kata sandi untuk "' . $user['nama'] . '" berhasil diperbarui.');
            }
        }
    }
    header('Location: /admin/users.php');
    exit;
}

// Handle Reset 2FA pengguna lain (mis. ponsel hilang)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reset_2fa') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF tidak valid.');
    } else {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$currentUser['id']) {
            setFlash('error', 'Kelola 2FA akun Anda sendiri lewat menu Autentikasi 2FA.');
        } else {
            $stmt = $db->prepare("UPDATE users SET totp_enabled = 0, totp_secret = NULL WHERE id = ? AND totp_enabled = 1");
            $stmt->execute([$id]);
            if ($stmt->rowCount() > 0) {
                deleteRecoveryCodes($db, $id);
                logAuditChange('users', $id, 'totp_enabled', '1', '0', 'update', $currentUser['id']);
                setFlash('success', '2FA pengguna dinonaktifkan. Minta pengguna mengaktifkannya kembali.');
            }
        }
    }
    header('Location: /admin/users.php');
    exit;
}

// Handle Create / Update User
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['create', 'update'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token CSRF kedaluwarsa.');
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $nama = trim($_POST['nama'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role = trim($_POST['role'] ?? 'admin_konten');
        $password = $_POST['password'] ?? '';

        if (!in_array($role, array_merge($builtinRoles, array_keys(customRoles())), true)) {
            setFlash('error', 'Peran yang dipilih tidak ditemukan.');
        } elseif (empty($nama) || empty($email)) {
            setFlash('error', 'Nama dan email pengguna wajib diisi.');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100 || mb_strlen($nama) > 100) {
            setFlash('error', 'Format email tidak valid atau nama/email terlalu panjang (maks. 100 karakter).');
        } elseif ($password !== '' && ($policyError = passwordPolicyError($password)) !== null) {
            setFlash('error', $policyError);
        } elseif ($password !== '' && $id > 0 && $id === (int)$currentUser['id']) {
            setFlash('error', 'Ganti kata sandi Anda sendiri lewat menu Kata Sandi.');
        } elseif ($id > 0 && $id === (int)$currentUser['id'] && $role !== 'super_admin') {
            setFlash('error', 'Anda tidak dapat menurunkan peran akun Anda sendiri.');
        } else {
            // Check email uniqueness
            $chk = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $chk->execute([$email, $id]);
            if ($chk->fetch()) {
                setFlash('error', 'Alamat email sudah terdaftar untuk pengguna lain.');
            } else {
                if ($id > 0) {
                    $oldStmt = $db->prepare("SELECT * FROM users WHERE id = ?");
                    $oldStmt->execute([$id]);
                    $oldData = $oldStmt->fetch();
                    if (!$oldData) {
                        setFlash('error', 'Pengguna tidak ditemukan.');
                        header('Location: /admin/users.php');
                        exit;
                    }

                    if (!empty($password)) {
                        $hash = hashPassword($password);
                        $stmt = $db->prepare("UPDATE users SET nama = ?, email = ?, role = ?, password_hash = ? WHERE id = ?");
                        $stmt->execute([$nama, $email, $role, $hash, $id]);
                        logAuditChange('users', $id, 'password_hash', 'lama', 'diganti', 'update', $currentUser['id']);
                    } else {
                        $stmt = $db->prepare("UPDATE users SET nama = ?, email = ?, role = ? WHERE id = ?");
                        $stmt->execute([$nama, $email, $role, $id]);
                    }

                    $newData = ['nama' => $nama, 'email' => $email, 'role' => $role];
                    logMultiFieldAudit('users', $id, $oldData, $newData, 'update', $currentUser['id']);
                    setFlash('success', 'Data pengguna berhasil diperbarui.');
                } else {
                    if (empty($password)) {
                        setFlash('error', 'Kata sandi wajib diisi untuk pengguna baru.');
                        $saveFailed = true;
                    } else {
                        $hash = hashPassword($password);
                        $stmt = $db->prepare("INSERT INTO users (nama, email, password_hash, role, status) VALUES (?, ?, ?, ?, 'aktif')");
                        $stmt->execute([$nama, $email, $hash, $role]);
                        $newId = (int)$db->lastInsertId();

                        logAuditChange('users', $newId, 'nama', null, $nama, 'create', $currentUser['id']);
                        setFlash('success', 'Pengguna baru berhasil ditambahkan.');
                    }
                }

                if (empty($saveFailed)) {
                    header('Location: /admin/users.php');
                    exit;
                }
            }
        }
    }

    // Gagal disimpan: tampilkan kembali formulir beserta isian pengguna
    $action = (int)($_POST['id'] ?? 0) > 0 ? 'edit' : 'create';
    $editId = 0;
    $editUser = [
        'id' => (int)($_POST['id'] ?? 0),
        'nama' => (string)($_POST['nama'] ?? ''),
        'email' => (string)($_POST['email'] ?? ''),
        'role' => (string)($_POST['role'] ?? ''),
    ];
}

// Fetch Edit
if ($action === 'edit' && $editId > 0) {
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$editId]);
    $editUser = $stmt->fetch();
    if (!$editUser) {
        setFlash('error', 'Pengguna tidak ditemukan.');
        header('Location: /admin/users.php');
        exit;
    }
}

// Fetch Edit Role
if ($action === 'role' && $editRole === null && $editId > 0) {
    foreach (customRoles() as $r) {
        if ((int)$r['id'] === $editId) $editRole = $r;
    }
    if (!$editRole) {
        setFlash('error', 'Role tidak ditemukan.');
        header('Location: /admin/users.php');
        exit;
    }
}
$jumlahPerRole = $db->query("SELECT role, COUNT(*) FROM users GROUP BY role")->fetchAll(PDO::FETCH_KEY_PAIR);

// Search & List
$search = trim($_GET['q'] ?? '');
$sql = "SELECT * FROM users WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (nama LIKE ? OR email LIKE ? OR role LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " ORDER BY role = 'super_admin' DESC, id ASC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$userList = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="space-y-4">
    <!-- Header Title & Action Toolbar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-800">Kelola Pengguna CMS</h1>
            <p class="text-xs text-slate-500 mt-0.5">Kelola akun administrator, pembagian wewenang peran, dan status akses.</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="/admin/users.php?action=role" class="px-3.5 py-2 bg-white border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 rounded-lg text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-colors">
                <span class="material-symbols-outlined text-[16px]">add_moderator</span>
                <span>Tambah Role</span>
            </a>
            <a href="/admin/users.php?action=create" class="px-3.5 py-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-colors">
                <span class="material-symbols-outlined text-[16px]">person_add</span>
                <span>Tambah Pengguna</span>
            </a>
        </div>
    </div>

    <!-- Create / Edit Form Card -->
    <?php if ($action === 'create' || $action === 'edit'): ?>
        <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs animate-fade-in mb-6 max-w-2xl">
            <div class="flex items-center justify-between pb-3 mb-4 border-b border-[#E4E7EC]">
                <h2 class="text-sm font-semibold text-slate-800 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#0A1E42]"><?= $action === 'edit' ? 'manage_accounts' : 'person_add' ?></span>
                    <span><?= $action === 'edit' ? 'Edit Akun Pengguna' : 'Tambah Pengguna Baru' ?></span>
                </h2>
                <a href="/admin/users.php" class="text-xs font-medium text-slate-400 hover:text-slate-600">Batal &amp; Tutup</a>
            </div>

            <form method="POST" action="/admin/users.php" class="space-y-4">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="<?= $action === 'edit' ? 'update' : 'create' ?>">
                <?php if ($action === 'edit'): ?>
                    <input type="hidden" name="id" value="<?= $editUser['id'] ?>">
                <?php endif; ?>

                <div>
                    <label for="nama" class="block text-xs font-medium text-slate-700 mb-2">Nama Lengkap Pengguna <span class="text-rose-500">*</span></label>
                    <input type="text" id="nama" name="nama" required
                        value="<?= htmlspecialchars($editUser['nama'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="Contoh: Rian Pratama, S.Tr.Pas"
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="email" class="block text-xs font-medium text-slate-700 mb-2">Alamat Email Login <span class="text-rose-500">*</span></label>
                        <input type="email" id="email" name="email" required
                            value="<?= htmlspecialchars($editUser['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="nama@bapas.go.id"
                            class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                    </div>

                    <div>
                        <label for="role" class="block text-xs font-medium text-slate-700 mb-2">Peran Wewenang (Role) <span class="text-rose-500">*</span></label>
                        <select id="role" name="role" required class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42]">
                            <option value="admin_konten" <?= ($editUser['role'] ?? '') === 'admin_konten' ? 'selected' : '' ?>>Admin Konten (Beranda, Profil, Layanan, Kontak)</option>
                            <option value="admin_berita" <?= ($editUser['role'] ?? '') === 'admin_berita' ? 'selected' : '' ?>>Admin Berita (Kelola Berita Saja)</option>
                            <option value="admin_pejabat" <?= ($editUser['role'] ?? '') === 'admin_pejabat' ? 'selected' : '' ?>>Admin Pejabat (Kelola Pejabat Saja)</option>
                            <option value="super_admin" <?= ($editUser['role'] ?? '') === 'super_admin' ? 'selected' : '' ?>>Super Admin (Akses Seluruh Modul & Audit)</option>
                            <?php foreach (customRoles() as $kode => $r): ?>
                                <option value="<?= htmlspecialchars($kode, ENT_QUOTES, 'UTF-8') ?>" <?= ($editUser['role'] ?? '') === $kode ? 'selected' : '' ?>><?= htmlspecialchars($r['nama'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <?php if ($action === 'edit' && (int)($editUser['id'] ?? 0) === (int)$currentUser['id']): ?>
                    <p class="text-xs text-slate-500">Untuk mengganti kata sandi Anda sendiri, buka <a href="/admin/akun.php" class="font-semibold text-[#0A1E42] underline">menu Kata Sandi</a>.</p>
                <?php else: ?>
                <div>
                    <label for="password" class="block text-xs font-medium text-slate-700 mb-2">
                        <?= $action === 'edit' ? 'Kata Sandi Baru (Kosongkan jika tidak ingin mengubah)' : 'Kata Sandi Akun *' ?>
                    </label>
                    <input type="password" id="password" name="password" <?= $action === 'create' ? 'required' : '' ?> minlength="10"
                        placeholder="••••••••"
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                </div>
                <?php endif; ?>

                <div class="pt-4 border-t border-[#E4E7EC] flex items-center justify-end gap-2.5">
                    <a href="/admin/users.php" class="px-4 py-2 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold">Batal</a>
                    <button type="submit" class="px-5 py-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold shadow-xs">
                        <?= $action === 'edit' ? 'Simpan Perubahan' : 'Tambah Pengguna' ?>
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- Create / Edit Role -->
    <?php if ($action === 'role'): ?>
        <?php $roleId = (int)($editRole['id'] ?? 0); ?>
        <div class="bg-white border border-[#E4E7EC] rounded-lg p-6 shadow-xs mb-6 max-w-2xl">
            <h2 class="text-sm font-semibold text-slate-800 pb-3 mb-4 border-b border-[#E4E7EC]"><?= $roleId ? 'Edit Role' : 'Tambah Role Baru' ?></h2>
            <form method="POST" action="/admin/users.php" class="space-y-4">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="save_role">
                <input type="hidden" name="id" value="<?= $roleId ?>">

                <div>
                    <label for="nama_role" class="block text-xs font-medium text-slate-700 mb-2">Nama Role <span class="text-rose-500">*</span></label>
                    <input type="text" id="nama_role" name="nama_role" required maxlength="100"
                        value="<?= htmlspecialchars($editRole['nama'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="Contoh: Staf Humas"
                        class="w-full px-3 py-2 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
                </div>

                <fieldset>
                    <legend class="text-xs font-medium text-slate-700 mb-2">Wewenang yang bisa diakses <span class="text-rose-500">*</span></legend>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <?php foreach (MODUL_AKSES as $modul => [$label]): ?>
                            <label class="flex items-center gap-2 p-2.5 border border-[#E4E7EC] rounded-lg cursor-pointer hover:bg-slate-50">
                                <input type="checkbox" name="akses_<?= $modul ?>" value="1" class="accent-[#0A1E42]" <?= in_array($modul, $editRole['wewenang'] ?? [], true) ? 'checked' : '' ?>>
                                <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <p class="text-xs text-slate-500 mt-2">Dashboard dan menu Akun Saya selalu bisa diakses. Pengaduan, Pesan Masuk, Kelola Pengguna, dan Riwayat Perubahan khusus Super Admin.</p>
                </fieldset>

                <div class="pt-4 border-t border-[#E4E7EC] flex items-center justify-end gap-2.5">
                    <a href="/admin/users.php" class="px-4 py-2 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold">Batal</a>
                    <button type="submit" class="px-5 py-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold shadow-xs">
                        <?= $roleId ? 'Simpan Perubahan' : 'Tambah Role' ?>
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- Search Toolbar -->
    <div class="bg-white border border-[#E4E7EC] rounded-lg p-3">
        <form method="GET" action="/admin/users.php" class="flex items-center gap-2 max-w-md">
            <div class="relative flex-1">
                <span class="material-symbols-outlined absolute left-2.5 top-2 text-slate-400 text-[16px]">search</span>
                <input type="text" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="Cari nama atau email pengguna..." class="w-full pl-8 pr-3 py-1.5 text-xs bg-white border border-[#E4E7EC] rounded-lg focus:ring-2 focus:ring-[#0A1E42] focus:border-[#0A1E42]">
            </div>
            <button type="submit" class="py-1.5 px-3 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold">
                Cari
            </button>
            <?php if (!empty($search)): ?>
                <a href="/admin/users.php" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg" title="Reset">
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
                        <th class="px-5 py-3">Nama Pengguna</th>
                        <th class="px-5 py-3">Email Akun</th>
                        <th class="px-5 py-3">Peran Wewenang</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3">Login Terakhir</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E4E7EC] text-slate-700 font-normal">
                    <?php if (empty($userList)): ?>
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center text-slate-400">
                                <span class="material-symbols-outlined text-3xl mb-1 text-slate-300 block">manage_accounts</span>
                                <p class="text-xs">Belum ada data pengguna yang terdaftar.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($userList as $u): ?>
                            <tr class="hover:bg-slate-50/50 transition-colors h-14">
                                <!-- Nama -->
                                <td class="px-5 py-2.5">
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-7 h-7 rounded bg-[#132C5B] text-white font-semibold flex items-center justify-center text-[11px] shrink-0">
                                            <?= strtoupper(substr($u['nama'], 0, 1)) ?>
                                        </div>
                                        <div>
                                            <span class="font-medium text-slate-800 block"><?= htmlspecialchars($u['nama'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php if ($u['id'] === $currentUser['id']): ?>
                                                <span class="text-[10px] text-[#B8901F] font-semibold">(Akun Anda)</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>

                                <!-- Email -->
                                <td class="px-5 py-2.5 font-mono text-[11px] text-slate-600">
                                    <?= htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8') ?>
                                </td>

                                <!-- Role -->
                                <td class="px-5 py-2.5 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                        <?= htmlspecialchars(getRoleLabel($u['role']), ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>

                                <!-- Status -->
                                <td class="px-5 py-2.5 whitespace-nowrap">
                                    <?php if ($u['status'] === 'aktif'): ?>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-[#15803D] bg-[#DCFCE7] border border-[#BBF7D0]">
                                            Aktif
                                        </span>
                                    <?php else: ?>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-[#B91C1C] bg-[#FEE2E2] border border-[#FECACA]">
                                            Nonaktif
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <!-- Last Login -->
                                <td class="px-5 py-2.5 text-slate-500 whitespace-nowrap">
                                    <?= !empty($u['last_login']) ? date('d M Y, H:i', strtotime($u['last_login'])) : 'Belum pernah login' ?>
                                </td>

                                <!-- Actions -->
                                <td class="px-5 py-2.5 text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-1">
                                        <a href="/admin/users.php?action=edit&id=<?= $u['id'] ?>" title="Edit Akun" class="p-1 rounded text-slate-500 hover:text-[#0A1E42] hover:bg-slate-100 transition-colors">
                                            <span class="material-symbols-outlined text-[16px]">edit</span>
                                        </a>

                                        <?php if ($u['id'] !== $currentUser['id'] && !empty($u['totp_enabled'])): ?>
                                            <form method="POST" action="/admin/users.php" data-confirm-title="Reset 2FA" data-confirm-message="Matikan 2FA untuk <?= htmlspecialchars($u['nama'], ENT_QUOTES, 'UTF-8') ?>? Lakukan hanya setelah memastikan permintaan benar dari pemilik akun." class="inline">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="reset_2fa">
                                                <input type="hidden" name="id" value="<?= $u['id'] ?>">
                                                <button type="submit" title="Reset 2FA" class="p-1 rounded text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors">
                                                    <span class="material-symbols-outlined text-[16px]">phonelink_erase</span>
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if ($u['id'] !== $currentUser['id']): ?>
                                            <form method="POST" action="/admin/users.php" data-confirm-title="Ubah Status Akun" data-confirm-message="Yakin ingin mengubah status akun <?= htmlspecialchars($u['nama'], ENT_QUOTES, 'UTF-8') ?> menjadi <?= $u['status'] === 'aktif' ? 'nonaktif' : 'aktif' ?>?" class="inline">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="toggle_status">
                                                <input type="hidden" name="id" value="<?= $u['id'] ?>">
                                                <button type="submit" title="<?= $u['status'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>" class="p-1 rounded text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors">
                                                    <span class="material-symbols-outlined text-[16px]"><?= $u['status'] === 'aktif' ? 'block' : 'check_circle' ?></span>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Custom Roles -->
    <?php if (customRoles()): ?>
        <div class="bg-white border border-[#E4E7EC] rounded-lg overflow-hidden">
            <h2 class="px-5 py-3 text-sm font-semibold text-slate-800 border-b border-[#E4E7EC]">Role Tambahan</h2>
            <ul class="divide-y divide-[#E4E7EC]">
                <?php foreach (customRoles() as $kode => $r): ?>
                    <?php $namaRole = htmlspecialchars($r['nama'], ENT_QUOTES, 'UTF-8'); ?>
                    <li class="px-5 py-3 flex items-center justify-between gap-4">
                        <div class="min-w-0">
                            <span class="font-medium text-slate-800"><?= $namaRole ?></span>
                            <span class="text-slate-500">&middot; <?= (int)($jumlahPerRole[$kode] ?? 0) ?> pengguna</span>
                            <p class="text-slate-500 mt-0.5"><?= htmlspecialchars(implode(', ', array_map(fn($m) => MODUL_AKSES[$m][0] ?? $m, $r['wewenang'])), ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                        <div class="flex items-center gap-1 shrink-0">
                            <a href="/admin/users.php?action=role&id=<?= (int)$r['id'] ?>" title="Edit Role" aria-label="Edit role <?= $namaRole ?>" class="p-1 rounded text-slate-500 hover:text-[#0A1E42] hover:bg-slate-100 transition-colors">
                                <span class="material-symbols-outlined text-[16px]">edit</span>
                            </a>
                            <form method="POST" action="/admin/users.php" data-confirm-title="Hapus Role" data-confirm-message="Hapus role <?= $namaRole ?>?" class="inline">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="delete_role">
                                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <button type="submit" title="Hapus Role" aria-label="Hapus role <?= $namaRole ?>" class="p-1 rounded text-slate-400 hover:text-[#B91C1C] hover:bg-slate-100 transition-colors">
                                    <span class="material-symbols-outlined text-[16px]">delete</span>
                                </button>
                            </form>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
