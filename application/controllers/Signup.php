<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Tenancy/TenantProvisioner.php';

/**
 * Public signup (stage S6) — the only page that creates a business.
 *
 * Marketing host only, exactly like Home: a shop's own domain must never serve
 * it (`SP_TENANT_KEY` => 404).
 *
 * Low friction is the whole point:
 *   1. the form asks for nothing the provisioning step cannot use;
 *   2. the business is queued FIRST (that is the durable record), then
 *      provisioned inline so the common case is "your shop is ready" in the
 *      same breath — no waiting for a cron tick, no email round trip;
 *   3. if inline provisioning fails, the visitor still sees a calm "we are
 *      preparing it" page that polls until the worker finishes, and the queue
 *      keeps the truth either way.
 *
 * The password is hashed (MD5, the app's legacy scheme) before it leaves this
 * method and travels only in the queue row's payload; provisioning copies it
 * into the business database and then clears it.
 */
class Signup extends CI_Controller
{
    /** Addresses nobody may take: they are hosts or routes of the platform. */
    const RESERVED_KEYS = array(
        'app', 'www', 'api', 'admin', 'mail', 'smtp', 'demo', 'landlord',
        'console', 'signup', 'help', 'static', 'assets', 'pos', 'shop',
        'billing', 'status', 'support',
    );

    const BUSINESS_TYPES = array(
        'general_merchant', 'pharmacy', 'wholesale_distributor',
        'restaurant_food', 'fashion_boutique', 'building_materials',
    );

    public function __construct()
    {
        parent::__construct();

        if (defined('SP_TENANT_KEY') && SP_TENANT_KEY !== '') {
            show_404();
        }

        $this->load->helper(array('url', 'form', 'api'));
        $this->load->library('session');
        $this->load->database();
        $this->ll = $this->load->database('landlord', TRUE);
    }

    /** @var CI_DB_driver */
    private $ll;

    /* ===================================================================== */
    /* Pages                                                                 */
    /* ===================================================================== */

    public function index()
    {
        $this->load->view('marketing/signup', $this->page_data());
    }

    /**
     * Where the visitor waits (and watches) while provisioning finishes.
     */
    public function received()
    {
        $key    = strtolower(trim((string) $this->input->get('key')));
        $tenant = $key !== ''
            ? $this->ll->where('tenant_key', $key)->get('tenants')->row()
            : null;

        $data = $this->page_data();
        $data['tenant'] = $tenant;
        $data['key']    = $tenant ? $tenant->tenant_key : '';
        $data['host']   = $tenant ? $this->host_for($tenant->tenant_key) : '';
        $data['state']  = $tenant ? $tenant->status : 'unknown';

        $this->load->view('marketing/signup_received', $data);
    }

    /* ===================================================================== */
    /* AJAX                                                                  */
    /* ===================================================================== */

    /**
     * Create the business, queue it, and try to provision it immediately.
     */
    public function submit()
    {
        if (strtoupper((string) $this->input->method()) !== 'POST') {
            $this->respond(false, 'This form must be submitted as a POST request.');
        }

        // Honeypot: a real person never fills the hidden field.
        if (trim((string) api_input('website')) !== '') {
            $this->respond(false, 'That request looked automated. Please try again.');
        }

        $name      = trim((string) api_input('business_name'));
        $owner     = trim((string) api_input('owner_name'));
        $email     = strtolower(trim((string) api_input('email')));
        $phone     = trim((string) api_input('phone'));
        $type      = strtolower(trim((string) api_input('business_type')));
        $password  = (string) api_input('password', false);
        $confirm   = (string) api_input('password_confirm', false);
        $key       = strtolower(trim((string) api_input('tenant_key')));

        if ($name === '' || strlen($name) < 2) {
            $this->respond(false, 'Enter the name of your business.');
        }

        if ($owner === '') {
            $owner = 'Owner';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->respond(false, 'Enter a valid email address — it becomes your sign-in name.');
        }

        if (!preg_match('/^[0-9+()\-\s]{7,20}$/', $phone)) {
            $this->respond(false, 'Enter a phone number we can reach you on.');
        }

        if (strlen($password) < 6) {
            $this->respond(false, 'Choose a password of at least 6 characters.');
        }

        if ($password !== $confirm) {
            $this->respond(false, 'The two passwords do not match.');
        }

        if (!in_array($type, self::BUSINESS_TYPES, true)) {
            $type = 'general_merchant';
        }

        $key = $key !== '' ? $key : $this->slug($name);

        if (!preg_match('/^[a-z0-9][a-z0-9-]{1,29}$/', $key)) {
            $this->respond(false,
                'The shop address must be 2–30 characters: lower-case letters, numbers or dashes.');
        }

        if (in_array($key, self::RESERVED_KEYS, true)) {
            $this->respond(false, 'That address is reserved. Choose another one.');
        }

        if ((int) $this->ll->where('tenant_key', $key)->count_all_results('tenants') > 0) {
            $this->respond(false, 'That shop address is taken. Try a slight variation.');
        }

        if ((int) $this->ll->where('contact_email', $email)->count_all_results('tenants') > 0) {
            $this->respond(false,
                'A shop is already registered with that email. Sign in, or contact us on WhatsApp.');
        }

        $db_name = 'sp_' . str_replace('-', '_', $key);
        $now     = date('Y-m-d H:i:s');

        $this->ll->insert('tenants', array(
            'tenant_key'       => $key,
            'name'             => $name,
            'db_name'          => $db_name,
            'status'           => 'requested',
            'plan_id'          => null,
            'contact_name'     => $owner,
            'contact_email'    => $email,
            'contact_phone'    => $phone,
            'notes'            => 'Self-service signup',
            'created_datetime' => $now,
            'updated_datetime' => $now,
        ));

        $tenant_id = (int) $this->ll->insert_id();

        $provisioner = new TenantProvisioner();
        $queue_id    = $provisioner->enqueue($tenant_id, array(
            'password_hash' => md5($password),
            'business_type' => $type,
            'language'      => 'english',
            'source'        => 'signup',
        ));

        $this->audit('tenant.signup', $tenant_id,
            'Self-service signup for ' . $name . ' (' . $key . '); job #' . $queue_id . ' queued');

        // Try to finish NOW. A new shop that appears in seconds is the whole
        // difference between "software" and "a project".
        @set_time_limit(120);

        $result = $provisioner->run($tenant_id, 'signup');

        $state = $result['state'] === 'active' ? 'active' : 'queued';
        $host  = $result['host'] !== null ? $result['host'] : $this->host_for($key);

        $this->respond(true,
            $state === 'active'
                ? 'Your shop is ready.'
                : 'Your shop is being prepared — this page will update by itself.',
            array(
                'state'  => $state,
                'host'   => $host,
                'email'  => $email,
                'steps'  => $result['steps'],
                'queue'  => $queue_id,
            ),
            base_url('signup/received?key=' . rawurlencode($key))
        );
    }

    /**
     * Polled by the "received" page until the business is live.
     */
    public function status()
    {
        $key = strtolower(trim((string) $this->input->get('key')));

        $tenant = $key !== ''
            ? $this->ll->select('tenant_key, status, status_reason')
                          ->where('tenant_key', $key)->get('tenants')->row()
            : null;

        if (empty($tenant)) {
            $this->respond(false, 'That shop could not be found.', null);
        }

        $this->respond(true, 'Status: ' . $tenant->status, array(
            'state'  => $tenant->status,
            'host'   => $this->host_for($tenant->tenant_key),
            'reason' => $tenant->status_reason,
        ));
    }

    /* ===================================================================== */
    /* Helpers                                                               */
    /* ===================================================================== */

    /**
     * @return array
     */
    private function page_data()
    {
        $base   = (defined('SP_BASE_DOMAIN') && SP_BASE_DOMAIN !== '') ? SP_BASE_DOMAIN : 'salepoint.ng';
        $scheme = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';

        $port = '';
        if (!empty($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], ':') !== false) {
            $port = substr($_SERVER['HTTP_HOST'], strpos($_SERVER['HTTP_HOST'], ':'));
        }

        return array(
            'brand'     => APP_BRAND,
            'base'      => $base,
            'port'      => $port,
            'scheme'    => $scheme,
            'home_url'  => $scheme . '://' . $base . $port . '/',
            'year'      => date('Y'),
            'phone'     => '0806 662 0283',
            'whatsapp'  => 'https://wa.me/2348066620283?text='
                . rawurlencode('Hello Salepoint, I just requested a shop and need help.'),
            'types'     => array(
                'general_merchant'       => 'General merchant — provisions, household, mixed shop',
                'pharmacy'               => 'Pharmacy — expiry and batch visibility',
                'wholesale_distributor'  => 'Wholesale / distribution — wholesale price and credit first',
                'restaurant_food'        => 'Restaurant / food — counter-first ordering',
                'fashion_boutique'       => 'Fashion boutique — barcodes and shelf labels',
                'building_materials'     => 'Building materials — large-ticket selling',
            ),
        );
    }

    /**
     * @param string $key
     * @return string
     */
    private function host_for($key)
    {
        $base = (defined('SP_BASE_DOMAIN') && SP_BASE_DOMAIN !== '') ? SP_BASE_DOMAIN : '';

        return $base === '' ? '' : $key . '.' . strtolower(trim($base, '.'));
    }

    /**
     * A readable address from the business name, made unique by suffixes.
     *
     * @param string $name
     * @return string
     */
    private function slug($name)
    {
        $slug = strtolower(trim((string) $name));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');
        $slug = substr($slug, 0, 26);

        if ($slug === '' || strlen($slug) < 2) {
            $slug = 'shop';
        }

        if (in_array($slug, self::RESERVED_KEYS, true)) {
            $slug .= '-shop';
        }

        $candidate = $slug;
        $n         = 2;

        while ((int) $this->ll->where('tenant_key', $candidate)->count_all_results('tenants') > 0) {
            $candidate = $slug . '-' . $n;
            $n++;
        }

        return $candidate;
    }

    /**
     * @param bool        $success
     * @param string      $message
     * @param mixed       $data
     * @param string|null $redirect
     */
    private function respond($success, $message, $data = null, $redirect = null)
    {
        api_response($success, $message, $data, $redirect);

        $ci = &get_instance();
        $ci->output->_display();
        exit;
    }

    /**
     * @param string $action
     * @param int    $tenant_id
     * @param string $detail
     */
    private function audit($action, $tenant_id, $detail)
    {
        $this->ll->insert('landlord_audit', array(
            'actor_id'         => 0,
            'actor_email'      => 'signup',
            'action'           => $action,
            'target_type'      => 'tenant',
            'target_id'        => (int) $tenant_id,
            'detail'           => $detail,
            'ip'               => isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : '',
            'user_agent'       => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : '',
            'created_datetime' => date('Y-m-d H:i:s'),
        ));
    }
}
