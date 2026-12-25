<?php

declare(strict_types=1);

namespace App\Controller;

use App\Health\ErrorLog;
use App\Health\RouteProbe;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\LandlordAuditRepository;
use App\Repository\TenantDomainRepository;
use App\Security\ConsolePermissions;
use App\Security\LandlordSession;
use App\Tenancy\LandlordGate;
use App\Tenancy\Registry;
use App\Ui\LandlordConsole;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F7.2 — console: system health · /landlord/health
 *
 * The one screen that answers "what is breaking, for whom, since when". Every
 * 5xx the application raised is one row, grouped by fingerprint with a hit
 * counter — so a loop cannot bury the other problems, and an operator can decide
 * whether it needs a fix, a deploy or nothing at all.
 *
 * Read-only on purpose: the console diagnoses, it never edits a business's books.
 *
 * The one thing it does write is a re-check. "Is this fault fixed?" is answered
 * by sending the request again (GET only — see `RouteProbe`) and reading the
 * status that comes back, never by guessing from an old row. A row an operator
 * has confirmed fixed can then be cleared, and that is audited like any other
 * deliberate action.
 */
final class LandlordHealthController extends AbstractController
{
    private const STRINGS = [
        'landlord_health_nav', 'landlord_health_lead', 'landlord_health_problems',
        'landlord_health_hits', 'landlord_health_clean', 'landlord_health_when',
        'landlord_health_route', 'landlord_health_kind', 'landlord_health_what',
        'landlord_health_hits_col', 'landlord_health_how',
        'health_hint_not_found', 'health_hint_refused', 'health_hint_database',
        'health_hint_template', 'health_hint_generic',
        'landlord_health_label', 'landlord_health_registry', 'landlord_health_first',
        'landlord_health_up', 'landlord_health_down',
        // The re-check: the button, the verdict it prints, the clear.
        'landlord_health_recheck', 'landlord_health_checking', 'landlord_health_clear',
        'landlord_health_checked', 'landlord_health_check_fixed',
        'landlord_health_check_redirect', 'landlord_health_check_broken',
        'landlord_health_check_skipped', 'landlord_health_check_nohost',
        'landlord_health_msg_cleared', 'landlord_health_msg_not_found',
        'landlord_msg_forbidden', 'landlord_msg_signed_out',
        // 08 §6 (D2) — a custom domain served without a certificate.
        'landlord_health_ssl', 'landlord_health_ssl_lead', 'landlord_health_ssl_clean',
    ];

    public function __construct(
        private readonly LandlordGate $gate,
        private readonly LandlordSession $consoleSession,
        private readonly ConsolePermissions $permissions,
        private readonly ErrorLog $errors,
        private readonly RouteProbe $probe,
        private readonly Registry $registry,
        private readonly LandlordConsole $console,
        private readonly Translator $translator,
        private readonly Csrf $csrf,
        private readonly LandlordAuditRepository $audit,
        private readonly TenantDomainRepository $domains,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
        private readonly string $platformCurrency,
        private readonly string $assetDir,
    ) {
    }

    #[Route('/landlord/health', name: 'landlord_health', methods: ['GET'])]
    public function index(Request $request): Response
    {
        if (!$this->gate->isConsoleHost($request->getHost())) {
            throw $this->createNotFoundException('Unknown host.');
        }

        $operator = $this->consoleSession->operator($request);

        if ($operator === null) {
            return $this->redirect('/landlord/login');
        }

        if (!$this->permissions->allows($operator, 'console.view')) {
            $response = $this->renderConsole($request, $operator, 'forbidden', 'landlord/forbidden.html.twig', []);
            $response->setStatusCode(Response::HTTP_FORBIDDEN);

            return $response;
        }

        $rows = $this->errors->recent(80);

        foreach ($rows as &$row) {
            $row['hint'] = $this->errors->hint((string) $row['kind'], (int) $row['status']);
        }
        unset($row);

        $registryUp = true;

        try {
            $this->registry->landlordConnection()->fetchOne('SELECT 1');
        } catch (\Throwable) {
            $registryUp = false;
        }

        return $this->renderConsole($request, $operator, 'health', 'landlord/health.html.twig', [
            'rows' => $rows,
            'summary' => $this->errors->summary(24),
            'registry_up' => $registryUp,
            // 08 §6 (D2) — a domain customers are being sent to with no
            // certificate for more than a day.
            'ssl_trouble' => $this->domains->sslTrouble(),
        ]);
    }

    /**
     * "Is it fixed?" — send the request again and say what came back.
     *
     * GET rows only: a write replayed blind could book something twice, so a
     * POST row is refused with a sentence rather than sent.
     */
    #[Route('/landlord/health/check', name: 'landlord_health_check', methods: ['POST'])]
    public function check(Request $request): JsonResponse
    {
        $guard = $this->guard($request);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);

        $row = $this->errors->get((int) ($this->body($request)['id'] ?? 0));

        if ($row === null) {
            return Json::fail($this->line('landlord_health_msg_not_found'), [], Json::NOT_FOUND);
        }

        $result = $this->probe->probe($row);

        if ($result['reason'] === 'not_replayable') {
            return Json::ok(
                ['id' => (int) $row['id'], 'status' => null, 'fixed' => false],
                $this->line('landlord_health_check_skipped'),
                ['reason' => 'not_replayable']
            );
        }

        if ($result['reason'] === 'no_host') {
            return Json::ok(
                ['id' => (int) $row['id'], 'status' => null, 'fixed' => false],
                $this->line('landlord_health_check_nohost'),
                ['reason' => 'no_host']
            );
        }

        $status = (int) $result['status'];
        $this->errors->markChecked((int) $row['id'], $status);

        $fixed = $status < 500;
        $key = !$fixed
            ? 'landlord_health_check_broken'
            : ($status >= 300 ? 'landlord_health_check_redirect' : 'landlord_health_check_fixed');

        return Json::ok(
            ['id' => (int) $row['id'], 'status' => $status, 'fixed' => $fixed],
            $this->say($key, ['{status}' => (string) $status])
        );
    }

    /**
     * Clear one row an operator has confirmed is no longer happening, so the
     * health tile goes back to green. Audited: a diagnostic that can be swept
     * away silently is a diagnostic nobody can trust.
     */
    #[Route('/landlord/health/clear', name: 'landlord_health_clear', methods: ['POST'])]
    public function clear(Request $request): JsonResponse
    {
        $guard = $this->guard($request);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);

        $row = $this->errors->get((int) ($this->body($request)['id'] ?? 0));

        if ($row === null) {
            return Json::fail($this->line('landlord_health_msg_not_found'), [], Json::NOT_FOUND);
        }

        $this->errors->forget((int) $row['id']);

        $this->audit->log(
            'health.cleared',
            'health',
            (int) $row['id'],
            'Cleared ' . $row['kind'] . ' on ' . $row['method'] . ' ' . $row['route']
                . ($row['last_check_status'] !== null
                    ? ' after a re-check answered HTTP ' . $row['last_check_status']
                    : ' without a re-check'),
            (int) $guard['id'],
            (string) $guard['email'],
            $request->getClientIp() ?? '',
            substr((string) $request->headers->get('User-Agent', ''), 0, 250)
        );

        return Json::ok(
            ['id' => (int) $row['id']],
            $this->line('landlord_health_msg_cleared'),
            [],
            '/landlord/health'
        );
    }

    /** The console's own gate for a write: console host, operator, permission. */
    private function guard(Request $request): array|JsonResponse
    {
        if (!$this->gate->isConsoleHost($request->getHost())) {
            throw $this->createNotFoundException('Unknown host.');
        }

        $operator = $this->consoleSession->operator($request);

        if ($operator === null) {
            return Json::fail($this->line('landlord_msg_signed_out'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->allows($operator, 'console.view')) {
            return Json::fail($this->line('landlord_msg_forbidden'), [], Json::FORBIDDEN);
        }

        return $operator;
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

    /** @param array<string,string> $vars */
    private function say(string $key, array $vars = []): string
    {
        return strtr($this->line($key), $vars);
    }

    /** @param array<string,mixed> $vars */
    private function renderConsole(Request $request, array $operator, string $page, string $template, array $vars): Response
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

    private function version(string $relative): string
    {
        $path = $this->assetDir . '/' . ltrim($relative, '/');
        $mtime = @filemtime($path);

        return $mtime === false ? '0' : (string) $mtime;
    }
}
