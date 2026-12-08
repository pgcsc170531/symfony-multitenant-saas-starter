<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Marketing homepage (the product's own site, not a business screen).
 *
 * Host rules — exactly one job per host:
 *   apex / bare domain  -> this page            (SP_IS_DEMO)
 *   <key>.<domain>      -> that business's app  (Auth -> login)
 *   app.<domain>        -> platform console     (Console)
 *
 * The page therefore refuses to render on a business host: a shop's "/" is its
 * own sign-in screen, never an advert for the software it already pays for.
 * Same separation PaySync keeps between Marketing\Home and the tenant app.
 *
 * The view is content, like docs/manual/**: copy lives in marketing/home.php,
 * not in the language packs, because a landing page is edited like an article
 * and not like a button label. Translations (fr/ar) are a later pass and will
 * follow the same wording as the app.
 */
class Home extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();

        $this->load->helper('url');

        if (defined('SP_TENANT_KEY') && SP_TENANT_KEY !== '') {
            show_404();
        }
    }

    public function index()
    {
        $base   = (defined('SP_BASE_DOMAIN') && SP_BASE_DOMAIN !== '') ? SP_BASE_DOMAIN : 'salepoint.ng';
        $scheme = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';

        // Development serves everything on one port (demo.localhost:8090), so a
        // link to another host must keep it. Production adds no port.
        $port = '';
        if (!empty($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], ':') !== false) {
            $port = substr($_SERVER['HTTP_HOST'], strpos($_SERVER['HTTP_HOST'], ':'));
        }

        // The console host is whatever SP_LANDLORD_HOSTS says (default
        // app.<base>), so the footer link follows deployment instead of a guess.
        $console_host = 'app.' . $base;
        $configured   = getenv('SP_LANDLORD_HOSTS');
        if ($configured !== false && trim($configured) !== '') {
            $hosts = array_filter(array_map('trim', explode(',', $configured)));
            if ($hosts) {
                $console_host = reset($hosts);
            }
        }

        $data = array(
            'brand'        => APP_BRAND,
            'year'         => date('Y'),
            'page_url'     => rtrim(base_url(), '/'),
            'social_image' => base_url('assets/img/logo/icon-512.png'),

            // The live demo is the seeded "demo" business on its own host.
            'demo_url'     => $scheme . '://demo.' . $base . $port . '/',
            'console_url'  => $scheme . '://' . $console_host . $port . '/landlord/login',

            'phone'        => '0806 662 0283',
            'whatsapp_url' => 'https://wa.me/2348066620283?text='
                . rawurlencode('Hello Salepoint, I would like a demo for my shop.'),
        );

        $language = $this->resolve_language();

        $data['home_lang']   = $language;
        $data['home_dir']    = ($language === 'arabic') ? 'rtl' : 'ltr';
        $data['lang_switch'] = array(
            'english' => 'English',
            'french'  => 'Français',
            'arabic'  => 'العربية',
        );

        $html = $this->load->view('marketing/home', $data, true);

        if ($language !== 'english') {
            $html = $this->translate_page($html, $language);
        }

        $this->output->set_content_type('text/html; charset=UTF-8')->set_output($html);
    }

    /**
     * The visitor's language: ?lang= wins, the session remembers it, English
     * otherwise. Only the three shipped languages are accepted — a bad value
     * must not become a file path.
     *
     * @return string english|french|arabic
     */
    private function resolve_language()
    {
        $this->load->library('session');

        $allowed = array('english', 'french', 'arabic');
        $asked   = $this->input->get('lang');

        if (is_string($asked) && in_array($asked, $allowed, true)) {
            $this->session->set_userdata('home_lang', $asked);

            return $asked;
        }

        $stored = $this->session->userdata('home_lang');

        return (is_string($stored) && in_array($stored, $allowed, true)) ? $stored : 'english';
    }

    /**
     * Translate the rendered page with a phrase book, text nodes only.
     *
     * Why not one key per sentence in `message_lang.php`: a landing page is
     * edited like an article, not like a button label (the same reason the
     * manual lives in Markdown). The English page stays the single source of
     * truth, and the phrase book maps whole sentences onto it. A phrase that is
     * missing simply stays English — the page never breaks, and
     * `tools/check_home_i18n.php` lists what still needs writing.
     *
     * @param string $html
     * @param string $language
     * @return string
     */
    private function translate_page($html, $language)
    {
        $file = APPPATH . 'language/' . $language . '/marketing_home.php';

        if (!is_file($file)) {
            return $html;
        }

        $dict = include $file;

        if (!is_array($dict) || empty($dict)) {
            return $html;
        }

        // <html lang="en"> drives the page language (screen readers, hyphenation)
        // and, for Arabic, the writing direction.
        $html = preg_replace(
            '/<html lang="en">/',
            '<html lang="' . ($language === 'arabic' ? 'ar' : 'fr') . '" dir="' . ($language === 'arabic' ? 'rtl' : 'ltr') . '">',
            $html,
            1
        );

        // Attributes whose whole value is a sentence we may have translated.
        $html = preg_replace_callback(
            '/\b(content|placeholder|title|aria-label)="([^"]*)"/i',
            function ($m) use ($dict) {
                $value = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');

                if (!isset($dict[$value])) {
                    return $m[0];
                }

                return $m[1] . '="' . htmlspecialchars($dict[$value], ENT_QUOTES, 'UTF-8') . '"';
            },
            $html
        );

        // Text nodes only: never inside a tag, so classes and attributes cannot
        // be rewritten by accident.
        return preg_replace_callback('/>([^<>]+)</s', function ($m) use ($dict) {
            $raw = $m[1];

            $text = trim(preg_replace('/\s+/', ' ', html_entity_decode($raw, ENT_QUOTES, 'UTF-8')));

            if ($text === '' || !isset($dict[$text])) {
                return $m[0];
            }

            $lead  = preg_replace('/^(\s*).*/s', '$1', $raw);
            $trail = preg_replace('/.*(\s*)$/s', '$1', $raw);

            return '>' . $lead . htmlspecialchars($dict[$text], ENT_QUOTES, 'UTF-8') . $trail . '<';
        }, $html);
    }
}
