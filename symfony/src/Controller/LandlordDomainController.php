<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domains\BulkDomainLines;
use App\Domains\DomainErrorText;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\LandlordAuditRepository;
use App\Repository\LandlordTenantRepository;
use App\Repository\TenantDomainRepository;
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
 * 08 §7 (D3) — the console's domain desk.
 *
 * D1 gave a business its own Settings → Domains screen; D2 made those domains
 * HTTPS and let the platform address step aside. This is the other half: the
 * **migrated** customers, who never log in before their cutover, arrive as a
 * list from a spreadsheet or a support ticket — one hostname and one business
 * key per line. The operator pastes the list, reads a verdict per line, and
 * nothing is attached that the same rules would have refused on the owner's
 * screen (platform host, somebody else's domain, an agency).
 *
 * A domain attached here is `pending` like any other: DNS is still the
 * customer's to change, and `app:domains:verify` does the rest. Attaching it is
 * the operator writing down what was agreed, not a claim that it already works.
 */
final class LandlordDomainController extends AbstractController
{
    private const STRINGS = [
        'landlord_domains', 'landlord_domains_lead', 'landlord_bulk_hint', 'landlord_business',
        'landlord_bulk_lines', 'landlord_bulk_lines_hint', 'landlord_bulk_submit',
        'landlord_bulk_busy', 'landlord_bulk_result',
        'landlord_bulk_empty', 'landlord_bulk_attached_list',
        'landlord_bulk_attached_none', 'landlord_bulk_col_host', 'landlord_bulk_col_ssl',
        'landlord_bulk_col_state',
        // Verdicts, one per line.
        'landlord_bulk_r_attached', 'landlord_bulk_r_exists', 'landlord_bulk_r_invalid',
        'landlord_bulk_r_platform', 'landlord_bulk_r_taken', 'landlord_bulk_r_agency',
        'landlord_bulk_r_no_key', 'landlord_bulk_r_bad_host', 'landlord_bulk_r_bad_key',
        'landlord_bulk_r_bad_line',
        'landlord_bulk_r_no_tenant', 'landlord_bulk_r_error',
        // The star, on the business page.
        'landlord_domain_make_primary', 'landlord_msg_domain_primary',
        'landlord_msg_domain_unknown',
        // What a domain is waiting for, per row.
        'landlord_domain_ssl_issued', 'landlord_domain_ssl_pending',
        'landlord_domain_ssl_failed', 'landlord_domain_ssl_none',
        'domain_msg_points_to', 'domain_msg_other_ip', 'domain_msg_not_found_dns',
        'landlord_msg_forbidden', 'landlord_msg_signed_out',
    ];

    public function __construct(
        private readonly LandlordGate $gate,
        private readonly LandlordSession $consoleSession,
        private readonly ConsolePermissions $permissions,
        private readonly TenantDomainRepository $domains,
        private readonly LandlordTenantRepository $tenants,
        private readonly LandlordAuditRepository $audit,
        private readonly LandlordConsole $console,
        private readonly Translator $translator,
        private readonly Csrf $csrf,
        private readonly string $assetDir,
        private readonly string $platformCurrency,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
    ) {
    }

    #[Route('/landlord/domains', name: 'landlord_domains', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $this->assertConsole($request);
        $operator = $this->consoleSession->operator($request);

        if ($operator === null) {
            return $this->redirect('/landlord/login');
        }

        if (!$this->permissions->allows($operator, 'console.domain.manage')) {
            $response = $this->renderConsole($request, $operator, 'forbidden', 'landlord/forbidden.html.twig');
            $response->setStatusCode(Response::HTTP_FORBIDDEN);

            return $response;
        }

        return $this->renderConsole($request, $operator, 'domains', 'landlord/domains.html.twig', [
            'rows' => $this->rows(),
        ]);
    }

    /**
     * Attach a pasted list: one hostname and one business key per line.
     *
     * Every line is answered, including the ones that were refused: an operator
     * who pastes forty lines needs to know which three did not go in, and why,
     * without reading a log.
     */
    #[Route('/landlord/domains/attach', name: 'landlord_domains_attach', methods: ['POST'])]
    public function attach(Request $request): JsonResponse
    {
        $guard = $this->writeGuard($request);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $lines = BulkDomainLines::parse((string) ($this->body($request)['lines'] ?? ''));

        if ($lines === []) {
            return Json::fail($this->line('landlord_bulk_empty'), [], Json::BAD_REQUEST);
        }

        $results = [];
        $attached = 0;

        foreach ($lines as $line) {
            $verdict = $line['error'];

            if ($verdict === null) {
                $tenant = $this->tenants->byKey($line['tenant_key']);
                $verdict = $tenant === null
                    ? 'no_tenant'
                    : $this->attachOne((int) $tenant['id'], $line['host']);
            }

            if ($verdict === 'attached') {
                $attached++;
            }

            $results[] = [
                'line' => $line['line'],
                'host' => $line['host'],
                'tenant_key' => $line['tenant_key'],
                'result' => $verdict,
                'message' => $this->line('landlord_bulk_r_' . $verdict),
            ];
        }

        if ($attached > 0) {
            $this->audit($request, $guard, 'domain.bulk_attached', 'domain', 0, sprintf(
                '%d domain(s) attached from a pasted list of %d line(s).',
                $attached,
                \count($lines)
            ));
        }

        return Json::ok(
            ['results' => $results, 'attached' => $attached, 'total' => \count($lines)],
            strtr($this->line('landlord_bulk_result'), ['{attached}' => (string) $attached, '{total}' => (string) \count($lines)])
        );
    }

    /** 08 §4 — the operator's "this one is the main address". */
    #[Route('/landlord/domains/primary/{id}', name: 'landlord_domains_primary', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function primary(Request $request, int $id): JsonResponse
    {
        $guard = $this->writeGuard($request);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $tenantId = $this->tenants->makePrimaryByDomain($id);

        if ($tenantId === null) {
            return Json::fail($this->line('landlord_msg_domain_unknown'), [], Json::NOT_FOUND);
        }

        $tenant = $this->tenants->get($tenantId);

        $this->audit($request, $guard, 'tenant.domain_primary', 'tenant', $tenantId, sprintf(
            'Domain #%d made the main address of %s.',
            $id,
            (string) ($tenant['name'] ?? ('tenant ' . $tenantId))
        ));

        return Json::ok(['id' => $id, 'tenant_id' => $tenantId], $this->line('landlord_msg_domain_primary'));
    }

    /* ------------------------------------------------------------------ helpers */

    /** One line, attached through the same rules as the owner's own screen. */
    private function attachOne(int $tenantId, string $host): string
    {
        $result = $this->domains->add($tenantId, $host);

        // `add()` says `added`; the screen says `attached`, which is the word an
        // operator reads back on a forty-line report.
        return $result['reason'] === 'added' ? 'attached' : (string) $result['reason'];
    }

    /**
     * Every attached domain of a business's own, with its state as the operator
     * needs to read it: status, certificate, and what the verifier last saw.
     *
     * @return list<array<string,mixed>>
     */
    private function rows(): array
    {
        $rows = $this->domains->attachedCustomDomains();

        foreach ($rows as &$row) {
            $row['is_platform'] = false;
            $row['error_text'] = $row['last_error'] === null || (string) $row['last_error'] === ''
                ? ''
                : strtr($this->line(DomainErrorText::fromCode((string) $row['last_error'])['key']), DomainErrorText::fromCode((string) $row['last_error'])['vars']);
        }
        unset($row);

        return $rows;
    }

    private function assertConsole(Request $request): void
    {
        if (!$this->gate->isConsoleHost($request->getHost())) {
            throw new NotFoundHttpException('This host does not serve the platform console.');
        }
    }

    /** @return array<string,mixed>|JsonResponse */
    private function writeGuard(Request $request): array|JsonResponse
    {
        $this->assertConsole($request);

        $operator = $this->consoleSession->operator($request);

        if ($operator === null) {
            return Json::fail($this->line('landlord_msg_signed_out'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->allows($operator, 'console.domain.manage')) {
            return Json::fail($this->line('landlord_msg_forbidden'), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        return $operator;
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
            (string) $request->getClientIp(),
            mb_substr((string) $request->headers->get('user-agent', ''), 0, 255)
        );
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

    private function line(string $key): string
    {
        return $this->translator->t($key, 'english');
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }

    private function version(string $relative): string
    {
        $mtime = @filemtime($this->assetDir . '/' . ltrim($relative, '/'));

        return $mtime === false ? '0' : (string) $mtime;
    }
}
