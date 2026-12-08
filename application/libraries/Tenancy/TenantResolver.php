<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * TenantResolver — host to tenant.
 *
 * Ported from PaySync's TenantResolver/TenantFilter (see
 * kyahi_dev/docs/ONLINE_REFERENCE_PORT_MAP.md, row 3). The behaviour kept:
 *
 *   - the base domain itself is never a tenant;
 *   - a registered exact host (custom domain) wins over the subdomain rule;
 *   - unknown host  -> null  (caller answers with a neutral 404);
 *   - registry down  -> false (caller answers with a neutral 503, fail closed).
 */
class TenantResolver
{
    /** Statuses allowed to reach the application. */
    private static $serviceable = array('active', 'suspended', 'provisioning');

    /**
     * @param  string $host normalised host, no port, lowercase
     * @param  string $base base domain, e.g. "localhost" or "salepoint.ng"
     * @return array|false|null  row | registry unavailable | unknown host
     */
    public static function resolve($host, $base)
    {
        $link = LandlordDb::connect();
        if (!$link) {
            return false;
        }

        $row = LandlordDb::tenantByDomain($link, $host);

        if (!$row) {
            $key = self::subdomainKey($host, $base);
            if ($key !== null) {
                $row = LandlordDb::tenantByKey($link, $key);
            }
        }

        @mysqli_close($link);

        if (!$row) {
            return null;
        }

        if (!in_array($row['status'], self::$serviceable, true)) {
            return null;
        }

        return $row;
    }

    /**
     * "acme.localhost" + "localhost"  ->  "acme"
     * "acme.eu.salepoint.ng" + base    ->  null (only one label is a key)
     *
     * @return string|null
     */
    public static function subdomainKey($host, $base)
    {
        $suffix = '.' . $base;

        if ($base === '' || $host === $base) {
            return null;
        }

        $len = strlen($suffix);
        if (substr($host, -$len) !== $suffix) {
            return null;
        }

        $key = substr($host, 0, -$len);

        if ($key === '' || strpos($key, '.') !== false) {
            return null;
        }

        // A tenant key is what appears in a hostname: letters, digits, hyphen.
        if (!preg_match('/^[a-z0-9]([a-z0-9-]{0,38}[a-z0-9])?$/', $key)) {
            return null;
        }

        return $key;
    }
}
