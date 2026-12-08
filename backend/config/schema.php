<?php
// config/schema.php
// Satu-satunya definisi skema database. Aman dijalankan berulang kali: hanya
// menambah tabel/kolom/indeks yang belum ada, tidak pernah menghapus data.

function contactTableSql(): string {
    return "CREATE TABLE IF NOT EXISTS pesan_kontak (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nama VARCHAR(150) NOT NULL,
        email VARCHAR(150) NOT NULL,
        telepon VARCHAR(50) NULL,
        subjek VARCHAR(150) NOT NULL,
        pesan TEXT NOT NULL,
        ip_address VARCHAR(45) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        ditindaklanjuti_at DATETIME NULL,
        ditindaklanjuti_oleh INT NULL,
        INDEX idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
}

/**
 * Apakah tabel sudah ada. Dipakai agar kode runtime TIDAK menjalankan DDL (CREATE/ALTER)
 * bila skema sudah siap: user aplikasi hanya punya SELECT, INSERT, UPDATE, DELETE.
 * Bila tabel belum ada dan user tidak berhak membuatnya, DDL gagal; jalankan
 * scripts/migrate.php dengan user migrasi.
 */
function tableExists(PDO $db, string $table): bool {
    $s = $db->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
    $s->execute([$table]);
    return $s->fetchColumn() !== false;
}

/** Hitungan batas kirim formulir pengaduan; lihat config/throttle.php. */
function ensureThrottleTable(PDO $db): void {
    if (tableExists($db, 'batas_kirim')) return;
    $db->exec("CREATE TABLE IF NOT EXISTS batas_kirim (
        kunci CHAR(64) NOT NULL PRIMARY KEY,
        jumlah INT NOT NULL DEFAULT 1,
        berakhir DATETIME NOT NULL,
        INDEX idx_berakhir (berakhir)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function columnInfo(PDO $db, string $table, string $column): ?array {
    foreach ($db->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (strcasecmp($row['Field'], $column) === 0) return $row;
    }
    return null;
}

/** Menambah kolom bila belum ada. Mengembalikan true bila kolom baru dibuat. */
function ensureColumn(PDO $db, string $table, string $column, string $definition): bool {
    if (columnInfo($db, $table, $column) !== null) return false;
    $db->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    return true;
}

function ensureIndex(PDO $db, string $table, string $index, string $columns): void {
    if (empty($db->query("SHOW INDEX FROM `$table` WHERE Key_name = '$index'")->fetchAll())) {
        $db->exec("ALTER TABLE `$table` ADD INDEX `$index` $columns");
    }
}

/**
 * Rahasia TOTP terenkripsi butuh kolom lebih lebar daripada skema lama.
 * Mengembalikan true bila kolom sekarang cukup lebar.
 */
function ensureTotpColumn(PDO $db): bool {
    $wideEnough = static function () use ($db): bool {
        $info = columnInfo($db, 'users', 'totp_secret');
        return $info !== null && preg_match('/^varchar\((\d+)\)/i', $info['Type'], $m) && (int)$m[1] >= 255;
    };
    if ($wideEnough()) return true;
    if (columnInfo($db, 'users', 'totp_secret') === null) return false;
    $db->exec("ALTER TABLE users MODIFY COLUMN totp_secret VARCHAR(255) NULL");
    return $wideEnough();
}

/** Dipakai formulir kontak dan panel admin; juga melengkapi tabel versi lama. */
/** Tabel kode pemulihan 2FA, dibuat bila belum ada (idempotent; migrate.php juga membuatnya). */
function ensureRecoveryCodesTable(PDO $db): void {
    static $done = false;
    if ($done) return;
    if (tableExists($db, 'totp_recovery_codes')) { $done = true; return; }
    $db->exec("CREATE TABLE IF NOT EXISTS totp_recovery_codes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        code_hash VARCHAR(255) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        used_at DATETIME NULL,
        INDEX idx_recovery_user (user_id, used_at),
        CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

/** Penghitung batas laju serba guna (config/ratelimit.php); dibuat bila belum ada. */
function ensureRateLimitTable(PDO $db): void {
    static $done = false;
    if ($done) return;
    if (!tableExists($db, 'rate_limit')) {
        $db->exec("CREATE TABLE IF NOT EXISTS rate_limit (
            bucket VARCHAR(32) NOT NULL,
            key_hash CHAR(64) NOT NULL,
            window_start INT UNSIGNED NOT NULL,
            hits INT UNSIGNED NOT NULL DEFAULT 1,
            PRIMARY KEY (bucket, key_hash, window_start),
            INDEX idx_rl_window (window_start)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    $done = true;
}

function ensureContactTable(PDO $db): void {
    if (!tableExists($db, 'pesan_kontak')) $db->exec(contactTableSql());
    ensureColumn($db, 'pesan_kontak', 'ditindaklanjuti_at', 'DATETIME NULL');
    ensureColumn($db, 'pesan_kontak', 'ditindaklanjuti_oleh', 'INT NULL');
}

/**
 * Role buatan Super Admin (menu Kelola Pengguna). users.role menyimpan kodenya,
 * sehingga kolom itu tidak boleh ENUM.
 */
function ensureRoleSchema(PDO $db): void {
    if (!tableExists($db, 'roles')) $db->exec("CREATE TABLE IF NOT EXISTS roles (
        id INT AUTO_INCREMENT PRIMARY KEY,
        kode VARCHAR(50) NOT NULL UNIQUE,
        nama VARCHAR(100) NOT NULL UNIQUE,
        wewenang VARCHAR(255) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $role = columnInfo($db, 'users', 'role');
    if ($role && stripos($role['Type'], 'enum') === 0) {
        $db->exec("ALTER TABLE users MODIFY COLUMN role VARCHAR(50) NOT NULL DEFAULT 'admin_konten'");
    }
}

function applySchema(PDO $db, ?callable $log = null): void {
    $log = $log ?? static function (string $m): void {};
    $suffix = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    $tables = [
        'users' => "id INT AUTO_INCREMENT PRIMARY KEY,
            nama VARCHAR(100) NOT NULL,
            email VARCHAR(100) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            totp_secret VARCHAR(255) NULL,
            totp_enabled TINYINT(1) NOT NULL DEFAULT 0,
            totp_last_slice BIGINT NULL,
            role VARCHAR(50) NOT NULL DEFAULT 'admin_konten',
            status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
            last_login DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
        'site_settings' => "id INT AUTO_INCREMENT PRIMARY KEY,
            alamat TEXT NOT NULL,
            telepon VARCHAR(100) NOT NULL,
            email VARCHAR(100) NOT NULL,
            jam_layanan VARCHAR(255) NOT NULL,
            google_maps_embed_url TEXT NULL,
            link_instagram VARCHAR(255) NULL,
            link_facebook VARCHAR(255) NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by INT NULL",
        'halaman_konten' => "id INT AUTO_INCREMENT PRIMARY KEY,
            halaman VARCHAR(50) NOT NULL,
            section_key VARCHAR(100) NOT NULL UNIQUE,
            judul_label VARCHAR(255) NOT NULL,
            konten LONGTEXT NOT NULL,
            gambar_path VARCHAR(255) NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by INT NULL",
        'layanan' => "id INT AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(255) NOT NULL,
            slug VARCHAR(255) NOT NULL UNIQUE,
            icon_name VARCHAR(100) NOT NULL DEFAULT 'design_services',
            deskripsi_singkat VARCHAR(255) NOT NULL,
            konten_detail LONGTEXT NOT NULL,
            is_featured TINYINT(1) NOT NULL DEFAULT 0,
            urutan INT NOT NULL DEFAULT 1,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by INT NULL",
        'pejabat' => "id INT AUTO_INCREMENT PRIMARY KEY,
            nama VARCHAR(150) NOT NULL,
            jabatan VARCHAR(150) NOT NULL,
            foto_path VARCHAR(255) NULL,
            urutan INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
        'berita' => "id INT AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(255) NOT NULL,
            slug VARCHAR(255) NOT NULL UNIQUE,
            kategori VARCHAR(50) NOT NULL,
            tanggal DATE NOT NULL,
            foto_path VARCHAR(255) NULL,
            excerpt TEXT NOT NULL,
            konten LONGTEXT NOT NULL,
            status ENUM('published','draft') NOT NULL DEFAULT 'published',
            views INT NOT NULL DEFAULT 0,
            author_pk VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by INT NULL",
        'informasi_publik' => "id INT AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(255) NOT NULL,
            kategori VARCHAR(50) NOT NULL DEFAULT 'dokumen_kedinasan',
            deskripsi TEXT NULL,
            file_path VARCHAR(255) NULL,
            file_name_original VARCHAR(255) NULL,
            file_type VARCHAR(10) NOT NULL DEFAULT 'pdf',
            file_size INT NOT NULL DEFAULT 0,
            tahun INT NULL,
            tanggal_publish DATE NULL,
            status ENUM('draft','published') NOT NULL DEFAULT 'published',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by INT NULL",
        'totp_recovery_codes' => "id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            code_hash VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            used_at DATETIME NULL,
            INDEX idx_recovery_user (user_id, used_at),
            CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE",
        'rate_limit' => "bucket VARCHAR(32) NOT NULL,
            key_hash CHAR(64) NOT NULL,
            window_start INT UNSIGNED NOT NULL,
            hits INT UNSIGNED NOT NULL DEFAULT 1,
            PRIMARY KEY (bucket, key_hash, window_start),
            INDEX idx_rl_window (window_start)",
        'audit_log' => "id INT AUTO_INCREMENT PRIMARY KEY,
            table_name VARCHAR(100) NOT NULL,
            record_id INT NOT NULL,
            field_name VARCHAR(100) NOT NULL,
            old_value LONGTEXT NULL,
            new_value LONGTEXT NULL,
            action_type ENUM('create','update','delete','rollback') NOT NULL DEFAULT 'update',
            changed_by INT NULL,
            changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP",
        'login_attempts' => "id INT AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(45) NOT NULL,
            email VARCHAR(100) NOT NULL,
            attempt_count INT NOT NULL DEFAULT 1,
            locked_until DATETIME NULL,
            last_attempt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
        'failed_logins' => "id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(100) NULL,
            ip_address VARCHAR(45) NOT NULL,
            user_agent VARCHAR(255) NULL,
            reason VARCHAR(100) NOT NULL,
            attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP",
        'pengaduan' => "id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_number VARCHAR(32) NOT NULL UNIQUE,
            nama_encrypted TEXT NULL,
            identitas_encrypted TEXT NULL,
            kontak_encrypted TEXT NULL,
            kategori VARCHAR(50) NOT NULL,
            deskripsi_encrypted LONGTEXT NOT NULL,
            is_anonymous TINYINT(1) NOT NULL DEFAULT 0,
            ip_hash VARCHAR(64) NULL,
            status ENUM('baru','diproses','selesai','ditolak') NOT NULL DEFAULT 'baru',
            tanggapan TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            retention_until DATETIME NOT NULL,
            is_archived TINYINT(1) NOT NULL DEFAULT 0,
            handled_by INT NULL,
            handled_at DATETIME NULL",
    ];

    foreach ($tables as $name => $columns) {
        $db->exec("CREATE TABLE IF NOT EXISTS `$name` ($columns) $suffix");
    }
    ensureContactTable($db);
    ensureThrottleTable($db);
    $log('Tabel diperiksa: ' . (count($tables) + 2));

    // Kolom yang belum ada pada instalasi lama
    $added = [
        ['users', 'totp_secret', 'VARCHAR(255) NULL'],
        ['users', 'totp_enabled', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ['users', 'totp_last_slice', 'BIGINT NULL'],
        ['users', 'last_login', 'DATETIME NULL'],
        ['users', 'updated_at', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'],
        ['halaman_konten', 'gambar_path', 'VARCHAR(255) NULL'],
        ['pejabat', 'updated_at', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'],
        ['layanan', 'updated_by', 'INT NULL'],
        ['berita', 'slug', 'VARCHAR(255) NULL'],
        ['berita', 'views', 'INT NOT NULL DEFAULT 0'],
        ['berita', 'author_pk', 'VARCHAR(255) NULL'],
        ['informasi_publik', 'updated_at', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'],
    ];
    foreach ($added as [$table, $column, $definition]) {
        if (ensureColumn($db, $table, $column, $definition)) {
            $log("Kolom ditambahkan: $table.$column");
        }
    }

    if (!ensureTotpColumn($db)) {
        $log('PERINGATAN: kolom users.totp_secret belum bisa diperlebar.');
    }

    // Hash sandi algoritma baru bisa lebih panjang dari 60 karakter; pastikan kolom cukup
    $ph = columnInfo($db, 'users', 'password_hash');
    if ($ph && preg_match('/^varchar\((\d+)\)/i', $ph['Type'], $m) && (int)$m[1] < 255) {
        $db->exec("ALTER TABLE users MODIFY COLUMN password_hash VARCHAR(255) NOT NULL");
        $log('Kolom users.password_hash diperlebar menjadi VARCHAR(255).');
    }

    ensureRoleSchema($db);

    // Skema lama membatasi kategori ke ENUM yang tidak memuat 'dokumen_kedinasan'
    $kategori = columnInfo($db, 'informasi_publik', 'kategori');
    if ($kategori && stripos($kategori['Type'], 'enum') === 0) {
        $db->exec("ALTER TABLE informasi_publik MODIFY COLUMN kategori VARCHAR(50) NOT NULL DEFAULT 'dokumen_kedinasan'");
        $log('Kolom informasi_publik.kategori diperlebar menjadi VARCHAR.');
    }
    if ($kategori) {
        $fixed = $db->exec("UPDATE informasi_publik SET kategori = 'dokumen_kedinasan', updated_at = updated_at WHERE kategori = ''");
        if ($fixed) $log("Kategori kosong diperbaiki: $fixed dokumen.");
    }

    // Isi slug yang kosong tanpa mengubah slug yang sudah ada
    $empty = $db->query("SELECT id FROM berita WHERE slug IS NULL OR slug = ''")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($empty as $id) {
        $db->prepare("UPDATE berita SET slug = ? WHERE id = ?")->execute(['berita-' . (int)$id, (int)$id]);
    }
    if ($empty) {
        $log('Slug berita kosong diisi: ' . count($empty));
    }
    ensureIndex($db, 'berita', 'idx_berita_public', '(status, kategori, tanggal, id)');
    ensureIndex($db, 'berita', 'idx_berita_tanggal', '(status, tanggal, id)');
    ensureIndex($db, 'audit_log', 'idx_audit_filter', '(table_name, action_type, changed_at)');
    ensureIndex($db, 'audit_log', 'idx_audit_changed', '(changed_at)');
    ensureIndex($db, 'halaman_konten', 'idx_konten_halaman', '(halaman)');
    ensureIndex($db, 'layanan', 'idx_layanan_urutan', '(urutan, id)');
    ensureIndex($db, 'informasi_publik', 'idx_info_status', '(status, id)');
    ensureIndex($db, 'login_attempts', 'idx_ip_email', '(ip_address, email)');
    ensureIndex($db, 'failed_logins', 'idx_email_time', '(email, attempted_at)');
    ensureIndex($db, 'failed_logins', 'idx_ip_time', '(ip_address, attempted_at)');
    ensureIndex($db, 'pengaduan', 'idx_retention', '(retention_until, is_archived)');
    $log('Indeks diperiksa.');
}
