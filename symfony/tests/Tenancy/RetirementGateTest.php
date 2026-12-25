<?php

namespace App\Tests\Tenancy;

use App\Tenancy\RetirementFacts;
use App\Tenancy\RetirementGate;
use PHPUnit\Framework\TestCase;

/**
 * M3 — the CI3 retirement gate (09 §5), without a database or a clock.
 *
 * Deleting the old application is the one step a deploy cannot undo, so it is
 * seven rows that are each true or false. What must hold:
 *
 *   • the answer is "yes" only when every row is green;
 *   • the soak is two weeks, floored — an adoption at 23:00 is 0 days old the
 *     next morning, not 1;
 *   • an adoption that never happened is not a soak of zero days;
 *   • the number of customers still on CI3 has to be declared: silence is not
 *     "none";
 *   • an archive directory with nothing in it is not an archive.
 */
final class RetirementGateTest extends TestCase
{
    /** @param array<string,mixed> $over */
    private function facts(array $over = []): RetirementFacts
    {
        return new RetirementFacts(...$over + [
            'missingSuites' => [],
            'legacyTree' => [],
            'legacyWiring' => [],
            'ci3Routes' => 0,
            'adopted' => 4,
            'lastCutoverAt' => '2026-12-01 12:00:00',
            'archive' => '/var/backups/salepoint/ci3',
            'archiveFiles' => 8,
            'legacyCustomers' => 0,
            'now' => new \DateTimeImmutable('2026-12-25 12:00:00'),
        ]);
    }

    /** @param list<array{gate:string,ok:bool,detail:string}> $rows */
    private function row(array $rows, string $gate): array
    {
        foreach ($rows as $row) {
            if ($row['gate'] === $gate) {
                return $row;
            }
        }

        self::fail('No such gate: ' . $gate);
    }

    public function testEveryGateGreenIsTheOnlyWayToBeReady(): void
    {
        $rows = RetirementGate::rows($this->facts());

        self::assertCount(7, $rows);
        self::assertTrue(RetirementGate::ready($rows));

        foreach ($rows as $row) {
            self::assertTrue($row['ok'], $row['gate'] . ': ' . $row['detail']);
        }
    }

    public function testOneOpenGateIsEnoughToRefuse(): void
    {
        $rows = RetirementGate::rows($this->facts(['legacyTree' => ['application', 'system']]));

        self::assertFalse(RetirementGate::ready($rows));
        self::assertFalse($this->row($rows, 'tree')['ok']);
        self::assertStringContainsString('application', $this->row($rows, 'tree')['detail']);
        self::assertStringContainsString('system', $this->row($rows, 'tree')['detail']);
    }

    public function testTheSoakIsTwoWeeksFloored(): void
    {
        // 13 days: not yet.
        $early = RetirementGate::rows($this->facts([
            'lastCutoverAt' => '2026-12-12 12:00:01',
            'now' => new \DateTimeImmutable('2026-12-25 12:00:00'),
        ]));
        self::assertFalse($this->row($early, 'soak')['ok']);

        // 14 days exactly: yes.
        $onTime = RetirementGate::rows($this->facts([
            'lastCutoverAt' => '2026-12-11 12:00:00',
            'now' => new \DateTimeImmutable('2026-12-25 12:00:00'),
        ]));
        self::assertTrue($this->row($onTime, 'soak')['ok']);

        // Same day, 23:00 → 0 days, not 1.
        self::assertSame(0, RetirementGate::soakDays('2026-12-25 23:00:00', new \DateTimeImmutable('2026-12-25 23:59:00')));
    }

    public function testAnAdoptionThatNeverHappenedIsNotASoakOfZeroDays(): void
    {
        $rows = RetirementGate::rows($this->facts(['adopted' => 0, 'lastCutoverAt' => null]));
        $soak = $this->row($rows, 'soak');

        self::assertFalse($soak['ok']);
        self::assertStringContainsString('no customer has been adopted', $soak['detail']);
        self::assertNull(RetirementGate::soakDays(null, new \DateTimeImmutable()));
        self::assertNull(RetirementGate::soakDays('   ', new \DateTimeImmutable()));
    }

    public function testAClockInTheFutureIsZeroDaysNotNegative(): void
    {
        self::assertSame(0, RetirementGate::soakDays('2027-01-01 00:00:00', new \DateTimeImmutable('2026-12-25 00:00:00')));
    }

    public function testSilenceAboutTheRemainingCustomersIsNotNone(): void
    {
        $rows = RetirementGate::rows($this->facts(['legacyCustomers' => null]));

        self::assertFalse($this->row($rows, 'customers')['ok']);
        self::assertStringContainsString('--legacy-customers', $this->row($rows, 'customers')['detail']);

        $two = RetirementGate::rows($this->facts(['legacyCustomers' => 2]));
        self::assertFalse($this->row($two, 'customers')['ok']);
        self::assertStringContainsString('2 still on the old install', $this->row($two, 'customers')['detail']);
    }

    public function testAParityFileThatStillGivesRoutesToCi3IsOpen(): void
    {
        $rows = RetirementGate::rows($this->facts(['ci3Routes' => 367]));

        self::assertFalse($this->row($rows, 'parity')['ok']);
        self::assertStringContainsString('367', $this->row($rows, 'parity')['detail']);
    }

    public function testAnEmptyArchiveIsNotAnArchive(): void
    {
        $none = RetirementGate::rows($this->facts(['archive' => null, 'archiveFiles' => 0]));
        self::assertFalse($this->row($none, 'archive')['ok']);
        self::assertStringContainsString('--archive', $this->row($none, 'archive')['detail']);

        $empty = RetirementGate::rows($this->facts(['archive' => '/var/backups/salepoint/ci3', 'archiveFiles' => 0]));
        self::assertFalse($this->row($empty, 'archive')['ok']);
        self::assertStringContainsString('0 file(s)', $this->row($empty, 'archive')['detail']);
    }

    public function testAMissingGateSuiteIsOpen(): void
    {
        $rows = RetirementGate::rows($this->facts(['missingSuites' => ['tests/Golden/FiguresTest.php']]));

        self::assertFalse($this->row($rows, 'suites')['ok']);
        self::assertStringContainsString('tests/Golden/FiguresTest.php', $this->row($rows, 'suites')['detail']);
    }

    public function testAWiringThatStillPointsAtTheOldAppIsOpen(): void
    {
        $rows = RetirementGate::rows($this->facts(['legacyWiring' => ['docker-compose.yml (SP_LEGACY_ROOT)', 'services.yaml (:8090)']]));
        $wiring = $this->row($rows, 'wiring');

        self::assertFalse($wiring['ok']);
        self::assertStringContainsString('SP_LEGACY_ROOT', $wiring['detail']);
        self::assertStringContainsString(':8090', $wiring['detail']);
    }
}
