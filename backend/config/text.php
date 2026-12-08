<?php
// config/text.php - Pembantu teks yang dipakai panel admin dan skrip.

function slugify(string $text): string {
    $text = preg_replace('~[^\pL\d]+~u', '-', $text) ?? '';
    $ascii = iconv('utf-8', 'us-ascii//TRANSLIT//IGNORE', $text);
    $text = $ascii === false ? $text : $ascii;
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = preg_replace('~-+~', '-', $text);
    $text = strtolower(trim(substr($text, 0, 180), '-'));
    return $text === '' ? 'berita' : $text;
}

/** Menambahkan akhiran -2, -3, ... sampai slug belum dipakai baris lain. */
function uniqueSlug(PDO $db, string $table, string $base, int $ignoreId = 0): string {
    if (!in_array($table, ['berita', 'layanan'], true)) {
        throw new InvalidArgumentException('Tabel slug tidak dikenal.');
    }
    $check = $db->prepare("SELECT id FROM `$table` WHERE slug = ? AND id != ?");
    $slug = $base;
    for ($i = 2; ; $i++) {
        $check->execute([$slug, $ignoreId]);
        if (!$check->fetch()) return $slug;
        $slug = $base . '-' . $i;
    }
}

function isValidDate(string $value): bool {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) return false;
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) && (int)$m[1] >= 1900;
}

/**
 * Markdown sederhana untuk artikel. Aturannya sama dengan
 * frontend/src/utils/markdown.js: diproses per baris, dan semua teks di-escape.
 */
function parseMarkdownBlocks(string $text): array {
    $blocks = [];
    $paragraph = [];
    $flush = function () use (&$blocks, &$paragraph): void {
        if ($paragraph) {
            $blocks[] = ['type' => 'p', 'text' => implode(' ', $paragraph)];
            $paragraph = [];
        }
    };
    $append = function (string $type, string $item) use (&$blocks): void {
        $last = count($blocks) - 1;
        if ($last >= 0 && $blocks[$last]['type'] === $type && !empty($blocks[$last]['open'])) {
            $blocks[$last]['items'][] = $item;
        } else {
            $blocks[] = ['type' => $type, 'items' => [$item], 'open' => true];
        }
    };

    foreach (explode("\n", normalizeNewlines($text)) as $line) {
        $line = trim($line);
        if ($line === '') {
            $flush();
            foreach ($blocks as &$b) unset($b['open']);
            unset($b);
            continue;
        }
        if (preg_match('/^(#{2,3})\s+(.*)$/u', $line, $m)) {
            $flush();
            $blocks[] = ['type' => strlen($m[1]) === 2 ? 'h2' : 'h3', 'text' => $m[2]];
        } elseif (preg_match('/^>\s*(.*)$/u', $line, $m)) {
            $flush();
            $append('quote', $m[1]);
        } elseif (preg_match('/^[-*\x{2022}]\s+(.*)$/u', $line, $m)) {
            $flush();
            $append('ul', $m[1]);
        } elseif (preg_match('/^\d{1,3}[.)]\s+(.*)$/u', $line, $m)) {
            $flush();
            $append('ol', $m[1]);
        } else {
            // Baris biasa mengakhiri daftar/kutipan sebelumnya
            $last = count($blocks) - 1;
            if ($last >= 0) unset($blocks[$last]['open']);
            $paragraph[] = $line;
        }
    }
    $flush();
    return $blocks;
}
