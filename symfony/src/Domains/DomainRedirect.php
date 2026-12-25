<?php

declare(strict_types=1);

namespace App\Domains;

/**
 * 08 §4 (E7) — `<key>.<base>` 301s to the business's own domain once that
 * domain is the main address.
 *
 * The rule is deliberately narrow, because a redirect is the most destructive
 * thing a platform can do to a working shop:
 *
 *   • **only the platform subdomain redirects.** Somebody on the custom domain
 *     is already where they should be, and a custom domain that is not the
 *     primary must keep serving.
 *   • **only when the certificate is issued.** Sending a customer to an address
 *     whose HTTPS is not up yet converts a working shop into a browser warning.
 *   • **only GET/HEAD.** A 301 on a POST silently becomes a GET and drops the
 *     body: a till sending a sale would lose it. Writes keep working on the
 *     subdomain they already use.
 *   • **never the API or the health probe.** A JSON client (the offline till,
 *     the rider page, the partner API) is not a person with a browser; a
 *     redirect would be read as a broken endpoint.
 *
 * Pure on purpose: what is allowed is the thing that must not drift, so it is
 * unit-tested without a router or a database.
 */
final class DomainRedirect
{
    /** Paths that are machines, not people. */
    private const MACHINE_PREFIXES = ['/api/', '/health', '/favicon.ico', '/assets/', '/assets.php'];

    /**
     * @param array<string,mixed>|null $primary the tenant's `tenant_domains` row for its main custom host
     * @param string                   $requestHost the host this request arrived on
     * @param string                   $method      the HTTP method
     * @param string                   $path        the path, e.g. `/dashboard`
     * @param string                   $query       the query string without the `?`
     * @param string                   $baseDomain  the platform's base domain
     * @param string                   $tenantKey   the tenant's key (its subdomain label)
     *
     * @return string|null the absolute URL to 301 to, or null to serve normally
     */
    public static function target(
        ?array $primary,
        string $requestHost,
        string $method,
        string $path,
        string $query,
        string $baseDomain,
        string $tenantKey
    ): ?string {
        if ($primary === null) {
            return null;
        }

        $host = strtolower((string) ($primary['host'] ?? ''));

        if ($host === '' || $host === strtolower($requestHost)) {
            return null;
        }

        // Only a domain that is really served and really certificated.
        if ((string) ($primary['status'] ?? '') !== 'active' || (string) ($primary['ssl_status'] ?? '') !== 'issued') {
            return null;
        }

        // Only the platform subdomain redirects, never a second custom host.
        $platformHost = strtolower($tenantKey . '.' . trim($baseDomain, '.'));

        if (strtolower($requestHost) !== $platformHost) {
            return null;
        }

        if (!\in_array(strtoupper($method), ['GET', 'HEAD'], true)) {
            return null;
        }

        $path = $path === '' ? '/' : $path;

        foreach (self::MACHINE_PREFIXES as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return null;
            }
        }

        return 'https://' . $host . $path . ($query !== '' ? '?' . $query : '');
    }
}
