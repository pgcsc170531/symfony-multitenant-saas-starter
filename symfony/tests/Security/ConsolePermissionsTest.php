<?php

namespace App\Tests\Security;

use App\Security\ConsolePermissionCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * F7.2 — the console's permission rules.
 *
 * The tenant app has had a catalogue since F1.3; the console had none, so any
 * operator cookie could suspend a business. The rule this pins down is the same
 * one PaySync's route filters keep, and the same failure mode:
 *
 *   • `owner` is everything, without a table row — the vendor can never be
 *     locked out of their own console by a missing seed;
 *   • every other role is exactly what the table says, and nothing more;
 *   • a role with no rows gets nothing (fail closed), never "well then, all";
 *   • a permission key nobody defines locks its route instead of opening it.
 */
final class ConsolePermissionsTest extends TestCase
{
    public function testOwnerHoldsEveryPermission(): void
    {
        $granted = ConsolePermissionCatalogue::resolve('owner', []);

        self::assertSame(ConsolePermissionCatalogue::keys(), $granted);
        self::assertContains('console.billing.manage', $granted);
        self::assertContains('console.tenant.manage', $granted);
    }

    public function testARoleIsExactlyWhatTheTableSaysItIs(): void
    {
        $granted = ConsolePermissionCatalogue::resolve('support', ['console.view', 'console.tenant.view']);

        self::assertSame(['console.view', 'console.tenant.view'], $granted);
        self::assertNotContains('console.tenant.manage', $granted);
    }

    public function testARoleWithNoRowsGetsNothing(): void
    {
        self::assertSame([], ConsolePermissionCatalogue::resolve('billing', []));
        self::assertSame([], ConsolePermissionCatalogue::resolve('', []));
        self::assertSame([], ConsolePermissionCatalogue::resolve('operator', []));
    }

    public function testUnknownKeysInTheTableAreIgnored(): void
    {
        $granted = ConsolePermissionCatalogue::resolve('support', [
            'console.view',
            'console.superuser',      // never defined anywhere
            'landlord.tenant.manage', // PaySync's spelling, not ours
        ]);

        self::assertSame(['console.view'], $granted);
    }

    public function testEverySeededRoleKeyExistsInTheCatalogue(): void
    {
        foreach (ConsolePermissionCatalogue::ROLES as $role => $keys) {
            foreach ($keys as $key) {
                self::assertTrue(
                    ConsolePermissionCatalogue::knows($key),
                    'Seeded permission "' . $key . '" for role "' . $role . '" is not in the catalogue.'
                );
            }
        }
    }

    public function testAnUndefinedKeyIsNeverHeldByAnyRole(): void
    {
        self::assertFalse(ConsolePermissionCatalogue::knows('console.delete_everything'));

        $owner = ConsolePermissionCatalogue::resolve('owner', []);

        self::assertNotContains('console.delete_everything', $owner);
    }

    public function testTheRolesKeepTheMoneySeparateFromTheCatalogue(): void
    {
        $billing = ConsolePermissionCatalogue::ROLES['billing'];
        $support = ConsolePermissionCatalogue::ROLES['support'];

        self::assertContains('console.billing.manage', $billing);
        self::assertNotContains('console.tenant.manage', $billing);

        self::assertNotContains('console.billing.manage', $support);
        self::assertNotContains('console.plan.manage', $support);
        self::assertContains('console.tenant.view', $support);
    }
}
