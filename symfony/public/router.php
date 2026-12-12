<?php

/**
 * Router for PHP's built-in server (`php -S`, dev only — production uses nginx).
 *
 * The built-in server hands EVERY request to the router script when one is
 * given, which would answer /assets/js/api.js with the app's HTML. Returning
 * false for a real file lets the server stream it with the right content type,
 * and everything else falls through to the Symfony front controller.
 */

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($path !== '/' && is_file(__DIR__ . $path)) {
    return false;
}

/**
 * Media lives in the app root's `assets/` (client logos, the app mark, uploads),
 * not in `public/`. In production nginx serves that directory from the same web
 * root; under `php -S` we stream it read-only from SP_LEGACY_ROOT (the compose
 * mount), so the favicon and the tenant's logo are real files rather than a 404.
 *
 * Only `/assets/…` and the two root icons are eligible, and the resolved path
 * must stay inside the legacy assets tree.
 */
$legacy = getenv('SP_LEGACY_ROOT');
$root = ($legacy !== false && $legacy !== '') ? realpath($legacy) : false;

if ($root !== false && str_starts_with($path, '/assets/')) {
    $base = realpath($root . '/assets');
    $file = realpath($root . $path);

    if ($base !== false && $file !== false && is_file($file)
        && str_starts_with($file, $base . DIRECTORY_SEPARATOR)) {
        $types = [
            'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
            'ico' => 'image/x-icon', 'css' => 'text/css; charset=utf-8',
            'js' => 'application/javascript; charset=utf-8',
            'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf',
        ];

        header('Content-Type: ' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
        header('Content-Length: ' . (string) filesize($file));
        readfile($file);
        exit;
    }
}

if ($root !== false && ($path === '/favicon.ico' || $path === '/apple-touch-icon.png')) {
    $file = realpath($root . $path);

    if ($file !== false && is_file($file)) {
        header('Content-Type: image/x-icon');
        header('Content-Length: ' . (string) filesize($file));
        readfile($file);
        exit;
    }
}

/*
 * The runtime reads SCRIPT_FILENAME to require the front controller. Under a
 * router this points at the router itself, which re-enters this file; set it to
 * index.php so a missing path becomes a real 404 instead of a recursion error.
 */
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/index.php';

require __DIR__ . '/index.php';
