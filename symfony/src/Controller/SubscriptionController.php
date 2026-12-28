<?php

declare(strict_types=1);

namespace App\Controller;

use App\Billing\BillingInvoice;
use App\Billing\BillingNotifier;
use App\Billing\BillingSettings;
use App\Billing\PaystackGateway;
use App\Billing\PlatformBilling;
use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\LandlordClaimRepository;
use App\Repository\LandlordInvoiceRepository;
use App\Repository\LandlordPlanRepository;
use App\Repository\LandlordSubscriptionRepository;
use App\Repository\LandlordTenantRepository;
use App\Security\Ci3SessionBridge;
use App\Security\SessionUser;
use App\Tenancy\TenantContext;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F7.5 — the shop's billing desk.
 *
 * Port of `application/controllers/Subscription.php` (the transfer path; the
 * Paystack card path is the next slice). This is the page the subscription gate
 * points at when a read-only business tries to save something: it shows the plan,
 * the period, what is owed, where to transfer it — and lets the shop say "I have
 * paid this" with the bank reference and a slip.
 *
 * A claim is a REPORT, not a payment: the console confirms it against the bank
 * (`/landlord/claims`), and only then does the invoice settle and the shop go
 * live again. Nothing on this page marks an invoice paid.
 *
 * The desk stays reachable while the shop is read-only — paying is the way out
 * (`TenantReadOnlySubscriber` allows the `/subscription` prefix).
 */
final class SubscriptionController extends AbstractController
{
    /** 4 MB: enough for a phone photo of a slip, not for a photo library. */
    private const MAX_PROOF_BYTES = 4 * 1024 * 1024;

    private const STRINGS = [
        'billing_and_plan', 'your_plan', 'no_active_plan', 'plan_period',
        'outstanding_balance', 'due_on', 'invoice', 'amount', 'reference', 'note',
        'transfer', 'submit', 'subscription', 'dashboard', 'close',
        'billing_pay_hint', 'billing_pay_hint_nobank', 'billing_bank_details',
        'billing_claim_submit',
        'billing_claim_sent', 'billing_claim_waiting', 'billing_claim_proof',
        'billing_claim_amount', 'billing_claim_over', 'billing_claim_reference',
        'billing_claim_pending', 'billing_claim_invoice', 'billing_claim_settled',
        'billing_claim_proof_type', 'billing_claim_proof_size', 'billing_nothing_owed',
        'billing_claims_history', 'billing_status', 'billing_paid_so_far',
        'billing_per_month', 'billing_per_year', 'billing_pay_amount_due', 'invoice_no', 'pay_online',
        'landlord_period_end',
        'billing_card_hint', 'billing_card_opening', 'billing_card_unavailable',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly LocaleOverride $locale,
        private readonly Csrf $csrf,
        private readonly Translator $translator,
        private readonly LandlordTenantRepository $tenants,
        private readonly LandlordInvoiceRepository $invoices,
        private readonly LandlordSubscriptionRepository $subscriptions,
        private readonly LandlordPlanRepository $plans,
        private readonly LandlordClaimRepository $claims,
        private readonly BillingSettings $settings,
        private readonly BillingNotifier $notifier,
        private readonly PaystackGateway $gateway,
        private readonly PlatformBilling $billing,
        private readonly TenantContext $tenant,
        private readonly string $assetDir,
        private readonly BillingInvoice $documents,
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
    ) {
    }

    #[Route('/subscription', name: 'subscription', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $tenant = $this->tenants->byKey($this->tenant->key());

        if ($tenant === null) {
            return new Response('This business is not registered.', Response::HTTP_NOT_FOUND);
        }

        $tenantId = (int) $tenant['id'];
        $current = $this->subscriptions->current($tenantId);
        $planId = (int) ($current['plan_id'] ?? $tenant['plan_id'] ?? 0);
        $plan = $planId > 0 ? $this->plans->get($planId) : null;

        $open = $this->invoices->search('', 'issued', $tenantId);
        $outstanding = array_sum(array_map(
            static fn (array $row): float => max(0.0, (float) $row['total'] - (float) $row['amount_paid']),
            $open
        ));
        $claims = $this->claims->forTenant($tenantId);
        $pendingIds = array_values(array_unique(array_map(
            static fn (array $c): int => (int) $c['invoice_id'],
            array_filter($claims, static fn (array $c): bool => (string) $c['status'] === 'pending')
        )));

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('billing_and_plan', $user->locale), 'subscription', self::STRINGS);
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/subscription.js';

        $response = $this->render('subscription/index.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'billing_tenant' => $tenant,
            'plan' => $plan,
            'current' => $current,
            'open_invoices' => $open,
            'outstanding' => $outstanding,
            'pending_invoice_ids' => $pendingIds,
            'online' => $this->gateway->enabled(),
            'claims' => $claims,
            'bank_lines' => $this->settings->bankLines(),
            'billing_currency' => $this->settings->get('currency', 'NGN'),
            'read_only' => $this->tenant->isReadOnly(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * The printable invoice / receipt — CI3 `Subscription::invoice($id)`
     * (`views/subscription_document.php`).
     *
     * A document, not a screen: it prints from its own window, it exists only
     * for the shop's OWN invoice (a foreign id is a plain 404 — never a hint
     * that the row exists), and a draft stays invisible to the shop until the
     * console issues it. The verification code is allocated once per invoice,
     * so a reprint keeps the copy already in the customer's file.
     */
    #[Route('/subscription/invoice', name: 'subscription_invoice', methods: ['GET'])]
    #[Route('/subscription/invoice/{id}', name: 'subscription_invoice_id', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function invoice(Request $request, int $id = 0): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $tenant = $this->tenants->byKey($this->tenant->key());
        $id = $id > 0 ? $id : (int) $request->query->get('id', 0);
        $invoice = $tenant !== null && $id > 0 ? $this->invoices->get($id) : null;

        if ($invoice === null
            || (int) $invoice['tenant_id'] !== (int) $tenant['id']
            || !\in_array((string) $invoice['status'], ['issued', 'paid'], true)) {
            throw $this->createNotFoundException('That invoice was not found.');
        }

        $keys = [
            'invoice_word', 'receipt_word', 'issued_on', 'due_on', 'billed_to',
            'description', 'qty', 'unit_price', 'amount', 'subtotal', 'vat', 'total',
            'gateway_fee_absorbed', 'total_paid', 'balance_due', 'payment_method',
            'credit_note', 'bank_transfer_details', 'bank_reference',
            'verified_document', 'note', 'print', 'billing_and_plan',
            'landlord_period',
        ];
        $strings = [];

        foreach ($keys as $key) {
            $strings[$key] = $this->translator->t($key, $user->locale);
        }

        $total = (float) $invoice['total'];
        $paid = (float) $invoice['amount_paid'];

        return $this->render('subscription/invoice.html.twig', [
            'locale' => $user->locale,
            'dir' => $user->locale === 'arabic' ? 'rtl' : 'ltr',
            'strings' => $strings,
            'invoice' => $invoice,
            'lines' => $this->invoices->lines($id),
            'payments' => $this->invoices->payments($id),
            'tenant' => $tenant,
            'base_domain' => $this->baseDomain,
            'code' => $this->documents->verificationCode($invoice),
            'bank_lines' => $this->settings->bankLines(),
            'company' => [
                'name' => $this->settings->get('company_name'),
                'address' => $this->settings->get('company_address'),
                'phone' => $this->settings->get('company_phone'),
                'email' => $this->settings->get('company_email'),
            ],
            'billing_currency' => $this->settings->get('currency', 'NGN'),
            'paid' => $paid,
            'balance' => max(0.0, $total - $paid),
            'receipt' => (string) $invoice['status'] === 'paid',
            'css_ver' => (string) (@filemtime($this->assetDir . '/css/app.css') ?: 1),
        ]);
    }

    /**
     * "I have paid this." Records a claim for the console to confirm; it does
     * NOT settle the invoice — only the operator can do that, against the bank.
     */
    #[Route('/subscription/claim', name: 'subscription_claim', methods: ['POST'])]
    public function claim(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        $this->csrf->assert($request);
        $locale = $user->locale;
        $input = $this->body($request);

        $tenant = $this->tenants->byKey($this->tenant->key());

        if ($tenant === null) {
            return Json::fail($this->translator->t('billing_claim_invoice', $locale), [], Json::NOT_FOUND);
        }

        $invoiceId = (int) ($input['invoice_id'] ?? 0);
        $invoice = $this->invoices->get($invoiceId);

        if ($invoice === null || (int) $invoice['tenant_id'] !== (int) $tenant['id']) {
            return Json::fail($this->translator->t('billing_claim_invoice', $locale), [], Json::NOT_FOUND);
        }

        if ((string) $invoice['status'] !== 'issued') {
            return Json::fail($this->translator->t('billing_claim_settled', $locale), [], Json::CONFLICT);
        }

        $amount = $this->money($input['amount'] ?? 0);

        if ($amount === null || $amount <= 0) {
            return Json::fail($this->translator->t('billing_claim_amount', $locale), [], Json::BAD_REQUEST);
        }

        $outstanding = round(max(0, (float) $invoice['total'] - (float) $invoice['amount_paid']), 2);

        if ($amount > $outstanding + 0.01) {
            return Json::fail(
                str_replace('{amount}', number_format($outstanding, 2), $this->translator->t('billing_claim_over', $locale)),
                [],
                Json::BAD_REQUEST
            );
        }

        $reference = trim(strip_tags((string) ($input['reference'] ?? '')));

        if (\strlen($reference) < 3) {
            return Json::fail($this->translator->t('billing_claim_reference', $locale), [], Json::BAD_REQUEST);
        }

        if ($this->claims->pendingForInvoice($invoiceId)) {
            return Json::fail($this->translator->t('billing_claim_pending', $locale), [], Json::CONFLICT);
        }

        $method = (string) ($input['method'] ?? 'transfer');

        if (!\in_array($method, ['transfer', 'cash', 'card', 'other'], true)) {
            $method = 'transfer';
        }

        $proof = $this->storeProof($request, (string) $tenant['tenant_key'], $locale);

        if ($proof instanceof JsonResponse) {
            return $proof;
        }

        $claimId = $this->claims->create([
            'tenant_id' => (int) $tenant['id'],
            'invoice_id' => $invoiceId,
            'amount' => $amount,
            'method' => $method,
            'reference' => $reference,
            'proof_path' => $proof ?? '',
            'note' => trim(strip_tags((string) ($input['note'] ?? ''))),
        ]);

        // Tell the operator immediately: a claim nobody notices is worse than no
        // claim form at all. Recorded in billing_notices whether or not the mail
        // transport accepted it.
        $consoleEmail = $this->settings->get('company_email');

        if ($consoleEmail !== '') {
            $this->notifier->send(
                [
                    'id' => (int) $tenant['id'],
                    'name' => 'Platform team',
                    'tenant_key' => (string) $tenant['tenant_key'],
                    'contact_email' => $consoleEmail,
                ],
                'claim_submitted',
                'Payment claim: ' . $invoice['invoice_no'] . ' from ' . $tenant['name'],
                $this->notifier->body(
                    'A shop says it has paid',
                    [
                        $tenant['name'] . ' submitted a claim for ' . $invoice['invoice_no'] . '.',
                        'Reference: ' . $reference . ' — amount ' . $this->settings->get('currency', 'NGN')
                            . ' ' . number_format($amount, 2) . '.',
                        'Review it in the console under Payment claims.',
                    ],
                    ['Shop' => (string) $tenant['tenant_key'], 'Invoice' => (string) $invoice['invoice_no']],
                    'Open claims',
                    '/landlord/claims'
                ),
                $invoiceId
            );
        }

        return Json::ok(
            ['claim_id' => $claimId],
            $this->translator->t('billing_claim_sent', $locale),
            [],
            '/subscription'
        );
    }

    /* ------------------------------------------------------------- paying online */

    /**
     * Start a card payment for one invoice.
     *
     * The browser is sent to Paystack's own hosted page (`authorization_url`),
     * so no card detail passes through this server. The amount sent is the
     * invoice's outstanding balance computed HERE, never one the page offered:
     * the page only says which invoice.
     */
    #[Route('/subscription/pay', name: 'subscription_pay', methods: ['POST'])]
    public function pay(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        $this->csrf->assert($request);
        $locale = $user->locale;

        if (!$this->gateway->enabled()) {
            return Json::fail($this->translator->t('billing_card_unavailable', $locale), [], Json::CONFLICT);
        }

        $input = $this->body($request);
        $tenant = $this->tenants->byKey($this->tenant->key());
        $invoice = $this->invoices->get((int) ($input['invoice_id'] ?? 0));

        if ($tenant === null || $invoice === null || (int) $invoice['tenant_id'] !== (int) $tenant['id']) {
            return Json::fail($this->translator->t('billing_claim_invoice', $locale), [], Json::NOT_FOUND);
        }

        if ((string) $invoice['status'] !== 'issued') {
            return Json::fail($this->translator->t('billing_claim_settled', $locale), [], Json::CONFLICT);
        }

        $outstanding = round((float) $invoice['total'] - (float) $invoice['amount_paid'], 2);

        if ($outstanding <= 0) {
            return Json::fail($this->translator->t('billing_nothing_owed', $locale), [], Json::CONFLICT);
        }

        $token = substr((string) $invoice['public_token'], 0, 10);
        $reference = $this->gateway->referenceFor((int) $invoice['id'], (string) $invoice['public_token']);

        // Coming back to this host: the shop's session cookie lives here, not on
        // the apex (docs/online/MULTITENANT.md — one cookie per host).
        $callback = $request->getSchemeAndHttpHost()
            . '/subscription/callback?invoice=' . (int) $invoice['id']
            . '&token=' . $token
            . '&reference=' . rawurlencode($reference);

        $started = $this->gateway->initialize(
            $reference,
            $outstanding,
            (string) $user->email,
            $callback,
            ['invoice' => (string) $invoice['invoice_no'], 'tenant' => (string) $tenant['tenant_key']]
        );

        if (empty($started['ok']) || empty($started['authorization_url'])) {
            return Json::fail((string) $started['message'], [], Json::BAD_REQUEST);
        }

        return Json::ok(
            ['authorization_url' => (string) $started['authorization_url'], 'reference' => $reference],
            $this->translator->t('billing_card_opening', $locale),
            [],
            (string) $started['authorization_url']
        );
    }

    /**
     * Where Paystack returns the shop.
     *
     * The URL can be typed by anybody, so nothing here is trusted: the invoice
     * must carry this shop's token, and the amount and status come from
     * `verify()` on the server, never from the query string. The webhook is the
     * authority in the background; both end in the same idempotent settlement.
     */
    #[Route('/subscription/callback', name: 'subscription_callback', methods: ['GET'])]
    public function callback(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->gateway->enabled()) {
            return $this->redirect('/subscription?pay=failed');
        }

        $tenant = $this->tenants->byKey($this->tenant->key());
        $invoice = $this->invoices->get((int) $request->query->get('invoice', 0));
        $token = (string) $request->query->get('token', '');

        if (
            $tenant === null
            || $invoice === null
            || (int) $invoice['tenant_id'] !== (int) $tenant['id']
            || substr((string) $invoice['public_token'], 0, 10) !== $token
        ) {
            return $this->redirect('/subscription?pay=unknown');
        }

        $reference = trim((string) $request->query->get('reference', ''));

        if ($reference === '') {
            $reference = trim((string) $request->query->get('trxref', ''));
        }

        if ($reference === '') {
            return $this->redirect('/subscription?pay=failed');
        }

        $verified = $this->gateway->verify($reference);

        if (empty($verified['ok'])) {
            return $this->redirect('/subscription?pay=failed');
        }

        $outstanding = round((float) $invoice['total'] - (float) $invoice['amount_paid'], 2);

        if (round((float) $verified['amount'], 2) + 0.01 < $outstanding) {
            // Money arrived but does not cover the invoice: record what came in
            // rather than pretending the period was bought. The console sees a
            // part payment; the shop is told what is left.
            $this->billing->settle((int) $tenant['id'], (int) $invoice['id'], $reference, date('Y-m-d'), 'card', (float) $verified['amount']);

            return $this->redirect('/subscription?pay=partial');
        }

        $result = $this->billing->settle((int) $tenant['id'], (int) $invoice['id'], $reference, date('Y-m-d'), 'card', (float) $verified['amount']);

        // "Already marked paid" is success here: the webhook may have arrived first.
        $ok = !empty($result['ok']) || (string) ($result['invoice']['status'] ?? '') === 'paid';

        return $this->redirect($ok ? '/subscription?pay=ok' : '/subscription?pay=failed');
    }

    /* ---------------------------------------------------------------- helpers */

    /** Optional proof of payment: a photo or a PDF of the slip. */
    private function storeProof(Request $request, string $tenantKey, string $locale): string|JsonResponse|null
    {
        $file = $request->files->get('proof');

        if ($file === null) {
            return null;
        }

        $ext = strtolower((string) $file->getClientOriginalExtension());

        if (!\in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true)) {
            return Json::fail($this->translator->t('billing_claim_proof_type', $locale), [], Json::BAD_REQUEST);
        }

        if ((int) $file->getSize() > self::MAX_PROOF_BYTES) {
            return Json::fail($this->translator->t('billing_claim_proof_size', $locale), [], Json::BAD_REQUEST);
        }

        $safeKey = preg_replace('/[^a-z0-9_-]/', '', strtolower($tenantKey)) ?: 'shop';
        $dir = rtrim($this->assetDir, '/') . '/upload/billing_proofs/' . $safeKey;

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return Json::fail($this->translator->t('billing_claim_proof_size', $locale), [], Json::SERVER_ERROR);
        }

        $name = 'slip_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;

        try {
            $file->move($dir, $name);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('billing_claim_proof_size', $locale), [], Json::SERVER_ERROR);
        }

        // Stored relative to the web root, the same shape the CI3 uploader wrote
        // (`assets/upload/billing_proofs/<key>/<file>`) so the console's proof
        // endpoint resolves it through one path.
        return 'assets/upload/billing_proofs/' . $safeKey . '/' . $name;
    }

    private function requireUser(Request $request): SessionUser|Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        return $this->locale->apply($user, $request);
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }

    private function money(mixed $value): ?float
    {
        $clean = str_replace([',', ' '], '', trim((string) $value));

        if ($clean === '' || !is_numeric($clean)) {
            return null;
        }

        return round((float) $clean, 2);
    }
}