<?php

namespace App\Tests\Security;

use App\Tenancy\LandlordGate;
use PHPUnit\Framework\TestCase;

/**
 * F7.1 — the line between the two tiers.
 *
 * A console host serves the console and nothing else; a business host serves the
 * business app and 404s every console path. These are the two rules the CI3
 * `TenantGate` hook enforced, and they are the reason a direct URL can never
 * reach the other tier.
 */
final class LandlordGateTest extends TestCase
{
    private function gate(): LandlordGate
    {
        return new LandlordGate('app.localhost, admin.salepoint.test');
    }

    public function testAConsoleHostIsMatchedIgnoringCaseAndPort(): void
    {
        self::assertTrue($this->gate()->isConsoleHost('app.localhost'));
        self::assertTrue($this->gate()->isConsoleHost('APP.LOCALHOST'));
        self::assertTrue($this->gate()->isConsoleHost('app.localhost:8091'));
        self::assertTrue($this->gate()->isConsoleHost('admin.salepoint.test'));
    }

    public function testABusinessHostIsNeverAConsoleHost(): void
    {
        self::assertFalse($this->gate()->isConsoleHost('demo.localhost'));
        self::assertFalse($this->gate()->isConsoleHost('acme.localhost'));
        self::assertFalse($this->gate()->isConsoleHost('localhost'));
        self::assertFalse($this->gate()->isConsoleHost(''));
    }

    public function testTheConsoleOwnsTheDoorItsScreensAndItsApi(): void
    {
        self::assertTrue($this->gate()->isConsolePath('/console'));
        self::assertTrue($this->gate()->isConsolePath('/landlord'));
        self::assertTrue($this->gate()->isConsolePath('/landlord/'));
        self::assertTrue($this->gate()->isConsolePath('/landlord/login'));
        self::assertTrue($this->gate()->isConsolePath('/landlord/tenants'));
        self::assertTrue($this->gate()->isConsolePath('/api/landlord/health'));
        self::assertTrue($this->gate()->isConsolePath('/LANDLORD/Login'));
    }

    public function testBusinessPathsAreNotConsolePaths(): void
    {
        self::assertFalse($this->gate()->isConsolePath('/'));
        self::assertFalse($this->gate()->isConsolePath('/dashboard'));
        self::assertFalse($this->gate()->isConsolePath('/landlords'));
        self::assertFalse($this->gate()->isConsolePath('/landlordish/x'));
        self::assertFalse($this->gate()->isConsolePath('/consoles'));
        self::assertFalse($this->gate()->isConsolePath('/api/landlordx/health'));
    }
}
