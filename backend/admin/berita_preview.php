<?php
// admin/berita_preview.php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../config/text.php';
requireAccess('berita');

$db = getDB();
$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    echo "ID Berita tidak valid.";
    exit;
}

$stmt = $db->prepare("SELECT b.*, u.nama as author_nama FROM berita b LEFT JOIN users u ON b.updated_by = u.id WHERE b.id = ?");
$stmt->execute([$id]);
$article = $stmt->fetch();

if (!$article) {
    echo "Berita tidak ditemukan.";
    exit;
}

// Fetch related articles
$stmtRel = $db->prepare("SELECT * FROM berita WHERE id != ? AND kategori = ? ORDER BY tanggal DESC LIMIT 3");
$stmtRel->execute([$id, $article['kategori']]);
$related = $stmtRel->fetchAll();

// Pratinjau memakai aturan yang sama dengan situs publik (config/text.php)
function renderMarkdownPHP($text) {
    $classes = [
        'h2' => 'text-2xl md:text-3xl font-bold text-[#0A1E42] mt-8 mb-4 leading-tight',
        'h3' => 'text-xl md:text-2xl font-bold text-[#0A1E42] mt-6 mb-3 leading-tight',
        'p' => 'text-base md:text-lg text-slate-800 leading-relaxed mb-5 text-justify',
        'quote' => 'p-5 my-6 bg-white border-l-4 border-[#B8901F] rounded-r-xl shadow-sm text-slate-700 italic font-medium leading-relaxed',
        'ul' => 'space-y-2.5 my-5 pl-5 list-disc text-slate-800 leading-relaxed',
        'ol' => 'space-y-2.5 my-5 pl-5 list-decimal text-slate-800 leading-relaxed',
    ];
    $inline = static function (string $line): string {
        $out = htmlspecialchars($line, ENT_QUOTES, 'UTF-8');
        $out = preg_replace('/\*\*(.*?)\*\*/', '<strong class="font-bold text-[#0A1E42]">$1</strong>', $out);
        return preg_replace('/\*([^\*]+)\*/', '<em class="italic text-slate-700">$1</em>', $out);
    };

    $html = '';
    foreach (parseMarkdownBlocks((string)$text) as $block) {
        $type = $block['type'];
        $class = $classes[$type];
        if ($type === 'ul' || $type === 'ol') {
            $items = implode('', array_map(static fn ($i) => '<li class="text-sm md:text-base">' . $inline($i) . '</li>', $block['items']));
            $html .= "<$type class=\"$class\">$items</$type>";
        } elseif ($type === 'quote') {
            $html .= "<blockquote class=\"$class\">" . $inline(implode(' ', $block['items'])) . '</blockquote>';
        } else {
            $content = $type === 'p' ? $inline($block['text']) : htmlspecialchars($block['text'], ENT_QUOTES, 'UTF-8');
            $html .= "<$type class=\"$class\">$content</$type>";
        }
    }
    return $html;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>[PRATINJAU DRAF] <?= htmlspecialchars($article['judul'], ENT_QUOTES, 'UTF-8') ?> — Bapas Jakarta Timur/Utara</title>
    <?php $adminCss = 'preview'; require __DIR__ . '/includes/head_assets.php'; ?>
    <script src="/admin/assets/admin-ui.js" defer></script>
</head>
<body class="bg-[#F8F6F1] font-sans text-[#22262E] antialiased">
    <!-- Admin Preview Banner -->
    <div class="bg-amber-500 text-[#0A1E42] px-4 py-2 text-xs font-bold flex items-center justify-between shadow-md sticky top-0 z-50">
        <div class="flex items-center gap-2">
            <span class="material-symbols-outlined text-base">visibility</span>
            <span>MODE PRATINJAU ARTIKEL (Status: <span class="uppercase tracking-wider font-extrabold underline"><?= $article['status'] ?></span>)</span>
        </div>
        <div class="flex items-center gap-3">
            <a href="/admin/berita_form.php?id=<?= $article['id'] ?>" class="bg-[#0A1E42] text-white px-3 py-1 rounded text-xs hover:bg-[#061530]">
                Kembali ke Editor
            </a>
            <button type="button" data-close-window  class="text-xs hover:underline">Tutup Tab</button>
        </div>
    </div>

    <!-- Breadcrumbs -->
    <div class="bg-white border-b border-[#E5E0D8] py-3.5 px-4 md:px-12 lg:px-16">
        <div class="max-w-4xl mx-auto flex items-center gap-2 text-xs text-slate-500 overflow-x-auto whitespace-nowrap">
            <span class="flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">home</span>
                <span>Beranda</span>
            </span>
            <span class="text-slate-300">/</span>
            <span>Berita</span>
            <span class="text-slate-300">/</span>
            <span class="text-[#B8901F] font-semibold"><?= htmlspecialchars($article['kategori'], ENT_QUOTES, 'UTF-8') ?></span>
            <span class="text-slate-300">/</span>
            <span class="text-slate-700 font-medium truncate max-w-xs"><?= htmlspecialchars($article['judul'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    </div>

    <!-- Main Container -->
    <main class="max-w-4xl mx-auto px-4 md:px-8 py-10 md:py-16">
        <!-- Category & Date Badge -->
        <div class="flex flex-wrap items-center gap-3 mb-5">
            <span class="bg-[#B8901F] text-[#0A1E42] font-bold text-xs uppercase tracking-wider px-3.5 py-1 rounded-[6px] shadow-sm">
                <?= htmlspecialchars($article['kategori'], ENT_QUOTES, 'UTF-8') ?>
            </span>
            <div class="flex items-center gap-1.5 text-xs text-slate-500 font-medium">
                <span class="material-symbols-outlined text-sm text-[#B8901F]">calendar_today</span>
                <span><?= date('d F Y', strtotime($article['tanggal'])) ?></span>
            </div>
            <?php if (!empty($article['author_pk'])): ?>
                <span class="text-slate-300">•</span>
                <div class="flex items-center gap-1.5 text-xs text-slate-600 font-medium">
                    <span class="material-symbols-outlined text-sm text-[#0A1E42]">edit_note</span>
                    <span>Ditulis oleh: <strong class="text-slate-800"><?= htmlspecialchars($article['author_pk'], ENT_QUOTES, 'UTF-8') ?></strong></span>
                </div>
            <?php endif; ?>
        </div>

        <!-- Headline -->
        <h1 class="text-2xl sm:text-3xl md:text-4xl lg:text-5xl font-bold text-[#0A1E42] leading-[1.2] tracking-tight mb-6 text-left">
            <?= htmlspecialchars($article['judul'], ENT_QUOTES, 'UTF-8') ?>
        </h1>

        <!-- Excerpt -->
        <?php if (!empty($article['excerpt'])): ?>
            <div class="p-5 md:p-6 bg-white border-l-4 border-[#B8901F] rounded-r-2xl shadow-sm mb-8">
                <p class="text-sm md:text-base text-slate-700 italic font-medium leading-relaxed">
                    <?= htmlspecialchars($article['excerpt'], ENT_QUOTES, 'UTF-8') ?>
                </p>
            </div>
        <?php endif; ?>

        <!-- Featured Photo -->
        <?php if (!empty($article['foto_path'])): ?>
            <div class="w-full aspect-[16/9] rounded-2xl overflow-hidden shadow-md mb-10 border border-[#E5E0D8] bg-slate-100">
                <img src="<?= htmlspecialchars($article['foto_path'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-full h-full object-cover">
            </div>
        <?php endif; ?>

        <!-- Body -->
        <div class="prose prose-slate max-w-none mb-12">
            <?= renderMarkdownPHP($article['konten']) ?>
        </div>

        <!-- Share bar simulation -->
        <div class="py-6 px-6 bg-white border border-[#E5E0D8] rounded-2xl shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-16">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-primary text-xl">share</span>
                <span class="text-xs font-bold text-slate-800 uppercase tracking-wider">Bagikan Informasi Ini:</span>
            </div>
            <div class="flex items-center gap-2.5 opacity-60 pointer-events-none">
                <button class="px-3.5 py-2 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-base">link</span>
                    <span>Salin Tautan</span>
                </button>
                <button class="px-3.5 py-2 rounded-lg bg-emerald-600 text-white text-xs font-bold flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-base">chat</span>
                    <span>WhatsApp</span>
                </button>
            </div>
        </div>
    </main>
</body>
</html>
