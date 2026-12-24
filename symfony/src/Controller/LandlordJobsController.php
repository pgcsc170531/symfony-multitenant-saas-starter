<?php

declare(strict_types=1);

namespace App\Controller;

use App\Billing\BillingEnforcer;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\LandlordProvisioningRepository;
use App\Security\ConsolePermissions;
use App\Security\LandlordSession;
use App\Tenancy\LandlordGate;
use App\Tenancy\TenantProvisioner;
use App\Ui\LandlordConsole;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F7.3 — console: the platform's own jobs · /landlord/jobs
 *
 * The screen that answers "what is the platform doing on its own, and what is
 * stuck?". It is the console half of the two worker commands:
 *
 *   • the provisioning queue — every job, its attempts, its last error, with a
 *     Retry and a Run-now so a failed business does not wait for cron;
 *   • the billing ladder — a dry run first (what would change), then the real
 *     run, exactly the two steps the command line offers.
 *
 * Nothing here is a second implementation: the buttons call the same
 * TenantProvisioner and BillingEnforcer the cron does.
 */
final class LandlordJobsController extends AbstractController
{
    private const STRINGS = [
        'landlord_jobs', 'landlord_jobs_lead', 'landlord_jobs_queue', 'landlord_jobs_empty',
        'landlord_jobs_run', 'landlord_jobs_retry', 'landlord_jobs_attempts',
        'landlord_jobs_last_error', 'landlord_jobs_ladder', 'landlord_jobs_ladder_hint',
        'landlord_jobs_check', 'landlord_jobs_apply', 'landlord_jobs_cron', 'landlord_jobs_cron_hint',
        'landlord_jobs_waiting', 'landlord_jobs_done', 'landlord_jobs_ladder_now',
        'landlord_jobs_rung_paid', 'landlord_jobs_rung_grace', 'landlord_jobs_rung_overdue',
        'landlord_jobs_rung_none', 'landlord_jobs_days_left', 'landlord_jobs_grace_until',
        'landlord_jobs_would', 'landlord_jobs_does_nothing', 'landlord_jobs_position',
        'landlord_jobs_chip_waiting', 'landlord_jobs_none_waiting', 'landlord_jobs_legend_paid',
        'landlord_jobs_legend_grace', 'landlord_jobs_legend_overdue', 'landlord_jobs_legend_none',
        'landlord_jobs_msg_retried', 'landlord_jobs_msg_missing', 'landlord_jobs_msg_ran',
        'landlord_jobs_msg_dry', 'landlord_jobs_msg_live', 'landlord_jobs_action',
        'landlord_business', 'landlord_status', 'landlord_when',
        'landlord_msg_signed_out', 'landlord_msg_forbidden',
    ];

    public function __construct(
        private readonly LandlordGate $gate,
        private readonly LandlordSession $consoleSession,
        private readonly ConsolePermissions $permissions,
        private readonly LandlordProvisioningRepository $queue,
        private readonly TenantProvisioner $provisioner,
        private readonly BillingEnforcer $enforcer,
        private readonly LandlordConsole $console,
        private readonly Translator $translator,
        private readonly Csrf $csrf,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
        private readonly string $platformCurrency,
        private readonly string $assetDir,
    ) {
    }

    #[Route('/landlord/jobs', name: 'landlord_jobs', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $guard = $this->guard($request);

        if ($guard instanceof Response) {
            return $guard;
        }

        return $this->renderConsole($request, $guard, 'jobs', 'landlord/jobs.html.twig', [
            'rows' => $this->queue->queueAll(50),
            'ladder' => $this->enforcer->positions(),
            'provision_user' => $this->provisioner->provisionUser(),
        ]);
    }

    /**
     * Drain the queue now, the same claim rule and the same provisioner the
     * cron uses (three attempts with a backoff are the provisioner's own).
     */
    #[Route('/landlord/jobs/run', name: 'landlord_jobs_run', methods: ['POST'])]
    public function run(Request $request): JsonResponse
    {
        $guard = $this->guard($request, true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);

        $results = $this->provisioner->process(5, 'console:' . (int) $guard['id']);
        $live = \count(array_filter($results, static fn (array $r): bool => (bool) $r['ok']));

        return Json::ok(
            ['processed' => \count($results), 'live' => $live],
            $this->say('landlord_jobs_msg_ran', ['{n}' => (string) \count($results)]),
            [],
            '/landlord/jobs'
        );
    }

    /** Put one failed business back in the queue. */
    #[Route('/landlord/jobs/retry', name: 'landlord_jobs_retry', methods: ['POST'])]
    public function retry(Request $request): JsonResponse
    {
        $guard = $this->guard($request, true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);

        $tenantId = (int) ($this->body($request)['tenant_id'] ?? 0);

        if ($tenantId <= 0) {
            return Json::fail($this->line('landlord_jobs_msg_missing'), [], Json::NOT_FOUND);
        }

        $this->provisioner->retry($tenantId);

        return Json::ok(
            ['tenant_id' => $tenantId],
            $this->line('landlord_jobs_msg_retried'),
            [],
            '/landlord/jobs'
        );
    }

    /**
     * The billing ladder: `live: false` reports what would change, `live: true`
     * moves the businesses. Same two steps as `app:tenant:enforce [--live]`.
     */
    #[Route('/landlord/jobs/enforce', name: 'landlord_jobs_enforce', methods: ['POST'])]
    public function enforce(Request $request): JsonResponse
    {
        $guard = $this->guard($request, true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);

        $live = (bool) ($this->body($request)['live'] ?? false);

        $result = $this->enforcer->run('console:' . (int) $guard['id'], !$live);
        $changed = \count($result['actions']);

        $actions = array_map(static fn (array $a): array => [
            'action' => (string) $a['action'],
            'tenant_id' => (int) $a['tenant_id'],
            'tenant_key' => (string) $a['tenant_key'],
            'business' => (string) $a['business'],
            'reason' => (string) $a['reason'],
        ], $result['actions']);

        return Json::ok(
            ['checked' => (int) $result['checked'], 'live' => $live, 'actions' => $actions],
            $this->say(
                $live ? 'landlord_jobs_msg_live' : 'landlord_jobs_msg_dry',
                ['{n}' => (string) $result['checked'], '{a}' => (string) $changed]
            )
        );
    }

    /* ---------------------------------------------------------------- helpers */

    /** @return array<string,mixed>|Response */
    private function guard(Request $request, bool $json = false): array|Response
    {
        if (!$this->gate->isConsoleHost($request->getHost())) {
            throw $this->createNotFoundException('Unknown host.');
        }

        $operator = $this->consoleSession->operator($request);

        if ($operator === null) {
            return $json
                ? Json::fail($this->line('landlord_msg_signed_out'), [], Json::UNAUTHENTICATED)
                : $this->redirect('/landlord/login');
        }

        if (!$this->permissions->allows($operator, 'console.jobs.manage')) {
            if ($json) {
                return Json::fail($this->line('landlord_msg_forbidden'), [], Json::FORBIDDEN);
            }

            $response = $this->renderConsole($request, $operator, 'forbidden', 'landlord/forbidden.html.twig', []);
            $response->setStatusCode(Response::HTTP_FORBIDDEN);

            return $response;
        }

        return $operator;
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

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }

    /** @param array<string,mixed> $operator @param array<string,mixed> $vars */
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
