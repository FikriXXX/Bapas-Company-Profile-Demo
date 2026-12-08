<?php
// backend/admin/includes/upload.php

function handleImageUpload(array $file, string $subfolder = 'berita', int $maxSizeMb = 5): array {
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['success' => false, 'error' => 'Parameter upload berkas tidak valid.'];
    }

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['success' => false, 'error' => 'Tidak ada berkas yang diunggah.', 'no_file' => true];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'Terjadi kesalahan sistem saat mengunggah berkas (Kode: ' . $file['error'] . ').'];
    }

    $maxBytes = $maxSizeMb * 1024 * 1024;
    if ($file['size'] > $maxBytes) {
        return ['success' => false, 'error' => "Ukuran berkas terlalu besar. Maksimal {$maxSizeMb}MB."];
    }

    // Verify MIME Type
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    if (!array_key_exists($mime, $allowedMimes)) {
        return ['success' => false, 'error' => 'Format berkas tidak didukung. Harap unggah gambar JPG, PNG, atau WebP.'];
    }

    $ext = $allowedMimes[$mime];

    // Must be a real, decodable image with sane dimensions (blocks polyglots
    // and "decompression bomb" images that exhaust memory when processed).
    $info = @getimagesize($file['tmp_name']);
    if ($info === false || $info[0] < 1 || $info[1] < 1) {
        return ['success' => false, 'error' => 'Berkas bukan gambar yang valid.'];
    }
    if ($info[0] > 8000 || $info[1] > 8000 || ($info[0] * $info[1]) > 40000000) {
        return ['success' => false, 'error' => 'Resolusi gambar terlalu besar (maks. 8000 piksel per sisi).'];
    }

    $randomName = bin2hex(random_bytes(16)) . '.' . $ext;

    $targetDir = dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $subfolder;
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    $targetFilePath = $targetDir . DIRECTORY_SEPARATOR . $randomName;

    if (!move_uploaded_file($file['tmp_name'], $targetFilePath)) {
        return ['success' => false, 'error' => 'Gagal memindahkan berkas ke folder penyimpanan server.'];
    }

    // Buang metadata (lokasi GPS pada foto!) dan data yang ditempel di ujung
    // berkas, dengan atau tanpa ekstensi GD.
    if (!sanitizeStoredImage($targetFilePath, $mime)) {
        @unlink($targetFilePath);
        return ['success' => false, 'error' => 'Gambar rusak atau tidak dapat diproses. Simpan ulang gambar lalu unggah kembali.'];
    }

    $relativeUrl = '/uploads/' . $subfolder . '/' . $randomName;

    return [
        'success' => true,
        'path' => $relativeUrl,
        'filename' => $randomName,
    ];
}

function handleDocumentUpload(array $file, string $subfolder = 'informasi-publik', int $maxSizeMb = 20): array {
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['success' => false, 'error' => 'Parameter upload dokumen tidak valid.'];
    }

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['success' => false, 'error' => 'Tidak ada dokumen yang dipilih.', 'no_file' => true];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'Terjadi kesalahan saat mengunggah dokumen (Kode: ' . $file['error'] . ').'];
    }

    // Check size (Max 20MB)
    $maxBytes = $maxSizeMb * 1024 * 1024;
    if ($file['size'] > $maxBytes) {
        return ['success' => false, 'error' => "Ukuran dokumen terlalu besar. Maksimal {$maxSizeMb}MB."];
    }

    // Verify MIME Type via finfo
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowedMimes = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-office',
        'application/CDFV2',
        'application/zip',
        'application/octet-stream',
    ];

    $origExt = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    $validExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx'];

    if (!in_array($origExt, $validExtensions, true)) {
        return ['success' => false, 'error' => 'Format dokumen tidak didukung. Harap unggah berkas .PDF, .DOC, .DOCX, .XLS, atau .XLSX.'];
    }

    if (!in_array($mime, $allowedMimes, true)) {
        return ['success' => false, 'error' => 'Tipe konten berkas tidak valid atau bukan dokumen resmi yang diizinkan.'];
    }

    // The file signature (magic bytes) must match the claimed extension, so an
    // arbitrary binary or HTML/script file cannot be smuggled in as ".pdf".
    $head = (string)file_get_contents($file['tmp_name'], false, null, 0, 8);
    $signatures = [
        'pdf'  => ["%PDF-"],
        'docx' => ["PK\x03\x04"],
        'xlsx' => ["PK\x03\x04"],
        'doc'  => ["\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"],
        'xls'  => ["\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"],
    ];
    $sigOk = false;
    foreach ($signatures[$origExt] as $sig) {
        if (strncmp($head, $sig, strlen($sig)) === 0) { $sigOk = true; break; }
    }
    if (!$sigOk) {
        return ['success' => false, 'error' => 'Isi berkas tidak sesuai dengan format .' . strtoupper($origExt) . '.'];
    }

    $contentError = officeContentError((string)file_get_contents($file['tmp_name']), $origExt);
    if ($contentError !== null) {
        return ['success' => false, 'error' => $contentError];
    }

    $ext = $origExt;
    $randomName = bin2hex(random_bytes(16)) . '.' . $ext;

    $targetDir = dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $subfolder;
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    $targetFilePath = $targetDir . DIRECTORY_SEPARATOR . $randomName;

    if (!move_uploaded_file($file['tmp_name'], $targetFilePath)) {
        return ['success' => false, 'error' => 'Gagal menyimpan dokumen ke folder penyimpanan server.'];
    }

    $relativeUrl = '/uploads/' . $subfolder . '/' . $randomName;
    $originalName = preg_replace('/[^\w\-\. ]+/u', '_', basename($file['name']));

    return [
        'success' => true,
        'path' => $relativeUrl,
        'filename_random' => $randomName,
        'filename_original' => $originalName,
        'file_type' => $ext,
        'file_size' => (int)$file['size'],
    ];
}

/**
 * Menolak berkas Office yang memuat makro, dan ZIP biasa yang diganti namanya.
 * Ini bukan pengganti antivirus.
 */
function officeContentError(string $data, string $ext): ?string {
    $macroMessage = 'Dokumen memuat makro sehingga ditolak. Simpan ulang tanpa makro (mis. sebagai .docx, .xlsx, atau PDF).';
    if ($ext === 'docx' || $ext === 'xlsx') {
        // Nama berkas di dalam ZIP tersimpan tanpa kompresi
        $folder = $ext === 'docx' ? 'word/' : 'xl/';
        if (strpos($data, '[Content_Types].xml') === false || strpos($data, $folder) === false) {
            return 'Isi berkas bukan dokumen .' . strtoupper($ext) . ' yang sah.';
        }
        if (stripos($data, 'vbaProject.bin') !== false) return $macroMessage;
    }
    if ($ext === 'doc' || $ext === 'xls') {
        // Penyimpanan VBA pada format lama, namanya ditulis dalam UTF-16LE
        if (stripos($data, implode("\0", str_split('_VBA_PROJECT'))) !== false) return $macroMessage;
    }
    return null;
}

function sanitizeStoredImage(string $path, string $mime): bool {
    $data = file_get_contents($path);
    if ($data === false) return false;
    $orientation = $mime === 'image/jpeg' ? jpegOrientation($data) : 1;

    // GIF animasi tidak diproses ulang: GD hanya menyimpan bingkai pertama.
    if ($mime === 'image/gif') {
        if (preg_match_all('#\x00\x21\xF9\x04.{4}\x00[\x2C\x21]#s', $data) <= 1) {
            reencodeImage($path, $mime, 1);
        }
        return true;
    }
    if (reencodeImage($path, $mime, $orientation)) return true;

    $clean = stripImageMetadata($data, $mime);
    return $clean !== null && file_put_contents($path, $clean, LOCK_EX) !== false;
}

/** Re-encode memakai GD bila tersedia. false = belum diproses. */
function reencodeImage(string $path, string $mime, int $orientation = 1): bool {
    if (!extension_loaded('gd')) return false;
    try {
        $img = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png'  => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            'image/gif'  => @imagecreatefromgif($path),
            default      => false,
        };
        if (!$img) return false;

        // Orientasi EXIF diterapkan ke piksel karena metadatanya akan hilang
        $angle = [3 => 180, 5 => -90, 6 => -90, 7 => 90, 8 => 90][$orientation] ?? 0;
        if ($angle !== 0) {
            $rotated = imagerotate($img, $angle, 0);
            if (!$rotated) return false;
            $img = $rotated;
        }
        if (in_array($orientation, [2, 5, 7], true)) imageflip($img, IMG_FLIP_HORIZONTAL);
        if ($orientation === 4) imageflip($img, IMG_FLIP_VERTICAL);

        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagealphablending($img, false);
            imagesavealpha($img, true);
        }
        $saved = match ($mime) {
            'image/jpeg' => imagejpeg($img, $path, 88),
            'image/png'  => imagepng($img, $path, 6),
            'image/webp' => imagewebp($img, $path, 88),
            'image/gif'  => imagegif($img, $path),
        };
        imagedestroy($img);
        return (bool)$saved;
    } catch (Throwable $e) {
        error_log('Image re-encode failed: ' . $e->getMessage());
        return false;
    }
}

/** Nilai tag Orientation (1-8) dari blok EXIF JPEG; 1 bila tidak ada. */
function jpegOrientation(string $data): int {
    $start = strpos($data, "Exif\0\0");
    if ($start === false || $start > 65536) return 1;
    $tiff = substr($data, $start + 6, 65536);
    $order = substr($tiff, 0, 2);
    if (strlen($tiff) < 8 || ($order !== 'II' && $order !== 'MM')) return 1;
    $u16 = $order === 'II' ? 'v' : 'n';
    $u32 = $order === 'II' ? 'V' : 'N';
    $ifd = unpack($u32, substr($tiff, 4, 4))[1];
    if ($ifd + 2 > strlen($tiff)) return 1;
    $count = unpack($u16, substr($tiff, $ifd, 2))[1];
    for ($i = 0; $i < $count; $i++) {
        $entry = substr($tiff, $ifd + 2 + $i * 12, 12);
        if (strlen($entry) < 12) break;
        if (unpack($u16, substr($entry, 0, 2))[1] === 0x0112) {
            $value = unpack($u16, substr($entry, 8, 2))[1];
            return ($value >= 1 && $value <= 8) ? $value : 1;
        }
    }
    return 1;
}

/** Membuang metadata tanpa GD. null = struktur berkas tidak dikenali. */
function stripImageMetadata(string $data, string $mime): ?string {
    return match ($mime) {
        'image/jpeg' => stripJpegMetadata($data),
        'image/png'  => stripPngMetadata($data),
        'image/webp' => stripWebpMetadata($data),
        default      => null,
    };
}

function stripJpegMetadata(string $data): ?string {
    $length = strlen($data);
    if (substr($data, 0, 2) !== "\xFF\xD8") return null;
    $orientation = jpegOrientation($data);
    $segments = [];
    $pos = 2;
    while ($pos + 1 < $length) {
        if ($data[$pos] !== "\xFF") return null;
        $marker = ord($data[$pos + 1]);
        if ($marker === 0xFF) { $pos++; continue; }            // byte pengisi
        if ($marker === 0xD9) {                                // akhir gambar
            if ($orientation > 1) {
                // Hanya tag Orientation yang dipertahankan agar foto tidak miring
                $exif = "Exif\0\0MM\0*" . pack('N', 8) . pack('n', 1)
                      . pack('nnNnn', 0x0112, 3, 1, $orientation, 0) . pack('N', 0);
                $at = (isset($segments[0]) && substr($segments[0], 0, 2) === "\xFF\xE0") ? 1 : 0;
                array_splice($segments, $at, 0, ["\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif]);
            }
            return "\xFF\xD8" . implode('', $segments) . "\xFF\xD9"; // sisa berkas dibuang
        }
        if ($pos + 4 > $length) return null;
        $size = unpack('n', substr($data, $pos + 2, 2))[1];
        if ($size < 2 || $pos + 2 + $size > $length) return null;
        $segment = substr($data, $pos, 2 + $size);
        $pos += 2 + $size;

        if ($marker === 0xDA) {                                // data gambar terkompresi
            $end = $pos;
            while (true) {
                $end = strpos($data, "\xFF", $end);
                if ($end === false || $end + 1 >= $length) return null;
                $next = ord($data[$end + 1]);
                if ($next === 0x00 || ($next >= 0xD0 && $next <= 0xD7)) { $end += 2; continue; }
                if ($next === 0xFF) { $end++; continue; }
                break;
            }
            $segments[] = $segment . substr($data, $pos, $end - $pos);
            $pos = $end;
            continue;
        }
        $isIcc = $marker === 0xE2 && substr($segment, 4, 12) === "ICC_PROFILE\0";
        $isMetadata = ($marker >= 0xE1 && $marker <= 0xEF && $marker !== 0xEE && !$isIcc) || $marker === 0xFE;
        if (!$isMetadata) $segments[] = $segment;
    }
    return null;
}

function stripPngMetadata(string $data): ?string {
    $signature = "\x89PNG\r\n\x1a\n";
    if (substr($data, 0, 8) !== $signature) return null;
    $out = $signature;
    $pos = 8;
    $length = strlen($data);
    while ($pos + 12 <= $length) {
        $size = unpack('N', substr($data, $pos, 4))[1];
        $type = substr($data, $pos + 4, 4);
        if ($pos + 12 + $size > $length) return null;
        if (!in_array($type, ['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME'], true)) {
            $out .= substr($data, $pos, 12 + $size);
        }
        $pos += 12 + $size;
        if ($type === 'IEND') return $out;
    }
    return null;
}

function stripWebpMetadata(string $data): ?string {
    if (strlen($data) < 12 || substr($data, 0, 4) !== 'RIFF' || substr($data, 8, 4) !== 'WEBP') return null;
    $end = min(strlen($data), 8 + unpack('V', substr($data, 4, 4))[1]);
    $body = '';
    $pos = 12;
    while ($pos + 8 <= $end) {
        $type = substr($data, $pos, 4);
        $size = unpack('V', substr($data, $pos + 4, 4))[1];
        $padded = $size + ($size & 1);
        if ($pos + 8 + $size > $end) return null;
        if ($type !== 'EXIF' && $type !== 'XMP ') {
            $chunk = substr($data, $pos, 8 + $padded);
            if ($type === 'VP8X' && $size >= 1) {
                $chunk[8] = chr(ord($chunk[8]) & ~0x0C); // matikan penanda EXIF & XMP
            }
            $body .= $chunk;
        }
        $pos += 8 + $padded;
    }
    return 'RIFF' . pack('V', strlen($body) + 4) . 'WEBP' . $body;
}

// Arsip gambar yang diganti. Berkas dipindahkan ke luar folder publik sehingga
// tidak bisa diakses lagi, tetapi tetap bisa dikembalikan lewat rollback.
function uploadAbsolutePath(?string $publicPath): ?string {
    if (!$publicPath || strpos($publicPath, '/uploads/') !== 0 || strpos($publicPath, '..') !== false) return null;
    return dirname(__DIR__, 2) . $publicPath;
}

function archivedUploadPath(string $publicPath): string {
    return dirname(__DIR__, 2) . '/storage/arsip/' . substr($publicPath, strlen('/uploads/'));
}

function archiveUpload(?string $publicPath): void {
    $source = uploadAbsolutePath($publicPath);
    if ($source === null || !is_file($source)) return;
    $target = archivedUploadPath($publicPath);
    if (!is_dir(dirname($target))) mkdir(dirname($target), 0750, true);
    if (!@rename($source, $target)) {
        error_log('Gagal mengarsipkan unggahan: ' . $publicPath);
    }
}

/** true bila berkas tersedia di folder publik (setelah dipulihkan bila perlu). */
function restoreUpload(string $publicPath): bool {
    $target = uploadAbsolutePath($publicPath);
    if ($target === null) return false;
    if (is_file($target)) return true;
    $source = archivedUploadPath($publicPath);
    if (!is_file($source)) return false;
    if (!is_dir(dirname($target))) mkdir(dirname($target), 0755, true);
    return @rename($source, $target);
}

function deleteUpload(?string $publicPath): void {
    $file = uploadAbsolutePath($publicPath);
    if ($file !== null && is_file($file)) @unlink($file);
}
