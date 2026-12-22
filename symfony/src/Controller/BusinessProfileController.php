<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\LegacySessionWriter;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Ui\LocaleOverride;
use App\Ui\LogoStore;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F1.5 — business profile, system settings and the first-run wizard.
 *
 * Port of `Setting::business_profile()`, `Setting::save_business_profile()` and
 * `Setting::system_setting()` (which was only ever a redirect to this screen).
 *
 * Same fields, same whitelists, same fallbacks (a malformed colour falls back to
 * the brand green instead of being written), same "role 1 or 2" gate, same
 * `assets/img/logo/logo.jpg` upload with the 5 MB ceiling.
 *
 * Three deliberate differences, all on the feature page:
 *   • only the columns this screen shows are written, so an install with the
 *     online store or the offline POS enabled keeps those settings untouched;
 *   • the logo upload reports WHY it failed (format, size, permissions) instead
 *     of the legacy's silent 500 KB rejection;
 *   • the first run is enforced: until `setup_completed` is 1, the dashboard sends
 *     a role 1/2 operator here (AGENTS.md §7.4).
 */
final class BusinessProfileController extends AbstractController
{
    private const BUSINESS_TYPES = [
        'general_merchant', 'pharmacy', 'wholesale_distributor',
        'restaurant_food', 'fashion_boutique', 'building_materials',
    ];

    private const PRICE_MODELS = ['purchase_retail', 'purchase_retail_adjust', 'purchase_wholesale_retail'];

    private const PAGINATION = ['10', '20', '50', '100'];

    private const DATE_FORMATS = [
        'Y-m-d' => 'yyyy-mm-dd', 'Y.m.d' => 'yyyy.mm.dd', 'Y/m/d' => 'yyyy/mm/dd',
        'm-d-Y' => 'mm-dd-yyyy', 'm.d.Y' => 'mm.dd.yyyy', 'm/d/Y' => 'mm/dd/yyyy',
        'd-m-Y' => 'dd-mm-yyyy', 'd.m.Y' => 'dd.mm.yyyy', 'd/m/Y' => 'dd/mm/yyyy',
    ];

    private const STRINGS = [
        'business_profile', 'business_name', 'owner_name', 'business_phone',
        'business_address', 'business_type', 'default_language', 'price_model',
        'primary_color', 'primary_color_hint', 'logo', 'browse',
        'business_information', 'business_information_hint', 'business_preferences',
        'business_preferences_hint', 'expiry_tracking', 'auto_product_code',
        'show_percentage', 'discount_enabled', 'discount_enabled_hint',
        'dashboard_values_hidden', 'dashboard_values_hidden_hint',
        'low_stock_threshold', 'collection_sale', 'restaurant_mode',
        'pos_display_settings', 'pos_display_settings_hint', 'pos_display_product',
        'pos_display_keyboard', 'pos_default_customer', 'name', 'photo', 'both',
        'yes', 'no', 'system_setting', 'system_settings_hint', 'system_timezone',
        'pagination_per_page', 'tax', 'currency', 'system_date_format', 'save',
        'please_wait', 'business_profile_saved', 'err_forbidden', 'err_session',
        // business types, price models
        'general_merchant', 'pharmacy', 'wholesale_distributor', 'restaurant_food',
        'fashion_boutique', 'building_materials',
        'price_purchase_retail', 'price_purchase_retail_adjust', 'price_purchase_wholesale_retail',
        // first-run wizard + refusals
        'bp_wizard_title', 'bp_wizard_hint', 'bp_finish_setup', 'bp_enter_name',
        'bp_tax_numeric', 'bp_save_failed', 'bp_logo_invalid', 'bp_logo_too_large',
        'bp_logo_failed',
        // Offline till (F4.3): queue sales on the device, and when a till counts
        // as "not reporting".
        'pos_offline_sales', 'pos_offline_sales_hint', 'pos_offline_sales_auto',
        'pos_offline_sales_yes', 'pos_offline_sales_no', 'offline_stale_minutes',
        'offline_stale_minutes_hint',
        // Online Store (F6.1): the storefront toggle and its payment guidelines.
        'online_store', 'online_store_hint', 'online_store_enable',
        'online_store_outlet', 'first_active_outlet', 'delivery_fee',
        'free_delivery_threshold', 'checkout_stock_policy', 'checkout_stock_block',
        'checkout_stock_backorder', 'online_store_show_images',
        'online_store_show_images_hint', 'online_store_open_signup', 'online_store_open_signup_hint',
        'online_store_show_prices', 'online_store_show_prices_hint', 'online_store_discount_percent',
        'online_store_discount_percent_hint', 'landing_page', 'landing_page_shop',
        'landing_page_customer_login', 'landing_page_admin_login',
        'online_store_price_mode', 'online_store_price_mode_hint',
        'price_mode_retail', 'price_mode_wholesale', 'payment_guidelines',
        'payment_guidelines_hint', 'payment_whatsapp_number', 'payment_whatsapp_hint',
        'payment_bank_name', 'payment_account_name', 'payment_account_number',
        'welcome_title', 'welcome_message',
        'bp_delivery_fee_numeric', 'bp_low_stock_whole',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly LogoStore $logo,
        private readonly LegacySessionWriter $sessions,
    ) {
    }

    /* ------------------------------------------------------------------ screen */

    #[Route('/setting/business_profile', name: 'setting_business_profile', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $gate = $this->gate($user);

        if ($gate !== null) {
            return $gate;
        }

        $locale = $user->locale;
        $row = $this->setting->row();

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, 'business_profile', 'business_profile', self::STRINGS);
        $app = $data + [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/business-profile.js',
        ];

        $response = $this->render('setting/business_profile.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'profile' => [
                'site_name' => (string) ($row['site_name'] ?? ''),
                'owner_name' => (string) ($row['owner_name'] ?? ''),
                'business_phone' => (string) ($row['business_phone'] ?? ''),
                'business_address' => (string) ($row['business_address'] ?? ''),
                'business_type' => (string) ($row['business_type'] ?? 'general_merchant'),
                'default_language' => (string) ($row['default_language'] ?? 'english'),
                'price_model' => (string) ($row['price_model'] ?? 'purchase_retail'),
                'primary_color' => (string) ($row['primary_color'] ?? '#0F766E'),
                'expiry_tracking' => (string) ($row['expiry_tracking'] ?? '0'),
                'auto_product_code' => (string) ($row['auto_product_code'] ?? '0'),
                'show_percentage' => (string) ($row['show_percentage'] ?? '1'),
                'discount_enabled' => (string) ($row['discount_enabled'] ?? '1'),
                'dashboard_values_hidden' => (string) ($row['dashboard_values_hidden'] ?? '1'),
                'low_stock_threshold' => (string) ($row['low_stock_threshold'] ?? '5'),
                'collection_sale' => (string) ($row['collection_sale'] ?? '0'),
                'restaurant_mode' => (string) ($row['restaurant_mode'] ?? '0'),
                'display_product' => (string) ($row['display_product'] ?? '1'),
                'display_keyboard' => (string) ($row['display_keyboard'] ?? '1'),
                'default_customer_id' => (string) ($row['default_customer_id'] ?? '0'),
                'pos_offline_sales' => (string) ($row['pos_offline_sales'] ?? 'auto'),
                'offline_stale_minutes' => (string) ($row['offline_stale_minutes'] ?? '15'),
                // Online Store (F6.1).
                'ecommerce_enabled' => (string) ($row['ecommerce_enabled'] ?? '0'),
                'ecommerce_outlet_id' => (string) ($row['ecommerce_outlet_id'] ?? '0'),
                'ecommerce_delivery_fee' => (string) ($row['ecommerce_delivery_fee'] ?? '0.00'),
                'ecommerce_free_delivery_threshold' => (string) ($row['ecommerce_free_delivery_threshold'] ?? '0.00'),
                'ecommerce_low_stock_threshold' => (string) ($row['ecommerce_low_stock_threshold'] ?? '5'),
                'ecommerce_checkout_stock_policy' => (string) ($row['ecommerce_checkout_stock_policy'] ?? 'block'),
                'ecommerce_show_images' => (string) ($row['ecommerce_show_images'] ?? '1'),
                'ecommerce_open_signup' => (string) ($row['ecommerce_open_signup'] ?? '1'),
                'ecommerce_show_prices' => (string) ($row['ecommerce_show_prices'] ?? '1'),
                'ecommerce_discount_percent' => (string) ($row['ecommerce_discount_percent'] ?? '0'),
                'ecommerce_landing_page' => (string) ($row['ecommerce_landing_page'] ?? 'shop'),
                'ecommerce_price_mode' => (string) ($row['ecommerce_price_mode'] ?? 'retail'),
                'payment_whatsapp_number' => (string) ($row['payment_whatsapp_number'] ?? ''),
                'payment_bank_name' => (string) ($row['payment_bank_name'] ?? ''),
                'payment_account_name' => (string) ($row['payment_account_name'] ?? ''),
                'payment_account_number' => (string) ($row['payment_account_number'] ?? ''),
                'ecommerce_welcome_title' => (string) ($row['ecommerce_welcome_title'] ?? ''),
                'ecommerce_welcome_message' => (string) ($row['ecommerce_welcome_message'] ?? ''),
                'timezone' => (string) ($row['timezone'] ?? ''),
                'pagination' => (string) ($row['pagination'] ?? '10'),
                'tax' => (string) ($row['tax'] ?? '0'),
                'currency' => (string) ($row['currency'] ?? ''),
                'datetime_format' => (string) ($row['datetime_format'] ?? 'Y-m-d'),
                'site_logo' => (string) ($row['site_logo'] ?? ''),
            ],
            'first_run' => !$this->setupCompleted(),
            'logo_url' => $this->logo->url((string) ($row['site_logo'] ?? '')),
            'business_types' => $this->types($locale),
            'price_models' => [
                'purchase_retail' => $this->translator->t('price_purchase_retail', $locale),
                'purchase_retail_adjust' => $this->translator->t('price_purchase_retail_adjust', $locale),
                'purchase_wholesale_retail' => $this->translator->t('price_purchase_wholesale_retail', $locale),
            ],
            'timezones' => $this->setting->timezones(),
            'currencies' => $this->setting->currencies(),
            'customers' => $this->setting->customers(),
            'outlets' => $this->setting->outlets(),
            'pagination_options' => self::PAGINATION,
            'date_formats' => self::DATE_FORMATS,
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * The legacy `system_setting` screen was merged into this one long ago; the
     * URL is kept and redirected so old bookmarks and menu entries still land
     * somewhere sensible.
     */
    #[Route('/setting/system_setting', name: 'setting_system_setting', methods: ['GET'])]
    public function systemSetting(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'settings.system') && !$this->permissions->can($user, 'settings.business_profile')) {
            return $this->forbidden();
        }

        return $this->redirect('/setting/business_profile');
    }

    /* -------------------------------------------------------------------- write */

    #[Route('/api/business-profile', name: 'api_business_profile_save', methods: ['POST'])]
    public function save(Request $request): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'settings.business_profile')) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        if ($user->role !== 1 && $user->role !== 2) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $locale = $user->locale;
        $input = $this->body($request);

        $siteName = trim(strip_tags((string) ($input['site_name'] ?? '')));

        if ($siteName === '') {
            return Json::fail($this->translator->t('bp_enter_name', $locale), [], Json::BAD_REQUEST);
        }

        $tax = trim((string) ($input['tax'] ?? '0'));

        if ($tax !== '' && !is_numeric($tax)) {
            return Json::fail($this->translator->t('bp_tax_numeric', $locale), [], Json::BAD_REQUEST);
        }

        $firstRun = !$this->setupCompleted();
        $logoName = null;
        $file = $request->files->get('logo');

        if ($file !== null) {
            try {
                $logoName = $this->logo->store($file);
            } catch (\RuntimeException $e) {
                $key = match (true) {
                    str_contains($e->getMessage(), 'format') => 'bp_logo_invalid',
                    str_contains($e->getMessage(), 'too large') => 'bp_logo_too_large',
                    default => 'bp_logo_failed',
                };

                return Json::fail($this->translator->t($key, $locale), [], Json::BAD_REQUEST);
            }
        }

        $values = [
            'site_name' => $siteName,
            'owner_name' => trim(strip_tags((string) ($input['owner_name'] ?? ''))),
            'business_phone' => trim(strip_tags((string) ($input['business_phone'] ?? ''))),
            'business_address' => trim(strip_tags((string) ($input['business_address'] ?? ''))),
            'business_type' => $this->whitelist((string) ($input['business_type'] ?? ''), self::BUSINESS_TYPES, 'general_merchant'),
            'default_language' => $this->whitelist((string) ($input['default_language'] ?? ''), Translator::SUPPORTED, 'english'),
            'price_model' => $this->whitelist((string) ($input['price_model'] ?? ''), self::PRICE_MODELS, 'purchase_retail'),
            'primary_color' => $this->colour((string) ($input['primary_color'] ?? '')),
            'expiry_tracking' => $this->flag($input['expiry_tracking'] ?? '0'),
            'auto_product_code' => $this->flag($input['auto_product_code'] ?? '0'),
            'show_percentage' => $this->flag($input['show_percentage'] ?? '1'),
            'discount_enabled' => $this->flag($input['discount_enabled'] ?? '1'),
            'dashboard_values_hidden' => $this->flag($input['dashboard_values_hidden'] ?? '1', '1'),
            'collection_sale' => $this->flag($input['collection_sale'] ?? '0'),
            'restaurant_mode' => $this->flag($input['restaurant_mode'] ?? '0'),
            'low_stock_threshold' => $this->threshold((string) ($input['low_stock_threshold'] ?? '')),
            'display_product' => $this->whitelist((string) ($input['display_product'] ?? ''), ['1', '2', '3'], '1'),
            'display_keyboard' => $this->flag($input['display_keyboard'] ?? '1'),
            'default_customer_id' => (int) ($input['default_customer_id'] ?? 0),
            'pos_offline_sales' => $this->whitelist(
                (string) ($input['pos_offline_sales'] ?? ''),
                ['auto', 'yes', 'no'],
                'auto'
            ),
            'offline_stale_minutes' => $this->staleMinutes((string) ($input['offline_stale_minutes'] ?? '')),
            'timezone' => trim(strip_tags((string) ($input['timezone'] ?? ''))),
            'pagination' => $this->whitelist((string) ($input['pagination'] ?? ''), self::PAGINATION, '10'),
            'tax' => $tax === '' ? '0' : $tax,
            'currency' => trim(strip_tags((string) ($input['currency'] ?? ''))),
            'datetime_format' => $this->whitelist(
                (string) ($input['datetime_format'] ?? ''),
                array_keys(self::DATE_FORMATS),
                'Y-m-d'
            ),
            'setup_completed' => 1,
            'updated_user_id' => $user->id,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ];

        if ($logoName !== null) {
            $values['site_logo'] = $logoName;
        }

        // Online Store block (F6.1) — written only for the fields this request
        // actually carried, so a partial save cannot switch the shop off.
        $ecommerce = $this->ecommerce($input, $locale);

        if ($ecommerce instanceof JsonResponse) {
            return $ecommerce;
        }

        $values = array_merge($values, $ecommerce);

        try {
            $this->setting->writeProfile($values);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('bp_save_failed', $locale), [], Json::SERVER_ERROR);
        }

        $response = Json::ok(
            ['first_run' => $firstRun],
            $this->translator->t('business_profile_saved', $locale),
            [],
            $firstRun ? '/dashboard' : '/setting/business_profile'
        );

        // The default language is the shop's language from now on, so it goes
        // through the one session writer (never a second store).
        if ((string) $values['default_language'] !== $user->locale) {
            $newId = $this->sessions->setLocale($request, (string) $values['default_language']);

            if ($newId !== null) {
                $response->headers->setCookie($this->sessions->cookie($newId, $request));
            }
        }

        return $response;
    }

    /* ------------------------------------------------------------------ helpers */

    private function setupCompleted(): bool
    {
        if (!$this->setting->has('setup_completed')) {
            return true;   // install from before the column existed
        }

        return (string) $this->setting->get('setup_completed', '0') === '1';
    }

    private function requireUser(Request $request): SessionUser|Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        return $this->locale->apply($user, $request);
    }

    /** Permission and role gate shared by the screen and the write. */
    private function gate(SessionUser $user): ?Response
    {
        if (!$this->permissions->can($user, 'settings.business_profile')) {
            return $this->forbidden();
        }

        if ($user->role !== 1 && $user->role !== 2) {
            return $this->redirect('/dashboard');
        }

        return null;
    }

    private function forbidden(): Response
    {
        return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
    }

    /** @return array<string,mixed> JSON body, or the multipart form fields */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        if (\is_array($data) && $data !== []) {
            return $data;
        }

        return $request->request->all();
    }

    /** @param array<int,string> $allowed */
    private function whitelist(string $value, array $allowed, string $fallback): string
    {
        return \in_array($value, $allowed, true) ? $value : $fallback;
    }

    /** Checkbox / select semantics: anything but an explicit on is off. */
    private function flag(mixed $value, string $on = '1'): string
    {
        $value = (string) $value;

        return \in_array($value, ['1', 'yes', 'on', 'true'], true) ? $on : '0';
    }

    /** A malformed colour would break every control on every page. */
    private function colour(string $value): string
    {
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $value) !== 1) {
            return '#0F766E';
        }

        return strtoupper($value);
    }

    private function threshold(string $value): int
    {
        return ctype_digit($value) ? (int) $value : 5;
    }

    /**
     * The Online Store block of the profile (F6.1).
     *
     * Each column is written ONLY when the request actually carried it: the
     * screen posts the whole form, but a partial API call (a test, a script)
     * must never switch the shop off or blank the bank details by omission.
     *
     * @param  array<string,mixed> $input
     * @return array<string,mixed>|JsonResponse  the columns to write, or the refusal
     */
    private function ecommerce(array $input, string $locale): array|JsonResponse
    {
        $has = static fn (string $key): bool => \array_key_exists($key, $input);
        $text = static fn (string $key): string => trim(strip_tags((string) ($input[$key] ?? '')));

        $fee = $text('ecommerce_delivery_fee');

        if ($has('ecommerce_delivery_fee') && $fee !== '' && !is_numeric($fee)) {
            return Json::fail($this->translator->t('bp_delivery_fee_numeric', $locale), [], Json::BAD_REQUEST);
        }

        $low = $text('ecommerce_low_stock_threshold');

        if ($has('ecommerce_low_stock_threshold') && $low !== '' && !ctype_digit($low)) {
            return Json::fail($this->translator->t('bp_low_stock_whole', $locale), [], Json::BAD_REQUEST);
        }

        $out = [];

        if ($has('ecommerce_enabled')) {
            $out['ecommerce_enabled'] = $this->flag($input['ecommerce_enabled']);
        }
        if ($has('ecommerce_outlet_id')) {
            $out['ecommerce_outlet_id'] = max(0, (int) $input['ecommerce_outlet_id']);
        }
        if ($has('ecommerce_delivery_fee')) {
            $out['ecommerce_delivery_fee'] = $fee === '' ? '0.00' : $fee;
        }
        if ($has('ecommerce_free_delivery_threshold')) {
            $free = $text('ecommerce_free_delivery_threshold');
            $out['ecommerce_free_delivery_threshold'] = is_numeric($free) ? $free : '0.00';
        }
        if ($has('ecommerce_low_stock_threshold')) {
            $out['ecommerce_low_stock_threshold'] = $low === '' ? 5 : max(1, (int) $low);
        }
        if ($has('ecommerce_checkout_stock_policy')) {
            $out['ecommerce_checkout_stock_policy'] = $this->whitelist(
                $text('ecommerce_checkout_stock_policy'),
                ['block', 'allow_backorder'],
                'block'
            );
        }
        if ($has('ecommerce_show_images')) {
            $out['ecommerce_show_images'] = $this->flag($input['ecommerce_show_images']);
        }
        if ($has('ecommerce_open_signup')) {
            $out['ecommerce_open_signup'] = $this->flag($input['ecommerce_open_signup']);
        }
        if ($has('ecommerce_show_prices')) {
            $out['ecommerce_show_prices'] = $this->flag($input['ecommerce_show_prices']);
        }
        if ($has('ecommerce_discount_percent')) {
            $pct = $text('ecommerce_discount_percent');

            if ($pct !== '' && !is_numeric($pct)) {
                return $this->errors(['ecommerce_discount_percent' => 'online_store_discount_percent'], $locale);
            }

            // 90 is the ceiling: a "100% off" storefront is a mistake, not a promo.
            $out['ecommerce_discount_percent'] = number_format(min(90, max(0, (float) $pct)), 2, '.', '');
        }
        if ($has('ecommerce_landing_page')) {
            $out['ecommerce_landing_page'] = $this->whitelist(
                $text('ecommerce_landing_page'),
                ['shop', 'customer_login', 'admin_login'],
                'shop'
            );
        }
        if ($has('ecommerce_price_mode')) {
            $out['ecommerce_price_mode'] = $this->whitelist($text('ecommerce_price_mode'), ['retail', 'wholesale'], 'retail');
        }
        foreach (['payment_whatsapp_number', 'payment_bank_name', 'payment_account_name', 'payment_account_number'] as $key) {
            if ($has($key)) {
                $out[$key] = $text($key);
            }
        }
        if ($has('ecommerce_welcome_title')) {
            $out['ecommerce_welcome_title'] = mb_substr($text('ecommerce_welcome_title'), 0, 255);
        }
        if ($has('ecommerce_welcome_message')) {
            $out['ecommerce_welcome_message'] = mb_substr($text('ecommerce_welcome_message'), 0, 1000);
        }

        return $out;
    }

    /** Minutes before a till is shown as "not reporting" (1..1440, else 15). */
    private function staleMinutes(string $value): string
    {
        $value = trim($value);

        if (!ctype_digit($value) || (int) $value < 1) {
            return '15';
        }

        return (string) min(1440, (int) $value);
    }

    /** @return array<string,string> value => translated label */
    private function types(string $locale): array
    {
        $out = [];

        foreach (self::BUSINESS_TYPES as $type) {
            $out[$type] = $this->translator->t($type, $locale);
        }

        return $out;
    }
}
