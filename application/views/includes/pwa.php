<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Installable-app tags (the whole back office, not only the till).
 *
 * Included by every signed-in shell (tailwind_header), the login screen and the
 * store admin, so a shop can "add to home screen" from wherever they happen to
 * be and get the same app:
 *
 *   - manifest-app.json  : start_url /dashboard, shortcuts to the till, the
 *                          dashboard and Receive payment.
 *   - sw.js              : already app-wide safe. It caches the POS shell and
 *                          static assets, and passes every other request
 *                          straight through, so registering it here cannot make
 *                          a back-office page stale.
 *   - apple-* meta       : iOS ignores the manifest's display mode; these are
 *                          what make it open without browser chrome there.
 *
 * The POS screen keeps its own manifest (start_url /pos) in pos_tw_header.php —
 * a cashier installing from the till should land on the till, not the dashboard.
 */
?>
<link rel="manifest" href="<?=base_url()?>manifest-app.json">
<meta name="application-name" content="<?php echo APP_BRAND; ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="<?php echo APP_BRAND; ?>">
<meta name="theme-color" content="#0A0F1B">
<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('<?=base_url()?>sw.js')['catch'](function () {
                /* Registration is an enhancement; a failure must never break the page. */
            });
        });
    }
</script>
