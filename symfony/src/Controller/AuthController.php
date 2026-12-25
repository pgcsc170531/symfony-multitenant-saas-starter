<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Csrf;
use App\Http\Json;
use App\Repository\AuthRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\LegacySessionWriter;
use App\Tenancy\TenantContext;
use App\Ui\Theme;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F0.1 — Authentication and session.
 *
 * Port of `application/controllers/Auth.php`. Same URLs, same role semantics,
 * same password scheme, same words on the three refusals.
 *
 * The one deliberate difference from the legacy controller is where the session
 * is written. CI3 still owns most screens, so the sign-in it creates must be
 * readable by CI3. `LegacySessionWriter` writes CI3's own row format exactly
 * once, at login/logout (decision D13). Everything else keeps reading through
 * `Ci3SessionBridge`.
 */
final class AuthController extends AbstractController
{
    /** Strings this screen prints. Anything not listed here is an i18n bug. */
    private const STRINGS = [
        'email', 'password', 'login', 'please_wait', 'point_of_sales',
        'login_enter_username', 'login_enter_password', 'login_account_suspended',
        'login_invalid_password', 'login_email_not_found', 'login_successful',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly LegacySessionWriter $sessions,
        private readonly AuthRepository $users,
        private readonly SettingRepository $setting,
        private readonly TenantContext $tenant,
        private readonly Translator $translator,
        private readonly Theme $theme,
        private readonly Csrf $csrf,
        private readonly string $assetDir,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
    ) {
    }

    /* ------------------------------------------------------------------ screens */

    /**
     * The base URL / legacy `auth/index`.
     *
     * Faithful to the legacy order: signed in -> dashboard; Online Store on ->
     * its chosen landing page; otherwise the sign-in form.
     */
    #[Route('/auth', name: 'auth_index', methods: ['GET'])]
    #[Route('/auth/index', name: 'auth_index_legacy', methods: ['GET'])]
    public function index(Request $request): Response
    {
        if ($this->session->user($request) !== null) {
            return $this->redirect($this->home($request));
        }

        if ($this->shopEnabled()) {
            $landing = (string) $this->setting->get('ecommerce_landing_page', 'shop');

            if (!\in_array($landing, ['shop', 'customer_login', 'admin_login'], true)) {
                $landing = 'shop';
            }

            if ($landing === 'customer_login') {
                return $this->redirect('/shop/login');
            }

            if ($landing === 'shop') {
                return $this->redirect('/shop');
            }

            // `admin_login` falls through to the form below.
        }

        return $this->loginPage($request);
    }

    /** The back-office door used by bookmarks and the PWA. */
    #[Route('/auth/admin', name: 'auth_admin', methods: ['GET'])]
    public function admin(Request $request): Response
    {
        if ($this->session->user($request) !== null) {
            return $this->redirect($this->home($request));
        }

        return $this->loginPage($request);
    }

    /* --------------------------------------------------------------------- write */

    #[Route('/auth/login', name: 'auth_login', methods: ['GET', 'POST'])]
    public function login(Request $request): Response
    {
        // The legacy action is POST-only; a GET is the base URL.
        if (!$request->isMethod('POST')) {
            return $this->redirect('/auth');
        }

        $this->csrf->assert($request);

        $locale = $this->pageLocale($request);

        $input = json_decode((string) $request->getContent(), true);
        if (!\is_array($input)) {
            $input = $request->request->all();
        }

        $email = trim(strip_tags((string) ($input['email'] ?? '')));
        // Passwords are never strip_tags()'d: a password is an opaque secret,
        // and changing it here would lock out an account whose password contains
        // characters the sanitiser removes.
        $password = (string) ($input['password'] ?? '');

        if ($email === '') {
            $message = $this->translator->t('login_enter_username', $locale);

            return Json::fail($message, ['email' => $message], Json::BAD_REQUEST);
        }

        if ($password === '') {
            $message = $this->translator->t('login_enter_password', $locale);

            return Json::fail($message, ['password' => $message], Json::BAD_REQUEST);
        }

        $result = $this->users->verify($email, $password);

        if (($result['valid'] ?? false) !== true) {
            $key = (string) ($result['error'] ?? 'login_invalid_password');
            $status = $key === 'login_account_suspended' ? Json::FORBIDDEN : Json::UNAUTHENTICATED;

            return Json::fail($this->translator->t($key, $locale), [], $status);
        }

        $sessionId = $this->sessions->create($result, $request, $locale);

        $this->users->logLogin(
            (int) $result['user_id'],
            (string) ($result['fullname'] ?? ''),
            (int) $result['role_id']
        );

        $response = Json::ok(
            [
                'user' => [
                    'id' => (int) $result['user_id'],
                    'email' => (string) $result['user_email'],
                    'role' => (int) $result['role_id'],
                    'outlet' => (int) $result['outlet_id'],
                    'name' => (string) ($result['fullname'] ?? ''),
                ],
            ],
            $this->translator->t('login_successful', $locale),
            [],
            // 10 — a delivery agency has no shop back office: its portal is /agency.
            $this->home($request)
        );

        $response->headers->setCookie($this->sessions->cookie($sessionId, $request));

        return $response;
    }

    /** Where a signed-in user belongs: the shop back office, or the agency portal. */
    private function home(Request $request): string
    {
        return ($this->tenant->isResolved() && $this->tenant->tenant()->isAgency()) ? '/agency' : '/dashboard';
    }

    #[Route('/auth/logout', name: 'auth_logout', methods: ['GET'])]
    public function logout(Request $request): Response
    {
        $this->sessions->destroy($this->session->id($request));

        $response = $this->redirect('/auth');
        $response->headers->setCookie($this->sessions->forget($request));

        return $response;
    }

    /** The signed-in operator, for the Alpine shell and for probes. */
    #[Route('/api/session', name: 'api_session', methods: ['GET'])]
    public function session(Request $request): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail(
                $this->translator->t('err_session', $this->pageLocale($request)),
                [],
                Json::UNAUTHENTICATED
            );
        }

        return Json::ok($user->toArray());
    }

    /**
     * Legacy helper method, kept because it is a public URL in CI3.
     * It never rendered a page; it echoes the address.
     */
    #[Route('/auth/get_client_ip', name: 'auth_get_client_ip', methods: ['GET'])]
    public function getClientIp(Request $request): Response
    {
        return new Response((string) ($request->getClientIp() ?? 'UNKNOWN'), 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }

    /* -------------------------------------------------------------------- helpers */

    private function loginPage(Request $request): Response
    {
        $locale = $this->pageLocale($request);
        $setting = $this->setting->row();
        $siteName = (string) ($setting['site_name'] ?? $this->tenant->tenant()->name);
        $token = $this->csrf->token($request);

        $app = [
            'brand' => $this->brand,
            'locale' => $locale,
            'csrf' => $token,
        ];

        $response = $this->render('auth/login.html.twig', [
            'brand' => $this->brand,
            'site_name' => $siteName,
            'locale' => $locale,
            'dir' => $locale === 'arabic' ? 'rtl' : 'ltr',
            'themeVars' => $this->theme->cssVars((string) ($setting['primary_color'] ?? '')),
            'css_ver' => $this->version('css/app.css'),
            'js_ver' => $this->version('js/api.js'),
            'alpine_ver' => $this->version('js/alpine.min.js'),
            'csrf' => $token,
            'strings' => $this->translator->slice(self::STRINGS, $locale),
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /** `?lang=` for verification, otherwise the language LangSwitch stored. */
    private function pageLocale(Request $request): string
    {
        $lang = $request->query->get('lang');

        if (\is_string($lang) && \in_array($lang, Translator::SUPPORTED, true)) {
            return $lang;
        }

        return $this->session->locale($request);
    }

    /**
     * `shop_enabled()` from the legacy helper, including its column guard: an
     * install migrated before the Online Store existed has no such column and
     * must still show the login form rather than fail.
     */
    private function shopEnabled(): bool
    {
        return $this->setting->has('ecommerce_enabled')
            && (int) $this->setting->get('ecommerce_enabled', 0) === 1;
    }

    /** mtime is the cache key, exactly as the shell does it. */
    private function version(string $relative): string
    {
        $mtime = @filemtime($this->assetDir . '/' . ltrim($relative, '/'));

        return $mtime === false ? '0' : (string) $mtime;
    }
}
