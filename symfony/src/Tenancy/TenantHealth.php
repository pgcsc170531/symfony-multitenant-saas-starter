<?php

declare(strict_types=1);

namespace App\Tenancy;

use Doctrine\DBAL\Connection;

/**
 * F7.2 — read-only health probe for one business database.
 *
 * Port of `application/libraries/Tenancy/TenantHealth.php`. It answers "does
 * this business actually have data?" with four numbers and the last sale,
 * without opening the business app and without any impersonation.
 *
 * Rules it keeps:
 *   • read only — no write is issued from here, ever;
 *   • a failure is reported as a plain sentence, never with a MySQL user or
 *     password;
 *   • a database that does not exist yet is a normal state before the worker
 *     provisions it: a fact, not an error page.
 */
final class TenantHealth
{
    public function __construct(private readonly Registry $registry)
    {
    }

    /**
     * @return array{ok:bool,products:?int,customers:?int,orders:?int,last_sale:?string,message:string}
     */
    public function probe(string $dbName): array
    {
        $out = [
            'ok' => false,
            'products' => null,
            'customers' => null,
            'orders' => null,
            'last_sale' => null,
            'message' => 'Not checked.',
        ];

        if (preg_match('/^[A-Za-z0-9_]+$/', $dbName) !== 1) {
            $out['message'] = 'The registry holds an invalid database name.';

            return $out;
        }

        try {
            $db = $this->registry->connectionFor($dbName);
            // A lazy connection is only proven by a statement.
            $db->fetchOne('SELECT 1');
        } catch (\Throwable $e) {
            $out['message'] = $this->explain($dbName, $e);

            return $out;
        }

        $out['products'] = $this->count($db, 'products');
        $out['customers'] = $this->count($db, 'customers');
        $out['orders'] = $this->count($db, 'orders');
        $out['last_sale'] = $this->lastSale($db);

        if ($out['products'] === null && $out['orders'] === null) {
            $out['message'] = 'Connected, but the expected tables are not there yet.';
        } else {
            $out['ok'] = true;
            $out['message'] = 'Read-only probe, ' . date('H:i') . '.';
        }

        return $out;
    }

    /** The one place a driver error is turned into words an operator can act on. */
    private function explain(string $dbName, \Throwable $e): string
    {
        $text = strtolower($e->getMessage());

        if (str_contains($text, 'unknown database')) {
            return 'The database ' . $dbName . ' has not been created yet.';
        }

        if (str_contains($text, 'access denied')) {
            return 'The application account has no access to ' . $dbName . ', or the database does not exist yet.';
        }

        return 'Health check unavailable for ' . $dbName . '.';
    }

    /** @return int|null null when the table is missing or cannot be read */
    private function count(Connection $db, string $table): ?int
    {
        try {
            return (int) $db->fetchOne('SELECT COUNT(*) FROM `' . $table . '`');
        } catch (\Throwable) {
            return null;
        }
    }

    private function lastSale(Connection $db): ?string
    {
        try {
            $value = $db->fetchOne('SELECT MAX(ordered_datetime) FROM orders');

            return $value === false || $value === null || $value === '' ? null : (string) $value;
        } catch (\Throwable) {
            return null;
        }
    }
}
