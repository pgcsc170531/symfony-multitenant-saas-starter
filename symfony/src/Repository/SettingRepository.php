<?php

namespace App\Repository;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * `site_setting` — one row (id = 1) that configures the whole business.
 *
 * Every read is defensive. The table has drifted across 200+ installs: a column
 * this code wants may simply not be there (that is how `low_stock_threshold`,
 * `default_customer_id` and `dashboard_values_hidden` arrived — additive
 * migrations). Missing means "behave like the version before the column existed",
 * never "throw".
 */
final class SettingRepository
{
    private ?array $row = null;

    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /** @return array<string,mixed> the site_setting row, or [] when unreadable */
    public function row(): array
    {
        if ($this->row !== null) {
            return $this->row;
        }

        try {
            $row = $this->db()->fetchAssociative('SELECT * FROM site_setting WHERE id = 1 LIMIT 1');
        } catch (\Throwable) {
            return $this->row = [];
        }

        return $this->row = $row === false ? [] : $row;
    }

    public function get(string $column, mixed $fallback = null): mixed
    {
        $row = $this->row();

        return \array_key_exists($column, $row) && $row[$column] !== null && $row[$column] !== ''
            ? $row[$column]
            : $fallback;
    }

    /**
     * Does this install have the column?
     *
     * Asked of the ROW we already loaded, not the schema manager: `SELECT *` tells
     * the truth about what came back, needs no extra query, and cannot fail when a
     * schema-manager call hits an odd table definition or a restricted account.
     */
    public function has(string $column): bool
    {
        return \array_key_exists($column, $this->row());
    }

    /** Rows per page for the list screens (legacy `pagination`). */
    public function perPage(): int
    {
        $value = (int) $this->get('pagination', 10);

        return $value > 0 ? $value : 10;
    }

    /** The POS walk-in account. 0 when the install never set one. */
    public function defaultCustomerId(): int
    {
        return $this->has('default_customer_id') ? (int) $this->get('default_customer_id', 0) : 0;
    }

    /**
     * Is this the walk-in account the till falls back to?
     *
     * The walk-in account is a counter name, not a person: nobody pays it, and
     * nobody is chased for it. It may carry NO balance at all — no credit (a
     * sale it never finished paying) and no deposit (money received against a
     * debt it cannot have). Every place that writes money asks this one
     * question instead of comparing ids by hand.
     */
    public function isWalkIn(int $customerId): bool
    {
        $default = $this->defaultCustomerId();

        return $default > 0 && $customerId === $default;
    }

    /** Low-stock warning level (business profile), legacy default 5. */
    public function lowStockThreshold(): int
    {
        if (!$this->has('low_stock_threshold')) {
            return 5;
        }

        return max(0, (int) $this->get('low_stock_threshold', 5));
    }

    /**
     * The display symbol for this business's currency (`₦`, `$`, …), or the ISO
     * code when no symbol is mapped. Port of `Constant_model::currency_symbol()`.
     */
    public function currencySymbol(?string $iso = null): string
    {
        $iso = $iso ?? (string) $this->get('currency', '');

        if ($iso === '') {
            return '';
        }

        try {
            $row = $this->db()->fetchOne('SELECT symbol FROM currency WHERE iso = ? LIMIT 1', [$iso]);

            if (\is_string($row) && $row !== '') {
                return $row;
            }
        } catch (\Throwable) {
            // No currency table (or no symbol column): the ISO code is the honest answer.
        }

        return $iso;
    }

    /** Format a money value for display, honouring the business's date/format setting. */
    public function money(float|string $amount): string
    {
        return number_format((float) $amount, 2, '.', ',');
    }

    /* -------------------------------------------------- business profile (F1.5) */

    /** @return array<int,string> the timezone list, as the profile select shows it */
    public function timezones(): array
    {
        try {
            $rows = $this->db()->fetchFirstColumn('SELECT timezone FROM timezones ORDER BY timezone ASC');
        } catch (\Throwable) {
            return [(string) $this->get('timezone', 'UTC')];
        }

        return array_values(array_filter(array_map('strval', $rows)));
    }

    /** @return array<int,array{iso:string,name:string,symbol:string}> */
    public function currencies(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative('SELECT iso, name, symbol FROM currency ORDER BY iso ASC');
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            $iso = (string) ($row['iso'] ?? '');

            if ($iso === '') {
                continue;
            }

            $out[] = [
                'iso' => $iso,
                'name' => (string) ($row['name'] ?? $iso),
                'symbol' => (string) ($row['symbol'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * The accounts the POS may treat as the walk-in customer.
     *
     * @return array<int,array{id:int,fullname:string}>
     */
    public function customers(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative('SELECT id, fullname FROM customers ORDER BY id ASC');
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            $out[] = ['id' => (int) $row['id'], 'fullname' => (string) $row['fullname']];
        }

        return $out;
    }

    /**
     * The outlets the Online Store may fulfil from (option list on the profile).
     *
     * @return array<int,array{id:int,name:string}>
     */
    public function outlets(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative('SELECT id, name FROM outlets ORDER BY name ASC');
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            $out[] = ['id' => (int) $row['id'], 'name' => (string) $row['name']];
        }

        return $out;
    }

    /**
     * Write the profile columns this build knows how to edit.
     *
     * Every column is checked against the ROW we read (`has()`), because installs
     * differ: a shop that never ran `db_upgrade_045` has no
     * `dashboard_values_hidden`, and a shop that DID enable the online store has
     * `ecommerce_*` columns this screen does not show — those are left exactly as
     * they are, so editing the profile never silently switches the shop off.
     *
     * @param array<string,mixed> $values
     * @return array<int,string> the columns actually written
     */
    public function writeProfile(array $values): array
    {
        $existing = array_keys($this->row());
        $write = [];

        foreach ($values as $column => $value) {
            if (\in_array($column, $existing, true)) {
                $write[$column] = $value;
            }
        }

        if ($write === []) {
            return [];
        }

        $this->db()->update('site_setting', $write, ['id' => 1]);

        // The row we cached is now stale; a later read in this request (the
        // redirect response renders nothing, but a retry would) must see the
        // truth.
        $this->row = null;

        return array_keys($write);
    }
}
