<?php

declare(strict_types=1);

namespace App\Health;

use App\Repository\LandlordTenantRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Replays one recorded failure to answer "is it still broken?".
 *
 * The console has no server log to read, and it will not guess from a stale
 * row: the only honest answer is to send the request again through the same
 * kernel a customer's browser hits, and look at the status code that comes
 * back. A route that now answers below 500 no longer throws.
 *
 * Deliberately narrow — this is a diagnostic tap, not a crawler:
 *   • GET and HEAD only. Replaying a write could book something twice, so a
 *     POST row is reported as "not replayed" instead of being sent;
 *   • the host the failure was recorded on, and no other;
 *   • the answer is a status code, never the page body;
 *   • it never changes the row's counters — a re-check is not a hit.
 */
final class RouteProbe
{
    public function __construct(
        private readonly HttpKernelInterface $kernel,
        private readonly LandlordTenantRepository $tenants,
    ) {
    }

    /**
     * The hostname the failure came in on, or null when the row cannot say.
     *
     * @param array<string,mixed> $row an `app_errors` row
     */
    public function host(array $row): ?string
    {
        $host = trim((string) ($row['host'] ?? ''));

        if ($host === '') {
            // Rows written before the host column existed: the writer fell back
            // to the request host there, and a bare tenant key is turned back
            // into its primary domain.
            $key = trim((string) ($row['tenant_key'] ?? ''));
            $host = str_contains($key, '.') ? $key : $this->primaryDomain($key);
        }

        $host = strtolower(trim($host));

        return $host === '' ? null : $host;
    }

    /**
     * @param  array<string,mixed> $row an `app_errors` row
     * @return array{status:?int,reason:?string} reason: 'not_replayable' | 'no_host' | null
     */
    public function probe(array $row): array
    {
        $method = strtoupper(trim((string) ($row['method'] ?? 'GET')));
        $route = trim((string) ($row['route'] ?? ''));

        if (!\in_array($method, ['GET', 'HEAD'], true)
            || $route === '' || $route === 'cli' || !str_starts_with($route, '/')
        ) {
            return ['status' => null, 'reason' => 'not_replayable'];
        }

        $host = $this->host($row);

        if ($host === null) {
            return ['status' => null, 'reason' => 'no_host'];
        }

        try {
            // MAIN_REQUEST so the tenant subscriber resolves the business
            // exactly as it does for a customer's browser.
            $response = $this->kernel->handle(
                Request::create('http://' . $host . $route, 'GET'),
                HttpKernelInterface::MAIN_REQUEST
            );

            return ['status' => $response->getStatusCode(), 'reason' => null];
        } catch (\Throwable) {
            // The kernel itself gave up: that is a 500 for the caller.
            return ['status' => 500, 'reason' => null];
        }
    }

    private function primaryDomain(string $tenantKey): string
    {
        if ($tenantKey === '') {
            return '';
        }

        $tenant = $this->tenants->byKey($tenantKey);

        if ($tenant === null) {
            return '';
        }

        foreach ($this->tenants->domains((int) $tenant['id']) as $domain) {
            $host = trim((string) ($domain['host'] ?? ''));

            if ($host !== '') {
                return $host;
            }
        }

        return '';
    }
}
