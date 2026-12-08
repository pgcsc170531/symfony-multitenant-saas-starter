<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Auth extends CI_Controller
{
    /**
     * Index Page for this controller.
     *
     * Maps to the following URL
     * 		http://example.com/index.php/welcome
     *	- or -
     * 		http://example.com/index.php/welcome/index
     *	- or -
     * Since this controller is set as the default controller in
     * config/routes.php, it's displayed at http://example.com/
     *
     * So any other public methods not prefixed with an underscore will
     * map to /index.php/welcome/<method_name>
     *
     * @see http://codeigniter.com/user_guide/general/urls.html
     */
    public function __construct()
    {
        // Call the Model constructor
        parent::__construct();
        $this->load->library('session');
        $this->load->model('Auth_model');
        $this->load->library('form_validation');
        $this->load->helper('form');
        $this->load->helper('url');
    }

    public function index()
    {
        if ($this->session->userdata('user_email')) {
            redirect('dashboard', 'refresh');
        }

        // Online Store toggle: when ON, the base URL is controlled by the
        // chosen landing page (shop / customer login / admin login).
        $this->load->helper('shop');
        if (shop_enabled()) {
            $landing = shop_landing_page();

            if ($landing === 'customer_login') {
                redirect('shop/login', 'refresh');
            } elseif ($landing === 'admin_login') {
                $this->load->view('login', 'refresh');
                return;
            }

            redirect('shop', 'refresh');
        }

        $this->load->view('login', 'refresh');
    }

    public function admin()
    {
        if ($this->session->userdata('user_email')) {
            redirect('dashboard', 'refresh');
        }

        $this->load->view('login', 'refresh');
    }

    public function login()
    {
        $this->load->helper('api');

        if ($this->input->method() !== 'post') {
            redirect(base_url());
        }

        $is_ajax = api_requested();

        $em = api_input('email');
        $ps = api_input('password');

        if (empty($em)) {
            if ($is_ajax) {
                api_response(false, 'Please enter your username!');
                return;
            }
            $this->session->set_flashdata('alert_msg', array('failure', 'Login', 'Please enter your username!'));
            redirect(base_url());
        }

        if (empty($ps)) {
            if ($is_ajax) {
                api_response(false, 'Please enter your password!');
                return;
            }
            $this->session->set_flashdata('alert_msg', array('failure', 'Login', 'Please enter your password!'));
            redirect(base_url());
        }

        $data = array(
            'email'    => $em,
            'password' => $ps,
        );

        $result = $this->Auth_model->verifyLogIn($data);

        if ($result['valid']) {
            $userdata = array(
                'sessionid'  => 'pos',
                'user_id'    => $result['user_id'],
                'user_email' => $result['user_email'],
                'user_role'  => $result['role_id'],
                'user_outlet'=> $result['outlet_id'],
            );
            $this->session->set_userdata($userdata);

            // Record login activity for the dashboard "logged in today" card.
            if ($this->db->table_exists('login_logs')) {
                $fullname = '';
                $u = $this->db->get_where('users', array('id' => $result['user_id']))->row();
                if ($u) {
                    $fullname = $u->fullname;
                }
                $this->db->insert('login_logs', array(
                    'user_id'        => $result['user_id'],
                    'fullname'       => $fullname,
                    'role_id'        => $result['role_id'],
                    'login_datetime' => date('Y-m-d H:i:s', time()),
                ));
            }

            if ($is_ajax) {
                api_response(true, 'Login successful', null, base_url() . 'dashboard');
                return;
            }

            redirect(base_url() . 'dashboard', 'refresh');
        }

        if ($is_ajax) {
            api_response(false, $result['error']);
            return;
        }

        $this->session->set_flashdata('alert_msg', array('failure', 'Login', $result['error']));
        redirect(base_url());
    }

    public function logout(){
        $this->session->sess_destroy();
        redirect(base_url());
    }

    // Function to get the client IP address
    public function get_client_ip()
    {
        $ipaddress = '';
        if (getenv('HTTP_CLIENT_IP')) {
            $ipaddress = getenv('HTTP_CLIENT_IP');
        } elseif (getenv('HTTP_X_FORWARDED_FOR')) {
            $ipaddress = getenv('HTTP_X_FORWARDED_FOR');
        } elseif (getenv('HTTP_X_FORWARDED')) {
            $ipaddress = getenv('HTTP_X_FORWARDED');
        } elseif (getenv('HTTP_FORWARDED_FOR')) {
            $ipaddress = getenv('HTTP_FORWARDED_FOR');
        } elseif (getenv('HTTP_FORWARDED')) {
            $ipaddress = getenv('HTTP_FORWARDED');
        } elseif (getenv('REMOTE_ADDR')) {
            $ipaddress = getenv('REMOTE_ADDR');
        } else {
            $ipaddress = 'UNKNOWN';
        }

        return $ipaddress;
    }
}
