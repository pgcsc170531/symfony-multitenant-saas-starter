<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * KYA-HI POS — Online Store (customer-facing storefront).
 * -----------------------------------------------------------------------
 * Standalone theme under views/shop/. Customer session is separate from the
 * admin session (shop_customer_* keys).
 */
class Shop extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('session');
        $this->load->model('Shop_model');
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

    // Landing: the storefront (portal) is shown first. Customers browse as
    // guests and log in from the top bar (or when they try to check out).
    public function index()
    {
        if (!shop_enabled()) {
            return $this->unavailable();
        }

        return $this->home();
    }

    public function login()
    {
        if (!shop_enabled()) {
            return $this->unavailable();
        }

        if (shop_customer_logged_in()) {
            redirect(base_url() . 'shop');
        }

        $data = $this->layout_lang();
        $this->load->view('shop/login', $data);
    }

    public function home()
    {
        if (!shop_enabled()) {
            return $this->unavailable();
        }

        $customer_id = shop_customer_id();
        $customer = null;

        if ($customer_id) {
            $customer = $this->Shop_model->get_customer($customer_id);
            if (!$customer) {
                $this->session->unset_userdata(array('shop_customer_id', 'shop_customer_name', 'shop_customer_mobile'));
                $customer_id = null;
            }
        }

        $data = $this->layout_lang();
        $data['customer'] = $customer;
        $data['categories'] = $this->Shop_model->categories();
        $data['best_sellers'] = $this->Shop_model->best_sellers(8);
        $data['outlet'] = $this->Shop_model->online_outlet();
        $data['currency'] = shop_currency_symbol();
        $data['show_images'] = shop_show_images();

        if ($customer) {
            $data['outstanding'] = $this->Shop_model->customer_outstanding($customer_id);
            $data['recent'] = $this->Shop_model->recent_purchases($customer_id, 5);
            $data['orders'] = $this->Shop_model->customer_orders($customer_id, 20);
            $data['must_change_password'] = ($customer->shop_password_is_temp == '1');
        } else {
            $data['outstanding'] = 0.0;
            $data['recent'] = array();
            $data['orders'] = array();
            $data['must_change_password'] = false;
        }

        $this->load->view('shop/home', $data);
    }

    public function unavailable()
    {
        $data = $this->layout_lang();
        $this->load->view('shop/unavailable', $data);
    }

    // ---------------------------------------------------------------
    // Auth
    // ---------------------------------------------------------------

    public function attempt_login()
    {
        $this->load->helper('api');

        $mobile = api_input('mobile');
        $pin    = api_input('pin');

        if (empty($mobile)) {
            api_response(false, 'Please enter your phone number.');
            return;
        }
        if (empty($pin)) {
            api_response(false, 'Please enter your PIN.');
            return;
        }

        $normalized = normalize_phone($mobile);
        if ($normalized === '') {
            api_response(false, 'Invalid phone number.');
            return;
        }

        // Rate limiting: max 5 failed tries per 10 minutes.
        $since = date('Y-m-d H:i:s', time() - 600);
        $this->db->where('mobile_normalized', $normalized);
        $this->db->where('attempt_datetime >=', $since);
        $fails = $this->db->count_all_results('shop_login_attempts');
        if ($fails >= 5) {
            api_response(false, 'Too many failed attempts. Please contact the shop or try again later.');
            return;
        }

        $customer = $this->Shop_model->get_customer_by_mobile($mobile);

        if (!$customer) {
            $this->record_attempt($normalized);
            api_response(false, 'This phone number is not registered for online access. Please request access.');
            return;
        }

        if ($customer->shop_access_status === 'none' || empty($customer->shop_access_status)) {
            $this->record_attempt($normalized);
            api_response(false, 'Online access has not been activated for this account yet.');
            return;
        }
        if ($customer->shop_access_status === 'disabled') {
            $this->record_attempt($normalized);
            api_response(false, 'Your online access has been disabled. Please contact the shop.');
            return;
        }

        $hash = isset($customer->shop_password_hash) ? $customer->shop_password_hash : '';
        if (empty($hash) || !shop_pin_verify($pin, $hash)) {
            $this->record_attempt($normalized);
            api_response(false, 'Incorrect PIN.');
            return;
        }

        $this->clear_attempts($normalized);

        $this->session->set_userdata(array(
            'shop_customer_id'     => (int) $customer->id,
            'shop_customer_name'   => $customer->fullname,
            'shop_customer_mobile' => $customer->mobile,
        ));

        $must_change = (isset($customer->shop_password_is_temp) && $customer->shop_password_is_temp == '1');

        api_response(true, 'Welcome back!', array('must_change_password' => $must_change), base_url() . 'shop');
    }

    public function check_phone()
    {
        $this->load->helper('api');

        $mobile = api_input('mobile');
        if (empty($mobile)) {
            api_response(false, 'Please enter your phone number.');
            return;
        }

        $customer = $this->Shop_model->get_customer_by_mobile($mobile);

        $status = 'request';
        if ($customer && isset($customer->shop_access_status) && $customer->shop_access_status === 'active' && !empty($customer->shop_password_hash)) {
            $status = 'pin';
        }

        api_response(true, 'OK', array('status' => $status));
    }

    public function request_access()
    {
        $this->load->helper('api');

        $fullname = api_input('fullname');
        $mobile   = api_input('mobile');

        if (empty($fullname)) {
            api_response(false, 'Please enter your name.');
            return;
        }
        if (empty($mobile)) {
            api_response(false, 'Please enter your phone number.');
            return;
        }

        $normalized = normalize_phone($mobile);
        if ($normalized === '') {
            api_response(false, 'Invalid phone number.');
            return;
        }

        // Dedup: one pending request per number.
        $this->db->where('mobile_normalized', $normalized);
        $this->db->where('status', 'pending');
        $existing = $this->db->get('shop_access_requests')->row();
        if ($existing) {
            api_response(false, 'A request for this number is already pending review.');
            return;
        }

        $this->db->insert('shop_access_requests', array(
            'fullname'          => strip_tags($fullname),
            'mobile'            => strip_tags($mobile),
            'mobile_normalized' => $normalized,
            'status'            => 'pending',
            'created_datetime'  => date('Y-m-d H:i:s', time()),
        ));

        api_response(true, 'Your request has been received. The shop will contact you with your PIN.');
    }

    public function change_password()
    {
        $this->load->helper('api');

        $customer_id = shop_customer_id();
        if (!$customer_id) {
            api_response(false, 'Please log in first.');
            return;
        }

        $pin      = api_input('pin');
        $pin2     = api_input('pin2');

        if (empty($pin)) {
            api_response(false, 'Please enter a new PIN.');
            return;
        }
        if (strlen($pin) < 4) {
            api_response(false, 'Your PIN must be at least 4 digits.');
            return;
        }
        if ($pin !== $pin2) {
            api_response(false, 'The PINs do not match.');
            return;
        }

        $this->db->where('id', $customer_id);
        $this->db->update('customers', array(
            'shop_password_hash'  => shop_pin_hash($pin),
            'shop_password_is_temp' => '0',
        ));

        api_response(true, 'PIN updated.', null, base_url() . 'shop');
    }

    public function logout()
    {
        $this->session->unset_userdata(array('shop_customer_id', 'shop_customer_name', 'shop_customer_mobile'));
        redirect(base_url() . 'shop');
    }

    // ---------------------------------------------------------------
    // Storefront data endpoints
    // ---------------------------------------------------------------

    public function catalog_json()
    {
        $this->load->helper('api');

        if (!shop_enabled()) {
            api_response(false, 'Store unavailable.');
            return;
        }

        $search   = api_input('search');
        $category = (int) api_input('category');
        $offset   = (int) api_input('offset');
        $limit    = (int) api_input('limit');
        if ($limit <= 0) {
            $limit = 60;
        }

        $rows = $this->Shop_model->catalog($search, $category, $limit, $offset);
        $total = $this->Shop_model->catalog_count($search, $category);

        api_response(true, 'OK', array(
            'items' => $rows,
            'total' => $total,
        ));
    }

    public function checkout()
    {
        $this->load->helper('api');

        if (!shop_enabled()) {
            api_response(false, 'Store unavailable.');
            return;
        }

        $customer_id = shop_customer_id();
        if (!$customer_id) {
            api_response(false, 'Please log in first.');
            return;
        }

        $items        = api_input('items', false);
        $fulfillment  = api_input('fulfillment');
        $address      = api_input('delivery_address');
        $city         = api_input('delivery_city');
        $payment_mode = api_input('payment_mode');

        if (!is_array($items) || count($items) === 0) {
            api_response(false, 'Your cart is empty.');
            return;
        }

        if ($fulfillment === 'delivery') {
            if (empty($address) || empty($city)) {
                api_response(false, 'Please enter a delivery address and city.');
                return;
            }
        }

        $result = $this->Shop_model->create_order(
            $customer_id,
            $items,
            ($fulfillment === 'delivery') ? 'delivery' : 'pickup',
            $address,
            $city,
            ($payment_mode === 'bank_transfer') ? 'bank_transfer' : 'cod'
        );

        if (!$result['success']) {
            api_response(false, $result['message'], isset($result['data']) ? $result['data'] : null);
            return;
        }

        api_response(true, $result['message'], array(
            'order_id'     => $result['order_id'],
            'order_number'=> $result['order_number'],
        ), base_url() . 'shop/order/' . $result['order_id']);
    }

    public function my_orders()
    {
        $this->load->helper('api');

        $customer_id = shop_customer_id();
        if (!$customer_id) {
            api_response(false, 'Please log in first.');
            return;
        }

        api_response(true, 'OK', array('orders' => $this->Shop_model->customer_orders($customer_id)));
    }

    public function order($id = 0)
    {
        if (!shop_enabled()) {
            return $this->unavailable();
        }

        $customer_id = shop_customer_id();
        if (!$customer_id) {
            redirect(base_url() . 'shop');
        }

        $order = $this->Shop_model->get_order((int) $id);
        if (!$order || (int) $order->customer_id !== $customer_id) {
            show_404();
        }

        $data = $this->layout_lang();
        $data['order'] = $order;
        $data['currency'] = shop_currency_symbol();

        $this->load->view('shop/order', $data);
    }

    public function upload_proof()
    {
        $this->load->helper('api');

        $customer_id = shop_customer_id();
        if (!$customer_id) {
            api_response(false, 'Please log in first.');
            return;
        }

        $order_id = (int) api_input('order_id');
        if ($order_id <= 0) {
            api_response(false, 'Invalid order.');
            return;
        }

        if (empty($_FILES['proof']['name'])) {
            api_response(false, 'Please choose a proof image.');
            return;
        }

        $ext = strtolower(pathinfo($_FILES['proof']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, array('jpg', 'jpeg', 'png', 'webp'), true)) {
            api_response(false, 'Only JPG, PNG or WEBP images are allowed.');
            return;
        }
        if ($_FILES['proof']['size'] > 2097152) {
            api_response(false, 'Image must be 2 MB or smaller.');
            return;
        }

        $dir = FCPATH . 'assets/upload/shop_payments/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }

        $file_name = 'proof_' . $order_id . '_' . time() . '.' . $ext;
        if (!move_uploaded_file($_FILES['proof']['tmp_name'], $dir . $file_name)) {
            api_response(false, 'Could not save the image.');
            return;
        }

        $result = $this->Shop_model->save_proof($order_id, $customer_id, $file_name);

        if (!$result['success']) {
            api_response(false, $result['message']);
            return;
        }

        api_response(true, $result['message']);
    }

    public function mark_proof_sent()
    {
        $this->load->helper('api');

        $customer_id = shop_customer_id();
        if (!$customer_id) {
            api_response(false, 'Please log in first.');
            return;
        }

        $order_id = (int) api_input('order_id');
        if ($order_id <= 0) {
            api_response(false, 'Invalid order.');
            return;
        }

        $result = $this->Shop_model->mark_proof_sent($order_id, $customer_id);

        if (!$result['success']) {
            api_response(false, $result['message']);
            return;
        }

        api_response(true, $result['message']);
    }

    // AJAX: the logged-in customer's order statuses (for browser notifications).
    public function order_updates_json()
    {
        $this->load->helper('api');

        $customer_id = shop_customer_id();
        if (!$customer_id) {
            api_response(false, 'Not logged in.');
            return;
        }

        $orders = $this->Shop_model->customer_orders($customer_id, 20);
        $rows = array();
        foreach ($orders as $o) {
            $rows[] = array(
                'id'               => (int) $o->id,
                'order_number'     => $o->order_number,
                'status'           => $o->status,
                'payment_status'   => $o->payment_status,
                'updated_datetime' => isset($o->updated_datetime) ? $o->updated_datetime : $o->created_datetime,
            );
        }

        api_response(true, 'ok', array('orders' => $rows));
    }

    // AJAX: the logged-in customer's notifications (bell icon).
    public function notifications_json()
    {
        $this->load->helper('api');

        $customer_id = shop_customer_id();
        if (!$customer_id) {
            api_response(false, 'Not logged in.');
            return;
        }

        $rows = $this->Shop_model->notifications($customer_id, 30);
        $unread = 0;
        $list = array();
        foreach ($rows as $n) {
            if (empty($n->read_at)) {
                $unread++;
            }
            $list[] = array(
                'id'               => (int) $n->id,
                'order_id'         => (int) $n->order_id,
                'message'          => $n->message,
                'stage'            => $n->stage,
                'created_datetime' => $n->created_datetime,
                'read'             => !empty($n->read_at),
            );
        }

        api_response(true, 'ok', array('notifications' => $list, 'unread' => $unread));
    }

    // AJAX: mark all the customer's notifications as read.
    public function mark_notifications_read()
    {
        $this->load->helper('api');

        $customer_id = shop_customer_id();
        if (!$customer_id) {
            api_response(false, 'Not logged in.');
            return;
        }

        $this->Shop_model->mark_notifications_read($customer_id);

        api_response(true, 'ok');
    }

    // AJAX: mark one notification as read (bell tick / open).
    public function mark_notification_read()
    {
        $this->load->helper('api');

        $customer_id = shop_customer_id();
        if (!$customer_id) {
            api_response(false, 'Not logged in.');
            return;
        }

        $notification_id = (int) api_input('notification_id');
        if ($notification_id <= 0) {
            api_response(false, 'Invalid notification.');
            return;
        }

        $this->Shop_model->mark_notification_read($customer_id, $notification_id);

        api_response(true, 'ok');
    }

    // ---------------------------------------------------------------
    // Private helpers
    // ---------------------------------------------------------------

    private function record_attempt($normalized)
    {
        $this->db->insert('shop_login_attempts', array(
            'mobile_normalized' => $normalized,
            'ip_address'        => isset($_SERVER['REMOTE_ADDR']) ? substr($_SERVER['REMOTE_ADDR'], 0, 45) : null,
            'attempt_datetime'  => date('Y-m-d H:i:s', time()),
        ));
    }

    private function clear_attempts($normalized)
    {
        $this->db->where('mobile_normalized', $normalized);
        $this->db->delete('shop_login_attempts');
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
            'welcome_title'   => ($s && !empty($s->ecommerce_welcome_title)) ? $s->ecommerce_welcome_title : '',
            'welcome_message' => ($s && !empty($s->ecommerce_welcome_message)) ? $s->ecommerce_welcome_message : '',
        );
    }
}
