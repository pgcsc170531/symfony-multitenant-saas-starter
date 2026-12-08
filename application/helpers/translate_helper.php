<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * KYA-HI POS — translation tooling (developer / migration aid ONLY).
 * -----------------------------------------------------------------------
 * Runtime NEVER calls this helper. Requests always read the offline
 * dictionaries in application/language/{english,french,arabic}/message_lang.php.
 *
 * This helper is used while building the French / Arabic packs:
 *
 *   1. translate_missing_keys('english', 'french')
 *      -> returns the list of keys present in english but missing in french.
 *
 *   2. translate_fill_pack('english', 'french', $api)
 *      -> calls a free translation API for each missing key and writes the
 *         translated values into application/language/french/message_lang.php
 *         for a HUMAN to review afterwards.
 *
 * Run from a controller/CLI, e.g.:
 *   php index.php tools translate french
 * or call the functions from a temporary migration script.
 */

if (!function_exists('translate_lang_array')) {
    /**
     * Load a language pack's $lang array without polluting the CI lang object.
     *
     * @param string $langFolder english|french|arabic
     * @return array
     */
    function translate_lang_array($langFolder = 'english')
    {
        $path = APPPATH . 'language/' . $langFolder . '/message_lang.php';

        if (!is_file($path)) {
            return array();
        }

        $lang = array();
        include $path;

        return $lang;
    }
}

if (!function_exists('translate_missing_keys')) {
    /**
     * Keys that exist in the source pack but are missing from the target pack.
     *
     * @param string $source english
     * @param string $target french|arabic
     * @return array
     */
    function translate_missing_keys($source = 'english', $target = 'french')
    {
        $src = translate_lang_array($source);
        $dst = translate_lang_array($target);

        return array_values(array_diff(array_keys($src), array_keys($dst)));
    }
}

if (!function_exists('translate_via_api')) {
    /**
     * Translate one string using MyMemory (free). Falls back to LibreTranslate
     * style endpoint shape if needed. Returns the translated string or null.
     *
     * @param string $text
     * @param string $targetLang fr|ar
     * @return string|null
     */
    function translate_via_api($text, $targetLang = 'fr')
    {
        if (!function_exists('curl_init') || trim($text) === '') {
            return null;
        }

        $text = trim($text);
        $url  = 'https://api.mymemory.translated.net/get?q=' . rawurlencode($text)
              . '&langpair=en|' . rawurlencode($targetLang);

        $ch = curl_init();
        curl_setopt_array($ch, array(
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ));

        $response = curl_exec($ch);
        curl_close($ch);

        if ($response === false) {
            return null;
        }

        $json = json_decode($response, true);

        if (is_array($json)
            && isset($json['responseStatus']) && (int) $json['responseStatus'] === 200
            && isset($json['responseData']['translatedText'])) {
            return trim($json['responseData']['translatedText']);
        }

        return null;
    }
}

if (!function_exists('translate_fill_pack')) {
    /**
     * Pre-fill missing keys of a target pack via the translation API and
     * write them into the target message_lang.php (human reviews afterwards).
     *
     * @param string $source english
     * @param string $target french|arabic
     * @param int    $limit  max number of keys to process in one run (0 = all)
     * @return array summary
     */
    function translate_fill_pack($source = 'english', $target = 'french', $limit = 0)
    {
        $src      = translate_lang_array($source);
        $dst      = translate_lang_array($target);
        $missing  = translate_missing_keys($source, $target);
        $filled   = 0;
        $skipped  = 0;
        $errors   = array();

        if ($limit > 0) {
            $missing = array_slice($missing, 0, (int) $limit);
        }

        foreach ($missing as $key) {
            if (!array_key_exists($key, $src)) {
                continue;
            }

            $translated = translate_via_api($src[$key], $target === 'arabic' ? 'ar' : 'fr');

            if ($translated !== null && $translated !== '') {
                $dst[$key] = $translated;
                $filled++;
            } else {
                $skipped++;
                $errors[] = $key;
            }
        }

        if ($filled > 0) {
            translate_write_pack($target, $dst);
        }

        return array(
            'filled'  => $filled,
            'skipped' => $skipped,
            'errors'  => $errors,
        );
    }
}

if (!function_exists('translate_write_pack')) {
    /**
     * Write a language pack back to application/language/<lang>/message_lang.php.
     *
     * @param string $langFolder
     * @param array  $lang
     */
    function translate_write_pack($langFolder, array $lang)
    {
        $dir = APPPATH . 'language/' . $langFolder;

        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }

        $lines   = array('<?php');
        $lines[] = '';
        $lines[] = "    // $langFolder/message_lang.php — generated pack (review before release).";

        foreach ($lang as $key => $value) {
            $lines[] = "    \$lang['" . addslashes($key) . "'] = '" . addslashes($value) . "';";
        }

        $lines[] = '';

        file_put_contents($dir . '/message_lang.php', implode("\n", $lines) . "\n");
    }
}
