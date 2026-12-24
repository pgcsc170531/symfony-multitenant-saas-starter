<?php

declare(strict_types=1);

namespace App\Controller;

use App\Billing\BillingInvoice;
use App\Billing\BillingSettings;
use App\Billing\PlatformBilling;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\LandlordAuditRepository;
use App\Repository\LandlordInvoiceRepository;
use App\Repository\LandlordPlanRepository;
use App\Repository\LandlordSubscriptionRepository;
use App\Repository\LandlordTenantRepository;
use App\Security\ConsolePermissions;
use App\Security\LandlordSession;
use App\Tenancy\LandlordGate;
use App\Ui\LandlordConsole;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F7.2 — Landlord console: platform invoices.
 *
 * Port of `application/controllers/landlord/Invoices.php`. Same URLs, same
 * words on the refusals, same rows.
 *
 * Invoice-first billing (docs/online/MULTITENANT.md §10): the normal payment is
 * a transfer, so a payment without a reference is refused — it could not be
 * reconciled against a bank statement. Nothing is ever deleted: a mistake is
 * voided (the number stays used) or credited with a numbered credit note.
 *
 * Every write is `console.billing.manage`; reading the list is
 * `console.billing.view`.
 */
final class LandlordInvoiceController extends AbstractController
{
    /** Strings this screen prints (the chrome comes from LandlordConsole). */
    private const STRINGS = [
        'landlord_invoices_lead', 'landlord_invoice_no', 'landlord_issued', 'landlord_due',
        'landlord_total', 'landlord_paid_amt', 'landlord_outstanding_amt', 'landlord_no_invoices',
        'landlord_all_statuses', 'landlord_filter', 'landlord_business', 'landlord_status',
        'landlord_mark_paid', 'landlord_void', 'landlord_credit_note', 'landlord_reference',
        'landlord_reference_hint', 'landlord_paid_date', 'landlord_reason', 'landlord_credit_amount',
        'landlord_msg_not_found', 'landlord_msg_invoice_missing', 'landlord_msg_already_paid',
        'landlord_msg_void_cannot_pay', 'landlord_msg_reference_required',
        'landlord_msg_only_issued_void', 'landlord_msg_forbidden', 'landlord_msg_signed_out',
        'landlord_msg_credit_zero', 'landlord_msg_tenant_has_open_invoice',
        'landlord_msg_agreement_invoiced', 'landlord_msg_nothing_to_bill',
        'landlord_msg_closed_no_renew', 'landlord_msg_plan_first', 'landlord_msg_invoice_issued',
        'landlord_msg_paid_recorded', 'landlord_msg_voided', 'landlord_msg_renewed',
        'landlord_msg_not_a_proposal', 'landlord_msg_proposal_issued', 'landlord_msg_proposal_discarded',
        'landlord_proposals', 'landlord_proposals_hint', 'landlord_issue', 'landlord_discard',
        'landlord_period', 'landlord_no_proposals', 'close',
        'landlord_unpaid_invoices', 'landlord_collected_month', 'landlord_collected_hint',
        'landlord_cancel',
    ];

    public function __construct(
        private readonly LandlordGate $gate,
        private readonly LandlordSession $consoleSession,
        private readonly ConsolePermissions $permissions,
        private readonly BillingSettings $settings,
        private readonly LandlordInvoiceRepository $invoices,
        private readonly LandlordTenantRepository $tenants,
        private readonly LandlordPlanRepository $plans,
        private readonly LandlordSubscriptionRepository $subscriptions,
        private readonly PlatformBilling $billing,
        private readonly BillingInvoice $invoiceDocument,
        private readonly LandlordAuditRepository $audit,
        private readonly LandlordConsole $console,
        private readonly Translator $translator,
        private readonly Csrf $csrf,
        private readonly string $assetDir,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
        private readonly string $platformCurrency,
    ) {
    }

    /* ------------------------------------------------------------------ list */

    #[Route('/landlord/invoices', name: 'landlord_invoices', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $guard = $this->guard($request, 'console.billing.view');

        if ($guard instanceof Response) {
            return $guard;
        }

        $q = trim((string) $request->query->get('q', ''));
        $status = trim((string) $request->query->get('status', ''));

        if (!\in_array($status, LandlordInvoiceRepository::STATUSES, true)) {
            $status = '';
        }

        // A renewal nobody raised is a renewal nobody pays: whenever an operator
        // opens this screen the business whose term is nearly over gets a
        // PROPOSAL (draft), never a document. Safe to run every time — a
        // business with something already open is skipped.
        $this->billing->proposeRenewals($this->settings->int('renewal_lead_days'), (int) $guard['id']);

        return $this->renderConsole($request, $guard, 'invoices', 'landlord/invoices.html.twig', [
            'rows' => $this->invoices->search($q, $status),
            'drafts' => $this->invoices->drafts(),
            'totals' => $this->invoices->totals(),
            'statuses' => LandlordInvoiceRepository::STATUSES,
            'q' => $q,
            'status' => $status,
        ]);
    }

    /* ------------------------------------------------------------- proposals */

    /**
     * Send a proposal to the business: it becomes a real document, it shows on
     * the shop's own billing desk and on its dashboard, and it can be paid.
     */
    #[Route('/landlord/invoices/issue', name: 'landlord_invoices_issue', methods: ['POST'])]
    public function issue(Request $request): JsonResponse
    {
        $guard = $this->guard($request, 'console.billing.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $input = $this->body($request);
        $invoice = $this->invoices->get((int) ($input['id'] ?? 0));

        if ($invoice === null) {
            return Json::fail($this->line('landlord_msg_invoice_missing'), [], Json::NOT_FOUND);
        }

        if ((string) $invoice['status'] !== 'draft') {
            return Json::fail($this->line('landlord_msg_not_a_proposal'), [], Json::CONFLICT);
        }

        // An issued invoice that already exists for this business must be paid
        // or voided first — two open invoices would double-bill the same shop.
        if ($this->invoices->openForTenant((int) $invoice['tenant_id']) !== null) {
            return Json::fail($this->line('landlord_msg_tenant_has_open_invoice'), [], Json::CONFLICT);
        }

        $today = date('Y-m-d');
        $dueDays = max(0, $this->settings->int('due_days'));

        $this->invoices->issueDraft(
            (int) $invoice['id'],
            $today
        );

        $this->audit(
            $request,
            $guard,
            'invoice.issued',
            'invoice',
            (int) $invoice['id'],
            'Proposal ' . $invoice['invoice_no'] . ' issued to ' . $invoice['tenant_name']
                . ' for ' . $invoice['period_start'] . ' to ' . $invoice['period_end']
                . '; due ' . date('Y-m-d', (int) strtotime('+' . $dueDays . ' days'))
        );

        return Json::ok(
            ['id' => (int) $invoice['id'], 'invoice_no' => (string) $invoice['invoice_no']],
            $this->say('landlord_msg_proposal_issued', ['{invoice}' => (string) $invoice['invoice_no']]),
            [],
            '/landlord/invoices'
        );
    }

    /** Throw a proposal away: the number is kept, the business never sees it. */
    #[Route('/landlord/invoices/discard', name: 'landlord_invoices_discard', methods: ['POST'])]
    public function discard(Request $request): JsonResponse
    {
        $guard = $this->guard($request, 'console.billing.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $input = $this->body($request);
        $invoice = $this->invoices->get((int) ($input['id'] ?? 0));

        if ($invoice === null) {
            return Json::fail($this->line('landlord_msg_invoice_missing'), [], Json::NOT_FOUND);
        }

        if ((string) $invoice['status'] !== 'draft') {
            return Json::fail($this->line('landlord_msg_not_a_proposal'), [], Json::CONFLICT);
        }

        $this->invoices->applyLedgerState((int) $invoice['id'], 0.0, 'void', null);
        $this->invoices->stampDocument((int) $invoice['id'], [
            'note' => trim((string) $invoice['note'] . ' — proposal discarded before issue'),
        ]);

        $this->audit(
            $request,
            $guard,
            'invoice.proposal_discarded',
            'invoice',
            (int) $invoice['id'],
            'Discarded proposal ' . $invoice['invoice_no'] . ' for ' . $invoice['tenant_name']
        );

        return Json::ok(
            ['id' => (int) $invoice['id']],
            $this->say('landlord_msg_proposal_discarded', ['{invoice}' => (string) $invoice['invoice_no']]),
            [],
            '/landlord/invoices'
        );
    }

    /* --------------------------------------------------------------- generate */

    /**
     * Bill the period a business is already on (first invoice, or a re-issue
     * after a void).
     */
    #[Route('/landlord/invoices/generate', name: 'landlord_invoices_generate', methods: ['POST'])]
    public function generate(Request $request): JsonResponse
    {
        $guard = $this->guard($request, 'console.billing.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $tenantId = (int) ($this->body($request)['tenant_id'] ?? 0);
        $tenant = $this->tenants->get($tenantId);

        if ($tenant === null) {
            return Json::fail($this->line('landlord_msg_not_found'), [], Json::NOT_FOUND);
        }

        if ($this->invoices->openForTenant($tenantId) !== null) {
            return Json::fail($this->line('landlord_msg_tenant_has_open_invoice'), [], Json::CONFLICT);
        }

        $current = $this->subscriptions->current($tenantId);
        $plan = null;

        if ($current !== null) {
            if ($this->invoices->isBilled((int) $current['id'])) {
                return Json::fail($this->line('landlord_msg_agreement_invoiced'), [], Json::CONFLICT);
            }

            $price = (float) $current['price_snapshot'];
            $currency = empty($current['currency']) ? 'NGN' : (string) $current['currency'];
            $cycle = (string) $current['billing_cycle'];
        } elseif (!empty($tenant['plan_id']) && ($plan = $this->plans->get((int) $tenant['plan_id'])) !== null) {
            $price = (float) $plan['price_monthly'];
            $currency = empty($plan['currency']) ? 'NGN' : (string) $plan['currency'];
            $cycle = 'monthly';
        } else {
            return Json::fail($this->line('landlord_msg_nothing_to_bill'), [], Json::CONFLICT);
        }

        $days = ($cycle === 'yearly') ? 365 : 30;
        $periodStart = ($current !== null && !empty($current['period_start']))
            ? (string) $current['period_start']
            : date('Y-m-d');
        $periodEnd = ($current !== null && !empty($current['period_end']))
            ? (string) $current['period_end']
            : date('Y-m-d', (int) strtotime('+' . ($days - 1) . ' days'));

        $planLabel = $current !== null ? (string) $current['plan_name'] : (string) ($plan['name'] ?? 'Subscription');

        $created = $this->invoiceDocument->create([
            'tenant_id' => $tenantId,
            'subscription_id' => $current !== null ? (int) $current['id'] : null,
            'currency' => $currency,
            'issued_date' => date('Y-m-d'),
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'note' => 'Pays ' . $periodStart . ' to ' . $periodEnd,
            'created_user_id' => (int) $guard['id'],
        ], [[
            'description' => 'Plan ' . $planLabel . ' — ' . $cycle . ' (' . $periodStart . ' to ' . $periodEnd . ')',
            'quantity' => 1,
            'unit_price' => $price,
        ]]);

        if (empty($created['ok'])) {
            return Json::fail((string) $created['message'], [], Json::BAD_REQUEST);
        }

        $invoice = $created['invoice'];

        $this->audit(
            $request,
            $guard,
            'invoice.created',
            'invoice',
            (int) $created['id'],
            'Issued ' . $invoice['invoice_no'] . ' to ' . $tenant['name'] . ' for ' . number_format((float) $invoice['total'], 2)
        );

        return Json::ok(
            ['id' => (int) $created['id'], 'invoice_no' => $invoice['invoice_no']],
            $this->say('landlord_msg_invoice_issued', ['{invoice}' => (string) $invoice['invoice_no']]),
            [],
            '/landlord/tenant/' . $tenantId
        );
    }

    /**
     * Sell the next period: a new agreement (price snapshot) plus its invoice.
     * The period starts the day after the last one ends.
     */
    #[Route('/landlord/invoices/renew', name: 'landlord_invoices_renew', methods: ['POST'])]
    public function renew(Request $request): JsonResponse
    {
        $guard = $this->guard($request, 'console.billing.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $input = $this->body($request);
        $tenantId = (int) ($input['tenant_id'] ?? 0);
        $tenant = $this->tenants->get($tenantId);

        if ($tenant === null) {
            return Json::fail($this->line('landlord_msg_not_found'), [], Json::NOT_FOUND);
        }

        if ((string) $tenant['status'] === 'closed') {
            return Json::fail($this->line('landlord_msg_closed_no_renew'), [], Json::CONFLICT);
        }

        $current = $this->subscriptions->current($tenantId);

        $planId = (int) ($input['plan_id'] ?? 0);

        if ($planId <= 0 && $current !== null) {
            $planId = (int) $current['plan_id'];
        }

        if ($planId <= 0 && !empty($tenant['plan_id'])) {
            $planId = (int) $tenant['plan_id'];
        }

        $plan = $this->plans->get($planId);

        if ($plan === null) {
            return Json::fail($this->line('landlord_msg_plan_first'), [], Json::BAD_REQUEST);
        }

        $cycle = ((string) ($input['cycle'] ?? '') === 'yearly') ? 'yearly' : 'monthly';

        $sold = $this->billing->sellPeriod($tenant, $plan, $cycle, (int) $guard['id'], 'Renewal sold from the console');

        if (empty($sold['invoice_id'])) {
            return Json::fail((string) $sold['message'], [], Json::BAD_REQUEST);
        }

        $invoice = $sold['invoice'];

        $this->audit(
            $request,
            $guard,
            'subscription.renewed',
            'tenant',
            $tenantId,
            'Sold ' . $plan['name'] . ' (' . $cycle . ') for ' . $tenant['name']
                . '; invoice ' . $invoice['invoice_no']
                . '; term ' . $sold['period_start'] . ' to ' . $sold['period_end'] . ' starts on payment'
        );

        return Json::ok(
            [
                'subscription_id' => $sold['subscription_id'],
                'invoice_no' => $invoice['invoice_no'],
                'period_start' => $sold['period_start'],
                'period_end' => $sold['period_end'],
            ],
            $this->say('landlord_msg_renewed', [
                '{invoice}' => (string) $invoice['invoice_no'],
                '{start}' => (string) $sold['period_start'],
                '{end}' => (string) $sold['period_end'],
            ]),
            [],
            '/landlord/tenant/' . $tenantId
        );
    }

    /* ------------------------------------------------------------- mark paid */

    /**
     * Record a bank transfer against an unpaid invoice.
     *
     * One settlement path (`PlatformBilling::settle`): the invoice is marked paid
     * AND the paid term is started in the same transaction, so a second press,
     * a second operator or a later gateway callback cannot settle the money and
     * forget the term — or settle it twice.
     */
    #[Route('/landlord/invoices/mark_paid', name: 'landlord_invoices_mark_paid', methods: ['POST'])]
    public function markPaid(Request $request): JsonResponse
    {
        $guard = $this->guard($request, 'console.billing.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $id = (int) ($input['id'] ?? 0);
        $reference = trim(strip_tags((string) ($input['reference'] ?? '')));
        $paidDate = trim((string) ($input['paid_date'] ?? ''));

        $invoice = $this->invoices->get($id);

        if ($invoice === null) {
            return Json::fail($this->line('landlord_msg_invoice_missing'), [], Json::NOT_FOUND);
        }

        if ((string) $invoice['status'] === 'paid') {
            return Json::fail($this->line('landlord_msg_already_paid'), [], Json::CONFLICT);
        }

        if ((string) $invoice['status'] === 'void') {
            return Json::fail($this->line('landlord_msg_void_cannot_pay'), [], Json::CONFLICT);
        }

        if (\strlen($reference) < 3) {
            return Json::fail($this->line('landlord_msg_reference_required'), [], Json::BAD_REQUEST);
        }

        $stamp = $paidDate === '' ? false : strtotime($paidDate);
        $paidDate = $stamp === false ? date('Y-m-d') : date('Y-m-d', $stamp);

        $settled = $this->billing->settle((int) $invoice['tenant_id'], $id, $reference, $paidDate);

        if (empty($settled['ok'])) {
            // The sentence is the answer: already paid (409) or something the
            // operator has to fix (400).
            $status = str_contains((string) $settled['message'], 'already')
                ? Json::CONFLICT
                : Json::BAD_REQUEST;

            return Json::fail((string) $settled['message'], [], $status);
        }

        $periodEnd = $settled['period_end'];

        $this->audit(
            $request,
            $guard,
            'invoice.paid',
            'invoice',
            $id,
            'Recorded ' . $invoice['invoice_no'] . ' as paid on ' . $paidDate
                . ' (ref ' . $reference . ') for ' . $invoice['tenant_name']
                . (empty($periodEnd) ? '' : '; period ends ' . $periodEnd)
        );

        $message = $periodEnd === null
            ? (string) $settled['message']
            : $this->say('landlord_msg_paid_recorded', [
                '{invoice}' => (string) $invoice['invoice_no'],
                '{period_end}' => (string) $periodEnd,
            ]);

        return Json::ok(
            ['status' => (string) ($settled['invoice']['status'] ?? 'paid'), 'paid_date' => $paidDate, 'period_end' => $periodEnd],
            $message
        );
    }

    /* ------------------------------------------------------------------ void */

    #[Route('/landlord/invoices/void', name: 'landlord_invoices_void', methods: ['POST'])]
    public function void(Request $request): JsonResponse
    {
        $guard = $this->guard($request, 'console.billing.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $id = (int) ($this->body($request)['id'] ?? 0);
        $invoice = $this->invoices->get($id);

        if ($invoice === null) {
            return Json::fail($this->line('landlord_msg_invoice_missing'), [], Json::NOT_FOUND);
        }

        if ((string) $invoice['status'] !== 'issued') {
            return Json::fail($this->line('landlord_msg_only_issued_void'), [], Json::CONFLICT);
        }

        $this->invoices->transactional(function () use ($id): void {
            $this->invoices->applyLedgerState($id, (float) $this->invoices->paidToDate($id), 'void', null);
        });

        $this->audit(
            $request,
            $guard,
            'invoice.voided',
            'invoice',
            $id,
            'Voided ' . $invoice['invoice_no'] . ' for ' . $invoice['tenant_name']
        );

        return Json::ok(
            ['status' => 'void'],
            $this->say('landlord_msg_voided', ['{invoice}' => (string) $invoice['invoice_no']])
        );
    }

    /* ---------------------------------------------------------------- credit */

    /**
     * Issue a numbered credit note against an invoice. The invoice document
     * never changes; the note does, and the ledger records both.
     */
    #[Route('/landlord/invoices/credit', name: 'landlord_invoices_credit', methods: ['POST'])]
    public function credit(Request $request): JsonResponse
    {
        $guard = $this->guard($request, 'console.billing.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $id = (int) ($input['id'] ?? 0);
        $amount = $this->money($input['amount'] ?? 0);
        $reason = trim(strip_tags((string) ($input['reason'] ?? '')));

        $invoice = $this->invoices->get($id);

        if ($invoice === null) {
            return Json::fail($this->line('landlord_msg_invoice_missing'), [], Json::NOT_FOUND);
        }

        if ($amount === null || $amount <= 0) {
            return Json::fail($this->line('landlord_msg_credit_zero'), [], Json::BAD_REQUEST);
        }

        $result = $this->billing->applyCredit($id, $amount, $reason, (int) $guard['id']);

        if (empty($result['ok'])) {
            return Json::fail((string) $result['message'], [], Json::BAD_REQUEST);
        }

        $this->audit(
            $request,
            $guard,
            'billing.credit_note',
            'invoice',
            $id,
            $result['note_no'] . ': ' . number_format($amount, 2) . ' credited against ' . $invoice['invoice_no']
                . ($reason !== '' ? ' — ' . $reason : '')
        );

        return Json::ok(
            ['note_no' => $result['note_no'], 'period_end' => $result['period_end']],
            (string) $result['message']
        );
    }

    /* ---------------------------------------------------------------- helpers */

    /**
     * @return array<string,mixed>|Response|JsonResponse
     */
    private function guard(Request $request, string $permission, bool $json = false): array|Response
    {
        $this->assertConsole($request);

        $operator = $this->consoleSession->operator($request);

        if ($operator === null) {
            if ($json) {
                return Json::fail($this->line('landlord_msg_signed_out'), [], Json::UNAUTHENTICATED);
            }

            return $this->redirect('/landlord/login');
        }

        if (!$this->permissions->allows($operator, $permission)) {
            $this->audit->log(
                'auth.forbidden',
                'auth',
                (int) $operator['id'],
                'Refused ' . $permission . ' for ' . $request->getPathInfo() . ' (' . (string) $operator['role'] . ')',
                (int) $operator['id'],
                (string) $operator['email'],
                $this->ip($request),
                $this->userAgent($request)
            );

            if ($json) {
                return Json::fail($this->line('landlord_msg_forbidden'), [], Json::FORBIDDEN);
            }

            $response = $this->renderConsole($request, $operator, 'forbidden', 'landlord/forbidden.html.twig');
            $response->setStatusCode(Response::HTTP_FORBIDDEN);

            return $response;
        }

        return $operator;
    }

    private function assertConsole(Request $request): void
    {
        if (!$this->gate->isConsoleHost($request->getHost())) {
            throw new NotFoundHttpException('This host does not serve the platform console.');
        }
    }

    /**
     * @param array<string,mixed> $operator
     * @param array<string,mixed> $vars
     */
    private function renderConsole(Request $request, array $operator, string $page, string $template, array $vars = []): Response
    {
        $token = $this->csrf->token($request);
        $strings = $this->console->strings(self::STRINGS);
        $app = ['brand' => $this->brand, 'csrf' => $token, 'page' => $page];

        $response = $this->render($template, $vars + [
            'brand' => $this->brand,
            'page' => $page,
            'page_title' => $this->console->title($page, $strings),
            'operator' => $operator,
            'nav' => $this->console->nav($strings, $this->permissions->forOperator($operator)),
            'strings' => $strings,
            'platform_currency' => $this->platformCurrency,
            'css_ver' => $this->version('css/app.css'),
            'api_ver' => $this->version('js/api.js'),
            'js_ver' => $this->version('js/pages/landlord-auth.js'),
            'mod_js_ver' => $this->version('js/pages/landlord.js'),
            'alpine_ver' => $this->version('js/alpine.min.js'),
            'csrf' => $token,
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /** @param array<string,mixed> $operator */
    private function audit(Request $request, array $operator, string $action, string $targetType, int $targetId, string $detail): void
    {
        $this->audit->log(
            $action,
            $targetType,
            $targetId,
            $detail,
            (int) $operator['id'],
            (string) $operator['email'],
            $this->ip($request),
            $this->userAgent($request)
        );
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $input = json_decode((string) $request->getContent(), true);

        return \is_array($input) ? $input : $request->request->all();
    }

    private function money(mixed $value): ?float
    {
        $clean = str_replace([',', ' '], '', trim((string) $value));

        if ($clean === '' || !is_numeric($clean)) {
            return null;
        }

        return round((float) $clean, 2);
    }

    private function line(string $key): string
    {
        return $this->translator->t($key, 'english');
    }

    /**
     * A sentence with placeholders filled in (`{invoice}`, `{period_end}`…).
     *
     * @param array<string,string> $vars
     */
    private function say(string $key, array $vars = []): string
    {
        return strtr($this->line($key), $vars);
    }

    private function ip(Request $request): string
    {
        return (string) ($request->getClientIp() ?? '');
    }

    private function userAgent(Request $request): string
    {
        return (string) $request->headers->get('User-Agent', '');
    }

    private function version(string $relative): string
    {
        $mtime = @filemtime($this->assetDir . '/' . ltrim($relative, '/'));

        return $mtime === false ? '0' : (string) $mtime;
    }
}
