<?php

namespace App\Tests\Agency;

use PHPUnit\Framework\TestCase;

/**
 * 10 §7 A4 — the isolation sweep, as a drift guard.
 *
 * The rule the delivery tier has to keep: **an agency never reads a shop's
 * books.** Its portal, its rider page and the partner API talk to the registry
 * (`tenants`, `delivery_requests`, `tenant_links`, `tenant_domains`, the
 * agency's own `jobs`/`riders`/`agency_documents`/`agency_endorsements`) and
 * nothing else. When a shop's order does have to move — a rider tapping
 * "delivered" — that happens on the shop's side through the shop's own
 * repository, because the shop asked for the delivery.
 *
 * This test reads the source of the whole tier and fails if a query ever names
 * a shop table, so the rule cannot be eroded one convenient lookup at a time.
 * The runtime half of the sweep (a shop host 404s `/agency`, an agency host
 * 404s `/dashboard` and the partner API refuses another agency's delivery) is
 * walked in the browser by `tests/e2e/agency.spec.ts`.
 */
final class AgencyIsolationTest extends TestCase
{
    /** The tier's own three doors plus the partner API. */
    private const SURFACE = [
        'src/Controller/AgencyController.php',
        'src/Controller/AgencySignupController.php',
        'src/Controller/RiderController.php',
        'src/Controller/PartnerDeliveryController.php',
        'src/Repository/AgencyRepository.php',
    ];

    /** Tables that hold a shop's trading data. */
    private const SHOP_TABLES = [
        'orders', 'order_items', 'order_payments', 'products', 'product_category',
        'customers', 'customer_ledger', 'expenses', 'expense_order', 'suppliers',
        'purchase_order', 'purchase_order_items', 'gift_card', 'stock_transfer',
        'stock_take', 'sales', 'payments', 'outlets',
    ];

    /**
     * Every `FROM x` / `JOIN x` / `INTO x` / `UPDATE x` in a file, lower-cased.
     *
     * @return list<string>
     */
    private function tablesNamedIn(string $file): array
    {
        $path = \dirname(__DIR__, 2) . '/' . $file;
        self::assertFileExists($path, $file . ' is part of the tier');

        preg_match_all(
            '/\b(?:FROM|JOIN|INTO|UPDATE)\s+`?([a-z_][a-z0-9_]*)`?/i',
            (string) file_get_contents($path),
            $matches
        );

        return array_map('strtolower', $matches[1]);
    }

    public function testNoAgencySurfaceNamesAShopTable(): void
    {
        foreach (self::SURFACE as $file) {
            foreach ($this->tablesNamedIn($file) as $table) {
                self::assertNotContains(
                    $table,
                    self::SHOP_TABLES,
                    $file . ' queries `' . $table . '` — the agency tier reads the registry, never a shop\'s books'
                );
            }
        }
    }

    public function testEveryAgencySurfaceIsAGenuinelyScopedFile(): void
    {
        // The sweep is only worth anything if it is looking at the whole tier.
        foreach (self::SURFACE as $file) {
            self::assertFileExists(\dirname(__DIR__, 2) . '/' . $file);
        }
    }

    public function testThePartnerApiAnswersOnlyTheAgencyThatAccepted(): void
    {
        // A bearer link must not be able to move another agency's job: the
        // controller reconciles the link's agency against the request's.
        $source = (string) file_get_contents(
            \dirname(__DIR__, 2) . '/src/Controller/PartnerDeliveryController.php'
        );

        self::assertStringContainsString('agency_tenant_id', $source);
        self::assertStringContainsString('belongs to another agency', $source);

        // …and it is scoped to the shop that asked, too.
        self::assertStringContainsString('shop_tenant_id', $source);
    }

    public function testEveryAgencyEndpointGoesThroughTheHostGuard(): void
    {
        // `/api/agency` is on the shared path list, so the portal's own guard is
        // what stops a shop host from calling it: every public action in the
        // controller must ask `portalUser()` first (it 404s on a shop host).
        $source = (string) file_get_contents(
            \dirname(__DIR__, 2) . '/src/Controller/AgencyController.php'
        );

        $methods = preg_split('/\n    public function /', $source);
        array_shift($methods); // the class before the first method

        self::assertNotEmpty($methods);

        foreach ($methods as $body) {
            $name = substr($body, 0, (int) strpos($body, '('));

            if (str_starts_with($name, '__')) {
                continue; // the constructor
            }

            self::assertStringContainsString(
                '$this->portalUser(',
                $body,
                'AgencyController::' . $name . '() does not call portalUser() — a shop host could reach it'
            );
        }
    }

    public function testTheAgencySurfaceIsAgencyHostOnly(): void
    {
        // `/agency`, `/r/{token}` and `/api/rider/*` must be refused on a shop
        // host — the tenant subscriber is the one place that decides it.
        $source = (string) file_get_contents(
            \dirname(__DIR__, 2) . '/src/Tenancy/TenantSubscriber.php'
        );

        self::assertStringContainsString("'/agency'", $source);
        self::assertStringContainsString("'/r'", $source);
        self::assertStringContainsString("'/api/rider/'", $source);
        self::assertStringContainsString('assertSurface', $source);
    }
}
