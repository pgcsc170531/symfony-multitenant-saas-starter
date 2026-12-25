<?php

declare(strict_types=1);

namespace App\Tenancy;

/**
 * M3 — what the retirement gate is allowed to look at (09 §5), gathered by
 * `app:retire:check` and by nothing else.
 *
 * Plain data on purpose: the rules live in `RetirementGate` and are unit-tested
 * without a database, a filesystem or a clock.
 */
final class RetirementFacts
{
    /**
     * @param list<string> $missingSuites   the F8.1 gate suites that are not in the tree
     * @param list<string> $legacyTree      CI3 paths still on disk (`application/`, `system/`, …)
     * @param list<string> $legacyWiring    "file — what" that still points at the old application
     * @param int          $ci3Routes       routes `config/parity.yml` still gives to CI3
     * @param int          $adopted         customers adopted from CI3 (registry audit)
     * @param string|null  $lastCutoverAt   when the most recent adoption happened
     * @param string|null  $archive         the archive directory the operator named, if any
     * @param int          $archiveFiles    how many files that directory holds
     * @param int|null     $legacyCustomers how many customers the operator says are still on CI3 (null = not declared)
     */
    public function __construct(
        public readonly array $missingSuites,
        public readonly array $legacyTree,
        public readonly array $legacyWiring,
        public readonly int $ci3Routes,
        public readonly int $adopted,
        public readonly ?string $lastCutoverAt,
        public readonly ?string $archive = null,
        public readonly int $archiveFiles = 0,
        public readonly ?int $legacyCustomers = null,
        public readonly ?\DateTimeImmutable $now = null,
    ) {
    }
}
