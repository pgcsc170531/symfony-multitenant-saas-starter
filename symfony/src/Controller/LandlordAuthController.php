<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Csrf;
use App\Http\Json;
use App\Repository\LandlordAuditRepository;
use App\Repository\LandlordDashboardRepository;
use App\Repository\LandlordOperatorRepository;
use App\Security\LandlordSession;
use App\Tenancy\LandlordGate;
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
    /** Console text (English-only, but kept in the packs so the gate stays honest). */
    private const STRINGS = [
        'landlord_console', 'landlord_sign_in', 'landlord_sign_in_lead', 'landlord_email',
        'landlord_password', 'landlord_signing_in', 'landlord_sign_in_footnote',
        'landlord_overview', 'landlord_sign_out', 'landlord_active_businesses',
        'landlord_suspended', 'landlord_waiting', 'landlord_monthly_run_rate',
        'landlord_mrr_hint', 'landlord_outstanding', 'landlord_unpaid_invoices',
        'landlord_collected_month', 'landlord_collected_hint', 'landlord_expiring_title',
        'landlord_nothing_expiring', 'landlord_business', 'landlord_period_ends',
        'landlord_recent_activity', 'landlord_no_activity', 'landlord_fleet_by_status',
        'landlord_menu', 'landlord_close_menu', 'landlord_footer_tail',
        'landlord_enter_credentials', 'landlord_bad_credentials', 'landlord_signed_in',
        'landlord_health_up', 'landlord_health_down', 'landlord_lead',
        'landlord_tenants', 'landlord_jobs', 'landlord_plans', 'landlord_invoices',
        'landlord_audit', 'landlord_not_built', 'claims',
        'search', 'no_match_found',
    ];

    /** How many days ahead the overview looks for periods about to end. */
    private const EXPIRING_DAYS = 14;

    public function __construct(
        private readonly LandlordGate $gate,
        private readonly LandlordSession $consoleSession,
        private readonly LandlordOperatorRepository $operators,
        private readonly LandlordAuditRepository $audit,
        private readonly LandlordDashboardRepository $dashboard,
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

        return $this->renderConsole('landlord/dashboard.html.twig', $request, $operator, 'dashboard', [
            'counts' => $this->dashboard->countsByStatus(),
            'mrr_by_currency' => $this->runRate(),
            'totals' => $this->dashboard->invoiceTotals(),
            'expiring' => $this->dashboard->expiringWithin(self::EXPIRING_DAYS),
            'recent' => $this->audit->recent(8),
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
        $strings = $this->translator->slice(self::STRINGS, 'english');
        $app = [
            'brand' => $this->brand,
            'csrf' => $token,
            'page' => $page,
        ];

        $response = $this->render($template, $vars + [
            'brand' => $this->brand,
            'page' => $page,
            'page_title' => $strings['landlord_overview'],
            'operator' => $operator,
            'nav' => $this->consoleNav($strings),
            'strings' => $strings,
            'platform_currency' => $this->platformCurrency,
            'css_ver' => $this->version('css/app.css'),
            'api_ver' => $this->version('js/api.js'),
            'js_ver' => $this->version('js/pages/landlord-auth.js'),
            'alpine_ver' => $this->version('js/alpine.min.js'),
            'csrf' => $token,
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        return $this->csrf->attach($response, $token);
    }

    private function loginPage(Request $request): Response
    {
        $token = $this->csrf->token($request);
        $strings = $this->translator->slice(self::STRINGS, 'english');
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
     * The console's rail: one entry per screen. The filter field at the top of
     * the rail reads these labels, so a new section needs nothing else.
     *
     * The module screens (businesses, provisioning, plans, invoices, claims,
     * audit) are F7.2 — CI3's console has them already. They are listed now,
     * but as `ready => false`: an entry that does nothing is drawn muted with a
     * reason instead of as a link that 404s (the same rule the PaySync console
     * follows for its unbuilt items). Flip `ready` when the screen lands.
     *
     * @param  array<string,string>          $strings
     * @return array<int,array<string,mixed>>
     */
    private function consoleNav(array $strings): array
    {
        $planned = $strings['landlord_not_built'];

        $item = static fn (string $key, string $label, string $href, bool $ready): array => [
            'key' => $key,
            'label' => $label,
            'href' => $href,
            'ready' => $ready,
            'note' => $ready ? '' : $planned,
        ];

        return [
            $item('dashboard', $strings['landlord_overview'], '/landlord/dashboard', true),
            $item('tenants', $strings['landlord_tenants'], '/landlord/tenants', false),
            $item('jobs', $strings['landlord_jobs'], '/landlord/jobs', false),
            $item('plans', $strings['landlord_plans'], '/landlord/plans', false),
            $item('invoices', $strings['landlord_invoices'], '/landlord/invoices', false),
            $item('claims', $strings['claims'], '/landlord/claims', false),
            $item('audit', $strings['landlord_audit'], '/landlord/audit', false),
        ];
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