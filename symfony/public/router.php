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

/*
 * Everything the app serves as a file now lives under `public/` — the compiled
 * stylesheet, the scripts, the app mark, the tenant logos and the product
 * photos. The CI3-era block that streamed `assets/` and the two root icons out
 * of a legacy mount is gone with F8.2 (the CI3 tree was deleted; `ci3-last-tree`
 * is the rollback).
 */

/*
 * The runtime reads SCRIPT_FILENAME to require the front controller. Under a
 * router this points at the router itself, which re-enters this file; set it to
 * index.php so a missing path becomes a real 404 instead of a recursion error.
 */
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/index.php';

require __DIR__ . '/index.php';
