<?php

declare(strict_types=1);

namespace App\Controller;

use App\Billing\BillingNotifier;
use App\Billing\PlatformBilling;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\LandlordAuditRepository;
use App\Repository\LandlordClaimRepository;
use App\Repository\LandlordInvoiceRepository;
use App\Repository\LandlordTenantRepository;
use App\Security\ConsolePermissions;
use App\Security\LandlordSession;
use App\Tenancy\LandlordGate;
use App\Ui\LandlordConsole;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F7.2 — Landlord console: payment claims.
 *
 * Port of `application/controllers/landlord/Claims.php`.
 *
 * A claim is the shop's side of a bank transfer: it reports "I paid this, here
 * is the slip". The edus rule is kept whole — the customer may TELL us they
 * paid, but money is only recorded when an operator confirms it against the
 * bank. Approving calls `PlatformBilling::settle()`, the same path every other
 * payment takes, so the invoice, the period and the business's status move
 * together.
 *
 *   GET  /landlord/claims                 pending + recently answered
 *   POST /landlord/claims/approve/{id}    record the money and answer the shop
 *   POST /landlord/claims/decline/{id}    refuse it, with the sentence the shop sees
 *   GET  /landlord/claims/proof/{id}      the uploaded slip (operators only)
 */
final class LandlordClaimController extends AbstractController
{
    private const STRINGS = [
        'landlord_claims_lead', 'landlord_claim_pending', 'landlord_claim_recent', 'landlord_no_claims',
        'landlord_no_claims_history', 'landlord_business', 'landlord_invoice_no', 'landlord_amount',
        'landlord_method', 'landlord_reference', 'landlord_note', 'landlord_approve', 'landlord_decline',
        'landlord_proof', 'landlord_no_proof', 'landlord_claim_answered', 'landlord_claim_when',
        'landlord_claim_reviewed_by', 'landlord_claim_review_note', 'landlord_status',
        'landlord_msg_claim_missing', 'landlord_msg_claim_answered', 'landlord_msg_claim_invoice_mismatch',
        'landlord_msg_claim_invoice_void', 'landlord_msg_decline_needs_reason', 'landlord_msg_forbidden',
        'landlord_msg_signed_out', 'landlord_msg_claim_approved', 'landlord_msg_claim_declined',
    ];

    public function __construct(
        private readonly LandlordGate $gate,
        private readonly LandlordSession $consoleSession,
        private readonly ConsolePermissions $permissions,
        private readonly LandlordClaimRepository $claims,
        private readonly LandlordInvoiceRepository $invoices,
        private readonly LandlordTenantRepository $tenants,
        private readonly PlatformBilling $billing,
        private readonly BillingNotifier $notifier,
        private readonly LandlordAuditRepository $audit,
        private readonly LandlordConsole $console,
        private readonly Translator $translator,
        private readonly Csrf $csrf,
        private readonly string $assetDir,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
        private readonly string $platformCurrency,
    ) {
    }

    #[Route('/landlord/claims', name: 'landlord_claims', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $guard = $this->guard($request, 'console.billing.view');

        if ($guard instanceof Response) {
            return $guard;
        }

        return $this->renderConsole($request, $guard, 'claims', 'landlord/claims.html.twig', [
            'pending' => $this->claims->pending(),
            'recent' => $this->claims->recent(40),
        ]);
    }

    /**
     * Confirm the payment. Same settlement path as every other payment.
     */
    #[Route('/landlord/claims/approve/{id}', name: 'landlord_claims_approve', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function approve(Request $request, int $id): JsonResponse
    {
        $guard = $this->guard($request, 'console.billing.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $claim = $this->claims->get($id);

        if ($claim === null) {
            return Json::fail($this->line('landlord_msg_claim_missing'), [], Json::NOT_FOUND);
        }

        if ((string) $claim['status'] !== 'pending') {
            return Json::fail($this->line('landlord_msg_claim_answered'), [], Json::CONFLICT);
        }

        $invoice = $this->invoices->get((int) $claim['invoice_id']);

        if ($invoice === null || (int) $invoice['tenant_id'] !== (int) $claim['tenant_id']) {
            return Json::fail($this->line('landlord_msg_claim_invoice_mismatch'), [], Json::CONFLICT);
        }

        if ((string) $invoice['status'] === 'void') {
            return Json::fail($this->line('landlord_msg_claim_invoice_void'), [], Json::CONFLICT);
        }

        // The reference the ledger will hold: the transfer reference the shop
        // quoted, tagged with the claim so the same transfer cannot be applied
        // twice through two claims.
        $reference = trim((string) $claim['reference']);
        $reference = ($reference === '' ? 'claim' : $reference) . ' · claim #' . $id;

        $result = $this->billing->settle(
            (int) $claim['tenant_id'],
            (int) $claim['invoice_id'],
            $reference,
            date('Y-m-d'),
            (string) $claim['method'],
            (float) $claim['amount']
        );

        if (empty($result['ok'])) {
            return Json::fail((string) $result['message'], [], Json::BAD_REQUEST);
        }

        $this->claims->review($id, 'approved', (string) $guard['email'], '');

        $this->audit(
            $request,
            $guard,
            'billing.claim_approved',
            'invoice',
            (int) $claim['invoice_id'],
            'Claim #' . $id . ' approved: ' . number_format((float) $claim['amount'], 2)
        );

        $this->notifyShop($claim, $invoice, 'claim_approved', 'Payment confirmed — ' . $invoice['invoice_no'], [
            'We have confirmed your payment of ' . number_format((float) $claim['amount'], 2)
                . ' against ' . $invoice['invoice_no'] . '.',
            'Thank you. Your account is up to date with the period shown on the invoice.',
        ]);

        return Json::ok(
            [
                'invoice_status' => (string) (($result['invoice']['status'] ?? null) ?? 'issued'),
                'period_end' => $result['period_end'],
            ],
            $this->line('landlord_msg_claim_approved')
        );
    }

    /**
     * Refuse it — with the sentence the shop will read, so it has to be typed.
     */
    #[Route('/landlord/claims/decline/{id}', name: 'landlord_claims_decline', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function decline(Request $request, int $id): JsonResponse
    {
        $guard = $this->guard($request, 'console.billing.manage', true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);
        $claim = $this->claims->get($id);

        if ($claim === null) {
            return Json::fail($this->line('landlord_msg_claim_missing'), [], Json::NOT_FOUND);
        }

        if ((string) $claim['status'] !== 'pending') {
            return Json::fail($this->line('landlord_msg_claim_answered'), [], Json::CONFLICT);
        }

        $note = trim(strip_tags((string) ($this->body($request)['note'] ?? '')));

        if ($note === '') {
            return Json::fail($this->line('landlord_msg_decline_needs_reason'), [], Json::BAD_REQUEST);
        }

        $this->claims->review($id, 'declined', (string) $guard['email'], $note);

        $this->audit(
            $request,
            $guard,
            'billing.claim_declined',
            'invoice',
            (int) $claim['invoice_id'],
            'Claim #' . $id . ' declined: ' . $note
        );

        $invoice = $this->invoices->get((int) $claim['invoice_id']);

        if ($invoice !== null) {
            $this->notifyShop($claim, $invoice, 'claim_declined', 'We could not match your payment', [
                'We looked for the payment you reported and could not match it to the invoice.',
                'Reason: ' . $note,
                'If you believe this is wrong, reply with the bank receipt and we will check again.',
            ]);
        }

        return Json::ok(['status' => 'declined'], $this->line('landlord_msg_claim_declined'));
    }

    /**
     * The uploaded slip. Operators only, and never outside the proof folder —
     * the same guard the CI3 controller kept, because a path that escapes the
     * folder is a file read on the whole server.
     */
    #[Route('/landlord/claims/proof/{id}', name: 'landlord_claims_proof', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function proof(Request $request, int $id): Response
    {
        $guard = $this->guard($request, 'console.billing.view');

        if ($guard instanceof Response) {
            return $guard;
        }

        $claim = $this->claims->get($id);

        if ($claim === null || (string) ($claim['proof_path'] ?? '') === '') {
            throw new NotFoundHttpException('No proof was uploaded with that claim.');
        }

        $relative = ltrim((string) $claim['proof_path'], '/');
        $root = realpath($this->assetDir . '/upload/billing_proofs');
        $path = realpath($this->assetDir . '/../' . $relative);

        // The slip must sit inside assets/upload/billing_proofs — `realpath`
        // resolves `..` first, so a traversal cannot pass this check.
        if ($root === false || $path === false || !str_starts_with($path, $root) || !is_file($path)) {
            throw new NotFoundHttpException('That proof file is no longer on disk.');
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Disposition', 'inline; filename="' . basename($path) . '"');

        return $response;
    }

    /* ---------------------------------------------------------------- helpers */

    /**
     * Tell the shop what happened. Recorded in `billing_notices` whether or not
     * the mail transport accepted it.
     *
     * @param array<string,mixed> $claim
     * @param array<string,mixed> $invoice
     * @param array<int,string>   $paragraphs
     */
    private function notifyShop(array $claim, array $invoice, string $notice, string $subject, array $paragraphs): void
    {
        $tenant = $this->tenants->get((int) $claim['tenant_id']);

        if ($tenant === null) {
            return;
        }

        $this->notifier->send(
            $tenant,
            $notice,
            $subject,
            $this->notifier->body(
                $subject,
                $paragraphs,
                [
                    'Business' => (string) $tenant['name'],
                    'Invoice' => (string) $invoice['invoice_no'],
                    'Amount' => number_format((float) $claim['amount'], 2),
                ],
                'Open billing',
                $this->notifier->shopUrl($tenant)
            ),
            (int) $claim['invoice_id']
        );
    }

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

    private function line(string $key): string
    {
        return $this->translator->t($key, 'english');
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
