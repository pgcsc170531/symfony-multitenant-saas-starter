<?php

namespace App\Tenancy;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The line between the two tiers: a console host serves the platform console
 * and nothing else, a business host serves the business app and nothing else.
 *
 * Faithful port of the first rule in `application/hooks/TenantGate.php`:
 *
 *   • console host  → only `/console`, `/landlord/**` and `/api/landlord/**`
 *   • business host → those paths are a 404
 *
 * Without it a direct URL could reach the other tier, and a console page could
 * be opened with a business session (or the other way round).
 */
final class LandlordGate
{
    public function __construct(
        #[Autowire('%env(SP_LANDLORD_HOSTS)%')] private readonly string $landlordHosts,
    ) {
    }

    /** Is this the host the platform console answers on (`SP_LANDLORD_HOSTS`)? */
    public function isConsoleHost(string $host): bool
    {
        $host = strtolower(trim(explode(':', trim($host))[0]));

        if ($host === '') {
            return false;
        }

        foreach (array_filter(array_map('trim', explode(',', $this->landlordHosts))) as $consoleHost) {
            if ($host === strtolower($consoleHost)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Is this path part of the console? `/landlord` is the door (the legacy
     * `Console` controller), `/landlord/**` are its screens and
     * `/api/landlord/**` its writes and probes.
     */
    public function isConsolePath(string $path): bool
    {
        $path = '/' . ltrim(strtolower($path), '/');

        return $path === '/console'
            || str_starts_with($path, '/console/')
            || $path === '/landlord'
            || str_starts_with($path, '/landlord/')
            || $path === '/api/landlord'
            || str_starts_with($path, '/api/landlord/');
    }
}
