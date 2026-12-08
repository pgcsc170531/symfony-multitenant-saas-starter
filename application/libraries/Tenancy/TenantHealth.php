<?php
defined('BASEPATH') OR exit('No direct script access allowed');

if (!class_exists('LandlordDb')) {
    require_once APPPATH . 'libraries/Tenancy/LandlordDb.php';
}

/**
 * Read-only health probe for one business database (landlord tier, stage S4).
 *
 * The console shows an operator "does this business actually have data?" —
 * row counts and the last sale — without opening the business app and without
 * any impersonation. It opens its own short-lived connection, reads four
 * numbers, closes it.
 *
 * Rules it must keep:
 *   - read only: no writes are issued from here, ever;
 *   - credentials never leave this method — a failure is reported by error
 *     NUMBER and a plain sentence, never with the MySQL user or password;
 *   - a missing database is a normal state before the S5 worker provisions it,
 *     so it is reported as a fact, not as an error page.
 */
class TenantHealth
{
    /**
     * @param string $db_name e.g. sp_acme
     * @return array{ok:bool,products:?int,customers:?int,orders:?int,last_sale:?string,message:string}
     */
    public static function probe($db_name)
    {
        $out = array(
            'ok'        => false,
            'products'  => null,
            'customers' => null,
            'orders'    => null,
            'last_sale' => null,
            'message'   => 'Not checked.',
        );

        $db_name = (string) $db_name;

        if (!preg_match('/^[A-Za-z0-9_]+$/', $db_name)) {
            $out['message'] = 'The registry holds an invalid database name.';
            return $out;
        }

        $conf = LandlordDb::config();

        if (function_exists('mysqli_report')) {
            mysqli_report(MYSQLI_REPORT_OFF);
        }

        $link = @mysqli_connect($conf['host'], $conf['user'], $conf['pass'], $db_name);

        if (!$link) {
            $errno = function_exists('mysqli_connect_errno') ? (int) mysqli_connect_errno() : 0;

            if ($errno === 1049) {
                $out['message'] = 'The database ' . $db_name . ' has not been created yet.';
            } elseif ($errno === 1044) {
                // MySQL answers 1044 before 1049 for a non-root account, so a
                // database that simply does not exist looks like a missing grant.
                $out['message'] = 'The database ' . $db_name . ' has not been created yet, '
                                . 'or the application account has no access to it.';
            } elseif ($errno === 1045) {
                $out['message'] = 'The application account was rejected by the database server. '
                                . 'Check the MySQL credentials for the hosted edition.';
            } else {
                $out['message'] = 'Health check unavailable (MySQL error ' . $errno . ').';
            }

            return $out;
        }

        @mysqli_set_charset($link, 'utf8mb4');

        $out['ok']        = true;
        $out['products']  = self::count_rows($link, 'products');
        $out['customers'] = self::count_rows($link, 'customers');
        $out['orders']    = self::count_rows($link, 'orders');
        $out['last_sale'] = self::last_value($link, 'SELECT MAX(ordered_datetime) FROM orders');

        if ($out['products'] === null && $out['orders'] === null) {
            $out['ok']      = false;
            $out['message'] = 'Connected, but the expected tables are not there yet.';
        } else {
            $out['message'] = 'Read-only probe, ' . date('H:i') . '.';
        }

        @mysqli_close($link);

        return $out;
    }

    /**
     * @return int|null null when the table does not exist / cannot be read
     */
    private static function count_rows($link, $table)
    {
        $result = @mysqli_query($link, 'SELECT COUNT(*) AS n FROM `' . $table . '`');

        if (!$result) {
            return null;
        }

        $row = @mysqli_fetch_assoc($result);
        @mysqli_free_result($result);

        return empty($row) ? null : (int) $row['n'];
    }

    /**
     * @return string|null
     */
    private static function last_value($link, $sql)
    {
        $result = @mysqli_query($link, $sql);

        if (!$result) {
            return null;
        }

        $row = @mysqli_fetch_row($result);
        @mysqli_free_result($result);

        return (empty($row) || $row[0] === null || $row[0] === '') ? null : (string) $row[0];
    }
}
