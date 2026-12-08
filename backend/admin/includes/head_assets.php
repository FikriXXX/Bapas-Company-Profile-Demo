<?php
// admin/includes/head_assets.php
// Aset <head> panel admin: CSS hasil build (admin-css/, jalankan `npm run build:admin-css`)
// dan font lokal. Tanpa CDN dan tanpa <style>/<script> inline, sehingga CSP tidak
// memerlukan 'unsafe-inline' maupun domain eksternal.
// Pemakaian: $adminCss = 'preview'; sebelum require untuk halaman pratinjau berita.
$__adminCss = ($adminCss ?? 'admin') === 'preview' ? 'preview' : 'admin';
$__adminCssV = (int)@filemtime(__DIR__ . '/../assets/' . $__adminCss . '.css');
?>
    <link rel="preload" href="/admin/assets/fonts/material-symbols-outlined.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/admin/assets/fonts/public-sans-normal-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/admin/assets/<?= $__adminCss ?>.css?v=<?= $__adminCssV ?>">
