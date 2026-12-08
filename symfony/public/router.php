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

require __DIR__ . '/index.php';
