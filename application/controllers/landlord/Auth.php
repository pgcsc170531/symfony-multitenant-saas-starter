<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Console sign-in (landlord tier, stage S4).
 *
 * A separate login, a separate operator table (landlord_users) and — through
 * TenantBoot — a separate session cookie (sp_sess_landlord) stored on disk, so
 * a console session can never be mistaken for a business session, and no
 * session row is ever written into a customer's database.
 *
 * The console is English-only on purpose: it is used by Salepoint's own
 * operators, not by subscribers. The business app keeps its three languages.
 */
class Auth extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();

        if (!defined('SP_IS_LANDLORD') || !SP_IS_LANDLORD) {
            show_404();
        }

        $this->load->library('session');
        $this->load->helper(array('url', 'form'));
        $this->load->helper('api');
        $this->load->model('landlord/Landlord_user_model', 'll_users');
        $this->load->model('landlord/Audit_model', 'audit_log');
    }

    public function index()
    {
        redirect(base_url('landlord/login'));
    }

    public function login()
    {
        if ($this->session->userdata('ll_user_id')) {
            redirect(base_url('landlord/dashboard'));
        }

        if ($this->input->method() === 'post') {
            $this->attempt();
            return;
        }

        $this->load->view('landlord/login');
    }

    public function logout()
    {
        if ($this->session->userdata('ll_user_id')) {
            $this->audit_log->log(
                'auth.signed_out', 'auth', 0, '', (int) $this->session->userdata('ll_user_id'),
                (string) $this->session->userdata('ll_user_email'), $this->ip(), $this->user_agent()
            );
        }

        $this->session->unset_userdata(array('ll_user_id', 'll_user_email', 'll_user_role'));
        $this->session->sess_destroy();

        redirect(base_url('landlord/login'));
    }

    /* ------------------------------------------------------------------ */

    private function attempt()
    {
        $email    = strtolower(trim((string) api_input('email')));
        $password = (string) api_input('password', false);

        if ($email === '' || $password === '') {
            api_response(false, 'Enter your email and password.');
            return;
        }

        $user = $this->ll_users->by_email($email);

        if (empty($user) || !password_verify($password, $user->password_hash)) {
            // The attempt is recorded without the password, and the answer is the
            // same whether the email exists or not.
            $this->audit_log->log('auth.failed', 'auth', 0, 'Rejected sign-in for ' . $email, 0, $email, $this->ip(), $this->user_agent());
            api_response(false, 'Those details do not match an operator account.');
            return;
        }

        $this->session->sess_regenerate(true);

        $this->session->set_userdata(array(
            'll_user_id'    => (int) $user->id,
            'll_user_email' => $user->email,
            'll_user_role'  => $user->role,
        ));

        $this->ll_users->touch_login($user->id);
        $this->audit_log->log('auth.signed_in', 'auth', (int) $user->id, 'Console sign-in', (int) $user->id, $user->email, $this->ip(), $this->user_agent());

        api_response(true, 'Signed in.', array('redirect' => base_url('landlord/dashboard')),
            base_url('landlord/dashboard'));
    }

    /**
     * @return string
     */
    private function ip()
    {
        return substr((string) (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''), 0, 45);
    }

    /**
     * @return string
     */
    private function user_agent()
    {
        return substr((string) (isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : ''), 0, 255);
    }
}
