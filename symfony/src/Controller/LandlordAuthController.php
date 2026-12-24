<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Csrf;
use App\Health\ErrorLog;
use App\Http\Json;
use App\Repository\LandlordAuditRepository;
use App\Repository\LandlordClaimRepository;
use App\Repository\LandlordInvoiceRepository;
use App\Repository\LandlordDashboardRepository;
use App\Repository\LandlordOperatorRepository;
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
 * F7.1 — Landlord console: the door, the sign-in and the overview.
 *
 * Port of `application/controllers/Console.php` + `landlord/Auth.php` +
 * `landlord/Dashboard.php`. Same URLs, same operator table, same words on the
 * refusals, same figures on the dashboard.
 *
 * What makes it a console and not a business screen:
 *
 *   • it answers on a console host only (`SP_LANDLORD_HOSTS`); on a business
 *     host every console path is a 404, and the business app is a 404 here
 *     (`LandlordGate`, wired in `TenantSubscriber`);
 *   • its data comes from the REGISTRY database only — never a tenant's;
 *   • the operator session is its own cookie (`sp_sess_landlord`), never
 *     `ci_session`, so a console sign-in can never be mistaken for a shop
 *     sign-in;
 *   • English only, on purpose: the three-language rule is for subscribers.
 */
final class LandlordAuthController extends AbstractController
{
    /**
     * Strings this controller prints; the chrome (rail, top bar, footer) comes
     * from `LandlordConsole`.
     */
    private const STRINGS = [
        'landlord_sign_in', 'landlord_sign_in_lead', 'landlord_email',
        'landlord_password', 'landlord_signing_in', 'landlord_sign_in_footnote',
        'landlord_active_businesses', 'landlord_suspended', 'landlord_waiting',
        'landlord_monthly_run_rate', 'landlord_mrr_hint', 'landlord_outstanding',
        'landlord_unpaid_invoices', 'landlord_collected_month', 'landlord_collected_hint',
        'landlord_expiring_title', 'landlord_nothing_expiring', 'landlord_expiring_remind', 'landlord_business',
        'landlord_period_ends', 'landlord_recent_activity', 'landlord_no_activity',
        'landlord_tab_expiring', 'landlord_tab_activity',
        'landlord_tab_businesses', 'landlord_tab_run_rate', 'landlord_tab_collected',
        'landlord_fleet_by_status', 'landlord_enter_credentials', 'landlord_bad_credentials',
        'landlord_signed_in', 'landlord_health_up', 'landlord_health_down', 'landlord_lead',
        'landlord_view_all',
        'landlord_msg_forbidden', 'landlord_forbidden_title', 'landlord_forbidden_lead',
        // The overview's attention queue and its health tile.
        'landlord_attention', 'landlord_attention_none', 'landlord_attention_proposals',
        'landlord_attention_claims', 'landlord_attention_overdue', 'landlord_attention_open',
        'landlord_health_label', 'landlord_health_problems', 'landlord_health_hits', 'landlord_health_ok',
        'landlord_health_open',
    ];

    /** How many days ahead the overview looks for periods about to end. */
    private const EXPIRING_DAYS = 14;

    public function __construct(
        private readonly LandlordGate $gate,
        private readonly LandlordSession $consoleSession,
        private readonly LandlordOperatorRepository $operators,
        private readonly LandlordAuditRepository $audit,
        private readonly LandlordDashboardRepository $dashboard,
        private readonly LandlordTenantRepository $tenants,
        private readonly LandlordInvoiceRepository $invoices,
        private readonly LandlordClaimRepository $claims,
        private readonly ErrorLog $errors,
        private readonly LandlordConsole $console,
        private readonly ConsolePermissions $permissions,
        private readonly Translator $translator,
        private readonly Csrf $csrf,
        private readonly string $assetDir,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
        // Bound in config/services.yaml (`sp_platform_currency`): the platform's
        // own currency, never a business's.
        private readonly string $platformCurrency,
    ) {
    }

    /* -------------------------------------------------------------------- door */

    /**
     * The door. `/console` is the legacy `Console` controller and `/landlord`
     * its route alias; both open the overview (or the sign-in when nobody is
     * signed in yet).
     */
    #[Route('/console', name: 'landlord_console', methods: ['GET'])]
    #[Route('/landlord', name: 'landlord_home', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $this->assertConsole($request);

        return $this->redirect('/landlord/dashboard');
    }

    /* ---------------------------------------------------------------- sign-in */

    #[Route('/landlord/login', name: 'landlord_login', methods: ['GET', 'POST'])]
    public function login(Request $request): Response
    {
        $this->assertConsole($request);

        if ($this->consoleSession->operator($request) !== null) {
            return $this->redirect('/landlord/dashboard');
        }

        if (!$request->isMethod('POST')) {
            return $this->loginPage($request);
        }

        $this->csrf->assert($request);

        $input = json_decode((string) $request->getContent(), true);
        if (!\is_array($input)) {
            $input = $request->request->all();
        }

        $email = strtolower(trim(strip_tags((string) ($input['email'] ?? ''))));
        // A password is an opaque secret: never strip_tags()'d.
        $password = (string) ($input['password'] ?? '');

        if ($email === '' || $password === '') {
            return Json::fail($this->translator->t('landlord_enter_credentials', 'english'), [], Json::BAD_REQUEST);
        }

        $operator = $this->operators->byEmail($email);

        if ($operator === null || !password_verify($password, (string) ($operator['password_hash'] ?? ''))) {
            // The attempt is recorded without the password, and the answer is
            // the same whether the email exists or not.
            $this->audit->log(
                'auth.failed',
                'auth',
                0,
                'Rejected sign-in for ' . $email,
                0,
                $email,
                $this->ip($request),
                $this->userAgent($request)
            );

            return Json::fail($this->translator->t('landlord_bad_credentials', 'english'), [], Json::UNAUTHENTICATED);
        }

        $operatorId = (int) $operator['id'];

        $this->operators->touchLogin($operatorId);
        $this->audit->log(
            'auth.signed_in',
            'auth',
            $operatorId,
            'Console sign-in',
            $operatorId,
            (string) $operator['email'],
            $this->ip($request),
            $this->userAgent($request)
        );

        $response = Json::ok(
            [
                'operator' => [
                    'id' => $operatorId,
                    'email' => (string) $operator['email'],
                    'name' => (string) $operator['fullname'],
                    'role' => (string) $operator['role'],
                ],
            ],
            $this->translator->t('landlord_signed_in', 'english'),
            [],
            '/landlord/dashboard'
        );

        $response->headers->setCookie($this->consoleSession->issue($operator, $request));

        return $response;
    }

    #[Route('/landlord/logout', name: 'landlord_logout', methods: ['GET'])]
    public function logout(Request $request): Response
    {
        $this->assertConsole($request);

        $operator = $this->consoleSession->operator($request);

        if ($operator !== null) {
            $this->audit->log(
                'auth.signed_out',
                'auth',
                0,
                '',
                (int) $operator['id'],
                (string) $operator['email'],
                $this->ip($request),
                $this->userAgent($request)
            );
        }

        $response = $this->redirect('/landlord/login');
        $response->headers->setCookie($this->consoleSession->forget($request));

        return $response;
    }

    /* --------------------------------------------------------------- overview */

    #[Route('/landlord/dashboard', name: 'landlord_dashboard', methods: ['GET'])]
    public function dashboard(Request $request): Response
    {
        $this->assertConsole($request);

        $operator = $this->consoleSession->operator($request);

        if ($operator === null) {
            return $this->redirect('/landlord/login');
        }

        if (!$this->permissions->allows($operator, 'console.view')) {
            $this->forbiddenAudit($request, $operator, 'console.view');

            $response = $this->renderConsole('landlord/forbidden.html.twig', $request, $operator, 'forbidden');
            $response->setStatusCode(Response::HTTP_FORBIDDEN);

            return $response;
        }

        // What needs a decision right now. Every count here is something an
        // operator can act on in one click; the panel disappears when the queue
        // is empty, because a "needs attention" list with nothing in it is
        // noise on the screen an operator opens first.
        return $this->renderConsole('landlord/dashboard.html.twig', $request, $operator, 'dashboard', [
            'counts' => $this->tenants->countsByStatus(),
            'mrr_by_currency' => $this->runRate(),
            'totals' => $this->dashboard->invoiceTotals(),
            'expiring' => $this->tenants->expiringWithin(self::EXPIRING_DAYS),
            'recent' => $this->audit->recent(8),
            'attention' => $this->attention(),
            'health' => $this->errors->summary(24),
        ]);
    }

    /**
     * The console's liveness probe: is the registry reachable? Read-only, one
     * statement, no counts and no credentials in the answer.
     */
    #[Route('/api/landlord/health', name: 'api_landlord_health', methods: ['GET'])]
    public function health(Request $request): JsonResponse
    {
        $this->assertConsole($request);

        $operator = $this->consoleSession->operator($request);

        if ($operator !== null && !$this->permissions->allows($operator, 'console.view')) {
            $this->forbiddenAudit($request, $operator, 'console.view');

            return Json::fail($this->translator->t('landlord_msg_forbidden', 'english'), [], Json::FORBIDDEN);
        }

        $up = $this->dashboard->registryUp();

        if (!$up) {
            return Json::fail(
                $this->translator->t('landlord_health_down', 'english'),
                [],
                Json::UNAVAILABLE
            );
        }

        return Json::ok(
            ['console' => true, 'registry' => true, 'time' => date('c')],
            $this->translator->t('landlord_health_up', 'english')
        );
    }

    /* ----------------------------------------------------------------- helpers */

    /**
     * A console screen: the chrome, the first paint and the versioned assets.
     * English only — the console is Salepoint's own tool.
     *
     * @param array<string,mixed> $operator
     * @param array<string,mixed> $vars
     */
    private function renderConsole(
        string $template,
        Request $request,
        array $operator,
        string $page,
        array $vars = []
    ): Response {
        $token = $this->csrf->token($request);
        $strings = $this->console->strings(self::STRINGS);
        $app = [
            'brand' => $this->brand,
            'csrf' => $token,
            'page' => $page,
        ];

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

    private function loginPage(Request $request): Response
    {
        $token = $this->csrf->token($request);
        $strings = $this->console->strings(self::STRINGS);
        $app = ['brand' => $this->brand, 'csrf' => $token, 'page' => 'login'];

        $response = $this->render('landlord/login.html.twig', [
            'brand' => $this->brand,
            'strings' => $strings,
            'css_ver' => $this->version('css/app.css'),
            'api_ver' => $this->version('js/api.js'),
            'js_ver' => $this->version('js/pages/landlord-auth.js'),
            'alpine_ver' => $this->version('js/alpine.min.js'),
            'csrf' => $token,
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * The run rate per currency, with the legacy fallback: no agreement yet is
     * `0.00` in the platform currency, never an empty card.
     *
     * @return array<string,float>
     */
    private function runRate(): array
    {
        $byCurrency = $this->dashboard->runRateByCurrency();

        return $byCurrency === [] ? ['NGN' => 0.0] : $byCurrency;
    }

    /** Console routes exist on a console host only. */
    private function assertConsole(Request $request): void
    {
        if (!$this->gate->isConsoleHost($request->getHost())) {
            throw new NotFoundHttpException('This host does not serve the platform console.');
        }
    }

    /**
     * A refused route is evidence too: the operator who tried, the key that was
     * missing and the path they asked for.
     *
     * @param array<string,mixed> $operator
     */
    private function forbiddenAudit(Request $request, array $operator, string $permission): void
    {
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

    /**
     * The do-something-now queue for the overview.
     *
     * Four questions an operator asks when they open the console: is money
     * waiting for my word, has a shop told us it paid, is anything overdue, and
     * is anything broken? Each answer is a link to the screen that resolves it.
     *
     * @return array<int,array{key:string,count:int,href:string}>
     */
    private function attention(): array
    {
        $queue = [];

        try {
            $drafts = \count($this->invoices->drafts());

            if ($drafts > 0) {
                $queue[] = ['key' => 'proposals', 'count' => $drafts, 'href' => '/landlord/invoices'];
            }

            $claims = \count($this->claims->pending());

            if ($claims > 0) {
                $queue[] = ['key' => 'claims', 'count' => $claims, 'href' => '/landlord/claims'];
            }

            $overdue = 0;

            foreach ($this->invoices->search('', 'issued') as $invoice) {
                if (!empty($invoice['due_date']) && (string) $invoice['due_date'] < date('Y-m-d')) {
                    $overdue++;
                }
            }

            if ($overdue > 0) {
                $queue[] = ['key' => 'overdue', 'count' => $overdue, 'href' => '/landlord/invoices?status=issued'];
            }
        } catch (\Throwable) {
            // A registry blip must not cost the operator their overview.
        }

        return $queue;
    }
}