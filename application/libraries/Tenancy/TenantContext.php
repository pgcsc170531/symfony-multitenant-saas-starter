<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * TenantContext — decides, once per request, which business this host belongs to
 * and publishes that decision as constants for the rest of the request.
 *
 * Runs from the `pre_system` hook (application/hooks/TenantBoot.php), i.e. before
 * Config, Router or Database exist. Everything downstream — most importantly
 * application/config/database.php — reads these constants.
 *
 * Constants published:
 *   SP_HOST            normalised host, no port
 *   SP_BASE_DOMAIN     e.g. "localhost" (dev) or "salepoint.ng" (production)
 *   SP_IS_LANDLORD     true on the platform console host only
 *   SP_IS_DEMO         true on the bare domain / CLI / IP (single-install mode)
 *   SP_TENANT_KEY      e.g. "acme" (empty on landlord/demo)
 *   SP_TENANT_DB       e.g. "sp_acme" (empty on landlord/demo)
 *   SP_TENANT_STATUS   active | suspended | provisioning (empty on landlord/demo)
 *
 * A tenant is resolved by database name, never by a column — see
 * kyahi_dev/docs/ONLINE_MULTITENANT_MIGRATION.md §4.
 */
class TenantContext
{
    public static function boot($server)
    {
        $host = self::host($server);

        $base = getenv('SP_BASE_DOMAIN');
        if ($base === false || $base === '') {
            $base = 'localhost';
        }
        $base = strtolower(trim($base, '.'));

        self::put('SP_HOST', $host);
        self::put('SP_BASE_DOMAIN', $base);

        // CLI: provisioning worker, migration runner, cron. No request host.
        if (PHP_SAPI === 'cli') {
            return self::markDemo();
        }

        $landlord = getenv('SP_LANDLORD_HOSTS');
        if ($landlord === false || $landlord === '') {
            $landlord = 'app.' . $base;
        }
        $landlord = array_filter(array_map('trim', explode(',', strtolower($landlord))));

        if (in_array($host, $landlord, true)) {
            return self::markLandlord();
        }

        // Bare domain keeps the original single-install behaviour. In production the
        // apex is added to SP_LANDLORD_HOSTS when it becomes the console entry point.
        if ($host === $base || $host === 'www.' . $base) {
            return self::markDemo();
        }

        // Direct IP access (health probe, LAN test). Development keeps working;
        // production refuses rather than guessing a tenant.
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (self::isProduction()) {
                return self::fail(404, 'No business is hosted at this address.');
            }
            return self::markDemo();
        }

        $tenant = TenantResolver::resolve($host, $base);

        if ($tenant === false) {
            // Fail closed: without the registry we cannot know whose data this is.
            return self::fail(503, 'Service unavailable.');
        }

        if ($tenant === null) {
            return self::fail(404, 'No business is hosted at this address.');
        }

        self::put('SP_IS_LANDLORD', false);
        self::put('SP_IS_DEMO', false);
        self::put('SP_TENANT_KEY', $tenant['tenant_key']);
        self::put('SP_TENANT_DB', $tenant['db_name']);
        self::put('SP_TENANT_STATUS', $tenant['status']);

        // Why the account is read-only, so the shell can say it instead of a
        // generic 402. Never used for authorisation - it is a message.
        self::put('SP_TENANT_REASON', isset($tenant['status_reason']) ? (string) $tenant['status_reason'] : '');
        self::put('SP_TENANT_TRIAL_ENDS', isset($tenant['trial_ends']) ? (string) $tenant['trial_ends'] : '');

        self::ensureTenantDirs($tenant['tenant_key']);
    }

    /* ------------------------------------------------------------------ */

    public static function host($server)
    {
        $host = isset($server['HTTP_HOST']) ? $server['HTTP_HOST'] : '';
        $host = strtolower($host);
        $host = preg_replace('/:\d+$/', '', $host);   // drop :8080
        return trim($host, '.');
    }

    public static function isProduction()
    {
        return getenv('SP_ENV') === 'production';
    }

    public static function isLandlord()
    {
        return defined('SP_IS_LANDLORD') && SP_IS_LANDLORD;
    }

    public static function isDemo()
    {
        return !defined('SP_IS_DEMO') || SP_IS_DEMO;
    }

    public static function key()
    {
        return defined('SP_TENANT_KEY') ? SP_TENANT_KEY : '';
    }

    public static function database()
    {
        return defined('SP_TENANT_DB') ? SP_TENANT_DB : '';
    }

    /* ------------------------------------------------------------------ */

    private static function markDemo()
    {
        self::put('SP_IS_LANDLORD', false);
        self::put('SP_IS_DEMO', true);
        self::put('SP_TENANT_KEY', '');
        self::put('SP_TENANT_DB', '');
        self::put('SP_TENANT_STATUS', '');
    }

    private static function markLandlord()
    {
        self::put('SP_IS_LANDLORD', true);
        self::put('SP_IS_DEMO', false);
        self::put('SP_TENANT_KEY', '');
        self::put('SP_TENANT_DB', '');
        self::put('SP_TENANT_STATUS', '');
    }

    private static function put($name, $value)
    {
        if (!defined($name)) {
            define($name, $value);
        }
    }

    /**
     * Per-tenant writable directories used by config.php (cache_path, log_path).
     * Created once; a failure is not fatal — the request still runs, the
     * directories are re-tried on the next request.
     */
    private static function ensureTenantDirs($key)
    {
        if (!preg_match('/^[a-z0-9-]+$/', $key)) {
            return;
        }

        $base = defined('APPPATH') ? APPPATH : '';

        foreach (array('cache', 'logs') as $kind) {
            $dir = $base . $kind . DIRECTORY_SEPARATOR . 't_' . $key;

            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
        }
    }

    /**
     * Neutral answer. It deliberately says nothing about which host was asked for
     * or which tenants exist (PaySync MULTI-TENANCY.md §19).
     */
    private static function fail($status, $message)
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: text/html; charset=UTF-8');
            header('Cache-Control: no-store');
        }

        $brand = defined('APP_BRAND') ? APP_BRAND : 'Salepoint';
        $title = $status === 404 ? 'Not found' : 'Unavailable';

        echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
           . '<meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<title>' . $title . ' &middot; ' . htmlspecialchars($brand, ENT_QUOTES, 'UTF-8') . '</title>'
           . '<style>'
           . 'html,body{height:100%;margin:0}'
           . 'body{display:flex;align-items:center;justify-content:center;background:#f8fafc;'
           . 'color:#0f172a;font:16px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}'
           . 'main{max-width:26rem;padding:2rem;text-align:center}'
           . '.mark{width:2.5rem;height:2.5rem;border-radius:.75rem;background:#0f766e;color:#fff;'
           . 'display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:1.25rem}'
           . 'h1{font-size:1.125rem;margin:1rem 0 .25rem}'
           . 'p{margin:0;color:#475569;font-size:.9375rem}'
           . 'span{display:block;margin-top:2rem;color:#94a3b8;font-size:.75rem}'
           . '</style></head><body><main>'
           . '<div class="mark">' . htmlspecialchars(substr($brand, 0, 1), ENT_QUOTES, 'UTF-8') . '</div>'
           . '<h1>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1>'
           . '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
           . '<span>' . htmlspecialchars($brand, ENT_QUOTES, 'UTF-8') . '.ng</span>'
           . '</main></body></html>';

        exit;
    }
}
