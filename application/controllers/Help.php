<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Help — the in-app manual.
 *
 * URLs
 *   help                front page (search + every page the user may read)
 *   help/{slug}         one page, e.g. help/pos, help/cashier-day-at-the-till
 *
 * Content lives in `docs/manual/{en,fr,ar}` as Markdown, so the manual is
 * versioned with the code and reviewed like code. Nothing here writes to the
 * database and no existing route is touched.
 */
class Help extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();

        $this->load->library('session');
        $this->load->model('Constant_model');
        $this->load->helper('url');
        $this->load->helper('help');
        $this->load->library('markdown_lite');

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();
        if ($settingData) {
            date_default_timezone_set($settingData->timezone);
        }
    }

    /**
     * Accept `help/pos` instead of `help/page/pos`. CI would otherwise 404 the
     * first segment, and a manual URL must be short enough to print or WhatsApp.
     */
    public function _remap($method, $params = array())
    {
        if ($method === 'index' || $method === null || $method === '') {
            $this->index();

            return;
        }

        $this->page($method);
    }

    public function index()
    {
        $this->guard();

        $q = trim((string) $this->input->get('q'));
        $nav = help_nav();

        // The front page of the manual is itself a Markdown file, so the whole
        // text lives in the same place as every other page.
        $html = '';
        $pages = help_index();
        if ($q === '') {
            foreach ($pages as $page) {
                if ($page['kind'] === 'home') {
                    $raw = @file_get_contents($page['file']);
                    if ($raw !== false) {
                        $parts = Markdown_lite::split_front_matter($raw);
                        $html = $this->render_markdown($parts[1]);
                    }
                    break;
                }
            }
        }

        $data = array(
            'help_nav'   => $nav,
            'help_page'  => null,
            'help_html'  => $html,
            'help_q'     => $q,
            'help_hits'  => $q === '' ? array() : $this->search($q),
            'help_title' => $this->lang->line('help_centre'),
            'help_back'  => $this->back_url(),
            'help_lang'  => help_lang_folder(),
        );

        $this->load->view('help', $data);
    }

    public function page($slug = '')
    {
        $this->guard();

        $slug = (string) $slug;
        $pages = help_index();

        if ($slug === '' || !isset($pages[$slug])) {
            // Unknown page: send the user to the manual front page rather than a
            // bare 404 — the icon must always land somewhere useful.
            redirect(base_url() . 'help');
        }

        $page = $pages[$slug];

        if (!help_can($page)) {
            $data = array(
                'help_nav'   => help_nav(),
                'help_page'  => null,
                'help_html'  => '',
                'help_q'     => '',
                'help_hits'  => array(),
                'help_title' => $this->lang->line('help_not_allowed'),
                'help_back'  => $this->back_url(),
                'help_lang'  => help_lang_folder(),
            );
            $this->output->set_status_header(403);
            $this->load->view('help', $data);

            return;
        }

        $raw = @file_get_contents($page['file']);
        if ($raw === false) {
            redirect(base_url() . 'help');
        }

        $parts = Markdown_lite::split_front_matter($raw);

        $data = array(
            'help_nav'   => help_nav(),
            'help_page'  => $page,
            'help_html'  => $this->render_markdown($parts[1]),
            'help_q'     => '',
            'help_hits'  => array(),
            'help_title' => $page['title'],
            'help_back'  => $this->back_url(),
            'help_lang'  => help_lang_folder(),
        );

        $this->load->view('help', $data);
    }

    /**
     * Markdown → HTML, with manual cross-links resolved.
     *
     * Manual pages link to each other as `[text](help/pos)`. A relative href would
     * resolve against /help/ in the browser, so it is made absolute here — the
     * renderer itself knows nothing about base_url.
     */
    private function render_markdown($markdown)
    {
        $html = $this->markdown_lite->toHtml($markdown);

        return str_replace('href="help/', 'href="' . base_url() . 'help/', $html);
    }

    /** Simple substring search over titles and bodies — 40 pages, no index needed. */
    private function search($q)
    {
        $needle = function_exists('mb_strtolower') ? mb_strtolower($q) : strtolower($q);
        $hits = array();

        foreach (help_nav() as $kind => $pages) {
            foreach ($pages as $slug => $page) {
                $raw = @file_get_contents($page['file']);
                if ($raw === false) {
                    continue;
                }
                $haystack = function_exists('mb_strtolower') ? mb_strtolower($raw) : strtolower($raw);
                if (strpos($haystack, $needle) === false) {
                    continue;
                }

                // Short excerpt around the first hit, so the list is readable.
                $pos = strpos($haystack, $needle);
                $start = max(0, $pos - 60);
                $excerpt = substr($raw, $start, 160);
                $excerpt = trim(preg_replace('/\s+/', ' ', $excerpt));

                $hits[] = array(
                    'slug'    => $slug,
                    'title'   => $page['title'],
                    'kind'    => $kind,
                    'excerpt' => ($start > 0 ? '… ' : '') . $excerpt . ' …',
                );
            }
        }

        return $hits;
    }

    /** Only signed-in users reach the manual (the header redirects the rest). */
    private function guard()
    {
        if (empty($this->session->userdata('user_id'))) {
            redirect(base_url(), 'refresh');
        }
    }

    /**
     * Where "back to the app" points.
     *
     * The help icon passes ?from=<current screen>. That value is stored in the
     * session, so a user who then clicks through several manual pages still comes
     * back to the screen they were reading about — not to the dashboard, and not
     * to another help page.
     */
    private function back_url()
    {
        $from = $this->remember_from();

        if ($from !== '') {
            return $from;
        }

        return base_url() . 'dashboard';
    }

    /**
     * Read ?from=, keep it if it is a same-site URL, and remember it for the rest
     * of the manual session. Returns '' when there is nothing valid to go back to.
     */
    private function remember_from()
    {
        $from = (string) $this->input->get('from');

        // Never an open redirect: only our own host may be returned to. The help
        // pages themselves are excluded — "back to the app" must leave the manual.
        if ($from !== '' && strpos($from, base_url()) === 0 && strpos($from, base_url() . 'help') !== 0) {
            $this->session->set_userdata('help_from', $from);

            return $from;
        }

        $saved = (string) $this->session->userdata('help_from');
        if ($saved !== '' && strpos($saved, base_url()) === 0 && strpos($saved, base_url() . 'help') !== 0) {
            return $saved;
        }

        return '';
    }
}
