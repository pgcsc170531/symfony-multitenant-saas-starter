<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * LandlordDb — the platform registry connection.
 *
 * Runs during the `pre_system` hook, which executes BEFORE CodeIgniter's Config
 * and Database classes exist. It therefore uses mysqli directly and never
 * touches $this->db.
 *
 * Only the tenant's *name* is needed here — never its credentials. Tenant
 * databases share one server account in v1 (see ONLINE_MULTITENANT_MIGRATION.md
 * decision D3); per-tenant MySQL users are a later hardening step.
 */
class LandlordDb
{
    /**
     * @return array{host:string,user:string,pass:string,name:string}
     */
    public static function config()
    {
        $host = getenv('SP_DB_HOST');
        if ($host === false || $host === '') {
            $host = 'localhost';
        }

        $user = getenv('SP_DB_USER');
        if ($user === false || $user === '') {
            $user = 'root';
        }

        $pass = getenv('SP_DB_PASS');
        if ($pass === false) {
            $pass = '';
        }

        $name = getenv('SP_LANDLORD_DB');
        if ($name === false || $name === '') {
            $name = 'sp_landlord';
        }

        $ll_user = getenv('SP_LANDLORD_DB_USER');
        if ($ll_user !== false && $ll_user !== '') {
            $user = $ll_user;
        }

        $ll_pass = getenv('SP_LANDLORD_DB_PASS');
        if ($ll_pass !== false) {
            $pass = $ll_pass;
        }

        return array('host' => $host, 'user' => $user, 'pass' => $pass, 'name' => $name);
    }

    /**
     * @return mysqli|null  null when the registry cannot be reached
     */
    public static function connect()
    {
        $c = self::config();

        if (function_exists('mysqli_report')) {
            mysqli_report(MYSQLI_REPORT_OFF);
        }

        $link = @mysqli_connect($c['host'], $c['user'], $c['pass'], $c['name']);
        if (!$link) {
            return null;
        }

        @mysqli_set_charset($link, 'utf8mb4');

        return $link;
    }

    /**
     * Exact host match (custom domains and explicitly registered hosts).
     *
     * @return array|null
     */
    public static function tenantByDomain($link, $host)
    {
        $sql = 'SELECT t.tenant_key, t.db_name, t.status, t.status_reason, t.trial_ends'
             . ' FROM tenant_domains d'
             . ' INNER JOIN tenants t ON t.id = d.tenant_id'
             . ' WHERE d.host = ? LIMIT 1';

        return self::one($link, $sql, $host);
    }

    /**
     * Subdomain match: the key segment before the base domain.
     *
     * @return array|null
     */
    public static function tenantByKey($link, $key)
    {
        $sql = 'SELECT tenant_key, db_name, status, status_reason, trial_ends'
             . ' FROM tenants WHERE tenant_key = ? LIMIT 1';

        return self::one($link, $sql, $key);
    }

    /**
     * @return array|null
     */
    private static function one($link, $sql, $value)
    {
        $stmt = @mysqli_prepare($link, $sql);
        if (!$stmt) {
            return null;
        }

        @mysqli_stmt_bind_param($stmt, 's', $value);
        @mysqli_stmt_execute($stmt);

        $result = @mysqli_stmt_get_result($stmt);
        if (!$result) {
            @mysqli_stmt_close($stmt);
            return null;
        }

        $row = @mysqli_fetch_assoc($result);

        @mysqli_free_result($result);
        @mysqli_stmt_close($stmt);

        return $row ? $row : null;
    }
}
