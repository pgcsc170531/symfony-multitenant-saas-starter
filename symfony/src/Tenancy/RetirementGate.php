<?php

declare(strict_types=1);

namespace App\Tenancy;

/**
 * M3 — the CI3 retirement gate (09 §5) as a decision, without a database, a
 * filesystem or a clock.
 *
 * Deleting CodeIgniter is the one step in this migration that cannot be undone
 * by a deploy. So it is not a judgement call made in a terminal at midnight: it
 * is seven rows that are each either true or false, and the answer is "yes"
 * only when all seven are true.
 *
 *   suites     the F8.1 gate suites (golden figures, printed documents,
 *              isolation sweep) are still in the tree — the last check before
 *              the wrecking ball
 *   customers  every customer is on the new app (the operator declares how many
 *              are left on the old install; the registry says how many came over)
 *   soak       two weeks have passed since the last adoption — the rollback
 *              window of 09 §4
 *   parity     `config/parity.yml` gives no route to CI3 any more
 *   archive    the CI3 databases are dumped somewhere and kept (09 §5 row 4)
 *   tree       `application/`, `system/` and the CI3 entry points are gone
 *   wiring     nothing in the Symfony stack still points at the old app —
 *              `SP_LEGACY_ROOT`, `SP_LEGACY_URL`, the `:8090` services
 */
final class RetirementGate
{
    /** 09 §4: the soak after the last cutover, before the old tree is deleted. */
    public const SOAK_DAYS = 14;

    /**
     * @return list<array{gate:string,ok:bool,detail:string}>
     */
    public static function rows(RetirementFacts $facts): array
    {
        $now = $facts->now ?? new \DateTimeImmutable();
        $days = self::soakDays($facts->lastCutoverAt, $now);

        return [
            self::row(
                'suites',
                $facts->missingSuites === [],
                $facts->missingSuites === []
                    ? 'golden figures, printed documents, isolation sweep and the parity spec are in the tree'
                    : 'missing: ' . implode(', ', $facts->missingSuites)
            ),
            self::row(
                'customers',
                $facts->legacyCustomers === 0,
                $facts->legacyCustomers === null
                    ? $facts->adopted . ' adopted from CI3 — declare how many are still on the old install (--legacy-customers)'
                    : $facts->adopted . ' adopted from CI3, ' . $facts->legacyCustomers . ' still on the old install'
            ),
            self::row(
                'soak',
                $days !== null && $days >= self::SOAK_DAYS,
                self::soakDetail($days, $facts->lastCutoverAt)
            ),
            self::row(
                'parity',
                $facts->ci3Routes === 0,
                $facts->ci3Routes === 0
                    ? 'no route is owned by CI3 any more'
                    : $facts->ci3Routes . ' route(s) still owned by CI3 in config/parity.yml'
            ),
            self::row(
                'archive',
                $facts->archive !== null && $facts->archiveFiles > 0,
                $facts->archive === null
                    ? 'no archive named (--archive=/path/to/the/ci3/dumps)'
                    : $facts->archiveFiles . ' file(s) in ' . $facts->archive
            ),
            self::row(
                'tree',
                $facts->legacyTree === [],
                $facts->legacyTree === []
                    ? 'application/, system/ and the CI3 entry points are gone'
                    : 'still on disk: ' . implode(', ', $facts->legacyTree)
            ),
            self::row(
                'wiring',
                $facts->legacyWiring === [],
                $facts->legacyWiring === []
                    ? 'nothing in the Symfony stack points at the old application'
                    : 'still wired: ' . implode('; ', $facts->legacyWiring)
            ),
        ];
    }

    /**
     * Days since the last adoption, or null when nobody has been adopted yet.
     *
     * Whole days, floored: an adoption at 23:00 yesterday is zero days old
     * today, not one.
     */
    public static function soakDays(?string $lastCutoverAt, \DateTimeImmutable $now): ?int
    {
        if ($lastCutoverAt === null || trim($lastCutoverAt) === '') {
            return null;
        }

        try {
            $at = new \DateTimeImmutable($lastCutoverAt);
        } catch (\Throwable) {
            return null;
        }

        $seconds = $now->getTimestamp() - $at->getTimestamp();

        return $seconds > 0 ? (int) intdiv($seconds, 86400) : 0;
    }

    /**
     * @param list<array{gate:string,ok:bool,detail:string}> $rows
     */
    public static function ready(array $rows): bool
    {
        foreach ($rows as $row) {
            if (!$row['ok']) {
                return false;
            }
        }

        return true;
    }

    /** @return array{gate:string,ok:bool,detail:string} */
    private static function row(string $gate, bool $ok, string $detail): array
    {
        return ['gate' => $gate, 'ok' => $ok, 'detail' => $detail];
    }

    private static function soakDetail(?int $days, ?string $lastCutoverAt): string
    {
        if ($days === null) {
            return 'no customer has been adopted from CI3 yet';
        }

        return sprintf(
            '%d day(s) since the last adoption (%s) — %d needed',
            $days,
            (string) $lastCutoverAt,
            self::SOAK_DAYS
        );
    }
}
