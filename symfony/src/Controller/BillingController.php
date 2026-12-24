<?php

declare(strict_types=1);

namespace App\Controller;

use App\Billing\BillingInvoice;
use App\Billing\BillingSettings;
use App\Billing\PaystackGateway;
use App\Billing\PlatformBilling;
use App\Repository\LandlordInvoiceRepository;
use App\Repository\LandlordTenantRepository;
use App\Tenancy\LandlordGate;
use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The gateway's door into Salepoint — reachable without a shop session.
 *
 * Port of `application/controllers/Billing.php`. Only the webhook lives here:
 *
 *   • the customer's BROWSER return goes to the shop's own host
 *     (`/subscription/callback`), because that is where their cookie lives;
 *   • Paystack posts to ONE url for the whole platform, so it posts to the apex.
 *
 * Both paths end in `PlatformBilling::settle()`, which is idempotent on the
 * provider reference — a webhook that arrives after the browser already settled
 * the invoice changes nothing, and answers 200 so Paystack stops retrying.
 *
 * Three refusals, all deliberate:
 *   1. Not the apex host → 404. A shop's domain must never accept payment
 *      callbacks for another shop.
 *   2. No valid HMAC-SHA512 signature over the RAW body → 401. The body is
 *      never re-encoded before hashing, because that changes the bytes.
 *   3. An unknown or foreign reference → 200 "ignored". Answering 4xx would
 *      make Paystack retry an event we will never accept.
 */
final class BillingController extends AbstractController
{
    public function __construct(
        private readonly LandlordGate $gate,
        private readonly PaystackGateway $gateway,
        private readonly PlatformBilling $billing,
        private readonly BillingInvoice $invoices,
        private readonly BillingSettings $settings,
        private readonly LandlordInvoiceRepository $invoiceRepo,
        private readonly LandlordTenantRepository $tenants,
        private readonly Registry $registry,
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
    ) {
    }

    #[Route('/billing/webhook', name: 'billing_webhook', methods: ['POST'])]
    public function webhook(Request $request): Response
    {
        $host = strtolower($request->getHost());

        // Apex only: neither a business host nor the console host answers here.
        if ($host !== strtolower($this->baseDomain) || $this->gate->isConsoleHost($host)) {
            return new Response('Unknown host.', Response::HTTP_NOT_FOUND);
        }

        $raw = (string) $request->getContent();

        if (!$this->gateway->signatureIsValid($raw, $request->headers->get('X-Paystack-Signature'))) {
            return new Response('Invalid signature', Response::HTTP_UNAUTHORIZED);
        }

        $event = json_decode($raw, true);

        if (!\is_array($event) || !isset($event['event'])) {
            return new Response('Unreadable event', Response::HTTP_BAD_REQUEST);
        }

        if ((string) $event['event'] !== 'charge.success') {
            return new Response('Ignored ' . (string) $event['event'], Response::HTTP_OK);
        }

        $data = \is_array($event['data'] ?? null) ? $event['data'] : [];
        $reference = (string) ($data['reference'] ?? '');
        $amount = ((int) ($data['amount'] ?? 0)) / 100;
        $fee = ((int) ($data['fees'] ?? 0)) / 100;

        $parsed = $this->gateway->parseReference($reference);

        if ($parsed === null) {
            return new Response('Not one of our references', Response::HTTP_OK);
        }

        [$invoiceId, $token] = $parsed;
        $invoice = $this->invoiceRepo->get($invoiceId);

        if ($invoice === null || substr((string) $invoice['public_token'], 0, 10) !== $token) {
            return new Response('Unknown invoice', Response::HTTP_OK);
        }

        $tenantId = (int) $invoice['tenant_id'];
        $outstanding = $this->invoices->outstanding($invoice);

        if (round($amount, 2) + 0.01 < $outstanding) {
            // Money arrived that does not cover the invoice. Recorded as a part
            // payment (the console needs to see it), and reported to the console
            // as a mismatch rather than pretending the period was bought.
            $this->billing->settle($tenantId, $invoiceId, $reference, date('Y-m-d'), 'card', $amount);
            $this->notice($tenantId, $invoiceId, 'gateway_mismatch', 'failed', sprintf(
                'Webhook verified %s against %s outstanding (%s)',
                number_format($amount, 2),
                number_format($outstanding, 2),
                $reference
            ));

            return new Response('Amount does not cover the invoice', Response::HTTP_BAD_REQUEST);
        }

        $result = $this->billing->settle($tenantId, $invoiceId, $reference, date('Y-m-d'), 'card', $amount);

        if ($fee > 0 && !empty($result['ok'])) {
            $this->invoiceRepo->recordGatewayFee($invoiceId, $fee);
        }

        // A replay answers 200: the invoice is already paid, which is the state
        // this event was trying to reach.
        $ok = !empty($result['ok']) || (string) ($result['invoice']['status'] ?? '') === 'paid';

        return new Response($ok ? 'Payment recorded.' : (string) ($result['message'] ?? 'Ignored'), $ok ? Response::HTTP_OK : Response::HTTP_BAD_REQUEST);
    }

    /** One line in `billing_notices`, so a mismatch is visible on the console. */
    private function notice(int $tenantId, int $invoiceId, string $notice, string $status, string $detail): void
    {
        try {
            $this->registry()->insert('billing_notices', [
                'tenant_id' => $tenantId,
                'invoice_id' => $invoiceId,
                'notice' => $notice,
                'channel' => 'webhook',
                'sent_to' => '',
                'status' => $status,
                'detail' => $detail,
                'created_datetime' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {
            // A notice about a problem must not become a second problem.
        }
    }

    private function registry(): Connection
    {
        // The registry is the one database a webhook may write: it has no tenant.
        return $this->registry->landlordConnection();
    }
}
