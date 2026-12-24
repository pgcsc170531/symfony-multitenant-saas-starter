<?php

namespace App\Tests\Billing;

use App\Billing\Dunning;
use PHPUnit\Framework\TestCase;

/**
 * F7.3 — the chase stage, without a database.
 *
 * The threshold arithmetic is the part of dunning that goes wrong: too early and
 * the platform chases an invoice that is not due, too late and the last reminder
 * never goes out. `chaseStage()` is the whole rule, so it is one function of the
 * days late.
 */
final class DunningTest extends TestCase
{
    public function testAPromiseOfPaymentIsNotChased(): void
    {
        self::assertSame(0, Dunning::chaseStage(-3));
    }

    public function testDueTodayIsTheFirstChase(): void
    {
        self::assertSame(1, Dunning::chaseStage(0));
        self::assertSame(1, Dunning::chaseStage(2));
    }

    public function testThreeDaysLateIsTheSecondChase(): void
    {
        self::assertSame(2, Dunning::chaseStage(3));
        self::assertSame(2, Dunning::chaseStage(6));
    }

    public function testAWeekLateIsTheLastChaseAndItStaysThere(): void
    {
        self::assertSame(3, Dunning::chaseStage(7));
        self::assertSame(3, Dunning::chaseStage(60));
    }

    public function testTheScheduleIsTheLegacyOne(): void
    {
        self::assertSame([14, 7, 1], Dunning::RENEWAL_DAYS);
        self::assertSame([7, 1], Dunning::TRIAL_SOON_DAYS);
        self::assertSame([0, 3, 7], Dunning::CHASE_DAYS);
    }
}
