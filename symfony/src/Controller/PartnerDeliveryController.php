<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Json;
use App\Http\RateLimiter;
use App\Repository\AgencyRepository;
use App\Repository\ShopadminRepository;
use App\Branch\BranchTokenAuth;
use App\Tenancy\TenantContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * 10 §4.1 — the shop's partner API for deliveries.
 *
 * The one door through which an agency that accepted a delivery may read the
 * customer's details and report what its rider did. Authentication is the
 * `grade='delivery'` link token (`BranchTokenAuth`): the token names ONE shop and
 * ONE agency, so a caller cannot name another shop and read its customer.
 *
 * What the registry never holds is here and only here: the customer's name,
 * phone and address. The agency gets them after accepting, never before.
 */
final class PartnerDeliveryController extends AbstractController
{
    public function __construct(
        private readonly BranchTokenAuth $auth,
        private readonly AgencyRepository $agency,
        private readonly ShopadminRepository $orders,
        private readonly TenantContext $tenant,
        private readonly RateLimiter $limiter,
    ) {
    }

    /** The delivery details of one request — after the agency accepted it. */
    #[Route('/api/partner/delivery/{id}', name: 'api_partner_delivery', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function details(Request $request, int $id): JsonResponse
    {
        $authorised = $this->authorise($request, 'delivery:read');

        if ($authorised instanceof JsonResponse) {
            return $authorised;
        }

        $delivery = $this->agency->request($id);

        if ($delivery === null || (int) $delivery['shop_tenant_id'] !== $this->shopTenantId()) {
            return Json::fail('No such delivery.', [], Json::NOT_FOUND);
        }

        if ((int) ($delivery['agency_tenant_id'] ?? 0) !== (int) $authorised['agency_id']) {
            return Json::fail('That delivery belongs to another agency.', [], Json::FORBIDDEN);
        }

        $order = $this->orders->getOrder((int) $delivery['order_id']);

        if ($order === null) {
            return Json::fail('The order no longer exists.', [], Json::NOT_FOUND);
        }

        return Json::ok([
            'id' => $id,
            'order_number' => (string) $delivery['order_number'],
            'status' => (string) $delivery['status'],
            'customer_name' => (string) ($order['customer_name'] ?? ''),
            'customer_mobile' => (string) ($order['customer_mobile'] ?? ''),
            'delivery_address' => (string) ($order['delivery_address'] ?? ''),
            'delivery_city' => (string) ($order['delivery_city'] ?? ''),
            'cash_on_delivery' => (string) ($order['payment_mode'] ?? '') === 'cod',
            'total' => (string) ($order['grandtotal'] ?? '0.00'),
        ]);
    }

    /**
     * What the rider did: picked → the shop's order is `shipped`; delivered →
     * `delivered`; failed → the order goes back to `processing` so the shop can
     * send it again.
     */
    #[Route('/api/partner/delivery/{id}/status', name: 'api_partner_delivery_status', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function status(Request $request, int $id): JsonResponse
    {
        $authorised = $this->authorise($request, 'delivery:status');

        if ($authorised instanceof JsonResponse) {
            return $authorised;
        }

        $delivery = $this->agency->request($id);

        if ($delivery === null || (int) $delivery['shop_tenant_id'] !== $this->shopTenantId()) {
            return Json::fail('No such delivery.', [], Json::NOT_FOUND);
        }

        if ((int) ($delivery['agency_tenant_id'] ?? 0) !== (int) $authorised['agency_id']) {
            return Json::fail('That delivery belongs to another agency.', [], Json::FORBIDDEN);
        }

        $input = json_decode((string) $request->getContent(), true);
        $status = (string) (\is_array($input) ? ($input['status'] ?? '') : '');

        if (!\in_array($status, ['picked', 'delivered', 'failed'], true)) {
            return Json::fail('Unknown status.', [], Json::BAD_REQUEST);
        }

        $orderId = (int) $delivery['order_id'];

        match ($status) {
            'picked' => $this->orders->markShipped($orderId, 0),
            'delivered' => $this->orders->markDelivered($orderId, 0),
            default => $this->orders->assignShipper($orderId, 0, 0),
        };

        return Json::ok(['id' => $id, 'order_id' => $orderId, 'status' => $status]);
    }

    /* -------------------------------------------------------------------- helpers */

    /**
     * The caller must be an agency holding an active `delivery` link to THIS
     * shop, with the scope the endpoint needs.
     *
     * @return array{agency_id:int}|JsonResponse
     */
    private function authorise(Request $request, string $scope): array|JsonResponse
    {
        $result = $this->auth->authorize($request, $scope);

        if (empty($result['ok'])) {
            return Json::fail('Unauthorised: ' . (string) ($result['reason'] ?? 'token refused'), [], Json::UNAUTHENTICATED);
        }

        if ((string) ($result['grade'] ?? '') !== 'delivery') {
            return Json::fail('This token is not a delivery link.', [], Json::FORBIDDEN);
        }

        $peerId = $this->agency->tenantId((string) ($result['peer_key'] ?? ''));

        if ($peerId <= 0) {
            return Json::fail('Unknown agency.', [], Json::FORBIDDEN);
        }

        // A4 — a bearer link has no session either. Four a second sustained is
        // generous for a courier's phone and cheap to refuse.
        $throttle = $this->limiter->hit('partner-delivery:a' . $peerId, 240, 60);

        if (!$throttle['allowed']) {
            return Json::fail(
                'Too many requests from this link. Try again shortly.',
                [],
                Json::TOO_MANY,
                ['retry_after' => $throttle['retry_after']]
            );
        }

        return ['agency_id' => $peerId];
    }

    private function shopTenantId(): int
    {
        return $this->agency->tenantId($this->tenant->key());
    }
}
