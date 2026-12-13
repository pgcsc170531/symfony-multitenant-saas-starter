<?php

declare(strict_types=1);

namespace App\Branch;

use App\Tenancy\Registry;
use App\Tenancy\TenantContext;

/**
 * Development / legacy adapter: a branch is reached as
 * `{tenant_db}_{suffix}` and read directly (what F3.4 shipped).
 *
 * Production uses `ApiBranchSource`; this class keeps the demo and the existing
 * tests working without a branch host, and is selected by `SP_BRANCH_SOURCE=db`
 * (or by `auto` when no group link exists).
 */
final class DbBranchSource
{
    /** The legacy config groups, in the order the old report used. */
    public const BRANCHES = [
        'kofarguga' => 'Head Branch',
        'duara' => 'Goruba Branch',
        'jibia' => 'Malunfashi Branch',
        'dutsinma' => 'Jibia Branch',
    ];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly Registry $registry,
        private readonly BranchReportReader $reader,
    ) {
    }

    /** @return list<Branch> */
    public function branches(): array
    {
        $out = [];

        foreach (self::BRANCHES as $suffix => $label) {
            $out[] = new Branch($suffix, $label);
        }

        return $out;
    }

    /**
     * @param  list<Branch> $branches
     * @return array<string,array<string,mixed>> keyed by branch key
     */
    public function reports(array $branches, string $from, string $to): array
    {
        $out = [];

        foreach ($branches as $branch) {
            $dbName = $this->tenant->dbName() . '_' . $branch->key;

            try {
                $db = $this->registry->connectionFor($dbName);
                $db->fetchOne('SELECT 1');

                $report = $this->reader->report($db, $from, $to);
                $setting = $db->fetchAssociative('SELECT currency, timezone FROM site_setting LIMIT 1') ?: [];

                $out[$branch->key] = [
                    'available' => true,
                    'currency' => (string) ($setting['currency'] ?? ''),
                    'timezone' => (string) ($setting['timezone'] ?? ''),
                    'generated_at' => date('c'),
                    'lines' => $report['lines'],
                    'totals' => $report['totals'],
                ];
            } catch (\Throwable) {
                $out[$branch->key] = ['available' => false, 'reason' => 'unreachable'];
            }
        }

        return $out;
    }
}
