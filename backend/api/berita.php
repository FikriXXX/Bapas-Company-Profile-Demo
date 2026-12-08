<?php
// api/berita.php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/http.php';
applyCors();
requireMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/access.php';

sendSecurityHeaders();

try {
    $db = getDB();

    // 1. Check for single article request by slug or id
    $slug = trim($_GET['slug'] ?? '');
    $id = (int)($_GET['id'] ?? 0);

    // Only authorized logged-in administrators can preview draft/unpublished articles
    // Resume an existing admin session only; never create one for public visitors.
    $isPreview = isset($_GET['preview']) && $_GET['preview'] === '1' && adminSessionCan($db, 'berita'); // sesi admin SAJA tidak cukup: harus berhak modul berita

    if (!empty($slug) || $id > 0) {
        $sql = "SELECT id, judul, slug, kategori, tanggal, foto_path, excerpt, konten, status, views, author_pk, created_at, updated_at FROM berita WHERE ";
        $params = [];

        if (!empty($slug)) {
            $sql .= "slug = ?";
            $params[] = $slug;
        } else {
            $sql .= "id = ?";
            $params[] = $id;
        }

        if (!$isPreview) {
            $sql .= " AND status = 'published'";
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $article = $stmt->fetch();

        if (!$article) {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'error' => 'Artikel berita tidak ditemukan atau belum dipublikasikan.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Increment views count on live public view
        if (!$isPreview) {
            $db->prepare("UPDATE berita SET views = views + 1 WHERE id = ?")->execute([$article['id']]);
            $article['views'] = (int)$article['views'] + 1;
        }

        // Fetch 3 related published articles from the same category
        $stmtRelated = $db->prepare("
            SELECT id, judul, slug, kategori, tanggal, foto_path, excerpt, views 
            FROM berita 
            WHERE status = 'published' AND id != ? AND kategori = ? 
            ORDER BY tanggal DESC, id DESC 
            LIMIT 3
        ");
        $stmtRelated->execute([$article['id'], $article['kategori']]);
        $related = $stmtRelated->fetchAll();

        // If fewer than 3 related articles found in category, backfill with newest articles from other categories
        if (count($related) < 3) {
            $needed = 3 - count($related);
            $excludeIds = array_merge([$article['id']], array_column($related, 'id'));
            $placeholders = implode(',', array_fill(0, count($excludeIds), '?'));

            $stmtBackfill = $db->prepare("
                SELECT id, judul, slug, kategori, tanggal, foto_path, excerpt, views 
                FROM berita 
                WHERE status = 'published' AND id NOT IN ($placeholders) 
                ORDER BY tanggal DESC, id DESC 
                LIMIT $needed
            ");
            $stmtBackfill->execute($excludeIds);
            $backfill = $stmtBackfill->fetchAll();
            $related = array_merge($related, $backfill);
        }

        echo json_encode([
            'success' => true,
            'data' => $article,
            'related' => $related
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 2. Listing articles (berhalaman: limit & offset)
    $kategori = trim($_GET['kategori'] ?? '');
    $limit = max(1, min(100, isset($_GET['limit']) ? (int)$_GET['limit'] : 50));
    $offset = max(0, (int)($_GET['offset'] ?? 0));

    $where = "status = 'published'";
    $params = [];

    if (!empty($kategori) && $kategori !== 'Semua') {
        $where .= " AND kategori = ?";
        $params[] = $kategori;
    }

    $countStmt = $db->prepare("SELECT COUNT(*) FROM berita WHERE $where");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $db->prepare("SELECT id, judul, slug, kategori, tanggal, foto_path, excerpt, status, views, author_pk, created_at, updated_at FROM berita WHERE $where ORDER BY tanggal DESC, id DESC LIMIT $limit OFFSET $offset");
    $stmt->execute($params);
    $berita = $stmt->fetchAll();

    echo json_encode([
        'success' => true,
        'data' => $berita,
        'total' => $total
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    error_log("API Berita Error: " . $e->getMessage());
    http_response_code(500);
    $errorMsg = (defined('APP_ENV') && APP_ENV === 'production') 
        ? 'Gagal memuat data berita. Silakan coba beberapa saat lagi.' 
        : 'Gagal memuat data berita: ' . $e->getMessage();
    echo json_encode([
        'success' => false,
        'error' => $errorMsg
    ], JSON_UNESCAPED_UNICODE);
}
