<?php

declare(strict_types=1);

namespace App\Agency;

use App\Repository\AgencyRepository;

/**
 * 10 §4.1 step 5 — the agency telling the shop what its rider did.
 *
 * The agency never writes the shop's database: it calls the one endpoint the
 * shop exposes for this (`POST /api/partner/delivery/{id}/status`), presenting
 * the token of the delivery link between the two. The shop's order stays the
 * source of truth for whether the customer has the parcel.
 *
 * The port comes from the link's own host resolution, so the one-port rule is
 * kept: a shop on `<key>.<base>:8091` is called on 8091.
 */
final class ShopDeliveryClient
{
    public function __construct(private readonly AgencyRepository $agency)
    {
    }

    /**
     * The port the platform answers on, taken from the request that is running:
     * one port everywhere (AGENTS §2.1), so a link without it is a dead link.
     */
    private function portSuffix(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');

        return str_contains($host, ':') ? ':' . explode(':', $host, 2)[1] : ':8091';
    }

    /**
     * @param array<string,mixed> $request the `delivery_requests` row
     */
    public function pushStatus(int $agencyTenantId, array $request, string $status, string $note = ''): bool
    {
        $shopTenantId = (int) ($request['shop_tenant_id'] ?? 0);
        $credentials = $shopTenantId > 0 ? $this->agency->deliveryCredentials($agencyTenantId, $shopTenantId) : null;

        if ($credentials === null) {
            return false;
        }

        $host = $credentials['host'];
        $url = 'http://' . $host . $this->portSuffix()
            . '/api/partner/delivery/' . (int) $request['id'] . '/status';

        $payload = json_encode(['status' => $status, 'note' => $note], JSON_THROW_ON_ERROR);

        $curl = curl_init($url);

        if ($curl === false) {
            return false;
        }

        curl_setopt_array($curl, [
            \CURLOPT_POST => true,
            \CURLOPT_POSTFIELDS => $payload,
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_TIMEOUT => 6,
            \CURLOPT_CONNECTTIMEOUT => 4,
            \CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $credentials['token'],
                'Accept: application/json',
            ],
        ]);

        $body = curl_exec($curl);
        $code = (int) curl_getinfo($curl, \CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($code < 200 || $code >= 300 || !\is_string($body)) {
            return false;
        }

        $decoded = json_decode($body, true);

        return \is_array($decoded) && (bool) ($decoded['ok'] ?? false);
    }
}
