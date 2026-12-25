<?php

declare(strict_types=1);

namespace App\Tenancy;

/**
 * M3 — what a T-0 re-copy may touch (09 §4).
 *
 * Between the rehearsal (T-2) and the switch (T-0) the customer keeps selling on
 * CI3, so the tenant's tables are replaced with the source's one last time.
 * "Replace" is the part that has to be got right — this is the decision of
 * which tables and which columns, separated from the SQL so it can be tested:
 *
 *   • a table the tenant owns — its migration history — is never overwritten;
 *   • a column the adoption rewrote — the tenant's own logo file — is kept;
 *   • a table with no column in common is skipped and reported, never guessed;
 *   • a table that exists only in the tenant is left alone (migrations add
 *     tables; the CI3 source never had them).
 */
final class ResyncPlan
{
    /** Tables the tenant owns: the source's copy of these would undo its migrations. */
    private const OWNED_BY_TARGET = ['schema_migrations'];

    /**
     * Columns the adoption rewrote to a value that belongs to the tenant, not
     * to the old installation: `copyFiles` stores the customer's logo as
     * `logo_<key>.jpg` and points `site_setting.site_logo` at it, so re-copying
     * the source row would print the wrong logo (or none).
     *
     * @var array<string,list<string>>
     */
    private const PRESERVE = ['site_setting' => ['site_logo']];

    /**
     * @param array<string,list<string>> $source table => columns, in the source's order
     * @param array<string,list<string>> $target table => columns, in the tenant's order
     *
     * @return array{
     *   plan: list<array{table:string,columns:list<string>,preserve:list<string>}>,
     *   skipped: list<array{table:string,why:string}>,
     *   kept: list<string>
     * }
     */
    public static function build(array $source, array $target): array
    {
        ksort($source);
        ksort($target);

        $plan = [];
        $skipped = [];

        foreach ($source as $table => $sourceColumns) {
            $table = (string) $table;

            if (\in_array($table, self::OWNED_BY_TARGET, true)) {
                $skipped[] = ['table' => $table, 'why' => 'the tenant keeps its own migration history'];

                continue;
            }

            if (!isset($target[$table])) {
                $skipped[] = ['table' => $table, 'why' => 'the tenant database has no such table'];

                continue;
            }

            // The tenant's column order, limited to what the source can supply:
            // a column a migration added keeps its default instead of being
            // written with a value the old installation never had.
            $columns = array_values(array_intersect(array_map('strval', $target[$table]), array_map('strval', $sourceColumns)));

            if ($columns === []) {
                $skipped[] = ['table' => $table, 'why' => 'no column in common'];

                continue;
            }

            $plan[] = [
                'table' => $table,
                'columns' => $columns,
                'preserve' => array_values(array_intersect(self::PRESERVE[$table] ?? [], $columns)),
            ];
        }

        $kept = [];

        foreach (array_keys($target) as $table) {
            if (!isset($source[$table])) {
                $kept[] = (string) $table;
            }
        }

        sort($kept);

        return ['plan' => $plan, 'skipped' => $skipped, 'kept' => $kept];
    }
}
