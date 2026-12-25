<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Csrf;
use App\Http\Json;
use App\Http\RateLimiter;
use App\Repository\LandlordAuditRepository;
use App\Repository\LandlordPlanRepository;
use App\Repository\LandlordProvisioningRepository;
use App\Repository\SignupRepository;
use App\Tenancy\LandlordGate;
use App\Tenancy\TenantProvisioner;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * 10 §4 — an agency signs up for itself, on the website, like a shop does.
 *
 * The same door as `/signup`, a different kind: the row is created with
 * `kind = 'agency'`, the agency plan is attached, and the provisioner gives it
 * its own database and portal. What an agency may DO is decided later, by the
 * trust gate (documents + shop endorsements) — signing up is not being approved.
 */
final class AgencySignupController extends AbstractController
{
    private const RESERVED_KEYS = [
        'app', 'www', 'api', 'admin', 'mail', 'smtp', 'demo', 'landlord',
        'console', 'signup', 'help', 'static', 'assets', 'pos', 'shop',
        'billing', 'status', 'support', 'agency',
    ];

    private const STRINGS = [
        'err_too_many',
        'agency_signup_title', 'agency_signup_lead', 'agency_signup_hint', 'agency_signup_back',
        'agency_signup_tab_form', 'agency_signup_tab_need', 'agency_signup_tabs_label',
        'agency_rider_art',
        'agency_signup_form_title', 'agency_signup_form_hint', 'agency_signup_footer',
        // what it takes to finish onboarding, said on the page itself
        'agency_signup_need_title', 'agency_signup_need_lead',
        'agency_signup_need_1_title', 'agency_signup_need_1_body',
        'agency_signup_need_2_title', 'agency_signup_need_2_body',
        'agency_signup_need_3_title', 'agency_signup_need_3_body',
        'agency_signup_need_4_title', 'agency_signup_need_4_body',
        'agency_signup_note_title', 'agency_signup_note',
        'agency_doc_cac', 'agency_doc_id', 'agency_doc_address_proof', 'agency_doc_vehicle_list',
        'agency_signup_company', 'agency_signup_key', 'agency_signup_key_hint',
        'agency_signup_city', 'agency_signup_contact', 'agency_signup_email',
        'agency_signup_phone', 'agency_signup_password', 'agency_signup_confirm',
        'agency_signup_submit', 'agency_signup_wait', 'agency_signup_login',
        'agency_signup_err_name', 'agency_signup_err_key', 'agency_signup_err_reserved',
        'agency_signup_err_key_taken', 'agency_signup_err_email', 'agency_signup_err_email_taken',
        'agency_signup_err_phone', 'agency_signup_err_password', 'agency_signup_err_password_match',
        'agency_signup_ok', 'agency_signup_preparing',
    ];

    public function __construct(
        private readonly Csrf $csrf,
        private readonly RateLimiter $limiter,
        private readonly SignupRepository $signup,
        private readonly LandlordPlanRepository $plans,
        private readonly LandlordProvisioningRepository $queue,
        private readonly LandlordAuditRepository $audit,
        private readonly TenantProvisioner $provisioner,
        private readonly LandlordGate $gate,
        private readonly Translator $translator,
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
        #[Autowire('%kernel.project_dir%/public/assets')] private readonly string $assetDir,
    ) {
    }

    #[Route('/agency/signup', name: 'agency_signup', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $this->apexOnly($request);
        $locale = $this->locale($request);
        $token = $this->csrf->token($request);

        $strings = [];

        foreach (self::STRINGS as $key) {
            $strings[$key] = $this->translator->t($key, $locale);
        }

        $app = ['csrf' => $token, 'strings' => $strings];

        $response = $this->render('marketing/agency_signup.html.twig', [
            't' => $strings,
            'locale' => $locale,
            'dir' => $locale === 'arabic' ? 'rtl' : 'ltr',
            'brand' => $this->brand,
            // Back to the website: the apex on the port this request arrived on
            // (the whole platform answers on ONE port, AGENTS §2.1).
            'home_url' => $this->origin($request) . '/',
            'base' => $this->baseDomain,
            'csrf' => $token,
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'css_ver' => $this->version('css/app.css'),
            'js_ver' => $this->version('js/pages/agency-signup.js'),
            'api_ver' => $this->version('js/api.js'),
            'alpine_ver' => $this->version('js/alpine.min.js'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/agency/signup/submit', name: 'agency_signup_submit', methods: ['POST'])]
    #[Route('/api/agency/signup', name: 'api_agency_signup', methods: ['POST'])]
    public function submit(Request $request): JsonResponse
    {
        $this->apexOnly($request);
        $this->csrf->assert($request);

        $locale = $this->locale($request);

        // A4 — this door has no session in front of it: ten agencies an hour
        // from one address is an office; the eleventh is a script.
        $throttle = $this->limiter->hit('agency-signup:' . (string) ($request->getClientIp() ?? ''), 10, 3600);

        if (!$throttle['allowed']) {
            return Json::fail(
                $this->translator->t('err_too_many', $locale),
                [],
                Json::TOO_MANY,
                ['retry_after' => $throttle['retry_after']]
            );
        }
        $input = json_decode((string) $request->getContent(), true);

        if (!\is_array($input)) {
            $input = $request->request->all();
        }

        if (trim((string) ($input['website'] ?? '')) !== '') {
            return Json::fail($this->translator->t('signup_err_bot', $locale), [], Json::BAD_REQUEST);
        }

        $name = trim(strip_tags((string) ($input['company_name'] ?? '')));
        $contact = trim(strip_tags((string) ($input['contact_name'] ?? '')));
        $email = strtolower(trim(strip_tags((string) ($input['email'] ?? ''))));
        $phone = trim(strip_tags((string) ($input['phone'] ?? '')));
        $city = trim(strip_tags((string) ($input['city'] ?? '')));
        $key = strtolower(trim(strip_tags((string) ($input['tenant_key'] ?? ''))));
        $password = (string) ($input['password'] ?? '');
        $confirm = (string) ($input['password_confirm'] ?? '');

        if (strlen($name) < 2) {
            return $this->refuse('agency_signup_err_name', 'company_name', $locale);
        }

        if ($contact === '') {
            $contact = 'Owner';
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return $this->refuse('agency_signup_err_email', 'email', $locale);
        }

        if (preg_match('/^[0-9+()\-\s]{7,20}$/', $phone) !== 1) {
            return $this->refuse('agency_signup_err_phone', 'phone', $locale);
        }

        if (strlen($password) < 6) {
            return $this->refuse('agency_signup_err_password', 'password', $locale);
        }

        if (!hash_equals($password, $confirm)) {
            return $this->refuse('agency_signup_err_password_match', 'password_confirm', $locale);
        }

        $key = $key !== '' ? $key : $this->slug($name);

        if (preg_match('/^[a-z0-9][a-z0-9-]{1,29}$/', $key) !== 1) {
            return $this->refuse('agency_signup_err_key', 'tenant_key', $locale);
        }

        if (\in_array($key, self::RESERVED_KEYS, true)) {
            return $this->refuse('agency_signup_err_reserved', 'tenant_key', $locale);
        }

        if ($this->signup->keyExists($key)) {
            return $this->refuse('agency_signup_err_key_taken', 'tenant_key', $locale, Json::CONFLICT);
        }

        if ($this->signup->emailExists($email)) {
            return $this->refuse('agency_signup_err_email_taken', 'email', $locale, Json::CONFLICT);
        }

        $plan = $this->plans->agencyPlan();

        $tenantId = $this->signup->create([
            'tenant_key' => $key,
            'name' => $name,
            'db_name' => 'sp_' . str_replace('-', '_', $key),
            'kind' => 'agency',
            'plan_id' => $plan !== null ? (int) $plan['id'] : null,
            'contact_name' => $contact,
            'contact_email' => $email,
            'contact_phone' => $phone,
            'notes' => 'Agency signup' . ($city !== '' ? ' — ' . $city : ''),
        ]);

        $identity = [
            'password_hash' => md5($password),
            'business_type' => 'general_merchant',
            'language' => 'english',
            'source' => 'agency_signup',
        ];

        $queueId = $this->queue->enqueue($tenantId, $identity);

        $this->audit->log(
            'tenant.agency_signup',
            'tenant',
            $tenantId,
            'Agency signup for ' . $name . ' (' . $key . '); job #' . $queueId . ' queued',
            0,
            'agency-signup',
            (string) $request->getClientIp(),
            (string) $request->headers->get('User-Agent', '')
        );

        @set_time_limit(120);
        $result = $this->provisioner->run($tenantId, 'agency-signup', $identity);

        $ready = $result['state'] === 'active';
        $host = (string) ($result['host'] ?? ($key . '.' . $this->baseDomain));

        return Json::ok(
            [
                'state' => $ready ? 'active' : 'queued',
                'host' => $host,
                'portal' => $this->portalUrl($request, $host),
            ],
            $this->translator->t($ready ? 'agency_signup_ok' : 'agency_signup_preparing', $locale),
            [],
            null
        );
    }

    /* -------------------------------------------------------------------- helpers */

    private function apexOnly(Request $request): void
    {
        $host = strtolower($request->getHost());

        if ($host !== strtolower($this->baseDomain) || $this->gate->isConsoleHost($host)) {
            throw new NotFoundHttpException('Unknown host.');
        }
    }

    private function refuse(string $key, string $field, string $locale, int $status = Json::BAD_REQUEST): JsonResponse
    {
        $message = $this->translator->t($key, $locale);

        return Json::fail($message, [$field => $message], $status);
    }

    private function locale(Request $request): string
    {
        $lang = (string) $request->query->get('lang', '');

        return \in_array($lang, Translator::SUPPORTED, true) ? $lang : 'english';
    }

    /**
     * The portal's own address, on the port this request arrived on: the whole
     * platform answers on ONE port, so a link without it is a dead link (AGENTS
     * §2.1).
     */
    private function portalUrl(Request $request, string $host): string
    {
        $port = $request->getPort();
        $suffix = \in_array($port, [80, 443], true) ? '' : ':' . $port;

        return $this->scheme($request) . '://' . $host . $suffix . '/agency';
    }

    /** The apex origin on the port this request arrived on. */
    private function origin(Request $request): string
    {
        $port = $request->getPort();
        $suffix = \in_array($port, [80, 443], true) ? '' : ':' . $port;

        return $this->scheme($request) . '://' . $this->baseDomain . $suffix;
    }

    private function scheme(Request $request): string
    {
        $forwarded = (string) $request->headers->get('X-Forwarded-Proto', '');

        if ($forwarded !== '') {
            return strtolower(trim(explode(',', $forwarded)[0]));
        }

        return $request->isSecure() ? 'https' : 'http';
    }

    private function slug(string $name): string
    {
        $slug = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));

        return substr($slug !== '' ? $slug : 'agency', 0, 30);
    }

    private function version(string $relative): string
    {
        $mtime = @filemtime($this->assetDir . '/' . ltrim($relative, '/'));

        return $mtime === false ? '0' : (string) $mtime;
    }
}
