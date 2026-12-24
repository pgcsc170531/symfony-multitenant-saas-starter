<?php

declare(strict_types=1);

namespace App\Controller;

use App\Billing\BillingSettings;
use App\Billing\Dunning;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\BillingNoticeRepository;
use App\Repository\LandlordAuditRepository;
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
use Symfony\Component\Routing\Attribute\Route;

/**
 * F7.2 — console: the platform's billing desk · /landlord/billing
 *
 * The settings that used to be SQL-only, and the two buttons that go with them:
 *
 *   • `online_payments` — whether the shops may pay by card at all;
 *   • `due_days`, `renewal_lead_days`, `vat_rate` — how an invoice is built and
 *     how early a renewal is proposed;
 *   • `reminders_enabled` — whether the daily dunning job may email anybody;
 *   • the three bank lines that are printed on every invoice and refund.
 *
 * The screen also shows what the reminder job WOULD send today (a dry run, so
 * the answer is the real queue and not a guess) and the last notices with the
 * reason each one was skipped or failed — "did we tell them?" is a query here,
 * not a memory.
 *
 * Nothing here is a second implementation: the buttons call the same Dunning and
 * BillingSettings the commands use.
 */
final class LandlordBillingController extends AbstractController
{
    /** The settings this screen may change. Anything else is left alone. */
    private const KEYS = [
        'online_payments', 'reminders_enabled', 'due_days', 'renewal_lead_days',
        'vat_rate', 'grace_days',
        'company_name', 'company_email', 'company_phone',
        'bank_name', 'bank_account_name', 'bank_account_number',
    ];

    private const STRINGS = [
        'landlord_billing', 'landlord_billing_lead',
        'landlord_billing_settings', 'landlord_billing_settings_hint',
        'landlord_billing_save', 'landlord_billing_saved',
        'landlord_billing_payments', 'landlord_billing_payments_hint',
        'landlord_billing_reminders', 'landlord_billing_reminders_hint',
        'landlord_billing_due_days', 'landlord_billing_due_days_hint',
        'landlord_billing_lead_days', 'landlord_billing_lead_days_hint',
        'landlord_billing_grace_days', 'landlord_billing_grace_days_hint',
        'landlord_billing_vat', 'landlord_billing_vat_hint',
        'landlord_billing_company', 'landlord_billing_company_hint',
        'landlord_billing_bank', 'landlord_billing_bank_hint',
        'landlord_billing_bank_name', 'landlord_billing_bank_account', 'landlord_billing_bank_number',
        'landlord_billing_company_name', 'landlord_billing_company_email', 'landlord_billing_company_phone',
        'landlord_billing_notice',
        'landlord_billing_send', 'landlord_billing_send_hint',
        'landlord_billing_check', 'landlord_billing_check_hint',
        'landlord_billing_nothing', 'landlord_billing_notices',
        'landlord_billing_notices_empty', 'landlord_billing_no_email',
        'landlord_billing_msg_sent', 'landlord_billing_msg_dry',
        'landlord_billing_msg_nothing', 'landlord_billing_msg_off',
        'landlord_billing_msg_save_failed',
        'landlord_msg_signed_out', 'landlord_msg_forbidden',
        'landlord_business', 'landlord_status', 'landlord_when',
    ];

    public function __construct(
        private readonly LandlordGate $gate,
        private readonly LandlordSession $consoleSession,
        private readonly ConsolePermissions $permissions,
        private readonly BillingSettings $settings,
        private readonly Dunning $dunning,
        private readonly BillingNoticeRepository $notices,
        private readonly LandlordTenantRepository $tenants,
        private readonly LandlordAuditRepository $audit,
        private readonly LandlordConsole $console,
        private readonly Translator $translator,
        private readonly Csrf $csrf,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
        private readonly string $platformCurrency,
        private readonly string $assetDir,
    ) {
    }

    #[Route('/landlord/billing', name: 'landlord_billing', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $guard = $this->guard($request, false);

        if ($guard instanceof Response) {
            return $guard;
        }

        $all = $this->settings->all();
        $preview = $this->dunning->run(true);

        return $this->renderConsole($request, $guard, 'billing', 'landlord/billing.html.twig', [
            'settings' => $all,
            'preview' => $preview,
            'notices' => $this->notices->recent(15),
        ]);
    }

    /** Save the settings this screen owns. */
    #[Route('/landlord/billing/save', name: 'landlord_billing_save', methods: ['POST'])]
    public function save(Request $request): JsonResponse
    {
        $guard = $this->guard($request, true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);

        $input = $this->body($request);
        $values = [];

        foreach (self::KEYS as $key) {
            if (!\array_key_exists($key, $input)) {
                continue;
            }

            $raw = $input[$key];

            if (\in_array($key, ['online_payments', 'reminders_enabled'], true)) {
                $values[$key] = filter_var($raw, \FILTER_VALIDATE_BOOLEAN) ? '1' : '0';

                continue;
            }

            if (\in_array($key, ['due_days', 'renewal_lead_days', 'grace_days'], true)) {
                $values[$key] = (string) max(0, min(365, (int) $raw));

                continue;
            }

            if ($key === 'vat_rate') {
                $values[$key] = (string) max(0, min(100, (float) $raw));

                continue;
            }

            $values[$key] = substr(trim(strip_tags((string) $raw)), 0, 190);
        }

        if ($values === []) {
            return Json::fail($this->line('landlord_billing_msg_save_failed'), [], Json::BAD_REQUEST);
        }

        $this->settings->put($values);

        $this->audit->log(
            'billing.settings',
            'platform',
            0,
            'Billing settings updated: ' . implode(', ', array_keys($values)),
            (int) $guard['id'],
            (string) $guard['email'],
            (string) $request->getClientIp(),
            (string) $request->headers->get('User-Agent', '')
        );

        // No redirect: the operator is already on the screen, and a reload
        // would wipe the confirmation they are meant to read.
        return Json::ok(
            ['saved' => array_keys($values)],
            $this->line('landlord_billing_saved')
        );
    }

    /**
     * The reminder job: `live: false` reports what would go out, `live: true`
     * sends. Same two steps as `app:tenant:dunning [--live]`.
     */
    #[Route('/landlord/billing/dunning', name: 'landlord_billing_dunning', methods: ['POST'])]
    public function dunning(Request $request): JsonResponse
    {
        $guard = $this->guard($request, true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);

        $live = (bool) ($this->body($request)['live'] ?? false);
        $result = $this->dunning->run(!$live);

        if (!$result['enabled']) {
            return Json::fail($this->line('landlord_billing_msg_off'), [], Json::CONFLICT);
        }

        $actions = array_map(static fn (array $a): array => [
            'tenant' => (string) $a['tenant'],
            'business' => (string) $a['business'],
            'notice' => (string) $a['notice'],
            'result' => (string) $a['result'],
            'detail' => (string) $a['detail'],
        ], $result['actions']);

        if ($actions === []) {
            return Json::ok(
                ['live' => $live, 'actions' => [], 'counts' => $result['counts']],
                $this->line('landlord_billing_msg_nothing')
            );
        }

        return Json::ok(
            ['live' => $live, 'actions' => $actions, 'counts' => $result['counts']],
            $this->say(
                $live ? 'landlord_billing_msg_sent' : 'landlord_billing_msg_dry',
                ['{n}' => (string) \count($actions)]
            )
        );
    }

    /**
     * **Send reminder** — the button on a console row. One business, one
     * message, right now; the notice is the one the daily job would pick.
     */
    #[Route('/landlord/billing/remind/{id}', name: 'landlord_billing_remind', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function remind(Request $request, int $id): JsonResponse
    {
        $guard = $this->guard($request, true);

        if ($guard instanceof JsonResponse) {
            return $guard;
        }

        $this->csrf->assert($request);

        $tenant = $this->tenants->get($id);

        if ($tenant === null) {
            return Json::fail($this->line('landlord_billing_msg_nothing'), [], Json::NOT_FOUND);
        }

        $result = $this->dunning->remindTenant($tenant);

        if (!$result['ok'] && $result['notice'] === '') {
            return Json::fail($result['detail'], [], Json::BAD_REQUEST);
        }

        $this->audit->log(
            'billing.remind',
            'tenant',
            $id,
            'Reminder ' . $result['notice'] . ' for ' . (string) $tenant['tenant_key'] . ': ' . $result['detail'],
            (int) $guard['id'],
            (string) $guard['email'],
            (string) $request->getClientIp(),
            (string) $request->headers->get('User-Agent', '')
        );

        return Json::ok(
            ['notice' => $result['notice'], 'detail' => $result['detail']],
            $result['detail'] !== '' ? $result['detail'] : $this->line('landlord_billing_msg_sent'),
            [],
            null
        );
    }

    /* ------------------------------------------------------------------ helpers */

    /** @return array<string,mixed>|Response */
    private function guard(Request $request, bool $json): array|Response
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

        if (!$this->permissions->allows($operator, 'console.billing.manage')) {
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
        $mtime = @filemtime($this->assetDir . '/' . ltrim($relative, '/'));

        return $mtime === false ? '0' : (string) $mtime;
    }
}
