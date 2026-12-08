<?php
// admin/includes/header.php
require_once __DIR__ . '/auth.php';
requireLogin();

$currentUser = getCurrentUser();
$pageTitle = $pageTitle ?? 'Admin Page';
$breadcrumbs = $breadcrumbs ?? [$pageTitle];
?>
<!DOCTYPE html>
<html lang="id" class="h-full bg-[#F5F6F8]">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="icon" type="image/png" href="/logo.png" />

    <?php require __DIR__ . '/head_assets.php'; ?>
    <script src="/admin/assets/admin-ui.js" defer></script>
</head>
<body class="h-full flex flex-col antialiased text-slate-800 bg-[#F5F6F8] font-sans text-xs">
    <div class="flex h-full min-h-screen overflow-hidden">
        <!-- Sidebar -->
        <?php require_once __DIR__ . '/sidebar.php'; ?>

        <!-- Main Content Wrapper -->
        <div class="flex-1 flex flex-col min-w-0 overflow-y-auto bg-[#F5F6F8]">
            <!-- Top Bar -->
            <header class="bg-white border-b border-[#E4E7EC] sticky top-0 z-20 h-14 px-8 flex items-center justify-between shadow-xs">
                <!-- Breadcrumbs -->
                <div class="flex items-center gap-2 text-[13px]">
                    <button id="mobileMenuBtn" class="lg:hidden p-1.5 -ml-2 rounded-lg text-slate-500 hover:bg-slate-100">
                        <span class="material-symbols-outlined">menu</span>
                    </button>
                    <a href="/admin/index.php" class="text-slate-400 hover:text-slate-600 flex items-center">
                        <span class="material-symbols-outlined">home</span>
                    </a>
                    <?php foreach ($breadcrumbs as $index => $crumb): ?>
                        <span class="text-slate-300">/</span>
                        <?php if ($index === count($breadcrumbs) - 1): ?>
                            <span class="font-medium text-slate-800"><?= htmlspecialchars($crumb, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php else: ?>
                            <span class="text-slate-500"><?= htmlspecialchars($crumb, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>

                <!-- Right Action -->
                <div class="flex items-center gap-3">
                    <a href="/" target="_blank" class="h-8 text-[13px] font-medium text-slate-600 hover:text-[#0A1E42] flex items-center gap-2 px-3 rounded-lg border border-[#E4E7EC] hover:bg-slate-50 transition-colors">
                        <span>Lihat Situs Publik</span>
                        <span class="material-symbols-outlined">open_in_new</span>
                    </a>
                </div>
            </header>

            <!-- Main Page Content -->
            <main class="flex-1 p-8 max-w-7xl w-full mx-auto space-y-6">
                <?php renderFlash(); ?>
