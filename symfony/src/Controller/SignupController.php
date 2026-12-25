<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Csrf;
use App\Http\Json;
use App\Http\RateLimiter;
use App\Repository\LandlordAuditRepository;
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
 * F7.4 — Self-service signup.
 *
 * Port of `application/controllers/Signup.php` (stage S6) — the only public
 * page that creates a business.
 *
 * Marketing host only, exactly like the CI3 original: a shop's own domain must
 * never serve it, and neither may the console host. On any other host this is a
 * 404, not a redirect — a shop does not advertise a signup form to its own
 * customers.
 *
 * The order is the same as the legacy controller and it is the point of it:
 *   1. validate the six fields (the honeypot first);
 *   2. the business is queued FIRST — the queue row is the durable record;
 *   3. provision it inline, so the common case is "your shop is ready" in the
 *      same breath: no waiting for a cron tick, no email round trip;
 *   4. if the inline run fails, the visitor still lands on a calm page that
 *      polls until the worker finishes, and the queue keeps the truth either
 *      way — including the password the owner chose (queue `payload`, migration
 *      009), so the worker does not replace it with a temporary one.
 */
final class SignupController extends AbstractController
{
    /** Addresses nobody may take: they are hosts or routes of the platform. */
    private const RESERVED_KEYS = [
        'app', 'www', 'api', 'admin', 'mail', 'smtp', 'demo', 'landlord',
        'console', 'signup', 'help', 'static', 'assets', 'pos', 'shop',
        'billing', 'status', 'support',
    ];

    private const BUSINESS_TYPES = [
        'general_merchant', 'pharmacy', 'wholesale_distributor',
        'restaurant_food', 'fashion_boutique', 'building_materials',
    ];

    /** Strings these screens print. Anything not listed here is an i18n bug. */
    private const STRINGS = [
        'err_too_many',
        'signup_title', 'signup_lead', 'signup_intro',
        'signup_benefit_free_title', 'signup_benefit_free',
        'signup_benefit_address_title', 'signup_benefit_address',
        'signup_benefit_counter_title', 'signup_benefit_counter',
        'signup_benefit_keep_title', 'signup_benefit_keep',
        'signup_help_title', 'signup_help',
        'signup_form_title', 'signup_form_hint',
        'signup_business_name', 'signup_shop_address', 'signup_address_hint',
        'signup_owner_name', 'signup_phone', 'signup_email',
        'signup_type', 'signup_type_hint',
        'signup_password', 'signup_password_confirm', 'signup_password_hint',
        'signup_submit', 'signup_submitting', 'signup_terms',
        'signup_back', 'signup_home',
        'signup_type_general_merchant', 'signup_type_pharmacy',
        'signup_type_wholesale_distributor', 'signup_type_restaurant_food',
        'signup_type_fashion_boutique', 'signup_type_building_materials',
        'signup_received_title', 'signup_received_ready_title',
        'signup_received_ready', 'signup_received_waiting_title',
        'signup_received_waiting', 'signup_received_address',
        'signup_received_signin', 'signup_received_missing',
        'signup_received_failed_title', 'signup_received_failed',
        'signup_received_checking',
        'signup_err_bot', 'signup_err_name', 'signup_err_email',
        'signup_err_phone', 'signup_err_password', 'signup_err_password_match',
        'signup_err_key', 'signup_err_reserved', 'signup_err_key_taken',
        'signup_err_email_taken', 'signup_ok_ready', 'signup_ok_preparing',
    ];

    public function __construct(
        private readonly LandlordGate $gate,
        private readonly SignupRepository $signup,
        private readonly LandlordProvisioningRepository $queue,
        private readonly TenantProvisioner $provisioner,
        private readonly LandlordAuditRepository $audit,
        private readonly Translator $translator,
        private readonly Csrf $csrf,
        private readonly RateLimiter $limiter,
        private readonly string $assetDir,
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
    ) {
    }

    /* ------------------------------------------------------------------ screens */

    /** `GET /signup` — the form. */
    #[Route('/signup', name: 'signup', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $this->apexOnly($request);

        return $this->form($request);
    }

    /**
     * `GET /signup/received?key=…` — where the visitor waits, and watches.
     *
     * Rendered with the current state so the page is right even before the
     * JavaScript polls: a business already provisioned shows "your shop is
     * ready" on the first paint.
     */
    #[Route('/signup/received', name: 'signup_received', methods: ['GET'])]
    public function received(Request $request): Response
    {
        $this->apexOnly($request);

        $key = $this->key($request->query->get('key'));
        $tenant = $key !== '' ? $this->signup->byKey($key) : null;

        return $this->waitingPage($request, $key, $tenant);
    }

    /* ------------------------------------------------------------------- writes */

    /**
     * `POST /signup/submit` (legacy path) — also answers `/api/signup`.
     *
     * Both names are registered on purpose: the form posts to the legacy URL, so
     * a redirect from an old bookmark keeps working, and the JSON API keeps the
     * `/api/…` shape every other endpoint has.
     */
    #[Route('/signup/submit', name: 'signup_submit', methods: ['POST'])]
    #[Route('/api/signup', name: 'api_signup', methods: ['POST'])]
    public function submit(Request $request): Response
    {
        $this->apexOnly($request);
        $this->csrf->assert($request);

        $locale = $this->pageLocale($request);

        // A4 — the shop door has a honeypot, but a script ignores a honeypot.
        // Twenty businesses an hour from one address is a reseller; the
        // twenty-first is a loop.
        $throttle = $this->limiter->hit('shop-signup:' . (string) ($request->getClientIp() ?? ''), 20, 3600);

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

        // Honeypot: a real person never fills the hidden field.
        if (trim((string) ($input['website'] ?? '')) !== '') {
            return Json::fail($this->translator->t('signup_err_bot', $locale), [], Json::BAD_REQUEST);
        }

        $name = trim(strip_tags((string) ($input['business_name'] ?? '')));
        $owner = trim(strip_tags((string) ($input['owner_name'] ?? '')));
        $email = strtolower(trim(strip_tags((string) ($input['email'] ?? ''))));
        $phone = trim(strip_tags((string) ($input['phone'] ?? '')));
        $type = strtolower(trim(strip_tags((string) ($input['business_type'] ?? ''))));
        $key = strtolower(trim(strip_tags((string) ($input['tenant_key'] ?? ''))));

        // Passwords are never strip_tags()'d — same rule as the login.
        $password = (string) ($input['password'] ?? '');
        $confirm = (string) ($input['password_confirm'] ?? '');

        if (strlen($name) < 2) {
            return $this->refuse('signup_err_name', 'business_name', $locale);
        }

        if ($owner === '') {
            $owner = 'Owner';
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return $this->refuse('signup_err_email', 'email', $locale);
        }

        if (preg_match('/^[0-9+()\-\s]{7,20}$/', $phone) !== 1) {
            return $this->refuse('signup_err_phone', 'phone', $locale);
        }

        if (strlen($password) < 6) {
            return $this->refuse('signup_err_password', 'password', $locale);
        }

        if (!hash_equals($password, $confirm)) {
            return $this->refuse('signup_err_password_match', 'password_confirm', $locale);
        }

        if (!\in_array($type, self::BUSINESS_TYPES, true)) {
            $type = 'general_merchant';
        }

        $key = $key !== '' ? $key : $this->slug($name);

        if (preg_match('/^[a-z0-9][a-z0-9-]{1,29}$/', $key) !== 1) {
            return $this->refuse('signup_err_key', 'tenant_key', $locale);
        }

        if (\in_array($key, self::RESERVED_KEYS, true)) {
            return $this->refuse('signup_err_reserved', 'tenant_key', $locale);
        }

        if ($this->signup->keyExists($key)) {
            return $this->refuse('signup_err_key_taken', 'tenant_key', $locale, Json::CONFLICT);
        }

        if ($this->signup->emailExists($email)) {
            return $this->refuse('signup_err_email_taken', 'email', $locale, Json::CONFLICT);
        }

        $tenantId = $this->signup->create([
            'tenant_key' => $key,
            'name' => $name,
            'db_name' => 'sp_' . str_replace('-', '_', $key),
            'contact_name' => $owner,
            'contact_email' => $email,
            'contact_phone' => $phone,
            'notes' => 'Self-service signup',
        ]);

        $identity = [
            'password_hash' => md5($password),
            'business_type' => $type,
            'language' => 'english',
            'source' => 'signup',
        ];

        $queueId = $this->queue->enqueue($tenantId, $identity);

        $this->audit->log(
            'tenant.signup',
            'tenant',
            $tenantId,
            'Self-service signup for ' . $name . ' (' . $key . '); job #' . $queueId . ' queued',
            0,
            'signup',
            (string) $request->getClientIp(),
            (string) $request->headers->get('User-Agent', '')
        );

        // Try to finish NOW. A new shop that appears in seconds is the whole
        // difference between "software" and "a project".
        @set_time_limit(120);

        $result = $this->provisioner->run($tenantId, 'signup', $identity);

        $ready = $result['state'] === 'active';
        $host = (string) ($result['host'] ?? $this->hostForKey($key));

        return Json::ok(
            [
                'state' => $ready ? 'active' : 'queued',
                'host' => $host,
                'email' => $email,
                'steps' => $result['steps'],
                'queue' => $queueId,
            ],
            $this->translator->t($ready ? 'signup_ok_ready' : 'signup_ok_preparing', $locale),
            [],
            '/signup/received?key=' . rawurlencode($key)
        );
    }

    /* --------------------------------------------------------------------- polls */

    /**
     * `GET /signup/status?key=…` — polled by the waiting page until the business
     * is live. The legacy path; `/api/signup/status` answers the same shape.
     */
    #[Route('/signup/status', name: 'signup_status', methods: ['GET'])]
    #[Route('/api/signup/status', name: 'api_signup_status', methods: ['GET'])]
    public function status(Request $request): JsonResponse
    {
        $this->apexOnly($request);

        $locale = $this->pageLocale($request);
        $key = $this->key($request->query->get('key'));
        $tenant = $key !== '' ? $this->signup->byKey($key) : null;

        if ($tenant === null) {
            return Json::fail($this->translator->t('signup_received_missing', $locale), [], Json::NOT_FOUND);
        }

        return Json::ok(
            [
                'state' => (string) $tenant['status'],
                'host' => $this->hostForKey($key),
                'reason' => $tenant['status_reason'],
            ],
            'Status: ' . (string) $tenant['status']
        );
    }

    /* ------------------------------------------------------------------- screens */

    private function form(Request $request): Response
    {
        $locale = $this->pageLocale($request);
        $token = $this->csrf->token($request);
        $strings = $this->translator->slice(self::STRINGS, $locale);

        $types = [];

        foreach (self::BUSINESS_TYPES as $type) {
            $types[$type] = $strings['signup_type_' . $type] ?? $type;
        }

        $response = $this->render('marketing/signup.html.twig', $this->pageData($request, $locale, $token) + [
            'types' => $types,
            'strings' => $strings,
            'app_json' => $this->appJson($locale, $token),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * @param array<string,mixed>|null $tenant
     */
    private function waitingPage(Request $request, string $key, ?array $tenant): Response
    {
        $locale = $this->pageLocale($request);
        $token = $this->csrf->token($request);

        $host = $tenant !== null ? $this->hostForKey($key) : '';

        $response = $this->render('marketing/signup_received.html.twig', $this->pageData($request, $locale, $token) + [
            'strings' => $this->translator->slice(self::STRINGS, $locale),
            'key' => $key,
            'found' => $tenant !== null,
            'state' => (string) ($tenant['status'] ?? 'unknown'),
            'reason' => (string) ($tenant['status_reason'] ?? ''),
            'business' => (string) ($tenant['name'] ?? ''),
            'host' => $host,
            'signin_url' => $this->signInUrl($request, $host),
            'app_json' => $this->appJson($locale, $token),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /** @return array<string,mixed> the variables both public pages share */
    private function pageData(Request $request, string $locale, string $token): array
    {
        return [
            'brand' => $this->brand,
            'base' => $this->baseDomain,
            'locale' => $locale,
            'dir' => $locale === 'arabic' ? 'rtl' : 'ltr',
            'css_ver' => $this->version('css/app.css'),
            'js_ver' => $this->version('js/api.js'),
            'alpine_ver' => $this->version('js/alpine.min.js'),
            'app_js_ver' => $this->version('js/pages/signup.js'),
            'csrf' => $token,
            'year' => date('Y'),
            'home_url' => $this->homeUrl($request),
        ];
    }

    /* -------------------------------------------------------------------- helpers */

    /**
     * The signup form lives on the bare domain only. A shop's own host and the
     * console host answer 404, exactly as CI3's `SP_TENANT_KEY` guard did.
     */
    private function apexOnly(Request $request): void
    {
        $host = strtolower($request->getHost());

        if ($host !== strtolower($this->baseDomain) || $this->gate->isConsoleHost($host)) {
            throw new NotFoundHttpException('Unknown host.');
        }
    }

    private function refuse(
        string $key,
        string $field,
        string $locale,
        int $status = Json::BAD_REQUEST
    ): JsonResponse {
        $message = $this->translator->t($key, $locale);

        return Json::fail($message, [$field => $message], $status);
    }

    /** `?lang=` when it is one we ship, otherwise English. */
    private function pageLocale(Request $request): string
    {
        $lang = $request->query->get('lang');

        if (\is_string($lang) && \in_array($lang, Translator::SUPPORTED, true)) {
            return $lang;
        }

        return 'english';
    }

    private function appJson(string $locale, string $token): string
    {
        return (string) json_encode([
            'brand' => $this->brand,
            'locale' => $locale,
            'csrf' => $token,
            'base' => $this->baseDomain,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** A trimmed, lower-cased shop address from the query string. */
    private function key(mixed $raw): string
    {
        $key = strtolower(trim((string) $raw));

        return preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/', $key) === 1 ? $key : '';
    }

    private function hostForKey(string $key): string
    {
        $base = strtolower(trim($this->baseDomain, '. '));

        return $base === '' || $key === '' ? '' : $key . '.' . $base;
    }

    private function homeUrl(Request $request): string
    {
        return $request->getSchemeAndHttpHost() . '/';
    }

    /**
     * The new shop's own door: `http://<key>.<base>[:port]/auth`.
     *
     * The port is the one this request arrived on, because in development the
     * apex and the shop share a port and only the name differs — a link without
     * it would go to port 80 and nowhere.
     */
    private function signInUrl(Request $request, string $host): string
    {
        if ($host === '') {
            return '';
        }

        $port = $request->getPort();
        $suffix = \in_array($port, [80, 443], true) ? '' : ':' . $port;

        return $request->getScheme() . '://' . $host . $suffix . '/auth';
    }

    /**
     * A readable address from the business name, made unique by suffixes.
     *
     * Same algorithm as the legacy `slug()`: strip to dashes, 26 characters at
     * most, never a reserved word, then `-2`, `-3`… until it is free.
     */
    private function slug(string $name): string
    {
        $slug = strtolower(trim($name));
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');
        $slug = substr($slug, 0, 26);

        if (strlen($slug) < 2) {
            $slug = 'shop';
        }

        if (\in_array($slug, self::RESERVED_KEYS, true)) {
            $slug .= '-shop';
        }

        $candidate = $slug;
        $n = 2;

        while ($this->signup->keyExists($candidate)) {
            $candidate = $slug . '-' . $n;
            $n++;
        }

        return $candidate;
    }

    private function version(string $relative): string
    {
        $mtime = @filemtime($this->assetDir . '/' . ltrim($relative, '/'));

        return $mtime === false ? '0' : (string) $mtime;
    }
}
