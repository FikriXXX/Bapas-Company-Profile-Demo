<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); } // CLI-only script
// scripts/setup_complete_db.php - Instalasi database dari nol (aman diulang).
//
// Pemakaian: php scripts/setup_complete_db.php [--with-sample-data]
// Koneksi dibaca dari .env (DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS).
// Kata sandi akun awal dibuat acak dan hanya ditampilkan sekali. Untuk
// menentukan sendiri, set variabel lingkungan ADMIN_INITIAL_PASSWORD (min. 10).

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/schema.php';

$withSample = in_array('--with-sample-data', $argv ?? [], true);
['host' => $host, 'port' => $port, 'name' => $dbName, 'user' => $user, 'pass' => $pass] = dbConfig('migrate');

try {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
        throw new RuntimeException('DB_NAME hanya boleh huruf, angka, dan garis bawah.');
    }
    $pdo = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
    if (!$pdo->query("SHOW DATABASES LIKE " . $pdo->quote($dbName))->fetch()) {
        $pdo->exec("CREATE DATABASE `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }
    $pdo->exec("USE `$dbName`");

    echo "Menyiapkan tabel di $dbName...\n";
    applySchema($pdo, static function (string $m): void { echo " - $m\n"; });

    $isEmpty = static fn (string $t): bool => (int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn() === 0;

    if ($isEmpty('users')) {
        $fixed = envValue('ADMIN_INITIAL_PASSWORD');
        if ($fixed !== '' && strlen($fixed) < 10) {
            throw new RuntimeException('ADMIN_INITIAL_PASSWORD minimal 10 karakter.');
        }
        $accounts = [
            ['Super Administrator', 'admin@bapas.go.id', 'super_admin'],
            ['Humas & Redaksi Berita', 'berita@bapas.go.id', 'admin_berita'],
            ['Kepegawaian & Tata Usaha', 'pejabat@bapas.go.id', 'admin_pejabat'],
            ['Admin Pengelola Konten', 'konten@bapas.go.id', 'admin_konten'],
        ];
        $stmtUser = $pdo->prepare("INSERT INTO users (nama, email, password_hash, role, status) VALUES (?, ?, ?, ?, 'aktif')");
        echo "\nAkun awal (catat sekarang, tidak ditampilkan lagi):\n";
        foreach ($accounts as [$nama, $email, $role]) {
            $password = $fixed !== '' ? $fixed : rtrim(strtr(base64_encode(random_bytes(15)), '+/', 'xy'), '=');
            $stmtUser->execute([$nama, $email, hashPassword($password), $role]);
            echo "  $email  ->  " . ($fixed !== '' ? '(ADMIN_INITIAL_PASSWORD)' : $password) . "\n";
        }
        echo "\n";
    }

    if ($isEmpty('site_settings')) {
        echo "Seeding site_settings...\n";
        $pdo->exec("
            INSERT INTO site_settings (alamat, telepon, email, jam_layanan, google_maps_embed_url, link_instagram, link_facebook, updated_by)
            VALUES (
                'Jalan Pembina I No. 2, Kelurahan Cipinang Muara, Kecamatan Jatinegara, Jakarta Timur',
                '(021) 4786-2244',
                'bapas.jaktimut@kemenkumham.go.id',
                'Senin – Jumat, 08.00 – 16.00 WIB',
                'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3966.3888506161476!2d106.88373037499026!3d-6.212340393775618!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x2e69f359556bb2eb%3A0x6b6c382103f6f1c4!2sBalai%20Pemasyarakatan%20Kelas%20I%20Jakarta%20Timur-Utara!5e0!3m2!1sid!2sid!4v1700000000000!5m2!1sid!2sid',
                'https://instagram.com/bapasjaktimut',
                'https://facebook.com/bapasjaktimut',
                1
            );
        ");
    }

    if ($isEmpty('halaman_konten')) {
        echo "Seeding halaman_konten...\n";
        $kontenSeed = [
            ['beranda', 'hero_headline', 'Hero Headline Utama Beranda', 'Pelayanan Reintegrasi Sosial yang Berkeadilan & Humanis'],
            ['beranda', 'hero_subheadline', 'Hero Subheadline Beranda', 'Balai Pemasyarakatan (Bapas) Kelas I Jakarta Timur/Utara berkomitmen memberikan pelayanan bimbingan, pengawasan, dan pendampingan klien pemasyarakatan secara humanis menuju reintegrasi sosial yang sukses.'],
            ['beranda', 'hero_cta_text', 'Teks Tombol CTA Hero Beranda', 'Jelajahi Layanan Kami'],
            ['beranda', 'cta_banner_judul', 'Judul Banner Ajakan Beranda', 'Butuh Informasi atau Konsultasi Pembimbingan?'],
            ['beranda', 'cta_banner_teks', 'Deskripsi Banner Ajakan Beranda', 'Petugas Pembimbing Kemasyarakatan (PK) kami siap melayani dan mendampingi proses integrasi klien dan keluarga secara transparan dan tanpa dipungut biaya apapun (100% Gratis).'],
            ['beranda', 'cta_banner_button_text', 'Teks Tombol Banner Ajakan Beranda', 'Hubungi Layanan Terpadu'],
            ['global', 'footer_deskripsi', 'Deskripsi Singkat Footer', 'Unit Pelaksana Teknis Pemasyarakatan di bawah Kementerian Imigrasi dan Pemasyarakatan Republik Indonesia (Kemenimipas) yang bertugas melaksanakan pembimbingan kemasyarakatan yang profesional, akuntabel, sinergi, transparan, dan inovatif.'],
            ['profil', 'profil_sejarah', 'Sejarah & Kedudukan Bapas', "Balai Pemasyarakatan (Bapas) Kelas I Jakarta Timur/Utara memiliki sejarah panjang dalam pengabdiannya pada sistem peradilan pidana di Indonesia. Berdiri sejak tahun 1980, institusi ini awalnya dibentuk untuk menjawab kebutuhan akan pembimbingan kemasyarakatan yang terstruktur di wilayah administratif Jakarta Timur dan Jakarta Utara.\n\nSeiring berjalannya waktu dan transformasi sistem hukum pidana di Indonesia—khususnya dengan diberlakukannya UU No. 22 Tahun 2022 tentang Pemasyarakatan serta UU No. 11 Tahun 2012 tentang Sistem Peradilan Pidana Anak—peran Bapas semakin strategis."],
            ['profil', 'profil_visi', 'Visi Institusi', 'Mewujudkan Balai Pemasyarakatan Kelas I Jakarta Timur/Utara yang Profesional, Akuntabel, Sinergi, Transparan, dan Inovatif (PASTI) dalam Memberikan Pelayanan Hukum dan Hak Asasi Manusia di Bidang Pembimbingan Kemasyarakatan.'],
            ['profil', 'profil_misi', 'Misi Institusi', "1. Menyelenggarakan Penelitian Kemasyarakatan (Litmas) yang berkualitas, objektif, dan tepat waktu.\n2. Melaksanakan Pendampingan, Pembimbingan, dan Pengawasan yang humanis dan berkelanjutan bagi klien pemasyarakatan.\n3. Meningkatkan sinergi dengan Aparat Penegak Hukum (APH) dan Kelompok Masyarakat Peduli Pemasyarakatan (Pokmas Lipas).\n4. Mengembangkan kapasitas Sumber Daya Manusia (SDM) dan pemanfaatan teknologi informasi dalam pelayanan publik."],
            ['profil', 'profil_tugas_fungsi', 'Tugas Pokok & Fungsi', 'Berdasarkan regulasi resmi pemasyarakatan, Bapas bertugas menyelenggarakan pembimbingan, pendampingan, pengawasan klien, serta pembuatan litmas peradilan dan integrasi sosial.'],
            ['profil', 'profil_wilayah_kerja', 'Wilayah Kerja Administratif', 'Wilayah kerja Bapas Kelas I Jakarta Timur/Utara mencakup seluruh wilayah administratif Kota Jakarta Timur dan Kota Jakarta Utara.']
        ];

        $stmtKonten = $pdo->prepare("INSERT INTO halaman_konten (halaman, section_key, judul_label, konten, updated_by) VALUES (?, ?, ?, ?, 1)");
        foreach ($kontenSeed as $k) {
            $stmtKonten->execute($k);
        }
    }

    if ($isEmpty('layanan')) {
        echo "Seeding layanan...\n";
        $layananSeed = [
            [
                'Penelitian Kemasyarakatan (Litmas)',
                'litmas',
                'description',
                'Penyusunan laporan analisis latar belakang klien untuk peradilan & integrasi.',
                "Penelitian Kemasyarakatan (Litmas) merupakan kegiatan pengumpulan, pengolahan, analisis, dan penyajian data yang dilakukan secara sistematis oleh Pembimbing Kemasyarakatan (PK) untuk mengetahui latar belakang kehidupan, kepribadian, dan tindak pidana yang dilakukan oleh klien pemasyarakatan.\n\nLitmas digunakan untuk peradilan anak (diversi/SPPA), program integrasi (PB, CB, CMB, Asimilasi), dan pembinaan WBP.",
                1,
                1
            ],
            [
                'Pembimbingan Klien',
                'pembimbingan',
                'diversity_3',
                'Program penguatan mental, keagamaan, dan keterampilan vokasional.',
                "Pembimbingan bertujuan untuk memberikan bekal mentalitas positif dan kemandirian ekonomi bagi klien pemasyarakatan agar tidak mengulangi tindak pidana dan dapat diterima kembali oleh masyarakat secara produktif.",
                0,
                2
            ],
            [
                'Pengawasan Klien',
                'pengawasan',
                'visibility',
                'Pemantauan kepatuhan wajib lapor dan pencegahan residivisme.',
                "Pengawasan dilakukan oleh Pembimbing Kemasyarakatan terhadap klien pemasyarakatan yang sedang menjalani masa integrasi sosial di luar Lapas/Rutan untuk memastikan kepatuhan terhadap syarat-syarat yang telah ditentukan.",
                0,
                3
            ],
            [
                'Pendampingan Hukum & ABH',
                'pendampingan',
                'handshake',
                'Perlindungan hak Anak Berhadapan dengan Hukum dalam seluruh proses.',
                "Pendampingan khusus diberikan kepada Anak yang Berhadapan dengan Hukum (ABH) sejak tingkat penyidikan di kepolisian, pra-ajudikasi, proses musyawarah Diversi, persidangan di Pengadilan Negeri, hingga tahap pasca-putusan hakim.",
                0,
                4
            ],
            [
                'Sidang Tim Pengamat Pemasyarakatan (TPP)',
                'sidang-tpp',
                'gavel',
                'Evaluasi kelayakan rekomendasi program pembimbingan & usulan integrasi.',
                "Sidang Tim Pengamat Pemasyarakatan (TPP) merupakan forum musyawarah resmi internal Bapas untuk mengevaluasi dan memutuskan rekomendasi hasil Litmas sebelum diserahkan kepada pihak pemohon.",
                0,
                5
            ]
        ];

        $stmtLayanan = $pdo->prepare("INSERT INTO layanan (judul, slug, icon_name, deskripsi_singkat, konten_detail, is_featured, urutan, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
        foreach ($layananSeed as $l) {
            $stmtLayanan->execute($l);
        }
    }

    // Pejabat dan berita contoh bersifat fiktif: hanya untuk pengembangan.
    if ($withSample) {
        if ($isEmpty('pejabat')) {
            echo "Seeding pejabat...\n";
            $pejabatSeed = [
                ['Dra. Sri Wahyuni, M.Si.', 'Kepala Balai Pemasyarakatan', null, 1],
                ['Bambang Setiawan, S.H., M.H.', 'Kepala Subbagian Tata Usaha', null, 2],
                ['Hendra Wijaya, S.Sos., M.Si.', 'Kepala Seksi Bimbingan Klien Dewasa', null, 3],
                ['Nurul Hidayati, S.Psi., M.A.', 'Kepala Seksi Bimbingan Klien Anak', null, 4]
            ];
            $stmtPejabat = $pdo->prepare("INSERT INTO pejabat (nama, jabatan, foto_path, urutan) VALUES (?, ?, ?, ?)");
            foreach ($pejabatSeed as $p) {
                $stmtPejabat->execute($p);
            }
        }
        if ($isEmpty('berita')) {
            echo "Seeding berita...\n";
            $beritaSeed = [
                [
                    'Bapas Gelar Bimbingan Konseling Kepribadian bagi Klien Dewasa & Anak',
                    'bapas-gelar-bimbingan-konseling-kepribadian-bagi-klien-dewasa-anak',
                    'Kegiatan',
                    '2026-08-28',
                    'https://images.unsplash.com/photo-1573496359142-b8d87734a5a2?q=80&w=1000&auto=format&fit=crop',
                    'Balai Pemasyarakatan Kelas I Jakarta Timur/Utara menyelenggarakan program pembimbingan kepribadian mental, keagamaan, dan wawasan kebangsaan secara intensif untuk memperkuat kesiapan reintegrasi sosial klien di tengah masyarakat.',
                    "Balai Pemasyarakatan Kelas I Jakarta Timur/Utara menyelenggarakan program pembimbingan kepribadian mental, keagamaan, dan wawasan kebangsaan secara intensif bagi puluhan klien pemasyarakatan.\n\n## Tujuan Program\nKegiatan ini dirancang untuk memberikan penguatan spiritual dan psikologis agar setiap klien memiliki ketahanan moral dalam menjalani masa integrasi di lingkungan sosial masyarakat.\n\n> \"Pembimbingan kemasyarakatan bukan sekadar rutinitas wajib lapor, melainkan jembatan empati dan transformasi diri menuju masa depan yang lebih bermartabat.\"\n\n## Materi Pembimbingan\n* Pembinaan kerohanian dan penguatan nilai moral.\n* Konseling psikologi keluarga dan adaptasi sosial.\n* Edukasi kesadaran hukum dan pencegahan residivisme.",
                    'published',
                    18,
                    'Rian Pratama, S.Tr.Pas'
                ],
                [
                    'Pelatihan Keterampilan Mandiri: Kerja Sama dengan Pokmas Lipas',
                    'pelatihan-keterampilan-mandiri-kerja-sama-dengan-pokmas-lipas',
                    'Kemandirian',
                    '2026-08-26',
                    'https://images.unsplash.com/photo-1581092918056-0c4c3acd3789?q=80&w=600&auto=format&fit=crop',
                    'Pembekalan keterampilan otomotif, pertukangan, dan kewirausahaan hasil kolaborasi dengan Kelompok Masyarakat Peduli Pemasyarakatan.',
                    "Bapas Kelas I Jakarta Timur/Utara bersama Pokmas Lipas mengadakan pelatihan kemandirian vokasional bagi klien pemasyarakatan guna meningkatkan daya saing kerja dan kemandirian ekonomi.",
                    'published',
                    12,
                    'Dedi Supriadi, S.H.'
                ],
                [
                    'Rapat Koordinasi Sinergi Aparat Penegak Hukum Triwulan III',
                    'rapat-koordinasi-sinergi-aparat-penegak-hukum-triwulan-iii',
                    'Sinergi',
                    '2026-08-24',
                    'https://images.unsplash.com/photo-1517245386807-bb43f82c33c4?q=80&w=600&auto=format&fit=crop',
                    'Pertemuan berkala bersama Kepolisian, Kejaksaan Negeri, Lapas, dan Rutan guna mempercepat administrasi dan pengawasan reintegrasi.',
                    "Rapat koordinasi lintas instansi penegak hukum berlangsung lancar membahas harmonisasi prosedur Litmas dan perlindungan hak asasi klien pemasyarakatan.",
                    'published',
                    9,
                    'Humas Bapas'
                ],
                [
                    'Sosialisasi Diversi & Perlindungan Hak Anak Berhadapan dengan Hukum',
                    'sosialisasi-diversi-perlindungan-hak-anak-berhadapan-dengan-hukum',
                    'Pengumuman',
                    '2026-08-20',
                    'https://images.unsplash.com/photo-1521791136064-7986c2920216?q=80&w=600&auto=format&fit=crop',
                    'Peningkatan koordinasi penanganan kasus anak melalui jalur diversi dengan mengedepankan pendekatan keadilan restoratif (restorative justice).',
                    "Sosialisasi pentingnya penerapan Undang-Undang Sistem Peradilan Pidana Anak (SPPA) untuk mengutamakan masa depan dan kepentingan terbaik bagi anak.",
                    'published',
                    15,
                    'Siti Rahma, S.Psi.'
                ],
                [
                    'Sidang TPP Evaluasi Kelayakan Program Integrasi Klien',
                    'sidang-tpp-evaluasi-kelayakan-program-integrasi-klien',
                    'Kebijakan',
                    '2026-08-17',
                    'https://images.unsplash.com/photo-1450133064473-71024230f91b?q=80&w=600&auto=format&fit=crop',
                    'Sidang Tim Pengamat Pemasyarakatan merekomendasikan kelayakan pengusulan Pembebasan Bersyarat (PB) dan Cuti Bersyarat (CB) bagi 45 klien.',
                    "Sidang TPP membahas secara komprehensif perkembangan pembimbingan dan catatan perilaku klien pemasyarakatan sebelum pengusulan reintegrasi disetujui.",
                    'published',
                    7,
                    'Sekretariat TPP'
                ],
                [
                    'Digitalisasi Sistem Layanan Litmas Terpadu (SILIMBAT)',
                    'digitalisasi-sistem-layanan-litmas-terpadu-silimbat',
                    'Pengumuman',
                    '2026-08-12',
                    'https://images.unsplash.com/photo-1460925895917-afdab827c52f?q=80&w=600&auto=format&fit=crop',
                    'Transformasi pelayanan publik berbasis digital untuk mempercepat pengerjaan dan pengiriman laporan Penelitian Kemasyarakatan.',
                    "Peluncuran modul SILIMBAT memudahkan pemohon dan instansi penegak hukum memantau progres pembuatan Litmas secara transparan dan akurat.",
                    'published',
                    22,
                    'Tim IT Bapas'
                ]
            ];

            $stmtBerita = $pdo->prepare("
                INSERT INTO berita (judul, slug, kategori, tanggal, foto_path, excerpt, konten, status, views, author_pk, updated_by, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW())
            ");
            foreach ($beritaSeed as $b) {
                $stmtBerita->execute($b);
            }
        }
    }

    echo "\n=== DATABASE SIAP ===\n";

} catch (Exception $e) {
    echo "Setup Error: " . $e->getMessage() . "\n";
    exit(1);
}
