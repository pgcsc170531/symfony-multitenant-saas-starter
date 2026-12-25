<?php

namespace App\Tests\Billing;

use App\Billing\BillingEnforcer;
use App\Repository\LandlordAuditRepository;
use App\Tenancy\Registry;
use PHPUnit\Framework\TestCase;

/**
 * F7.3 — the billing ladder, rung by rung, without a database.
 *
 * `BillingEnforcer::decide()` is the whole rule: given the tenant row, its
 * agreement and today's date, what may happen? Six things must hold, and each
 * one is a way a billing clock goes wrong in production:
 *
 *   • a paid period is left alone;
 *   • a period that just ended warns and keeps trading;
 *   • the same warning is not written twice (a nightly job that appends an audit
 *     row every night is a log nobody reads);
 *   • grace over means suspended;
 *   • a suspended business whose period is paid again comes back by itself;
 *   • a manual suspension is never relabelled as billing, and never repeated.
 */
final class BillingEnforcerTest extends TestCase
{
    private BillingEnforcer $enforcer;

    protected function setUp(): void
    {
        $registry = new Registry('localhost', 'db', '3306', 'user', 'pass', 'sp_landlord');
        $this->enforcer = new BillingEnforcer($registry, new LandlordAuditRepository($registry));
    }

    private function tenant(array $over = []): array
    {
        return $over + [
            'id' => 1,
            'tenant_key' => 'acme',
            'name' => 'Acme',
            'status' => 'active',
            'status_reason' => null,
            'trial_ends' => null,
        ];
    }

    private function subscription(array $over = []): array
    {
        return $over + [
            'id' => 9,
            'status' => 'active',
            'period_end' => '2026-12-31',
            'grace_days' => 7,
            'created_datetime' => '2026-12-01 10:00:00',
        ];
    }

    public function testAPaidPeriodIsLeftAlone(): void
    {
        self::assertNull($this->enforcer->decide($this->tenant(), $this->subscription(), '2026-12-24'));
    }

    public function testAPeriodThatJustEndedWarnsAndKeepsTrading(): void
    {
        $decision = $this->enforcer->decide($this->tenant(), $this->subscription(), '2027-01-03');

        self::assertNotNull($decision);
        self::assertSame('grace', $decision['action']);
        self::assertSame('subscription', $decision['source']);
        self::assertSame('2026-12-31', $decision['anchor']);
        self::assertSame(-3, $decision['days']);
        self::assertStringContainsString('grace until 2027-01-07', $decision['reason']);
    }

    public function testTheSameWarningIsNotWrittenTwice(): void
    {
        $already = $this->tenant([
            'status_reason' => 'Payment overdue since 2026-12-31; grace until 2027-01-07.',
        ]);
        $pastDue = $this->subscription(['status' => 'past_due']);

        self::assertNull($this->enforcer->decide($already, $pastDue, '2027-01-04'));
    }

    public function testGraceOverMeansSuspended(): void
    {
        $decision = $this->enforcer->decide($this->tenant(), $this->subscription(), '2027-01-08');

        self::assertNotNull($decision);
        self::assertSame('suspend', $decision['action']);
        self::assertStringContainsString('grace expired 2027-01-07', $decision['reason']);
    }

    public function testASuspendedBusinessIsNotSuspendedTwice(): void
    {
        $suspended = $this->tenant(['status' => 'suspended']);

        self::assertNull($this->enforcer->decide($suspended, $this->subscription(), '2027-02-01'));
    }

    public function testAPaidPeriodRestoresASuspendedBusinessByItself(): void
    {
        $suspended = $this->tenant(['status' => 'suspended']);

        $decision = $this->enforcer->decide($suspended, $this->subscription(), '2026-12-24');

        self::assertNotNull($decision);
        self::assertSame('resume', $decision['action']);
        self::assertStringContainsString('access restored', $decision['reason']);
    }

    public function testAnAgreementWithNoDatesCountsTheGraceFromTheDayItOpened(): void
    {
        $open = $this->subscription(['status' => 'past_due', 'period_end' => null]);
        $tenant = $this->tenant();

        // An unpaid agreement has no dates by design, so the anchor is the day
        // it opened plus the grace (2026-12-01 + 7 = 2026-12-08) and the shop is
        // warned until the anchor's own grace runs out. Two days past the anchor
        // it is still inside the window.
        $decision = $this->enforcer->decide($tenant, $open, '2026-12-10');

        self::assertNotNull($decision);
        self::assertSame('grace', $decision['action']);
        self::assertSame('unpaid_invoice', $decision['source']);
        self::assertStringContainsString('Invoice not paid yet', $decision['reason']);
    }

    public function testATrialThatRanOutSuspendsOnceTheGraceIsOver(): void
    {
        $decision = $this->enforcer->decide(
            $this->tenant(['trial_ends' => '2026-11-24']),
            null,
            '2026-12-24'
        );

        self::assertNotNull($decision);
        self::assertSame('suspend', $decision['action']);
        self::assertSame('trial', $decision['source']);
    }

    public function testABusinessWithNothingToMeasureIsLeftAlone(): void
    {
        self::assertNull($this->enforcer->decide($this->tenant(), null, '2026-12-24'));
    }

    public function testAPendingBusinessIsSwitchedOnByItsFirstPayment(): void
    {
        $decision = $this->enforcer->decide(
            $this->tenant(['status' => 'pending_activation']),
            $this->subscription(['status' => 'active', 'period_end' => '2027-01-31']),
            '2026-12-24'
        );

        self::assertNotNull($decision);
        self::assertSame('activate', $decision['action']);
        self::assertSame(9, $decision['subscription_id']);
    }

    public function testAPendingBusinessIsNeverWarnedOrSuspended(): void
    {
        // It cannot trade, so there is nothing to take away: an unpaid period on
        // a shop that has never sold is not a suspension, it is the same fact.
        self::assertNull($this->enforcer->decide(
            $this->tenant(['status' => 'pending_activation']),
            $this->subscription(['status' => 'past_due', 'period_end' => '2026-11-01']),
            '2026-12-24'
        ));

        // …and a pending shop with no agreement and no trial measures nothing.
        self::assertNull($this->enforcer->decide(
            $this->tenant(['status' => 'pending_activation']),
            null,
            '2026-12-24'
        ));
    }

    /* ------------------------------------------------------------------ 07 groups */

    public function testABranchSuspendedWithItsHeadOfficeCarriesTheGroupMarker(): void
    {
        $reason = BillingEnforcer::childSuspensionReason('demo', 'Ended 2026-11-30; grace expired 2026-12-07.');

        self::assertStringStartsWith(BillingEnforcer::GROUP_SUSPEND_PREFIX, $reason);
        self::assertTrue(BillingEnforcer::isGroupSuspension(['status_reason' => $reason]));
    }

    public function testAManualSuspensionIsNeverMistakenForAGroupOne(): void
    {
        // The resume of a group must not lift a decision a person made.
        self::assertFalse(BillingEnforcer::isGroupSuspension(['status_reason' => 'Suspended pending investigation']));
        self::assertFalse(BillingEnforcer::isGroupSuspension(['status_reason' => null]));
    }

    public function testTheGroupReasonStaysInsideTheStatusReasonColumn(): void
    {
        $reason = BillingEnforcer::childSuspensionReason('a-very-long-tenant-key', str_repeat('x', 400));

        self::assertLessThanOrEqual(190, \strlen($reason));
        self::assertTrue(BillingEnforcer::isGroupSuspension(['status_reason' => $reason]));
    }
}
