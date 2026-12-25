<?php

namespace App\Tests\Security;

use App\Http\RateLimiter;
use PHPUnit\Framework\TestCase;

/**
 * 10 §7 A4 — the throttle's one piece of arithmetic.
 *
 * `hit()` needs the registry, so what is pinned here is the window it counts
 * in: a slot aligned to the epoch that neither drifts nor lands in the future.
 * The guard that matters (a script cannot guess a six-digit code, a signup
 * form cannot be posted in a loop) is walked over HTTP by
 * `tests/e2e/agency.spec.ts`.
 */
final class RateLimiterTest extends TestCase
{
    public function testASlotIsAlignedToTheEpoch(): void
    {
        self::assertSame(0, RateLimiter::windowAt(0, 900));
        self::assertSame(900, RateLimiter::windowAt(900, 900));
        self::assertSame(900, RateLimiter::windowAt(1799, 900));
        self::assertSame(1800, RateLimiter::windowAt(1800, 900));
    }

    public function testTwoMomentsInTheSameSlotAreTheSameSlot(): void
    {
        $now = 1_700_000_000;

        self::assertSame(
            RateLimiter::windowAt($now, 3600),
            RateLimiter::windowAt($now + 30, 3600),
            'a burst inside one window must count against one window'
        );
    }

    public function testASlotIsNeverInTheFuture(): void
    {
        foreach ([1, 7, 59, 600, 86400] as $seconds) {
            foreach ([1_700_000_000, 1_700_000_001, 1_700_000_500] as $now) {
                self::assertLessThanOrEqual($now, RateLimiter::windowAt($now, $seconds));
            }
        }
    }

    public function testASillyWindowStillGivesAWholeSecond(): void
    {
        self::assertSame(1_700_000_000, RateLimiter::windowAt(1_700_000_000, 0));
    }
}
