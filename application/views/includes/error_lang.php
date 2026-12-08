<?php
/**
 * KYA-HI POS — translated failure vocabulary for assets/js/kyahi.js.
 *
 * `assets/js/kyahi.js` owns the *logic* that turns a failed request into a
 * failure kind (unreachable, timeout, forbidden, session, server, …). The words
 * for those kinds live here, so the same failure is described identically on
 * every screen and in the business's own language.
 *
 * Include it from any head partial that loads kyahi.js:
 *   <?php require __DIR__ . '/error_lang.php'; ?>
 *
 * A key with no translation is simply left out; kyahi.js then falls back to its
 * English sentence rather than showing a blank toast.
 */
$error_lang_keys = array(
    'unreachable',
    'timeout',
    'offline',
    'forbidden',
    'session',
    'notfound',
    'conflict',
    'server',
    'invalid',
    'unknown',
);

$error_lang_map = array();

foreach ($error_lang_keys as $error_lang_key) {
    $error_lang_line = $this->lang->line('err_' . $error_lang_key);

    if ($error_lang_line === false || $error_lang_line === null || trim((string) $error_lang_line) === '') {
        continue;
    }

    $error_lang_map[$error_lang_key] = $error_lang_line;
}

unset($error_lang_keys, $error_lang_key, $error_lang_line);
?>
<script>
window.Kyahi = window.Kyahi || {};
window.Kyahi.T = <?php echo json_encode($error_lang_map, JSON_UNESCAPED_UNICODE); ?>;

/*
 * A device that held this page from its service-worker cache can still be running
 * an older assets/js/kyahi.js in the same session, which knows nothing about
 * Kyahi.netError. Every catch block now calls it, so a missing helper would turn
 * "the save failed" into "Kyahi.netError is not a function" — an error raised
 * while reporting an error. These fallbacks only exist until the new script
 * loads; the real implementations overwrite them.
 */
(function (K) {
    if (typeof K.msg !== 'function') {
        K.msg = function () {
            return 'The action did not complete. Try again; if it repeats, tell support the time it happened.';
        };
    }
    if (typeof K.netError !== 'function') {
        K.netError = function (err, opts) {
            var text = K.msg('unknown');
            if (opts && opts.prefix) { text = opts.prefix + ' ' + text; }
            if (!(opts && opts.silent) && typeof K.alert === 'function') { K.alert('error', text); }
            return text;
        };
    }
})(window.Kyahi);
</script>
<?php unset($error_lang_map); ?>
