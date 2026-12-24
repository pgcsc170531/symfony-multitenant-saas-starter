<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\Ci3SessionBridge;
use App\Tenancy\LandlordGate;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The Salepoint website — the apex host's front page.
 *
 * Port of `application/controllers/Home.php` + `application/views/marketing/home.php`
 * (CI3). ONE JOB PER HOST, the rule of the whole platform (AGENTS.md §2.1):
 *
 *   apex / bare domain   -> this page            (the product's own site)
 *   <key>.<domain>       -> that business's app  (its sign-in, or the dashboard)
 *   app.<domain>         -> the platform console (the vendor's console)
 *
 * So `/` answers two different things and it must: on a shop's host it is the
 * shop's own door — the redirect it has always been — and on the apex it is the
 * page a visitor lands on before signing up. A shop's "/" is never an advert for
 * the software it already pays for.
 *
 * The copy lives in `templates/marketing/home.html.twig` (content, like the
 * manual: edited like an article, not like a button label). French and Arabic
 * are PHRASE BOOKS keyed on the English text nodes
 * (`resources/marketing/{fr,ar}.php`), applied to the rendered HTML, so a phrase
 * that is missing simply stays English — the page never half-breaks. The English
 * page is the single source of truth; `tools/check_home_i18n.php` lists what is
 * still untranslated.
 */
final class HomeController extends AbstractController
{
    /** The languages the site is published in. */
    private const LANGUAGES = [
        'english' => 'English',
        'french' => 'Français',
        'arabic' => 'العربية',
    ];

    /** Remembers the visitor's language choice for a year (the legacy session's job). */
    private const LANG_COOKIE = 'sp_home_lang';

    /** The content the page prints — ported verbatim from the legacy view. */
    private const FEATURES = [
        array('Counter selling', 'Search or scan a product, hold a bill, take cash or transfer — or send the whole sale to the customer’s credit.', 'Sale · hold · receipt'),
        array('Stock that counts itself', 'Every sale deducts stock. Stock take, low stock, out of stock and expiry alerts keep the store room honest.', 'Inventory'),
        array('Customer credit ledger', 'Credit sales and repayments in one running balance per customer, with a receipt that shows what is still owed.', 'Debit · credit'),
        array('Purchases & suppliers', 'Raise a purchase order, receive it into stock, return what arrived damaged, and see what each supplier is owed.', 'Purchase orders'),
        array('Expenses', 'Rent, fuel, repairs, staff — recorded under your own categories, so “profit” means something.', 'Costs'),
        array('Profit & loss', 'Sales minus cost minus expenses, per outlet and per period, without opening a spreadsheet.', 'Reports'),
        array('Barcodes & labels', 'Print barcodes, shelf price tags and the full price list straight from the product list, and give every product a photo.', 'Printing'),
        array('Multi-outlet', 'Choose the outlet when you sign in; sales, stock and staff stay with the branch they belong to.', 'Branches'),
        array('Roles & staff', 'Cashiers sell, managers approve, owners see margins. Each person gets the screen their job needs.', 'Permissions'),
        array('Linked branches', 'Link a branch as its own business — its own books, products and staff — then move stock between branches or supply it from head office.', 'Branch network'),
        array('A day you can verify', 'Close the day into a PDF on your letterhead. Every printed copy carries a signed QR code that opens a verification page.', 'Daily report'),
        array('Alerts that find you', 'Low-stock, high-expense and end-of-day alerts land in a bell and a notification feed you can open from any screen.', 'Notifications'),
    ];

    private const STEPS = [
        array('01', 'Set up your shop', 'Business name, logo, currency, tax and the colour you want to see every day. Add products with purchase, wholesale and retail prices.', 'Business profile'),
        array('02', 'Sell at the counter', 'Scan or search, pick retail or wholesale, take the payment — or post the sale to the customer’s credit in one tap.', 'The till'),
        array('03', 'Collect what you are owed', 'Receive a payment from any customer and print a receipt that answers the only question that matters: how much is left?', 'Credit ledger'),
        array('04', 'Close the day', 'Sales, cash, credit, expenses and profit for the day — per outlet, per cashier — printed as a PDF on your letterhead with a QR code that verifies it, before you switch off the light.', 'Reports'),
    ];

    private const TYPES = [
        array('General merchant', 'Every feature, unchanged — the default for a mixed shop.', 'Provisions · household'),
        array('Pharmacy', 'Expiry and batch visibility, low-stock alerts and purchase returns brought forward.', 'Health'),
        array('Wholesale & distribution', 'Wholesale price first, customer credit and supplier balances in front.', 'Trade'),
        array('Restaurant & food', 'Counter-first ordering and a daily running-cost sheet and report, so service never waits for a table plan.', 'Food service'),
        array('Fashion boutique', 'Flat product entry with barcodes and shelf labels — one item, one price.', 'Retail'),
        array('Building materials', 'Large-ticket selling with the same simple product entry.', 'Construction'),
    ];

    private const FAQS = [
        array(
        'Does it stop working when the internet drops?',
        'No. The counter keeps taking sales offline and sends them once the connection returns. If two devices changed the same record, the difference is shown to you for review instead of being silently overwritten.'
        ),
        array(
        'Can I use it on a phone?',
        'Yes. It is a web app, so it runs in any modern browser on a phone, tablet or laptop — and it can be installed on the home screen so it opens like the rest of your apps.'
        ),
        array(
        'Is my shop’s data mixed with other shops?',
        'No. Every business runs in its own database, under its own address, with its own staff accounts. Two shops on the platform never share a table.'
        ),
        array(
        'Can my branches keep their own books?',
        'Yes. A branch can be its own business on the platform — its own database, products and staff — linked to head office for stock transfers and supply. The owner still gets one combined report.'
        ),
        array(
        'Can a cashier see my profit?',
        'Only if you give that role the permission. Cashiers get the till; owners get margins, expenses and profit. Roles are yours to define.'
        ),
        array(
        'Do I have to price things differently?',
        'No. Purchase, wholesale and retail prices are separate fields. You decide which ones your screens show and which one the till starts from.'
        ),
        array(
        'Does it work in French and Arabic?',
        'Yes — English, French and Arabic, with the Arabic screens laid out right to left. Amounts stay in the format you already use.'
        ),
        array(
        'What does it cost?',
        'One monthly subscription per shop, agreed before you start; there are no per-sale charges. Every new shop starts with 14 days free — create it here and see for yourself, then tell us the plan size that fits.'
        ),
    ];


    public function __construct(
        private readonly LandlordGate $gate,
        private readonly Ci3SessionBridge $session,
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
        #[Autowire('%env(SP_LANDLORD_HOSTS)%')] private readonly string $landlordHosts,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
        private readonly string $assetDir,
    ) {
    }

    #[Route('/', name: 'home', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $host = strtolower($request->getHost());

        // The apex is the software's own website…
        if ($host === strtolower($this->baseDomain) && !$this->gate->isConsoleHost($host)) {
            return $this->homePage($request);
        }

        // …and every other host's `/` is the app's own door, as it always was.
        $user = $this->session->user($request);

        return $this->redirect($user === null ? '/auth' : '/dashboard');
    }

    /* ------------------------------------------------------------------- page */

    private function homePage(Request $request): Response
    {
        $language = $this->resolveLanguage($request);

        $origin = $request->getSchemeAndHttpHost();
        $port = $request->getPort();
        $suffix = \in_array($port, [80, 443], true) ? '' : ':' . $port;
        $scheme = $request->getScheme();

        $consoleHost = 'app.' . $this->baseDomain;

        foreach (array_filter(array_map('trim', explode(',', $this->landlordHosts))) as $configured) {
            $consoleHost = $configured;

            break;
        }

        $data = [
            'brand' => $this->brand,
            'year' => date('Y'),
            'page_url' => $origin,
            'social_image' => $origin . '/assets/img/logo/icon-512.png',

            // The live demo is the seeded "demo" business on its own host.
            'demo_url' => $scheme . '://demo.' . $this->baseDomain . $suffix . '/',
            'console_url' => $scheme . '://' . $consoleHost . $suffix . '/landlord/login',

            'phone' => '0806 662 0283',
            'whatsapp_url' => 'https://wa.me/2348066620283?text='
                . rawurlencode('Hello Salepoint, I would like a demo for my shop.'),

            'home_lang' => $language,
            'home_dir' => $language === 'arabic' ? 'rtl' : 'ltr',
            'lang_switch' => self::LANGUAGES,

            'features' => self::FEATURES,
            'steps' => self::STEPS,
            'types' => self::TYPES,
            'faqs' => self::FAQS,

            'json_ld' => (string) json_encode(self::jsonLd($origin), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG),

            'css_ver' => $this->version('css/app.css'),
            'alpine_ver' => $this->version('js/alpine.min.js'),
        ];

        $html = $this->renderView('marketing/home.html.twig', $data);

        if ($language !== 'english') {
            $html = $this->translatePage($html, $language);
        }

        $response = new Response($html, Response::HTTP_OK, ['Content-Type' => 'text/html; charset=UTF-8']);

        $asked = $request->query->get('lang');

        if (\is_string($asked) && isset(self::LANGUAGES[$asked])) {
            $response->headers->setCookie(Cookie::create(
                self::LANG_COOKIE,
                $asked,
                time() + 31536000,
                '/',
                null,
                false,
                false,
                false,
                Cookie::SAMESITE_LAX
            ));
        }

        return $response;
    }

    /** @return array<string,mixed> */
    private function jsonLd(string $pageUrl): array
    {
        $brand = $this->brand;
        $socialImage = $pageUrl . '/assets/img/logo/icon-512.png';

        return [
            '@context' => 'https://schema.org',
            '@type' => 'SoftwareApplication',
            'name' => $brand,
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web, Android, iOS',
            'description' => 'Point of sale, stock and customer-credit software for growing shops.',
            'url' => $pageUrl,
            'image' => $socialImage,
            'areaServed' => 'NG',
            'creator' => ['@type' => 'Organization', 'name' => $brand . '.ng', 'url' => $pageUrl],
        ];
    }

    /* -------------------------------------------------------------- language */

    /**
     * The visitor's language: `?lang=` wins and is remembered, then the cookie,
     * English otherwise. Only the three shipped languages are accepted.
     */
    private function resolveLanguage(Request $request): string
    {
        $asked = $request->query->get('lang');

        if (\is_string($asked) && isset(self::LANGUAGES[$asked])) {
            return $asked;
        }

        $stored = (string) $request->cookies->get(self::LANG_COOKIE, '');

        return isset(self::LANGUAGES[$stored]) ? $stored : 'english';
    }

    /**
     * Translate the rendered page with a phrase book, text nodes only.
     *
     * A landing page is edited like an article, not like a button label, so the
     * dictionaries map whole English sentences onto the translated ones. A
     * phrase that is missing stays English: the page never breaks.
     */
    private function translatePage(string $html, string $language): string
    {
        $short = $language === 'arabic' ? 'ar' : 'fr';
        $file = $this->projectDir . '/resources/marketing/' . $short . '.php';

        if (!is_file($file)) {
            return $html;
        }

        $dict = include $file;

        if (!\is_array($dict) || $dict === []) {
            return $html;
        }

        // <html lang="en"> drives the page language (screen readers, hyphenation)
        // and, for Arabic, the writing direction.
        $html = (string) preg_replace(
            '/<html lang="en">/',
            '<html lang="' . $short . '" dir="' . ($language === 'arabic' ? 'rtl' : 'ltr') . '">',
            $html,
            1
        );

        // Attributes whose whole value is a sentence we may have translated.
        $html = (string) preg_replace_callback(
            '/\b(content|placeholder|title|aria-label)="([^"]*)"/i',
            static function (array $m) use ($dict): string {
                $value = html_entity_decode($m[2], \ENT_QUOTES, 'UTF-8');

                if (!isset($dict[$value])) {
                    return $m[0];
                }

                return $m[1] . '="' . htmlspecialchars((string) $dict[$value], \ENT_QUOTES, 'UTF-8') . '"';
            },
            $html
        );

        // Text nodes only: never inside a tag, so classes and attributes cannot
        // be rewritten by accident.
        return (string) preg_replace_callback('/>([^<>]+)</s', static function (array $m) use ($dict): string {
            $raw = $m[1];

            $text = trim((string) preg_replace('/\s+/', ' ', html_entity_decode($raw, \ENT_QUOTES, 'UTF-8')));

            if ($text === '' || !isset($dict[$text])) {
                return $m[0];
            }

            $lead = (string) preg_replace('/^(\s*).*/s', '$1', $raw);
            $trail = (string) preg_replace('/.*(\s*)$/s', '$1', $raw);

            return '>' . $lead . htmlspecialchars((string) $dict[$text], \ENT_QUOTES, 'UTF-8') . $trail . '<';
        }, $html);
    }

    private function version(string $relative): string
    {
        $mtime = @filemtime($this->assetDir . '/' . ltrim($relative, '/'));

        return $mtime === false ? '0' : (string) $mtime;
    }
}
