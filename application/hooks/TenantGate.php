<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * post_controller_constructor hook — route + subscription gate (ONLINE edition).
 *
 * Two rules, one place:
 *
 *  1. The two tiers never share a route. On a console host only the Landlord
 *     controller answers; on a business host the Landlord controller is a 404.
 *     Without this, a direct URL could reach the other tier.
 *
 *  2. A suspended business is READ-ONLY, never hidden. It can log in, read its
 *     own records, report and print; every write is refused with HTTP 402 and,
 *     for AJAX, the standard JSON shape. Hiding their own data would be worse
 *     than the suspension.
 *
 * Order matters: registered after LanguageLoader, so a session exists.
 */
function salepoint_tenant_gate()
{
    if (!class_exists('TenantContext')) {
        require_once APPPATH . 'libraries/Tenancy/TenantContext.php';
    }

    $ci = &get_instance();
    $class = isset($ci->router->class) ? strtolower($ci->router->class) : '';
    $directory = isset($ci->router->directory) ? strtolower(trim($ci->router->directory, '/')) : '';

    // The console lives in application/controllers/landlord/ (see Appendix A of
    // MULTITENANT.md); its door is the root Console controller. Both forms
    // belong to the platform tier and to nothing else.
    $is_landlord_route = ($class === 'console' || $directory === 'landlord');

    if (TenantContext::isLandlord()) {
        if (!$is_landlord_route) {
            show_404();
        }
        return;
    }

    if ($is_landlord_route) {
        show_404();
    }

    $status = defined('SP_TENANT_STATUS') ? SP_TENANT_STATUS : '';

    // Demo/landlord (no status) and healthy tenants pass straight through.
    if ($status === '' || $status === 'active' || $status === 'provisioning') {
        return;
    }

    // Suspended: reading is allowed, writing is not. Login, language and help
    // stay open so the owner can see the notice and pay.
    $read_only_exceptions = array('auth', 'langswitch', 'help');
    if (in_array($class, $read_only_exceptions, true)) {
        return;
    }

    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
    if ($method === 'GET' || $method === 'HEAD' || $method === 'OPTIONS') {
        return;
    }

    salepoint_tenant_readonly();
}

/**
 * Refuse a write on a suspended account.
 */
function salepoint_tenant_readonly()
{
    $wants_json = (isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (isset($_SERVER['HTTP_ACCEPT'])
            && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

    if (!headers_sent()) {
        http_response_code(402);
        header('Cache-Control: no-store');
    }

    $message = 'This account is read-only. Your subscription has expired or is suspended; '
             . 'existing records can still be viewed and printed.';

    if ($wants_json) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode(array(
            'success'  => false,
            'message'  => $message,
            'data'     => null,
            'redirect' => null,
        ));
        exit;
    }

    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
    }

    $brand = defined('APP_BRAND') ? APP_BRAND : 'Salepoint';

    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>Read-only account &middot; ' . htmlspecialchars($brand, ENT_QUOTES, 'UTF-8') . '</title>'
       . '<style>'
       . 'html,body{height:100%;margin:0}'
       . 'body{display:flex;align-items:center;justify-content:center;background:#f8fafc;color:#0f172a;'
       . 'font:16px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}'
       . 'main{max-width:28rem;padding:2rem;text-align:center}'
       . 'h1{font-size:1.25rem;margin:0 0 .5rem;letter-spacing:-.02em}'
       . 'p{margin:0;color:#475569}'
       . '</style></head><body><main>'
       . '<h1>Read-only account</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
       . '</main></body></html>';

    exit;
}
