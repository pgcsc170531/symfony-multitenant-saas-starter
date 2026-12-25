<?php

namespace App\Tenancy;

use App\Domains\DomainRedirect;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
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
        static $shared = ['/', '/auth', '/subscription', '/help', '/locale', '/health', '/api/agency', '/favicon.ico',
            // 08 §6 — Caddy's on-demand TLS ask. It is answered on whatever host
            // the certificate authority reaches, because the answer is about a
            // hostname, not about the host that asked.
            '/api/domains/allowed'];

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

            // 08 §4 (E7) — the platform subdomain steps aside for the business's
            // own domain, once that domain is the main address and has a
            // certificate. Reads only: a 301 on a POST would drop the body.
            if (!$tenant->isAgency() && $host === strtolower($tenant->key . '.' . trim($this->baseDomain, '.'))) {
                $target = DomainRedirect::target(
                    $this->registry->primaryCustomDomain($tenant->key),
                    $host,
                    $request->getMethod(),
                    (string) $request->getPathInfo(),
                    (string) $request->getQueryString(),
                    $this->baseDomain,
                    $tenant->key
                );

                if ($target !== null) {
                    $event->setResponse(new RedirectResponse($target, 301));

                    return;
                }
            }

            $this->context->set($tenant);
        } catch (RegistryUnavailableException $e) {
            throw new ServiceUnavailableHttpException(null, 'The registry could not be read.', $e);
        }
    }
}
