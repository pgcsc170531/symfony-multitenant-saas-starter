<?php

declare(strict_types=1);

namespace App\Repository;

use App\Branch\ApiBranchSource;
use App\Branch\Branch;
use App\Branch\BranchDirectory;
use App\Branch\DbBranchSource;

/**
 * F3.4 — the multi-branch sales report.
 *
 * The branches are **tenants**, and how they are reached is now one decision made
 * in {@see BranchDirectory} (docs/online/BRANCH_NETWORK.md):
 *
 *   • production: `GET /api/branch/v1/report` on each branch (`ApiBranchSource`);
 *   • development: the F3.4 database adapter (`DbBranchSource`), used when no
 *     group link exists or `SP_BRANCH_SOURCE=db`.
 *
 * This class is the aggregator. It owns the row shape the screen and the JSON
 * already consume, the `unavailable` list, and the rule that a branch is never
 * silently zero. The branch's own arithmetic (opening/closing, `SUM(qty × price)`)
 * lives in {@see \App\Branch\BranchReportReader} and is shared with the API.
 *
 * Currency: a branch whose currency differs from this tenant's is shown but
 * **excluded from the total**, because adding NGN and GHS is a lie. It is named
 * in `excluded[]` so the screen can say why.
 *
 * Access: the legacy screen had no permission check and neither has the port.
 */
final class MultiBranchRepository
{
    public function __construct(
        private readonly BranchDirectory $directory,
        private readonly DbBranchSource $dbSource,
        private readonly ApiBranchSource $apiSource,
        private readonly SettingRepository $setting,
    ) {
    }

    /** @return array<string,string> branch key => display name, for the picker */
    public function branches(): array
    {
        return $this->directory->names();
    }

    /**
     * @return array{
     *   branches: list<array<string,mixed>>,
     *   rows: list<array<string,mixed>>,
     *   summary: array<string,mixed>,
     *   unavailable: list<string>,
     *   excluded: list<string>
     * }
     */
    public function report(string $from, string $to, ?string $branch = null): array
    {
        $branches = $this->directory->branches();

        if ($branch !== null) {
            $branches = array_values(array_filter(
                $branches,
                static fn (Branch $b): bool => $b->key === $branch
            ));
        }

        $source = $this->directory->mode() === 'db' ? $this->dbSource : $this->apiSource;
        $results = $source->reports($branches, $from, $to);

        $baseCurrency = (string) $this->setting->get('currency', '');
        $branchRows = [];
        $rows = [];
        $unavailable = [];
        $excluded = [];

        foreach ($branches as $entry) {
            $result = $results[$entry->key] ?? ['available' => false, 'reason' => 'unreachable'];

            if (($result['available'] ?? false) !== true) {
                $unavailable[] = $entry->name;
                $branchRows[] = [
                    'key' => $entry->key,
                    'name' => $entry->name,
                    'available' => false,
                    'reason' => (string) ($result['reason'] ?? 'unreachable'),
                    'opening_qty' => 0.0,
                    'closing_qty' => 0.0,
                    'qty_sold' => 0.0,
                    'sales' => 0.0,
                    'lines' => 0,
                ];

                continue;
            }

            $currency = (string) ($result['currency'] ?? '');
            $branchQty = (float) ($result['totals']['qty_sold'] ?? 0);
            $branchSales = (float) ($result['totals']['sales'] ?? 0);
            $branchLines = \count((array) ($result['lines'] ?? []));
            $mismatch = $baseCurrency !== '' && $currency !== '' && $currency !== $baseCurrency;

            $branchRows[] = [
                'key' => $entry->key,
                'name' => $entry->name,
                'available' => true,
                'currency' => $currency,
                'excluded_reason' => $mismatch ? 'currency_mismatch' : null,
                'opening_qty' => (float) ($result['totals']['opening_qty'] ?? 0),
                'closing_qty' => (float) ($result['totals']['closing_qty'] ?? 0),
                'qty_sold' => $branchQty,
                'sales' => $branchSales,
                'lines' => $branchLines,
            ];

            if ($mismatch) {
                $excluded[] = $entry->name . ' (' . $currency . ')';

                continue;
            }

            foreach ((array) ($result['lines'] ?? []) as $line) {
                $rows[] = [
                    'branch_key' => $entry->key,
                    'branch_name' => $entry->name,
                    'product_code' => (string) ($line['product_code'] ?? ''),
                    'product_name' => (string) ($line['product_name'] ?? ''),
                    'opening_qty' => (float) ($line['opening_qty'] ?? 0),
                    'closing_qty' => (float) ($line['closing_qty'] ?? 0),
                    'qty_sold' => (float) ($line['qty_sold'] ?? 0),
                    'price' => (float) ($line['price'] ?? 0),
                    'subtotal' => (float) ($line['amount'] ?? 0),
                ];
            }
        }

        $qtySold = 0.0;
        $grandTotal = 0.0;

        foreach ($rows as $row) {
            $qtySold += $row['qty_sold'];
            $grandTotal += $row['subtotal'];
        }

        return [
            'branches' => $branchRows,
            'rows' => $rows,
            'summary' => [
                'qty_sold' => $qtySold,
                'sales' => $grandTotal,
                'lines' => \count($rows),
                'reporting' => \count(array_filter(
                    $branchRows,
                    static fn (array $b): bool => $b['available'] && $b['excluded_reason'] === null
                )),
            ],
            'unavailable' => array_values(array_unique($unavailable)),
            'excluded' => array_values(array_unique($excluded)),
        ];
    }
}
