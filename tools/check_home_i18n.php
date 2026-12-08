<?php
/**
 * Homepage translation drift check.
 *
 *   php tools/check_home_i18n.php
 *
 * The marketing page is English and stays English: the French and Arabic packs
 * are phrase books keyed on the English text (see
 * application/language/{french,arabic}/marketing_home.php). Good trade for a
 * page edited like an article, one failure mode: copy changes silently stay
 * English.
 *
 * This renders the REAL page through CodeIgniter (so brand joins, content
 * arrays and entities are exactly what a visitor sees), then reports every
 * phrase missing from a pack and every key that no longer exists.
 * Exit code 1 when a pack is out of date, so CI can hold the line.
 */

define('ROOT', dirname(__DIR__));
define('BASEPATH', ROOT . '/system/'); // the packs guard on this

$packs = array(
    'french' => ROOT . '/application/language/french/marketing_home.php',
    'arabic' => ROOT . '/application/language/arabic/marketing_home.php',
);

// The English page, as rendered.
$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(ROOT . '/index.php') . ' home index';
$html    = shell_exec($command . ' 2>/dev/null');

if (!is_string($html) || strpos($html, '<html') === false) {
    fwrite(STDERR, "Could not render the homepage. Run: php index.php home index\n");
    exit(2);
}

$html = preg_replace('/<(script|style)[^>]*>.*?<\/\1>/is', ' ', $html);

$phrases = array();

function add_phrase(&$phrases, $text)
{
    $text = trim(preg_replace('/\s+/', ' ', html_entity_decode($text, ENT_QUOTES, 'UTF-8')));

    if ($text === '' || mb_strlen($text) < 4) {
        return;
    }

    // Numbers, currency-only cells, arrows and glyphs are not language.
    if (preg_match('/^[0-9₦✓◆→×.,:;%\/\s-]+$/u', $text)) {
        return;
    }

    // Meta values and money cells are not sentences.
    if (strpos($text, '=') !== false || preg_match('/^(index,|noindex|©\s*\d{4})/u', $text)) {
        return;
    }

    // A bare amount is not language; "₦52,200 on credit" is.
    if (preg_match('/^₦[\d,.\s]+$/u', $text)) {
        return;
    }

    // Words that are deliberately shown in their own language.
    if (in_array($text, array('English', 'Français', 'العربية', 'Salepoint', 'RC-10482', 'Mama Ngozi'), true)) {
        return;
    }

    $phrases[$text] = true;
}

// Visible text.
if (preg_match_all('/>([^<>]+)</s', $html, $m)) {
    foreach ($m[1] as $text) {
        add_phrase($phrases, $text);
    }
}

// Whole-sentence attributes (page title, description, share text).
if (preg_match_all('/\b(?:content|placeholder|title|aria-label)="([^"]{20,})"/i', $html, $m)) {
    foreach ($m[1] as $text) {
        if (strpos($text, ' ') !== false) {
            add_phrase($phrases, $text);
        }
    }
}

ksort($phrases);
$phrase_list = array_keys($phrases);

$failed = false;

foreach ($packs as $language => $file) {
    if (!is_file($file)) {
        echo "MISSING PACK: {$language}\n";
        $failed = true;
        continue;
    }

    $dict = include $file;
    $dict = is_array($dict) ? $dict : array();

    $missing = array();
    $stale   = array();

    foreach ($phrase_list as $phrase) {
        if (!isset($dict[$phrase])) {
            $missing[] = $phrase;
        }
    }

    foreach (array_keys($dict) as $key) {
        if (!isset($phrases[$key])) {
            $stale[] = $key;
        }
    }

    printf(
        "%s: %d phrases on the page, %d translated, %d missing, %d stale keys\n",
        strtoupper($language),
        count($phrase_list),
        count($phrase_list) - count($missing),
        count($missing),
        count($stale)
    );

    foreach ($missing as $phrase) {
        echo "  missing  {$phrase}\n";
        $failed = true;
    }

    foreach ($stale as $key) {
        echo "  stale    {$key}\n";
        $failed = true;
    }
}

exit($failed ? 1 : 0);
