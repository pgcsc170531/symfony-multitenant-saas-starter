<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Mirror a JSON request body into `$_POST` before CodeIgniter's security layer
 * runs.
 *
 * Why: every migrated screen posts `application/json`, but CI3's CSRF check
 * reads `$_POST` only (it has no header support in this bundled version). With
 * CSRF switched on, a JSON POST would arrive "empty" and be refused. Parsing the
 * body here keeps the JSON transport AND the token check without teaching the
 * framework anything new.
 *
 * `api_input()` still reads the raw stream, so controllers are unchanged.
 *
 * Stage S10 (CSRF pass, 2026-12-08).
 */
function salepoint_json_body()
{
    if (strtoupper(isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET') !== 'POST') {
        return;
    }

    $content_type = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';

    if (stripos($content_type, 'application/json') === false) {
        return;
    }

    $raw = file_get_contents('php://input');

    if ($raw === false || $raw === '') {
        return;
    }

    $data = json_decode($raw, true);

    if (!is_array($data)) {
        return;
    }

    foreach ($data as $key => $value) {
        if (is_scalar($value) && !isset($_POST[$key])) {
            $_POST[$key] = $value;
        }
    }
}
