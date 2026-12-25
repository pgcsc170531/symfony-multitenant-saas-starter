<?php

declare(strict_types=1);

namespace App\Tests\Domain;

use App\Domains\DomainRedirect;
use PHPUnit\Framework\TestCase;

/**
 * 08 §4 (E7) — when `<key>.<base>` must step aside for the business's own
 * domain, and when it must not.
 *
 * The redirect is the most destructive thing the platform can do to a working
 * shop, so every "no" here is a rule that has to keep holding: a half-issued
 * certificate, a write, an API client, a second custom host.
 */
final class DomainRedirectTest extends TestCase
{
    private const BASE = 'salepoint.ng';

    /** @return array<string,mixed> the tenant's main custom domain, ready to serve */
    private function issued(): array
    {
        return ['host' => 'shop.example.com', 'status' => 'active', 'ssl_status' => 'issued'];
    }

    private function target(?array $primary, string $host = 'demo.salepoint.ng', string $method = 'GET', string $path = '/dashboard', string $query = ''): ?string
    {
        return DomainRedirect::target($primary, $host, $method, $path, $query, self::BASE, 'demo');
    }

    public function testTheSubdomainStepsAsideOnceTheDomainIsTheMainAddress(): void
    {
        self::assertSame(
            'https://shop.example.com/dashboard',
            $this->target($this->issued())
        );
    }

    public function testThePathAndQuerySurviveTheHop(): void
    {
        self::assertSame(
            'https://shop.example.com/sales/list?page=3&status=paid',
            $this->target($this->issued(), path: '/sales/list', query: 'page=3&status=paid')
        );
    }

    public function testABusinessWithNoDomainOfItsOwnIsNeverSentAnywhere(): void
    {
        self::assertNull($this->target(null));
    }

    public function testAnUnprovenDomainIsNotRedirectedTo(): void
    {
        $pending = $this->issued();
        $pending['status'] = 'pending';

        self::assertNull($this->target($pending));
    }

    public function testNoRedirectBeforeTheCertificateIsIssued(): void
    {
        foreach (['none', 'pending', 'failed'] as $ssl) {
            $row = $this->issued();
            $row['ssl_status'] = $ssl;

            self::assertNull($this->target($row), 'ssl_status=' . $ssl . ' must not redirect');
        }
    }

    public function testOnlyThePlatformSubdomainRedirects(): void
    {
        // Already on the custom domain: that is where the redirect would go.
        self::assertNull($this->target($this->issued(), host: 'shop.example.com'));

        // A second custom host keeps serving rather than bouncing to the first.
        self::assertNull($this->target($this->issued(), host: 'other.example.com'));
    }

    public function testAWriteIsNeverRedirected(): void
    {
        // A 301 on a POST becomes a GET and drops the body — a till would lose
        // the sale rather than move it.
        self::assertNull($this->target($this->issued(), method: 'POST', path: '/pos/save'));
        self::assertNull($this->target($this->issued(), method: 'PUT'));
        self::assertNull($this->target($this->issued(), method: 'DELETE'));

        // Reads do redirect, including a HEAD probe.
        self::assertNotNull($this->target($this->issued(), method: 'GET'));
        self::assertNotNull($this->target($this->issued(), method: 'HEAD'));
    }

    public function testMachinesAreNotRedirected(): void
    {
        foreach (['/api/sales', '/api/partner/delivery/1/status', '/health', '/assets/css/app.css', '/favicon.ico'] as $path) {
            self::assertNull($this->target($this->issued(), path: $path), $path . ' is not a person');
        }
    }

    public function testTheRootStillRedirects(): void
    {
        self::assertSame('https://shop.example.com/', $this->target($this->issued(), path: ''));
    }
}
