<?php

namespace App\Tenancy;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Resolves the tenant for every request before anything else runs.
 *
 * The Symfony replacement for `application/hooks/TenantBoot.php` (pre_system):
 * same precedence, same fail-closed behaviour, but it writes to a service
 * instead of defining constants (docs/migration/03 §2).
 */
final class TenantSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Registry $registry,
        private readonly TenantContext $context,
        private readonly LandlordGate $gate,
        #[Autowire('%env(SP_DEMO_TENANT)%')] private readonly string $demoKey,
        #[Autowire('%env(SP_DEMO_DB)%')] private readonly string $demoDb,
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Priority 100: before routing and before any controller.
        return [KernelEvents::REQUEST => [['onRequest', 100]]];
    }

    /**
     * 10 §6 — which surface a tenant may reach.
     *
     * Paths every tenant needs (sign-in, the subscription desk, help, assets)
     * are allowed on both; everything else belongs to one tier only.
     */
    private function assertSurface(\App\Tenancy\Tenant $tenant, string $path): void
    {
        static $shared = ['/', '/auth', '/subscription', '/help', '/locale', '/health', '/api/agency', '/favicon.ico'];

        if ($path === '/') {
            return;
        }

        foreach ($shared as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return;
            }
        }

        // The agency's own surface: the portal and the rider's phone page (10 §7).
        $isAgencyPath = $path === '/agency' || str_starts_with($path, '/agency/')
            || $path === '/r' || str_starts_with($path, '/r/')
            || str_starts_with($path, '/api/rider/');

        if ($tenant->isAgency() ? !$isAgencyPath : $isAgencyPath) {
            throw new NotFoundHttpException('This host does not serve that part of the application.');
        }
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $host = strtolower($request->getHost());
        $consolePath = $this->gate->isConsolePath($request->getPathInfo());

        // The platform console has its own host and its own auth (docs 03 §8).
        // It is not a tenant: the console owns its paths and nothing else is
        // reachable there — the business app must not answer on the console
        // host, and the console must not answer on a business host.
        if ($this->gate->isConsoleHost($host)) {
            if (!$consolePath) {
                throw new NotFoundHttpException('This host serves the platform console only.');
            }

            return;
        }

        if ($consolePath) {
            throw new NotFoundHttpException('Unknown host.');
        }

        try {
            // Bare domain (and anything not tenant-shaped) = the demo tenant,
            // exactly as CI3's TenantBoot does on the hosted origin.
            if ($host === $this->baseDomain || $host === '') {
                $this->context->set($this->registry->demo($this->demoKey, $this->demoDb));

                return;
            }

            $tenant = $this->registry->byHost($host);

            if ($tenant === null) {
                // Unknown host: neutral 404 to the JSON listener. Never a wildcard
                // default — an unregistered host must not see somebody's books.
                throw new NotFoundHttpException('Unknown host.');
            }

            // 10 §6 — the tier decides the surface. A delivery agency has no
            // shop back office, and a shop never serves the agency portal: each
            // answers 404 for the other's paths rather than a login screen that
            // leads nowhere.
            $this->assertSurface($tenant, (string) $request->getPathInfo());

            $this->context->set($tenant);
        } catch (RegistryUnavailableException $e) {
            throw new ServiceUnavailableHttpException(null, 'The registry could not be read.', $e);
        }
    }
}
