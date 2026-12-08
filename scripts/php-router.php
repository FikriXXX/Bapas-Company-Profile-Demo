<?php
// scripts/php-router.php
// Router for the PHP built-in dev server (`php -S`). The built-in server ignores
// .htaccess and resolves paths differently from any URL parser, so this router
// works as an ALLOWLIST: only the exact shapes below are served. Anything else
// (config/, backups/, logs/, storage/, dotfiles, "//x", "dir./file", "~1" short
// names, ...) is rejected before the server looks at the disk.

$forbid = static function (): bool {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Forbidden';
    return true;
};

// DNS rebinding: a website that points its own domain at 127.0.0.1 must not
// reach this server, so only local host names are accepted.
$host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
if (!in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) {
    return $forbid();
}

// Do not use parse_url(): "//x/y" and "///x" are read differently from the file
// that actually gets served.
$path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0]);

$name = '[A-Za-z0-9_-]+';                 // folder or script name: no dots
$file = '[A-Za-z0-9_-]+(?:[. ][A-Za-z0-9_-]+)*'; // never starts or ends with a dot
$allowed = [
    '#^/\z#',
    "#^/(?:api|admin)/$name\\.php\\z#",
    '#^/admin/?\z#',
    "#^/admin/assets/(?:fonts/)?$file\\.(?:js|css|png|jpg|webp|svg|woff2?)\\z#i",
    '#^/admin/includes/qrcode\.min\.js\z#',
    '#^/admin/logo\.(?:png|webp)\z#',
    '#^/(?:logo\.(?:png|webp)|robots\.txt|favicon\.ico)\z#',
    "#^/uploads/(?:$name/)*$file\\.(?:jpe?g|png|webp|gif|pdf|docx?|xlsx?)\\z#i",
];

foreach ($allowed as $pattern) {
    if (preg_match($pattern, $path)) {
        return false; // let the built-in server handle it
    }
}
return $forbid();
