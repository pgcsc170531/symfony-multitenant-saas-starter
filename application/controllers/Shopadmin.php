<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * KYA-HI POS — Online Store back office.
 * -----------------------------------------------------------------------
 * Admin-only screens for access requests, incoming orders, payment
 * confirmation and shipping. Uses its own Tailwind + Alpine shell under
 * views/shopadmin/.
 */
class Shopadmin extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('session');
        $this->load->model('Shopadmin_model');
        $this->load->model('Constant_model');
        $this->load->helper('url');
        $this->load->helper('form');
        $this->load->helper('shop');

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();
        if ($settingData && !empty($settingData->timezone)) {
            date_default_timezone_set($settingData->timezone);
        }
    }

    // Full back-office access: roles 1 (super admin), 2 (admin), 3 (manager).
    private function guard()
    {
        $user_id  = $this->session->userdata('user_id');
        $user_role = (int) $this->session->userdata('user_role');

        if (empty($user_id)) {
            redirect(base_url() . 'admin');
        }

        if ($user_role !== 1 && $user_role !== 2 && $user_role !== 3) {
            redirect(base_url() . 'dashboard');
        }
    }

    public function index()
    {
        $this->guard();

        $data = $this->layout_lang();
        $data['status'] = 'pending';
        $data['orders'] = $this->Shopadmin_model->orders('pending');
        $this->load->view('shopadmin/orders', $data);
    }

    public function orders($status = 'all')
    {
        $this->guard();

        $data = $this->layout_lang();
        $data['status'] = $status;
        $data['orders'] = $this->Shopadmin_model->orders($status);
        $this->load->view('shopadmin/orders', $data);
    }

    public function order_detail($id = 0)
    {
        $this->guard();

        $order = $this->Shopadmin_model->order_detail((int) $id);
        if (!$order) {
            show_404();
        }

        $data = $this->layout_lang();
        $data['order'] = $order;
        $data['shippers'] = $this->Shopadmin_model->shippers();
        $this->load->view('shopadmin/order_detail', $data);
    }

    public function access_requests()
    {
        $this->guard();

        $data = $this->layout_lang();
        $data['requests'] = $this->Shopadmin_model->access_requests('all');
        $this->load->view('shopadmin/access_requests', $data);
    }

    public function search_customers_json()
    {
        $this->guard();
        $this->load->helper('api');

        $q = api_input('q');
        api_response(true, 'OK', array('customers' => $this->Shopadmin_model->search_customers($q)));
    }

    public function activate()
    {
        $this->guard();
        $this->load->helper('api');

        $request_id  = (int) api_input('request_id');
        $customer_id = (int) api_input('customer_id');

        if ($request_id <= 0) {
            api_response(false, 'Invalid request.');
            return;
        }

        $result = $this->Shopadmin_model->activate_access($request_id, $customer_id, $this->session->userdata('user_id'));

        if (!$result['success']) {
            api_response(false, $result['message']);
            return;
        }

        api_response(true, 'Access activated.', array(
            'pin'         => $result['pin'],
            'customer_id' => $result['customer_id'],
        ));
    }

    public function reject_request()
    {
        $this->guard();
        $this->load->helper('api');

        $request_id = (int) api_input('request_id');
        if ($request_id <= 0) {
            api_response(false, 'Invalid request.');
            return;
        }

        $result = $this->Shopadmin_model->reject_access($request_id, $this->session->userdata('user_id'));
        api_response(true, $result['message']);
    }

    public function customers()
    {
        $this->guard();

        $data = $this->layout_lang();
        $data['customers'] = $this->Shopadmin_model->shop_customers('all');
        $this->load->view('shopadmin/customers', $data);
    }

    public function toggle_customer_access()
    {
        $this->guard();
        $this->load->helper('api');

        $customer_id = (int) api_input('customer_id');
        $status      = api_input('status');

        if ($customer_id <= 0 || !in_array($status, array('active', 'disabled'), true)) {
            api_response(false, 'Invalid request.');
            return;
        }

        if (!$this->Shopadmin_model->set_customer_shop_access($customer_id, $status)) {
            api_response(false, 'Could not update customer.');
            return;
        }

        api_response(true, ($status === 'active') ? 'Online access enabled.' : 'Online access disabled.');
    }

    public function toggle_customer_price()
    {
        $this->guard();
        $this->load->helper('api');

        $customer_id = (int) api_input('customer_id');
        $mode        = api_input('mode');

        if ($customer_id <= 0 || !in_array($mode, array('retail', 'wholesale'), true)) {
            api_response(false, 'Invalid request.');
            return;
        }

        if (!$this->db->field_exists('shop_price_mode', 'customers')) {
            api_response(false, 'The shop_price_mode column is missing. Please run db_upgrade_018_shop_customer_price.sql.');
            return;
        }

        if (!$this->Shopadmin_model->set_customer_price_mode($customer_id, $mode)) {
            api_response(false, 'Could not update customer.');
            return;
        }

        api_response(true, ($mode === 'wholesale') ? 'Customer will see wholesale prices.' : 'Customer will see retail prices.');
    }

    public function reset_customer_pin()
    {
        $this->guard();
        $this->load->helper('api');

        $customer_id = (int) api_input('customer_id');
        $result = $this->Shopadmin_model->reset_customer_pin($customer_id, $this->session->userdata('user_id'));

        if (!$result['success']) {
            api_response(false, $result['message']);
            return;
        }

        api_response(true, 'PIN reset successfully.', array('pin' => $result['pin']));
    }

    public function payments()
    {
        $this->guard();

        $data = $this->layout_lang();
        $data['orders'] = $this->Shopadmin_model->pending_payments();
        $this->load->view('shopadmin/payments', $data);
    }

    public function confirm_payment()
    {
        $this->guard();
        $this->load->helper('api');

        $order_id = (int) api_input('order_id');
        if ($order_id <= 0) {
            api_response(false, 'Invalid order.');
            return;
        }

        $result = $this->Shopadmin_model->confirm_payment($order_id, $this->session->userdata('user_id'));

        if (!$result['success']) {
            api_response(false, $result['message'], isset($result['data']) ? $result['data'] : null);
            return;
        }

        api_response(true, $result['message'], $result['data']);
    }

    public function decline_payment()
    {
        $this->guard();
        $this->load->helper('api');

        $order_id = (int) api_input('order_id');
        $note     = api_input('note');
        if ($order_id <= 0) {
            api_response(false, 'Invalid order.');
            return;
        }

        $result = $this->Shopadmin_model->decline_payment($order_id, $note, $this->session->userdata('user_id'));
        api_response(true, $result['message']);
    }

    public function confirm_order()
    {
        $this->guard();
        $this->load->helper('api');

        $order_id = (int) api_input('order_id');
        if ($order_id <= 0) {
            api_response(false, 'Invalid order.');
            return;
        }

        $result = $this->Shopadmin_model->confirm_order($order_id, $this->session->userdata('user_id'));

        if (!$result['success']) {
            api_response(false, $result['message'], isset($result['data']) ? $result['data'] : null);
            return;
        }

        api_response(true, $result['message'], $result['data']);
    }

    public function confirm_available_only()
    {
        $this->guard();
        $this->load->helper('api');

        $order_id = (int) api_input('order_id');
        if ($order_id <= 0) {
            api_response(false, 'Invalid order.');
            return;
        }

        $result = $this->Shopadmin_model->confirm_available_only($order_id, $this->session->userdata('user_id'));

        if (!$result['success']) {
            api_response(false, $result['message']);
            return;
        }

        api_response(true, $result['message'], $result['data']);
    }

    public function hold_order()
    {
        $this->guard();
        $this->load->helper('api');

        $order_id = (int) api_input('order_id');
        $note     = api_input('note');
        if ($order_id <= 0) {
            api_response(false, 'Invalid order.');
            return;
        }

        $result = $this->Shopadmin_model->hold_order($order_id, $note, $this->session->userdata('user_id'));
        api_response(true, $result['message']);
    }

    public function cancel_order()
    {
        $this->guard();
        $this->load->helper('api');

        $order_id = (int) api_input('order_id');
        if ($order_id <= 0) {
            api_response(false, 'Invalid order.');
            return;
        }

        $result = $this->Shopadmin_model->cancel_order($order_id, $this->session->userdata('user_id'));
        api_response(true, $result['message']);
    }

    public function shipping()
    {
        $this->guard();

        $data = $this->layout_lang();
        $data['orders'] = $this->Shopadmin_model->orders('all');
        $data['shippers'] = $this->Shopadmin_model->shippers();
        $this->load->view('shopadmin/shipping', $data);
    }

    public function assign_shipper()
    {
        $this->guard();
        $this->load->helper('api');

        $order_id   = (int) api_input('order_id');
        $shipper_id = (int) api_input('shipper_id');
        if ($order_id <= 0 || $shipper_id <= 0) {
            api_response(false, 'Please choose a shipper.');
            return;
        }

        $result = $this->Shopadmin_model->assign_shipper($order_id, $shipper_id, $this->session->userdata('user_id'));
        api_response(true, $result['message']);
    }

    public function mark_shipped()
    {
        $this->guard();
        $this->load->helper('api');

        $order_id = (int) api_input('order_id');
        if ($order_id <= 0) {
            api_response(false, 'Invalid order.');
            return;
        }

        $result = $this->Shopadmin_model->mark_shipped($order_id, $this->session->userdata('user_id'));
        api_response(true, $result['message']);
    }

    public function mark_delivered()
    {
        $this->guard();
        $this->load->helper('api');

        $order_id = (int) api_input('order_id');
        if ($order_id <= 0) {
            api_response(false, 'Invalid order.');
            return;
        }

        $result = $this->Shopadmin_model->mark_delivered($order_id, $this->session->userdata('user_id'));
        api_response(true, $result['message']);
    }

    public function mark_ready_pickup()
    {
        $this->guard();
        $this->load->helper('api');

        $order_id = (int) api_input('order_id');
        if ($order_id <= 0) {
            api_response(false, 'Invalid order.');
            return;
        }

        $result = $this->Shopadmin_model->mark_ready_pickup($order_id, $this->session->userdata('user_id'));
        api_response(true, $result['message']);
    }

    public function mark_picked_up()
    {
        $this->guard();
        $this->load->helper('api');

        $order_id = (int) api_input('order_id');
        if ($order_id <= 0) {
            api_response(false, 'Invalid order.');
            return;
        }

        $result = $this->Shopadmin_model->mark_picked_up($order_id, $this->session->userdata('user_id'));
        api_response(true, $result['message']);
    }

    private function layout_lang()
    {
        $site_lang = $this->session->userdata('site_lang');
        if (empty($site_lang)) {
            $site_lang = 'english';
        }

        $s = shop_settings();

        return array(
            'site_lang' => $site_lang,
            'site_name' => ($s && !empty($s->site_name)) ? $s->site_name : 'Online Store',
            'dir'       => ($site_lang === 'arabic') ? 'rtl' : 'ltr',
        );
    }
}
