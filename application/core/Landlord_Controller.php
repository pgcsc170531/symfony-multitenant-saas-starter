<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Base class for every platform-console screen (landlord tier).
 *
 * Stage S4. What it guarantees, in one place:
 *
 *   - the request is on a console host (TenantGate already enforces this, but
 *     the constructor repeats it so a controller can never be loaded by hand);
 *   - `$this->ll` is the REGISTRY database only (connection group `landlord`);
 *     a console page must never read a business database through the default
 *     group;
 *   - an operator is signed in. No operator, no page: no tenant data can be
 *     reached anonymously.
 *
 * There is deliberately no impersonation and no "view as tenant" button
 * (MULTITENANT.md §7): support reads diagnostics, attribution is the product.
 */
class Landlord_Controller extends CI_Controller
{
    /** @var CI_DB_driver registry connection (sp_landlord) */
    protected $ll;

    /** @var object|null signed-in operator row (no password_hash) */
    protected $ll_user;

    public function __construct()
    {
        parent::__construct();

        if (!defined('SP_IS_LANDLORD') || !SP_IS_LANDLORD) {
            show_404();
        }

        $this->ll = $this->load->database('landlord', TRUE);

        $this->load->library('session');
        $this->load->helper(array('url', 'form'));
        $this->load->helper('api');
        $this->load->model('landlord/Landlord_user_model', 'll_users');

        $id = (int) $this->session->userdata('ll_user_id');
        $this->ll_user = ($id > 0) ? $this->ll_users->get($id) : null;

        if (empty($this->ll_user) || (int) $this->ll_user->status !== 1) {
            $this->session->unset_userdata(array('ll_user_id', 'll_user_email', 'll_user_role'));

            if (api_requested()) {
                $this->respond(false, 'Your console session has expired. Sign in again.', null,
                    base_url('landlord/login'));
            }

            redirect(base_url('landlord/login'));
        }
    }

    /**
     * Standard JSON response (§3.3) and stop — console AJAX only ever answers JSON.
     *
     * api_response() hands the body to CI's output buffer, which CI normally
     * flushes when the controller returns. These endpoints terminate early, so
     * the buffer is flushed here first; skipping that produced an empty 200.
     *
     * @param bool        $success
     * @param string      $message
     * @param mixed       $data
     * @param string|null $redirect
     */
    protected function respond($success, $message, $data = null, $redirect = null)
    {
        api_response($success, $message, $data, $redirect);

        $ci = &get_instance();
        $ci->output->_display();
        exit;
    }

    /**
     * Client address for the audit row. Never trusted for authorisation.
     *
     * @return string
     */
    protected function operator_ip()
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
        return substr((string) $ip, 0, 45);
    }

    /**
     * Record an operator action. The audit table is append-only at the grant
     * level (SELECT/INSERT only), so this is the only way a row is written.
     *
     * @param string $action       e.g. tenant.suspended
     * @param string $target_type  tenant | plan | invoice | auth
     * @param int    $target_id
     * @param string $detail       human readable, no secrets
     */
    protected function audit($action, $target_type, $target_id, $detail = '')
    {
        $this->load->model('landlord/Audit_model', 'audit_log');
        $this->audit_log->log(
            $action,
            $target_type,
            (int) $target_id,
            $detail,
            $this->ll_user ? (int) $this->ll_user->id : 0,
            $this->ll_user ? $this->ll_user->email : '',
            $this->operator_ip(),
            isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : ''
        );
    }
}
