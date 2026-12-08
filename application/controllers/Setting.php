<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Setting extends CI_Controller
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
        $this->load->model('Setting_model');
        $this->load->model('Constant_model');
        $this->load->model('Offline_model');
        $this->load->library('form_validation');
        $this->load->helper('form');
        $this->load->helper('url');
        $this->load->library('pagination');

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();

        $setting_timezone = $settingData->timezone;

        date_default_timezone_set("$setting_timezone");
    }

    public function index()
    {
        $this->load->view('dashboard', 'refresh');
    }

    // ****************************** View Page -- START ****************************** //

    // View Setting — consolidated into Business Profile (single settings form).
    public function system_setting()
    {
        if (!$this->Constant_model->require_perm('settings.system')) {
            return;
        }
        redirect(base_url().'setting/business_profile');
    }

    // View Outlet;
    public function outlets()
    {
        if (!$this->Constant_model->require_perm('settings.outlets')) {
            return;
        }
        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $pagination_limit = $paginationData[0]->pagination;

        $config = array();
        $config['base_url'] = base_url().'setting/outlets/';

        $config['display_pages'] = true;
        $config['first_link'] = 'First';

        $config['total_rows'] = $this->Setting_model->record_outlet_count();
        $config['per_page'] = $pagination_limit;
        $config['uri_segment'] = 3;

        $config['full_tag_open'] = "<ul class='pagination pagination-right margin-none'>";
        $config['full_tag_close'] = '</ul>';
        $config['num_tag_open'] = '<li>';
        $config['num_tag_close'] = '</li>';
        $config['cur_tag_open'] = "<li class='disabled'><li class='active'><a href='#'>";
        $config['cur_tag_close'] = "<span class='sr-only'></span></a></li>";
        $config['next_tag_open'] = '<li>';
        $config['next_tagl_close'] = '</li>';
        $config['prev_tag_open'] = '<li>';
        $config['prev_tagl_close'] = '</li>';
        $config['first_tag_open'] = '<li>';
        $config['first_tagl_close'] = '</li>';
        $config['last_tag_open'] = '<li>';
        $config['last_tagl_close'] = '</li>';

        $this->pagination->initialize($config);

        $page = ($this->uri->segment(3)) ? $this->uri->segment(3) : 0;

        $data['results'] = $this->Setting_model->fetch_outlet_data($config['per_page'], $page);

        $data['links'] = $this->pagination->create_links();

        if ($page == 0) {
            $have_count = $this->Setting_model->record_outlet_count();
            $sh_text = 'Showing 1 to '.count($data['results']).' of '.$this->Setting_model->record_outlet_count().' entries';
        } else {
            $start_sh = $page + 1;
            $end_sh = $page + count($data['results']);
            $sh_text = "Showing $start_sh to $end_sh of ".$this->Setting_model->record_outlet_count().' entries';
        }

        $data['displayshowingentries'] = $sh_text;

        $data['lang_dashboard'] = $this->lang->line('dashboard');
        $data['lang_customers'] = $this->lang->line('customers');
        $data['lang_gift_card'] = $this->lang->line('gift_card');
        $data['lang_add_gift_card'] = $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] = $this->lang->line('list_gift_card');
        $data['lang_debit'] = $this->lang->line('debit');
        $data['lang_sales'] = $this->lang->line('sales');
        $data['lang_today_sales'] = $this->lang->line('today_sales');
        $data['lang_opened_bill'] = $this->lang->line('opened_bill');
        $data['lang_reports'] = $this->lang->line('reports');
        $data['lang_sales_report'] = $this->lang->line('sales_report');
        $data['lang_expenses'] = $this->lang->line('expenses');
        $data['lang_expenses_category'] = $this->lang->line('expenses_category');
        $data['lang_pnl'] = $this->lang->line('pnl');
        $data['lang_pnl_report'] = $this->lang->line('pnl_report');
        $data['lang_pos'] = $this->lang->line('pos');
        $data['lang_return_order'] = $this->lang->line('return_order');
        $data['lang_return_order_report'] = $this->lang->line('return_order_report');
        $data['lang_inventory'] = $this->lang->line('inventory');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_list_products'] = $this->lang->line('list_products');
        $data['lang_print_product_label'] = $this->lang->line('print_product_label');
        $data['lang_product_category'] = $this->lang->line('product_category');
        $data['lang_purchase_order'] = $this->lang->line('purchase_order');
        $data['lang_setting'] = $this->lang->line('setting');
        $data['lang_outlets'] = $this->lang->line('outlets');
        $data['lang_users'] = $this->lang->line('users');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_system_setting'] = $this->lang->line('system_setting');
        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_logout'] = $this->lang->line('logout');
        $data['lang_point_of_sales'] = $this->lang->line('point_of_sales');
        $data['lang_amount'] = $this->lang->line('amount');
        $data['lang_monthly_sales_outlet'] = $this->lang->line('monthly_sales_outlet');
        $data['lang_no_match_found'] = $this->lang->line('no_match_found');
        $data['lang_create_return_order'] = $this->lang->line('create_return_order');

        $data['lang_action'] = $this->lang->line('action');
        $data['lang_edit'] = $this->lang->line('edit');
        $data['lang_status'] = $this->lang->line('status');

        $data['lang_add_new_outlet'] = $this->lang->line('add_new_outlet');
        $data['lang_outlet_name'] = $this->lang->line('outlet_name');
        $data['lang_address'] = $this->lang->line('address');
        $data['lang_contact_number'] = $this->lang->line('contact_number');
        $data['lang_active'] = $this->lang->line('active');
        $data['lang_inactive'] = $this->lang->line('inactive');

        $this->load->view('outlets_list', $data);
    }

    // Add Outlet;
    public function addoutlet()
    {
        if (!$this->Constant_model->require_perm('settings.outlets')) {
            return;
        }
        $path = '../js/ckfinder';
        $width = '100%';
        $this->editor($path, $width);    // Editor function below of this controller;

        $this->form_validation->set_rules('description', 'Page Description', 'trim|required|xss_clean');
        if ($this->form_validation->run() == false) {
            $data['lang_dashboard'] = $this->lang->line('dashboard');
            $data['lang_customers'] = $this->lang->line('customers');
            $data['lang_gift_card'] = $this->lang->line('gift_card');
            $data['lang_add_gift_card'] = $this->lang->line('add_gift_card');
            $data['lang_list_gift_card'] = $this->lang->line('list_gift_card');
            $data['lang_debit'] = $this->lang->line('debit');
            $data['lang_sales'] = $this->lang->line('sales');
            $data['lang_today_sales'] = $this->lang->line('today_sales');
            $data['lang_opened_bill'] = $this->lang->line('opened_bill');
            $data['lang_reports'] = $this->lang->line('reports');
            $data['lang_sales_report'] = $this->lang->line('sales_report');
            $data['lang_expenses'] = $this->lang->line('expenses');
            $data['lang_expenses_category'] = $this->lang->line('expenses_category');
            $data['lang_pnl'] = $this->lang->line('pnl');
            $data['lang_pnl_report'] = $this->lang->line('pnl_report');
            $data['lang_pos'] = $this->lang->line('pos');
            $data['lang_return_order'] = $this->lang->line('return_order');
            $data['lang_return_order_report'] = $this->lang->line('return_order_report');
            $data['lang_inventory'] = $this->lang->line('inventory');
            $data['lang_products'] = $this->lang->line('products');
            $data['lang_list_products'] = $this->lang->line('list_products');
            $data['lang_print_product_label'] = $this->lang->line('print_product_label');
            $data['lang_product_category'] = $this->lang->line('product_category');
            $data['lang_purchase_order'] = $this->lang->line('purchase_order');
            $data['lang_setting'] = $this->lang->line('setting');
            $data['lang_outlets'] = $this->lang->line('outlets');
            $data['lang_users'] = $this->lang->line('users');
            $data['lang_suppliers'] = $this->lang->line('suppliers');
            $data['lang_system_setting'] = $this->lang->line('system_setting');
            $data['lang_payment_methods'] = $this->lang->line('payment_methods');
            $data['lang_logout'] = $this->lang->line('logout');
            $data['lang_point_of_sales'] = $this->lang->line('point_of_sales');
            $data['lang_amount'] = $this->lang->line('amount');
            $data['lang_monthly_sales_outlet'] = $this->lang->line('monthly_sales_outlet');
            $data['lang_no_match_found'] = $this->lang->line('no_match_found');
            $data['lang_create_return_order'] = $this->lang->line('create_return_order');

            $data['lang_action'] = $this->lang->line('action');
            $data['lang_edit'] = $this->lang->line('edit');
            $data['lang_status'] = $this->lang->line('status');

            $data['lang_add_new_outlet'] = $this->lang->line('add_new_outlet');
            $data['lang_outlet_name'] = $this->lang->line('outlet_name');
            $data['lang_address'] = $this->lang->line('address');
            $data['lang_contact_number'] = $this->lang->line('contact_number');
            $data['lang_receipt_footer'] = $this->lang->line('receipt_footer');
            $data['lang_add'] = $this->lang->line('add');
            $data['lang_back'] = $this->lang->line('back');

            $this->load->view('outlet_add', $data);
        }
    }

    // Edit Outlet;
    public function editoutlet()
    {
        if (!$this->Constant_model->require_perm('settings.outlets')) {
            return;
        }
        $id = $this->input->get('id');

        $data['id'] = $id;

        $path = '../js/ckfinder';
        $width = '100%';
        $this->editor($path, $width);    // Editor function below of this controller;

        $this->form_validation->set_rules('description', 'Page Description', 'trim|required|xss_clean');
        if ($this->form_validation->run() == false) {
            $data['lang_dashboard'] = $this->lang->line('dashboard');
            $data['lang_customers'] = $this->lang->line('customers');
            $data['lang_gift_card'] = $this->lang->line('gift_card');
            $data['lang_add_gift_card'] = $this->lang->line('add_gift_card');
            $data['lang_list_gift_card'] = $this->lang->line('list_gift_card');
            $data['lang_debit'] = $this->lang->line('debit');
            $data['lang_sales'] = $this->lang->line('sales');
            $data['lang_today_sales'] = $this->lang->line('today_sales');
            $data['lang_opened_bill'] = $this->lang->line('opened_bill');
            $data['lang_reports'] = $this->lang->line('reports');
            $data['lang_sales_report'] = $this->lang->line('sales_report');
            $data['lang_expenses'] = $this->lang->line('expenses');
            $data['lang_expenses_category'] = $this->lang->line('expenses_category');
            $data['lang_pnl'] = $this->lang->line('pnl');
            $data['lang_pnl_report'] = $this->lang->line('pnl_report');
            $data['lang_pos'] = $this->lang->line('pos');
            $data['lang_return_order'] = $this->lang->line('return_order');
            $data['lang_return_order_report'] = $this->lang->line('return_order_report');
            $data['lang_inventory'] = $this->lang->line('inventory');
            $data['lang_products'] = $this->lang->line('products');
            $data['lang_list_products'] = $this->lang->line('list_products');
            $data['lang_print_product_label'] = $this->lang->line('print_product_label');
            $data['lang_product_category'] = $this->lang->line('product_category');
            $data['lang_purchase_order'] = $this->lang->line('purchase_order');
            $data['lang_setting'] = $this->lang->line('setting');
            $data['lang_outlets'] = $this->lang->line('outlets');
            $data['lang_users'] = $this->lang->line('users');
            $data['lang_suppliers'] = $this->lang->line('suppliers');
            $data['lang_system_setting'] = $this->lang->line('system_setting');
            $data['lang_payment_methods'] = $this->lang->line('payment_methods');
            $data['lang_logout'] = $this->lang->line('logout');
            $data['lang_point_of_sales'] = $this->lang->line('point_of_sales');
            $data['lang_amount'] = $this->lang->line('amount');
            $data['lang_monthly_sales_outlet'] = $this->lang->line('monthly_sales_outlet');
            $data['lang_no_match_found'] = $this->lang->line('no_match_found');
            $data['lang_create_return_order'] = $this->lang->line('create_return_order');

            $data['lang_action'] = $this->lang->line('action');
            $data['lang_edit'] = $this->lang->line('edit');
            $data['lang_status'] = $this->lang->line('status');

            $data['lang_add_new_outlet'] = $this->lang->line('add_new_outlet');
            $data['lang_outlet_name'] = $this->lang->line('outlet_name');
            $data['lang_address'] = $this->lang->line('address');
            $data['lang_contact_number'] = $this->lang->line('contact_number');
            $data['lang_receipt_footer'] = $this->lang->line('receipt_footer');
            $data['lang_update'] = $this->lang->line('update');
            $data['lang_back'] = $this->lang->line('back');
            $data['lang_edit_outlet'] = $this->lang->line('edit_outlet');
            $data['lang_delete_outlet'] = $this->lang->line('delete_outlet');

            $this->load->view('outlet_edit', $data);
        }
    }

    // View User;
    public function users()
    {
        if (!$this->Constant_model->require_perm('settings.users')) {
            return;
        }
        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $pagination_limit = $paginationData[0]->pagination;

        $config = array();
        $config['base_url'] = base_url().'setting/users/';

        $config['display_pages'] = true;
        $config['first_link'] = 'First';

        $config['total_rows'] = $this->Setting_model->record_user_count();
        $config['per_page'] = $pagination_limit;
        $config['uri_segment'] = 3;

        $config['full_tag_open'] = "<ul class='pagination pagination-right margin-none'>";
        $config['full_tag_close'] = '</ul>';
        $config['num_tag_open'] = '<li>';
        $config['num_tag_close'] = '</li>';
        $config['cur_tag_open'] = "<li class='disabled'><li class='active'><a href='#'>";
        $config['cur_tag_close'] = "<span class='sr-only'></span></a></li>";
        $config['next_tag_open'] = '<li>';
        $config['next_tagl_close'] = '</li>';
        $config['prev_tag_open'] = '<li>';
        $config['prev_tagl_close'] = '</li>';
        $config['first_tag_open'] = '<li>';
        $config['first_tagl_close'] = '</li>';
        $config['last_tag_open'] = '<li>';
        $config['last_tagl_close'] = '</li>';

        $this->pagination->initialize($config);

        $page = ($this->uri->segment(3)) ? $this->uri->segment(3) : 0;

        $data['results'] = $this->Setting_model->fetch_user_data($config['per_page'], $page);

        $data['links'] = $this->pagination->create_links();

        if ($page == 0) {
            $have_count = $this->Setting_model->record_user_count();
            $sh_text = 'Showing 1 to '.count($data['results']).' of '.$this->Setting_model->record_user_count().' entries';
        } else {
            $start_sh = $page + 1;
            $end_sh = $page + count($data['results']);
            $sh_text = "Showing $start_sh to $end_sh of ".$this->Setting_model->record_user_count().' entries';
        }

        $data['displayshowingentries'] = $sh_text;

        $data['lang_dashboard'] = $this->lang->line('dashboard');
        $data['lang_customers'] = $this->lang->line('customers');
        $data['lang_gift_card'] = $this->lang->line('gift_card');
        $data['lang_add_gift_card'] = $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] = $this->lang->line('list_gift_card');
        $data['lang_debit'] = $this->lang->line('debit');
        $data['lang_sales'] = $this->lang->line('sales');
        $data['lang_today_sales'] = $this->lang->line('today_sales');
        $data['lang_opened_bill'] = $this->lang->line('opened_bill');
        $data['lang_reports'] = $this->lang->line('reports');
        $data['lang_sales_report'] = $this->lang->line('sales_report');
        $data['lang_expenses'] = $this->lang->line('expenses');
        $data['lang_expenses_category'] = $this->lang->line('expenses_category');
        $data['lang_pnl'] = $this->lang->line('pnl');
        $data['lang_pnl_report'] = $this->lang->line('pnl_report');
        $data['lang_pos'] = $this->lang->line('pos');
        $data['lang_return_order'] = $this->lang->line('return_order');
        $data['lang_return_order_report'] = $this->lang->line('return_order_report');
        $data['lang_inventory'] = $this->lang->line('inventory');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_list_products'] = $this->lang->line('list_products');
        $data['lang_print_product_label'] = $this->lang->line('print_product_label');
        $data['lang_product_category'] = $this->lang->line('product_category');
        $data['lang_purchase_order'] = $this->lang->line('purchase_order');
        $data['lang_setting'] = $this->lang->line('setting');
        $data['lang_outlets'] = $this->lang->line('outlets');
        $data['lang_users'] = $this->lang->line('users');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_system_setting'] = $this->lang->line('system_setting');
        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_logout'] = $this->lang->line('logout');
        $data['lang_point_of_sales'] = $this->lang->line('point_of_sales');
        $data['lang_amount'] = $this->lang->line('amount');
        $data['lang_monthly_sales_outlet'] = $this->lang->line('monthly_sales_outlet');
        $data['lang_no_match_found'] = $this->lang->line('no_match_found');
        $data['lang_create_return_order'] = $this->lang->line('create_return_order');

        $data['lang_action'] = $this->lang->line('action');
        $data['lang_edit'] = $this->lang->line('edit');
        $data['lang_status'] = $this->lang->line('status');

        $data['lang_full_name'] = $this->lang->line('full_name');
        $data['lang_email'] = $this->lang->line('email');
        $data['lang_role'] = $this->lang->line('role');
        $data['lang_role_unknown'] = $this->lang->line('role_unknown');
        $data['lang_change_password'] = $this->lang->line('change_password');
        $data['lang_add_new_user'] = $this->lang->line('add_new_user');
        $data['lang_demo_edit'] = $this->lang->line('demo_edit');
        $data['lang_active'] = $this->lang->line('active');
        $data['lang_inactive'] = $this->lang->line('inactive');

        // Role names come from the Roles module (the `roles` table), the same list the
        // add/edit user dropdowns offer — never from the legacy `user_roles` table.
        $data['role_names'] = $this->Constant_model->role_names();

        $this->load->view('users_list', $data);
    }

    // Add User;
    public function adduser()
    {
        if (!$this->Constant_model->require_perm('settings.users')) {
            return;
        }
        $data['lang_dashboard'] = $this->lang->line('dashboard');
        $data['lang_customers'] = $this->lang->line('customers');
        $data['lang_gift_card'] = $this->lang->line('gift_card');
        $data['lang_add_gift_card'] = $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] = $this->lang->line('list_gift_card');
        $data['lang_debit'] = $this->lang->line('debit');
        $data['lang_sales'] = $this->lang->line('sales');
        $data['lang_today_sales'] = $this->lang->line('today_sales');
        $data['lang_opened_bill'] = $this->lang->line('opened_bill');
        $data['lang_reports'] = $this->lang->line('reports');
        $data['lang_sales_report'] = $this->lang->line('sales_report');
        $data['lang_expenses'] = $this->lang->line('expenses');
        $data['lang_expenses_category'] = $this->lang->line('expenses_category');
        $data['lang_pnl'] = $this->lang->line('pnl');
        $data['lang_pnl_report'] = $this->lang->line('pnl_report');
        $data['lang_pos'] = $this->lang->line('pos');
        $data['lang_return_order'] = $this->lang->line('return_order');
        $data['lang_return_order_report'] = $this->lang->line('return_order_report');
        $data['lang_inventory'] = $this->lang->line('inventory');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_list_products'] = $this->lang->line('list_products');
        $data['lang_print_product_label'] = $this->lang->line('print_product_label');
        $data['lang_product_category'] = $this->lang->line('product_category');
        $data['lang_purchase_order'] = $this->lang->line('purchase_order');
        $data['lang_setting'] = $this->lang->line('setting');
        $data['lang_outlets'] = $this->lang->line('outlets');
        $data['lang_users'] = $this->lang->line('users');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_system_setting'] = $this->lang->line('system_setting');
        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_logout'] = $this->lang->line('logout');
        $data['lang_point_of_sales'] = $this->lang->line('point_of_sales');
        $data['lang_amount'] = $this->lang->line('amount');
        $data['lang_monthly_sales_outlet'] = $this->lang->line('monthly_sales_outlet');
        $data['lang_no_match_found'] = $this->lang->line('no_match_found');
        $data['lang_create_return_order'] = $this->lang->line('create_return_order');

        $data['lang_action'] = $this->lang->line('action');
        $data['lang_edit'] = $this->lang->line('edit');
        $data['lang_status'] = $this->lang->line('status');
        $data['lang_add'] = $this->lang->line('add');
        $data['lang_back'] = $this->lang->line('back');

        $data['lang_full_name'] = $this->lang->line('full_name');
        $data['lang_email'] = $this->lang->line('email');
        $data['lang_role'] = $this->lang->line('role');
        $data['lang_change_password'] = $this->lang->line('change_password');
        $data['lang_add_new_user'] = $this->lang->line('add_new_user');
        $data['lang_demo_edit'] = $this->lang->line('demo_edit');
        $data['lang_password'] = $this->lang->line('password');
        $data['lang_confirm_password'] = $this->lang->line('confirm_password');
        $data['lang_choose_role'] = $this->lang->line('choose_role');
        $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
        $data['lang_active'] = $this->lang->line('active');
        $data['lang_inactive'] = $this->lang->line('inactive');

        $data['roles'] = $this->db->order_by('id', 'ASC')->get('roles')->result();

        $this->load->view('add_user', $data);
    }

    // Edit User;
    public function edituser()
    {
        if (!$this->Constant_model->require_perm('settings.users')) {
            return;
        }
        $id = $this->input->get('id');

        $data['id'] = $id;

        $data['lang_dashboard'] = $this->lang->line('dashboard');
        $data['lang_customers'] = $this->lang->line('customers');
        $data['lang_gift_card'] = $this->lang->line('gift_card');
        $data['lang_add_gift_card'] = $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] = $this->lang->line('list_gift_card');
        $data['lang_debit'] = $this->lang->line('debit');
        $data['lang_sales'] = $this->lang->line('sales');
        $data['lang_today_sales'] = $this->lang->line('today_sales');
        $data['lang_opened_bill'] = $this->lang->line('opened_bill');
        $data['lang_reports'] = $this->lang->line('reports');
        $data['lang_sales_report'] = $this->lang->line('sales_report');
        $data['lang_expenses'] = $this->lang->line('expenses');
        $data['lang_expenses_category'] = $this->lang->line('expenses_category');
        $data['lang_pnl'] = $this->lang->line('pnl');
        $data['lang_pnl_report'] = $this->lang->line('pnl_report');
        $data['lang_pos'] = $this->lang->line('pos');
        $data['lang_return_order'] = $this->lang->line('return_order');
        $data['lang_return_order_report'] = $this->lang->line('return_order_report');
        $data['lang_inventory'] = $this->lang->line('inventory');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_list_products'] = $this->lang->line('list_products');
        $data['lang_print_product_label'] = $this->lang->line('print_product_label');
        $data['lang_product_category'] = $this->lang->line('product_category');
        $data['lang_purchase_order'] = $this->lang->line('purchase_order');
        $data['lang_setting'] = $this->lang->line('setting');
        $data['lang_outlets'] = $this->lang->line('outlets');
        $data['lang_users'] = $this->lang->line('users');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_system_setting'] = $this->lang->line('system_setting');
        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_logout'] = $this->lang->line('logout');
        $data['lang_point_of_sales'] = $this->lang->line('point_of_sales');
        $data['lang_amount'] = $this->lang->line('amount');
        $data['lang_monthly_sales_outlet'] = $this->lang->line('monthly_sales_outlet');
        $data['lang_no_match_found'] = $this->lang->line('no_match_found');
        $data['lang_create_return_order'] = $this->lang->line('create_return_order');

        $data['lang_action'] = $this->lang->line('action');
        $data['lang_edit'] = $this->lang->line('edit');
        $data['lang_status'] = $this->lang->line('status');
        $data['lang_add'] = $this->lang->line('add');
        $data['lang_back'] = $this->lang->line('back');
        $data['lang_update'] = $this->lang->line('update');

        $data['lang_full_name'] = $this->lang->line('full_name');
        $data['lang_email'] = $this->lang->line('email');
        $data['lang_role'] = $this->lang->line('role');
        $data['lang_change_password'] = $this->lang->line('change_password');
        $data['lang_add_new_user'] = $this->lang->line('add_new_user');
        $data['lang_demo_edit'] = $this->lang->line('demo_edit');
        $data['lang_password'] = $this->lang->line('password');
        $data['lang_confirm_password'] = $this->lang->line('confirm_password');
        $data['lang_choose_role'] = $this->lang->line('choose_role');
        $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
        $data['lang_edit_user'] = $this->lang->line('edit_user');
        $data['lang_delete_user'] = $this->lang->line('delete_user');
        $data['lang_active'] = $this->lang->line('active');
        $data['lang_inactive'] = $this->lang->line('inactive');

        $data['roles'] = $this->db->order_by('id', 'ASC')->get('roles')->result();

        $this->load->view('edit_user', $data);
    }

    // Change Password;
    public function changePassword()
    {
        $id = $this->input->get('id');

        $data['id'] = $id;

        $data['lang_dashboard'] = $this->lang->line('dashboard');
        $data['lang_customers'] = $this->lang->line('customers');
        $data['lang_gift_card'] = $this->lang->line('gift_card');
        $data['lang_add_gift_card'] = $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] = $this->lang->line('list_gift_card');
        $data['lang_debit'] = $this->lang->line('debit');
        $data['lang_sales'] = $this->lang->line('sales');
        $data['lang_today_sales'] = $this->lang->line('today_sales');
        $data['lang_opened_bill'] = $this->lang->line('opened_bill');
        $data['lang_reports'] = $this->lang->line('reports');
        $data['lang_sales_report'] = $this->lang->line('sales_report');
        $data['lang_expenses'] = $this->lang->line('expenses');
        $data['lang_expenses_category'] = $this->lang->line('expenses_category');
        $data['lang_pnl'] = $this->lang->line('pnl');
        $data['lang_pnl_report'] = $this->lang->line('pnl_report');
        $data['lang_pos'] = $this->lang->line('pos');
        $data['lang_return_order'] = $this->lang->line('return_order');
        $data['lang_return_order_report'] = $this->lang->line('return_order_report');
        $data['lang_inventory'] = $this->lang->line('inventory');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_list_products'] = $this->lang->line('list_products');
        $data['lang_print_product_label'] = $this->lang->line('print_product_label');
        $data['lang_product_category'] = $this->lang->line('product_category');
        $data['lang_purchase_order'] = $this->lang->line('purchase_order');
        $data['lang_setting'] = $this->lang->line('setting');
        $data['lang_outlets'] = $this->lang->line('outlets');
        $data['lang_users'] = $this->lang->line('users');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_system_setting'] = $this->lang->line('system_setting');
        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_logout'] = $this->lang->line('logout');
        $data['lang_point_of_sales'] = $this->lang->line('point_of_sales');
        $data['lang_amount'] = $this->lang->line('amount');
        $data['lang_monthly_sales_outlet'] = $this->lang->line('monthly_sales_outlet');
        $data['lang_no_match_found'] = $this->lang->line('no_match_found');
        $data['lang_create_return_order'] = $this->lang->line('create_return_order');

        $data['lang_action'] = $this->lang->line('action');
        $data['lang_edit'] = $this->lang->line('edit');
        $data['lang_status'] = $this->lang->line('status');
        $data['lang_add'] = $this->lang->line('add');
        $data['lang_back'] = $this->lang->line('back');
        $data['lang_update'] = $this->lang->line('update');

        $data['lang_change_password'] = $this->lang->line('change_password');
        $data['lang_new_password'] = $this->lang->line('new_password');
        $data['lang_confirm_password'] = $this->lang->line('confirm_password');

        $this->load->view('change_password', $data);
    }

    // Payment Method;
    public function payment_methods()
    {
        if (!$this->Constant_model->require_perm('settings.payment_methods')) {
            return;
        }
        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $pagination_limit = $paginationData[0]->pagination;

        $config = array();
        $config['base_url'] = base_url().'setting/payment_methods/';

        $config['display_pages'] = true;
        $config['first_link'] = 'First';

        $config['total_rows'] = $this->Setting_model->record_payment_count();
        $config['per_page'] = $pagination_limit;
        $config['uri_segment'] = 3;

        $config['full_tag_open'] = "<ul class='pagination pagination-right margin-none'>";
        $config['full_tag_close'] = '</ul>';
        $config['num_tag_open'] = '<li>';
        $config['num_tag_close'] = '</li>';
        $config['cur_tag_open'] = "<li class='disabled'><li class='active'><a href='#'>";
        $config['cur_tag_close'] = "<span class='sr-only'></span></a></li>";
        $config['next_tag_open'] = '<li>';
        $config['next_tagl_close'] = '</li>';
        $config['prev_tag_open'] = '<li>';
        $config['prev_tagl_close'] = '</li>';
        $config['first_tag_open'] = '<li>';
        $config['first_tagl_close'] = '</li>';
        $config['last_tag_open'] = '<li>';
        $config['last_tagl_close'] = '</li>';

        $this->pagination->initialize($config);

        $page = ($this->uri->segment(3)) ? $this->uri->segment(3) : 0;

        $data['results'] = $this->Setting_model->fetch_payment_data($config['per_page'], $page);

        $data['links'] = $this->pagination->create_links();

        if ($page == 0) {
            $have_count = $this->Setting_model->record_payment_count();
            $sh_text = 'Showing 1 to '.count($data['results']).' of '.$this->Setting_model->record_payment_count().' entries';
        } else {
            $start_sh = $page + 1;
            $end_sh = $page + count($data['results']);
            $sh_text = "Showing $start_sh to $end_sh of ".$this->Setting_model->record_payment_count().' entries';
        }

        $data['displayshowingentries'] = $sh_text;

        $data['lang_dashboard'] = $this->lang->line('dashboard');
        $data['lang_customers'] = $this->lang->line('customers');
        $data['lang_gift_card'] = $this->lang->line('gift_card');
        $data['lang_add_gift_card'] = $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] = $this->lang->line('list_gift_card');
        $data['lang_debit'] = $this->lang->line('debit');
        $data['lang_sales'] = $this->lang->line('sales');
        $data['lang_today_sales'] = $this->lang->line('today_sales');
        $data['lang_opened_bill'] = $this->lang->line('opened_bill');
        $data['lang_reports'] = $this->lang->line('reports');
        $data['lang_sales_report'] = $this->lang->line('sales_report');
        $data['lang_expenses'] = $this->lang->line('expenses');
        $data['lang_expenses_category'] = $this->lang->line('expenses_category');
        $data['lang_pnl'] = $this->lang->line('pnl');
        $data['lang_pnl_report'] = $this->lang->line('pnl_report');
        $data['lang_pos'] = $this->lang->line('pos');
        $data['lang_return_order'] = $this->lang->line('return_order');
        $data['lang_return_order_report'] = $this->lang->line('return_order_report');
        $data['lang_inventory'] = $this->lang->line('inventory');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_list_products'] = $this->lang->line('list_products');
        $data['lang_print_product_label'] = $this->lang->line('print_product_label');
        $data['lang_product_category'] = $this->lang->line('product_category');
        $data['lang_purchase_order'] = $this->lang->line('purchase_order');
        $data['lang_setting'] = $this->lang->line('setting');
        $data['lang_outlets'] = $this->lang->line('outlets');
        $data['lang_users'] = $this->lang->line('users');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_system_setting'] = $this->lang->line('system_setting');
        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_logout'] = $this->lang->line('logout');
        $data['lang_point_of_sales'] = $this->lang->line('point_of_sales');
        $data['lang_amount'] = $this->lang->line('amount');
        $data['lang_monthly_sales_outlet'] = $this->lang->line('monthly_sales_outlet');
        $data['lang_no_match_found'] = $this->lang->line('no_match_found');
        $data['lang_create_return_order'] = $this->lang->line('create_return_order');

        $data['lang_action'] = $this->lang->line('action');
        $data['lang_edit'] = $this->lang->line('edit');
        $data['lang_status'] = $this->lang->line('status');
        $data['lang_add'] = $this->lang->line('add');
        $data['lang_back'] = $this->lang->line('back');
        $data['lang_update'] = $this->lang->line('update');
        $data['lang_active'] = $this->lang->line('active');
        $data['lang_inactive'] = $this->lang->line('inactive');

        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_add_payment_method'] = $this->lang->line('add_payment_method');
        $data['lang_payment_method_name'] = $this->lang->line('payment_method_name');
        $data['lang_delete_payment_method'] = $this->lang->line('delete_payment_method');

        $this->load->view('payment_methods_list', $data);
    }

    // Add New Payment Method;
    public function addpaymentmethod()
    {
        if (!$this->Constant_model->require_perm('settings.payment_methods')) {
            return;
        }
        $data['lang_dashboard'] = $this->lang->line('dashboard');
        $data['lang_customers'] = $this->lang->line('customers');
        $data['lang_gift_card'] = $this->lang->line('gift_card');
        $data['lang_add_gift_card'] = $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] = $this->lang->line('list_gift_card');
        $data['lang_debit'] = $this->lang->line('debit');
        $data['lang_sales'] = $this->lang->line('sales');
        $data['lang_today_sales'] = $this->lang->line('today_sales');
        $data['lang_opened_bill'] = $this->lang->line('opened_bill');
        $data['lang_reports'] = $this->lang->line('reports');
        $data['lang_sales_report'] = $this->lang->line('sales_report');
        $data['lang_expenses'] = $this->lang->line('expenses');
        $data['lang_expenses_category'] = $this->lang->line('expenses_category');
        $data['lang_pnl'] = $this->lang->line('pnl');
        $data['lang_pnl_report'] = $this->lang->line('pnl_report');
        $data['lang_pos'] = $this->lang->line('pos');
        $data['lang_return_order'] = $this->lang->line('return_order');
        $data['lang_return_order_report'] = $this->lang->line('return_order_report');
        $data['lang_inventory'] = $this->lang->line('inventory');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_list_products'] = $this->lang->line('list_products');
        $data['lang_print_product_label'] = $this->lang->line('print_product_label');
        $data['lang_product_category'] = $this->lang->line('product_category');
        $data['lang_purchase_order'] = $this->lang->line('purchase_order');
        $data['lang_setting'] = $this->lang->line('setting');
        $data['lang_outlets'] = $this->lang->line('outlets');
        $data['lang_users'] = $this->lang->line('users');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_system_setting'] = $this->lang->line('system_setting');
        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_logout'] = $this->lang->line('logout');
        $data['lang_point_of_sales'] = $this->lang->line('point_of_sales');
        $data['lang_amount'] = $this->lang->line('amount');
        $data['lang_monthly_sales_outlet'] = $this->lang->line('monthly_sales_outlet');
        $data['lang_no_match_found'] = $this->lang->line('no_match_found');
        $data['lang_create_return_order'] = $this->lang->line('create_return_order');

        $data['lang_action'] = $this->lang->line('action');
        $data['lang_edit'] = $this->lang->line('edit');
        $data['lang_status'] = $this->lang->line('status');
        $data['lang_add'] = $this->lang->line('add');
        $data['lang_back'] = $this->lang->line('back');
        $data['lang_update'] = $this->lang->line('update');
        $data['lang_active'] = $this->lang->line('active');
        $data['lang_inactive'] = $this->lang->line('inactive');

        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_add_payment_method'] = $this->lang->line('add_payment_method');
        $data['lang_payment_method_name'] = $this->lang->line('payment_method_name');
        $data['lang_delete_payment_method'] = $this->lang->line('delete_payment_method');

        $this->load->view('payment_method_add', $data);
    }

    // Edit Payment Method;
    public function editpaymentmethod()
    {
        if (!$this->Constant_model->require_perm('settings.payment_methods')) {
            return;
        }
        $id = $this->input->get('id');

        $data['id'] = $id;

        $data['lang_dashboard'] = $this->lang->line('dashboard');
        $data['lang_customers'] = $this->lang->line('customers');
        $data['lang_gift_card'] = $this->lang->line('gift_card');
        $data['lang_add_gift_card'] = $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] = $this->lang->line('list_gift_card');
        $data['lang_debit'] = $this->lang->line('debit');
        $data['lang_sales'] = $this->lang->line('sales');
        $data['lang_today_sales'] = $this->lang->line('today_sales');
        $data['lang_opened_bill'] = $this->lang->line('opened_bill');
        $data['lang_reports'] = $this->lang->line('reports');
        $data['lang_sales_report'] = $this->lang->line('sales_report');
        $data['lang_expenses'] = $this->lang->line('expenses');
        $data['lang_expenses_category'] = $this->lang->line('expenses_category');
        $data['lang_pnl'] = $this->lang->line('pnl');
        $data['lang_pnl_report'] = $this->lang->line('pnl_report');
        $data['lang_pos'] = $this->lang->line('pos');
        $data['lang_return_order'] = $this->lang->line('return_order');
        $data['lang_return_order_report'] = $this->lang->line('return_order_report');
        $data['lang_inventory'] = $this->lang->line('inventory');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_list_products'] = $this->lang->line('list_products');
        $data['lang_print_product_label'] = $this->lang->line('print_product_label');
        $data['lang_product_category'] = $this->lang->line('product_category');
        $data['lang_purchase_order'] = $this->lang->line('purchase_order');
        $data['lang_setting'] = $this->lang->line('setting');
        $data['lang_outlets'] = $this->lang->line('outlets');
        $data['lang_users'] = $this->lang->line('users');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_system_setting'] = $this->lang->line('system_setting');
        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_logout'] = $this->lang->line('logout');
        $data['lang_point_of_sales'] = $this->lang->line('point_of_sales');
        $data['lang_amount'] = $this->lang->line('amount');
        $data['lang_monthly_sales_outlet'] = $this->lang->line('monthly_sales_outlet');
        $data['lang_no_match_found'] = $this->lang->line('no_match_found');
        $data['lang_create_return_order'] = $this->lang->line('create_return_order');

        $data['lang_action'] = $this->lang->line('action');
        $data['lang_edit'] = $this->lang->line('edit');
        $data['lang_status'] = $this->lang->line('status');
        $data['lang_add'] = $this->lang->line('add');
        $data['lang_back'] = $this->lang->line('back');
        $data['lang_update'] = $this->lang->line('update');
        $data['lang_active'] = $this->lang->line('active');
        $data['lang_inactive'] = $this->lang->line('inactive');

        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_add_payment_method'] = $this->lang->line('add_payment_method');
        $data['lang_payment_method_name'] = $this->lang->line('payment_method_name');
        $data['lang_delete_payment_method'] = $this->lang->line('delete_payment_method');
        $data['lang_edit_payment_method'] = $this->lang->line('edit_payment_method');

        $this->load->view('payment_method_edit', $data);
    }

    // View Suppliers;
    public function suppliers()
    {
        if (!$this->Constant_model->require_perm('settings.suppliers')) {
            return;
        }
        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $pagination_limit = $paginationData[0]->pagination;

        // Optional search box (?q=...). Additive only — the term is escaped by
        // the Query Builder inside Setting_model, never concatenated here.
        $search = trim((string) $this->input->get('q'));

        $config = array();
        $config['base_url'] = base_url().'setting/suppliers/';

        $config['display_pages'] = true;
        $config['first_link'] = 'First';
        // Keep ?q= on the page links so paging stays inside the search results.
        $config['reuse_query_string'] = true;

        $supplier_count = $this->Setting_model->record_suppliers_count($search);
        $config['total_rows'] = $supplier_count;
        $config['per_page'] = $pagination_limit;
        $config['uri_segment'] = 3;

        $config['full_tag_open'] = "<ul class='pagination pagination-right margin-none'>";
        $config['full_tag_close'] = '</ul>';
        $config['num_tag_open'] = '<li>';
        $config['num_tag_close'] = '</li>';
        $config['cur_tag_open'] = "<li class='disabled'><li class='active'><a href='#'>";
        $config['cur_tag_close'] = "<span class='sr-only'></span></a></li>";
        $config['next_tag_open'] = '<li>';
        $config['next_tagl_close'] = '</li>';
        $config['prev_tag_open'] = '<li>';
        $config['prev_tagl_close'] = '</li>';
        $config['first_tag_open'] = '<li>';
        $config['first_tagl_close'] = '</li>';
        $config['last_tag_open'] = '<li>';
        $config['last_tagl_close'] = '</li>';

        $this->pagination->initialize($config);

        $page = ($this->uri->segment(3)) ? $this->uri->segment(3) : 0;

        $data['results'] = $this->Setting_model->fetch_suppliers_data($config['per_page'], $page, $search);

        $data['links'] = $this->pagination->create_links();

        if ($page == 0) {
            $have_count = $supplier_count;

            $start_point 		= 0;
            if($have_count > 0) {
	            $start_point 	= "1";
            }

            $sh_text = "Showing $start_point to ".count($data['results']).' of '.$supplier_count.' entries';
        } else {
            $start_sh = $page + 1;
            $end_sh = $page + count($data['results']);
            $sh_text = "Showing $start_sh to $end_sh of ".$supplier_count.' entries';
        }

        $data['displayshowingentries'] = $sh_text;
        $data['search'] = $search;
        $data['dateformat'] = $paginationData[0]->datetime_format;

        $data['lang_dashboard'] = $this->lang->line('dashboard');
        $data['lang_customers'] = $this->lang->line('customers');
        $data['lang_gift_card'] = $this->lang->line('gift_card');
        $data['lang_add_gift_card'] = $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] = $this->lang->line('list_gift_card');
        $data['lang_debit'] = $this->lang->line('debit');
        $data['lang_sales'] = $this->lang->line('sales');
        $data['lang_today_sales'] = $this->lang->line('today_sales');
        $data['lang_opened_bill'] = $this->lang->line('opened_bill');
        $data['lang_reports'] = $this->lang->line('reports');
        $data['lang_sales_report'] = $this->lang->line('sales_report');
        $data['lang_expenses'] = $this->lang->line('expenses');
        $data['lang_expenses_category'] = $this->lang->line('expenses_category');
        $data['lang_pnl'] = $this->lang->line('pnl');
        $data['lang_pnl_report'] = $this->lang->line('pnl_report');
        $data['lang_pos'] = $this->lang->line('pos');
        $data['lang_return_order'] = $this->lang->line('return_order');
        $data['lang_return_order_report'] = $this->lang->line('return_order_report');
        $data['lang_inventory'] = $this->lang->line('inventory');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_list_products'] = $this->lang->line('list_products');
        $data['lang_print_product_label'] = $this->lang->line('print_product_label');
        $data['lang_product_category'] = $this->lang->line('product_category');
        $data['lang_purchase_order'] = $this->lang->line('purchase_order');
        $data['lang_setting'] = $this->lang->line('setting');
        $data['lang_outlets'] = $this->lang->line('outlets');
        $data['lang_users'] = $this->lang->line('users');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_system_setting'] = $this->lang->line('system_setting');
        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_logout'] = $this->lang->line('logout');
        $data['lang_point_of_sales'] = $this->lang->line('point_of_sales');
        $data['lang_amount'] = $this->lang->line('amount');
        $data['lang_monthly_sales_outlet'] = $this->lang->line('monthly_sales_outlet');
        $data['lang_no_match_found'] = $this->lang->line('no_match_found');
        $data['lang_create_return_order'] = $this->lang->line('create_return_order');

        $data['lang_action'] = $this->lang->line('action');
        $data['lang_edit'] = $this->lang->line('edit');
        $data['lang_status'] = $this->lang->line('status');
        $data['lang_add'] = $this->lang->line('add');
        $data['lang_back'] = $this->lang->line('back');
        $data['lang_update'] = $this->lang->line('update');
        $data['lang_active'] = $this->lang->line('active');
        $data['lang_inactive'] = $this->lang->line('inactive');
        $data['lang_name'] = $this->lang->line('name');

        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_telephone'] = $this->lang->line('telephone');
        $data['lang_fax'] = $this->lang->line('fax');
        $data['lang_add_supplier'] = $this->lang->line('add_supplier');
        $data['lang_delete_supplier'] = $this->lang->line('delete_supplier');
        $data['lang_supplier_tax'] = $this->lang->line('supplier_tax');
        $data['lang_name'] = $this->lang->line('name');
        $data['lang_email'] = $this->lang->line('email');

        // Supplier payables (db_upgrade_035). A shop that has not run the migration
        // yet simply gets empty maps here and every figure reads "0.00".
        $settingRow = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $data['supplier_balances'] = $this->Constant_model->supplier_balances();
        $data['overview']          = $this->Constant_model->supplier_overview();
        $data['currency']          = $this->Constant_model->currency_symbol(isset($settingRow->currency) ? $settingRow->currency : '');

        $data['lang_payable']             = $this->lang->line('payable');
        $data['lang_payable_total']       = $this->lang->line('payable_total');
        $data['lang_payable_settled']     = $this->lang->line('payable_settled');
        $data['lang_payable_this_page']   = $this->lang->line('payable_this_page');
        $data['lang_paid_ahead']          = $this->lang->line('paid_ahead');
        $data['lang_pay_supplier']        = $this->lang->line('pay_supplier');
        $data['lang_supplier']            = $this->lang->line('supplier');
        $data['lang_we_owe']              = $this->lang->line('we_owe');
        $data['lang_settled']             = $this->lang->line('settled');
        $data['lang_supplier_no_account'] = $this->lang->line('supplier_no_account');
        $data['lang_supplier_highest_balance'] = $this->lang->line('supplier_highest_balance');
        $data['lang_supplier_highest_none']    = $this->lang->line('supplier_highest_none');
        $data['lang_supplier_last_payment']    = $this->lang->line('supplier_last_payment');
        $data['lang_supplier_last_payment_none'] = $this->lang->line('supplier_last_payment_none');
        $data['lang_suppliers_page_hint'] = $this->lang->line('suppliers_page_hint');
        $data['lang_suppliers_search_placeholder'] = $this->lang->line('suppliers_search_placeholder');
        $data['lang_search']              = $this->lang->line('search');
        $data['lang_reset']               = $this->lang->line('reset');
        $data['lang_delete']              = $this->lang->line('delete');
        $data['lang_ledger']              = $this->lang->line('ledger');
        $data['lang_outstanding_balance'] = $this->lang->line('outstanding_balance');

        $this->load->view('suppliers_list', $data);
    }

    // -------------------------------------------------------------------------
    // SUPPLIER LEDGER (payables)
    // -------------------------------------------------------------------------
    // A purchase order says WHAT arrived; the supplier ledger says WHAT IS STILL
    // OWED for it. Receiving a PO posts the debit (see
    // Purchase_order::ReceiveItemsPO), these three methods settle it — fully or in
    // part — and print the receipt. Direction of a ledger row:
    //     debit  = goods in, unpaid      -> we owe more
    //     credit = money out             -> we owe less
    // -------------------------------------------------------------------------

    // One supplier's statement + the settle form.
    public function supplier_ledger($id = 0)
    {
        if (!$this->Constant_model->require_perm('settings.suppliers')) {
            return;
        }

        // The list links use ?id=, which CI3 does not map to the method argument
        // when enable_query_strings is false — read both ways.
        $supplier_id = (int) $this->input->get('id');
        if ($supplier_id <= 0) {
            $supplier_id = (int) $id;
        }

        $supplier = $this->db->get_where('suppliers', array('id' => $supplier_id))->row();
        if (!$supplier) {
            $this->session->set_flashdata('alert_msg', array('failure', $this->lang->line('suppliers'), $this->lang->line('no_match_found')));
            redirect(base_url() . 'setting/suppliers');
            return;
        }

        $settingData = $this->db->get_where('site_setting', array('id' => '1'))->row();

        $data['supplier']        = $supplier;
        $data['entries']         = $this->Constant_model->supplier_ledger_entries($supplier_id);
        $data['balance']         = $this->Constant_model->supplier_balance($supplier_id);
        $data['payment_methods'] = $this->Constant_model->getDataOneColumn('payment_method', 'status', '1');
        $data['currency']        = $this->Constant_model->currency_symbol(isset($settingData->currency) ? $settingData->currency : '');
        $data['dateformat']      = isset($settingData->datetime_format) ? $settingData->datetime_format : 'Y-m-d';
        $data['ledger_ready']    = $this->Constant_model->supplier_ledger_ready();
        $data['today']           = date('Y-m-d');

        // Only the labels this view needs: the shared header partial loads its own.
        $data['lang_supplier_ledger']     = $this->lang->line('supplier_ledger');
        $data['lang_pay_supplier']        = $this->lang->line('pay_supplier');
        $data['lang_outstanding_balance'] = $this->lang->line('outstanding_balance');
        $data['lang_payment_method']      = $this->lang->line('payment_method');
        $data['lang_amount']              = $this->lang->line('amount');
        $data['lang_note']                = $this->lang->line('note');
        $data['lang_date']                = $this->lang->line('date');
        $data['lang_debit']               = $this->lang->line('debit');
        $data['lang_credit']              = $this->lang->line('credit');
        $data['lang_balance']             = $this->lang->line('balance');
        $data['lang_reference']           = $this->lang->line('reference');
        $data['lang_pay_full_balance']    = $this->lang->line('pay_full_balance');
        $data['lang_payment_date']        = $this->lang->line('payment_date');
        $data['lang_payment_date_help']   = $this->lang->line('payment_date_help');
        $data['lang_ledger_help']         = $this->lang->line('ledger_help');
        $data['lang_payable']             = $this->lang->line('payable');
        $data['lang_suppliers']           = $this->lang->line('suppliers');
        $data['lang_no_match_found']      = $this->lang->line('no_match_found');
        $data['lang_back']                = $this->lang->line('back');
        $data['lang_print']               = $this->lang->line('print_small_receipt');

        $this->load->view('supplier_ledger', $data);
    }

    // Record a supplier payment, partial or full. AJAX + JSON (rules §3.3).
    public function submit_supplier_payment()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
            return;
        }

        if (!$this->Constant_model->can('settings.suppliers')) {
            api_response(false, $this->lang->line('not_allowed'));
            return;
        }

        if (!$this->Constant_model->supplier_ledger_ready()) {
            api_response(false, $this->lang->line('supplier_ledger_not_ready'));
            return;
        }

        $supplier_id       = (int) api_input('supplier_id');
        $amount            = api_input('amount');
        $payment_method_id = api_input('payment_method_id');
        $note              = api_input('note');
        // Today unless the operator says the money moved on another day.
        $payment_date      = $this->Constant_model->payment_date_or_today(api_input('payment_date'));

        if ($supplier_id <= 0) {
            api_response(false, $this->lang->line('select_supplier'));
            return;
        }
        if (!is_numeric($amount) || (float) $amount <= 0) {
            api_response(false, $this->lang->line('enter_valid_amount'));
            return;
        }

        $amount = round((float) $amount, 2);

        if ($payment_date === '') {
            api_response(false, $this->lang->line('enter_valid_payment_date'));
            return;
        }

        $supplier = $this->db->get_where('suppliers', array('id' => $supplier_id))->row();
        if (!$supplier) {
            api_response(false, $this->lang->line('no_match_found'));
            return;
        }

        $pay_name = '';
        if (!empty($payment_method_id)) {
            $pm = $this->db->get_where('payment_method', array('id' => $payment_method_id))->row();
            if ($pm) {
                $pay_name = $pm->name;
            }
        }

        $us_id = $this->session->userdata('user_id');
        $tm    = date('Y-m-d H:i:s', time());

        // A payment is a CREDIT: it reduces what we owe. post_supplier_ledger_entry()
        // freezes the balance this row produced, so the receipt can be reprinted
        // years later and still show that day's figure.
        //
        // created_datetime = when this row was written (audit, always now);
        // payment_date     = when the money actually moved (the operator may be
        //                    recording yesterday's payment today).
        $ledger_id = $this->Constant_model->post_supplier_ledger_entry(array(
            'supplier_id'         => $supplier_id,
            'entry_type'          => 'credit',
            'amount'              => $amount,
            'payment_method_id'   => ($payment_method_id === '' || $payment_method_id === null) ? null : (int) $payment_method_id,
            'payment_method_name' => $pay_name,
            'reference_id'        => null,
            'note'                => $note,
            'payment_date'        => $payment_date,
            'created_user_id'     => $us_id,
            'created_datetime'    => $tm,
        ));

        if (!$ledger_id) {
            api_response(false, $this->lang->line('supplier_payment_failed'));
            return;
        }

        // A receipt number the shop can quote back to the supplier.
        $reference = 'SPY' . str_pad($ledger_id, 6, '0', STR_PAD_LEFT);
        $this->db->where('id', $ledger_id);
        $this->db->update('supplier_ledger', array('reference_id' => $reference));

        api_response(true, $this->lang->line('supplier_payment_saved'), array(
            'receipt' => $this->Constant_model->supplier_payment_receipt($ledger_id),
        ));
    }

    // Printable supplier payment receipt (same slip family as the other receipts).
    public function print_supplier_receipt($id = 0)
    {
        if (!$this->Constant_model->require_perm('settings.suppliers')) {
            return;
        }

        $ledger_id = (int) $this->input->get('id');
        if ($ledger_id <= 0) {
            $ledger_id = (int) $id;
        }

        $entry = $this->db->get_where('supplier_ledger', array('id' => $ledger_id))->row();
        if (!$entry) {
            $this->session->set_flashdata('alert_msg', array('failure', $this->lang->line('supplier_ledger'), $this->lang->line('no_match_found')));
            redirect(base_url() . 'setting/suppliers');
            return;
        }

        $settingData = $this->db->get_where('site_setting', array('id' => '1'))->row();

        $paid_by = '';
        if (!empty($entry->created_user_id)) {
            $u = $this->db->get_where('users', array('id' => $entry->created_user_id))->row();
            if ($u) {
                $paid_by = $u->fullname;
            }
        }

        $supplier = $this->db->get_where('suppliers', array('id' => $entry->supplier_id))->row();

        $data['entry']         = $entry;
        $data['supplier']      = $supplier;
        $data['paid_by']       = $paid_by;
        $data['site_name']     = isset($settingData->site_name) ? $settingData->site_name : '';
        $data['site_logo']     = !empty($settingData->site_logo) ? $settingData->site_logo : 'logo.jpg';
        $data['currency']      = $this->Constant_model->currency_symbol(isset($settingData->currency) ? $settingData->currency : '');
        $data['dateformat']    = isset($settingData->datetime_format) ? $settingData->datetime_format : 'Y-m-d';

        $data['lang_pay_supplier']        = $this->lang->line('pay_supplier');
        $data['lang_supplier_ledger']     = $this->lang->line('supplier_ledger');
        $data['lang_amount']              = $this->lang->line('amount');
        $data['lang_payment_method']      = $this->lang->line('payment_method');
        $data['lang_note']                = $this->lang->line('note');
        $data['lang_date']                = $this->lang->line('date');
        $data['lang_reference']           = $this->lang->line('reference');
        $data['lang_outstanding_balance'] = $this->lang->line('outstanding_balance');
        $data['lang_suppliers']           = $this->lang->line('suppliers');
        $data['lang_back']                = $this->lang->line('back');
        $data['lang_print']               = $this->lang->line('print_small_receipt');
        $data['lang_share']               = $this->lang->line('share');

        $this->load->view('print_supplier_receipt', $data);
    }

    // Add Supplier;
    public function addsupplier()
    {
        if (!$this->Constant_model->require_perm('settings.suppliers')) {
            return;
        }
        $data['lang_dashboard'] = $this->lang->line('dashboard');
        $data['lang_customers'] = $this->lang->line('customers');
        $data['lang_gift_card'] = $this->lang->line('gift_card');
        $data['lang_add_gift_card'] = $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] = $this->lang->line('list_gift_card');
        $data['lang_debit'] = $this->lang->line('debit');
        $data['lang_sales'] = $this->lang->line('sales');
        $data['lang_today_sales'] = $this->lang->line('today_sales');
        $data['lang_opened_bill'] = $this->lang->line('opened_bill');
        $data['lang_reports'] = $this->lang->line('reports');
        $data['lang_sales_report'] = $this->lang->line('sales_report');
        $data['lang_expenses'] = $this->lang->line('expenses');
        $data['lang_expenses_category'] = $this->lang->line('expenses_category');
        $data['lang_pnl'] = $this->lang->line('pnl');
        $data['lang_pnl_report'] = $this->lang->line('pnl_report');
        $data['lang_pos'] = $this->lang->line('pos');
        $data['lang_return_order'] = $this->lang->line('return_order');
        $data['lang_return_order_report'] = $this->lang->line('return_order_report');
        $data['lang_inventory'] = $this->lang->line('inventory');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_list_products'] = $this->lang->line('list_products');
        $data['lang_print_product_label'] = $this->lang->line('print_product_label');
        $data['lang_product_category'] = $this->lang->line('product_category');
        $data['lang_purchase_order'] = $this->lang->line('purchase_order');
        $data['lang_setting'] = $this->lang->line('setting');
        $data['lang_outlets'] = $this->lang->line('outlets');
        $data['lang_users'] = $this->lang->line('users');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_system_setting'] = $this->lang->line('system_setting');
        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_logout'] = $this->lang->line('logout');
        $data['lang_point_of_sales'] = $this->lang->line('point_of_sales');
        $data['lang_amount'] = $this->lang->line('amount');
        $data['lang_monthly_sales_outlet'] = $this->lang->line('monthly_sales_outlet');
        $data['lang_no_match_found'] = $this->lang->line('no_match_found');
        $data['lang_create_return_order'] = $this->lang->line('create_return_order');

        $data['lang_action'] = $this->lang->line('action');
        $data['lang_edit'] = $this->lang->line('edit');
        $data['lang_status'] = $this->lang->line('status');
        $data['lang_add'] = $this->lang->line('add');
        $data['lang_back'] = $this->lang->line('back');
        $data['lang_update'] = $this->lang->line('update');
        $data['lang_active'] = $this->lang->line('active');
        $data['lang_inactive'] = $this->lang->line('inactive');
        $data['lang_name'] = $this->lang->line('name');

        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_telephone'] = $this->lang->line('telephone');
        $data['lang_fax'] = $this->lang->line('fax');
        $data['lang_add_supplier'] = $this->lang->line('add_supplier');
        $data['lang_delete_supplier'] = $this->lang->line('delete_supplier');
        $data['lang_supplier_tax'] = $this->lang->line('supplier_tax');
        $data['lang_name'] = $this->lang->line('name');
        $data['lang_email'] = $this->lang->line('email');
        $data['lang_supplier_name'] = $this->lang->line('supplier_name');
        $data['lang_supplier_address'] = $this->lang->line('supplier_address');

        $this->load->view('supplier_add', $data);
    }

    // Edit Supplier;
    public function editsupplier()
    {
        if (!$this->Constant_model->require_perm('settings.suppliers')) {
            return;
        }
        $id = $this->input->get('id');

        $data['id'] = $id;

        $data['lang_dashboard'] = $this->lang->line('dashboard');
        $data['lang_customers'] = $this->lang->line('customers');
        $data['lang_gift_card'] = $this->lang->line('gift_card');
        $data['lang_add_gift_card'] = $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] = $this->lang->line('list_gift_card');
        $data['lang_debit'] = $this->lang->line('debit');
        $data['lang_sales'] = $this->lang->line('sales');
        $data['lang_today_sales'] = $this->lang->line('today_sales');
        $data['lang_opened_bill'] = $this->lang->line('opened_bill');
        $data['lang_reports'] = $this->lang->line('reports');
        $data['lang_sales_report'] = $this->lang->line('sales_report');
        $data['lang_expenses'] = $this->lang->line('expenses');
        $data['lang_expenses_category'] = $this->lang->line('expenses_category');
        $data['lang_pnl'] = $this->lang->line('pnl');
        $data['lang_pnl_report'] = $this->lang->line('pnl_report');
        $data['lang_pos'] = $this->lang->line('pos');
        $data['lang_return_order'] = $this->lang->line('return_order');
        $data['lang_return_order_report'] = $this->lang->line('return_order_report');
        $data['lang_inventory'] = $this->lang->line('inventory');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_list_products'] = $this->lang->line('list_products');
        $data['lang_print_product_label'] = $this->lang->line('print_product_label');
        $data['lang_product_category'] = $this->lang->line('product_category');
        $data['lang_purchase_order'] = $this->lang->line('purchase_order');
        $data['lang_setting'] = $this->lang->line('setting');
        $data['lang_outlets'] = $this->lang->line('outlets');
        $data['lang_users'] = $this->lang->line('users');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_system_setting'] = $this->lang->line('system_setting');
        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_logout'] = $this->lang->line('logout');
        $data['lang_point_of_sales'] = $this->lang->line('point_of_sales');
        $data['lang_amount'] = $this->lang->line('amount');
        $data['lang_monthly_sales_outlet'] = $this->lang->line('monthly_sales_outlet');
        $data['lang_no_match_found'] = $this->lang->line('no_match_found');
        $data['lang_create_return_order'] = $this->lang->line('create_return_order');

        $data['lang_action'] = $this->lang->line('action');
        $data['lang_edit'] = $this->lang->line('edit');
        $data['lang_status'] = $this->lang->line('status');
        $data['lang_add'] = $this->lang->line('add');
        $data['lang_back'] = $this->lang->line('back');
        $data['lang_update'] = $this->lang->line('update');
        $data['lang_active'] = $this->lang->line('active');
        $data['lang_inactive'] = $this->lang->line('inactive');
        $data['lang_name'] = $this->lang->line('name');

        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_telephone'] = $this->lang->line('telephone');
        $data['lang_fax'] = $this->lang->line('fax');
        $data['lang_add_supplier'] = $this->lang->line('add_supplier');
        $data['lang_delete_supplier'] = $this->lang->line('delete_supplier');
        $data['lang_supplier_tax'] = $this->lang->line('supplier_tax');
        $data['lang_name'] = $this->lang->line('name');
        $data['lang_email'] = $this->lang->line('email');
        $data['lang_supplier_name'] = $this->lang->line('supplier_name');
        $data['lang_supplier_address'] = $this->lang->line('supplier_address');
        $data['lang_edit_supplier'] = $this->lang->line('edit_supplier');

        $this->load->view('supplier_edit', $data);
    }

    // ****************************** View Page -- END ****************************** //

    // ****************************** Action To Database -- START ****************************** //

    // Delete Supplier;
    public function deleteSupplier()
    {
        if (!$this->Constant_model->require_perm('settings.suppliers')) {
            return;
        }
        $this->load->helper('api');
        $is_ajax = api_requested();

        $supplier_id = $this->input->post('supplier_id');
        $supplier_name = $this->input->post('supplier_name');

        if ($this->Constant_model->deleteData('suppliers', $supplier_id)) {
            if ($is_ajax) { api_response(true, "Successfully Deleted Supplier : $supplier_name.", null, base_url().'setting/suppliers'); return; }
            $this->session->set_flashdata('alert_msg', array('success', 'Delete Supplier', "Successfully Deleted Supplier : $supplier_name."));
            redirect(base_url().'setting/suppliers');
        }

        if ($is_ajax) { api_response(false, 'Failed to delete supplier.'); return; }
        redirect(base_url().'setting/suppliers');
    }

    // Delete Outlet;
    public function deleteOutlet()
    {
        if (!$this->Constant_model->require_perm('settings.outlets')) {
            return;
        }
        $this->load->helper('api');
        $is_ajax = api_requested();

        $outlet_id = $this->input->post('outlet_id');
        $outlet_name = $this->input->post('outlet_name');

        if ($this->Constant_model->deleteData('outlets', $outlet_id)) {
            if ($is_ajax) { api_response(true, "Successfully Deleted Outlet : $outlet_name.", null, base_url().'setting/outlets'); return; }
            $this->session->set_flashdata('alert_msg', array('success', 'Delete Outlet', "Successfully Deleted Outlet : $outlet_name."));
            redirect(base_url().'setting/outlets');
        }

        if ($is_ajax) { api_response(false, 'Failed to delete outlet.'); return; }
        redirect(base_url().'setting/outlets');
    }

    // Delete User;
    public function deleteUser()
    {
        if (!$this->Constant_model->require_perm('settings.users')) {
            return;
        }
        $this->load->helper('api');
        $is_ajax = api_requested();

        $us_id = api_input('us_id');
        $us_name = api_input('us_name');

        if ($this->Constant_model->deleteData('users', $us_id)) {
            if ($is_ajax) {
                api_response(true, "Successfully Deleted User : $us_name.", null, base_url().'setting/users');
                return;
            }
            $this->session->set_flashdata('alert_msg', array('success', 'Delete User', "Successfully Deleted User : $us_name."));
            redirect(base_url().'setting/users');
        }

        if ($is_ajax) {
            api_response(false, 'Failed to delete user.');
            return;
        }
        redirect(base_url().'setting/users');
    }

    // Delete Payment Method;
    public function deletePaymentMethod()
    {
        if (!$this->Constant_model->require_perm('settings.payment_methods')) {
            return;
        }
        $this->load->helper('api');
        $is_ajax = api_requested();

        $pay_id = api_input('pay_id');
        $pay_name = api_input('pay_name');

        if ($this->Constant_model->deleteData('payment_method', $pay_id)) {
            if ($is_ajax) { api_response(true, "Successfully Deleted Payment Method : $pay_name.", null, base_url().'setting/payment_methods'); return; }
            $this->session->set_flashdata('alert_msg', array('success', 'Delete Payment Method', "Successfully Deleted Payment Method : $pay_name."));
            redirect(base_url().'setting/payment_methods');
        }

        if ($is_ajax) { api_response(false, 'Failed to delete payment method.'); return; }
        redirect(base_url().'setting/payment_methods');
    }

    // Update Supplier;
    public function updateSupplier()
    {
        if (!$this->Constant_model->require_perm('settings.suppliers')) {
            return;
        }
        $this->load->helper('api');
        $is_ajax = api_requested();

        $id = $this->input->post('id');
        $name = strip_tags($this->input->post('name'));
        $email = strip_tags($this->input->post('email'));
        $tel = strip_tags($this->input->post('tel'));
        $fax = strip_tags($this->input->post('fax'));
        $address = strip_tags($this->input->post('address'));
        $status = strip_tags($this->input->post('status'));

        // `suppliers.tax` is a DOUBLE column: a blank box was posted as '' and
        // MySQL refused the whole save (error 1366, "Incorrect double value").
        $tax = trim((string) strip_tags($this->input->post('tax')));
        $tax = ($tax === '' || !is_numeric($tax)) ? '0' : $tax;

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        if (empty($name)) {
            if ($is_ajax) { api_response(false, 'Please enter Supplier Name!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Update Supplier', 'Please enter Supplier Name!'));
            redirect(base_url().'setting/editsupplier?id='.$id);
        } elseif (empty($tel)) {
            if ($is_ajax) { api_response(false, 'Please enter Supplier Telephone Number!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Update Supplier', 'Please enter Supplier Telephone Number!'));
            redirect(base_url().'setting/editsupplier?id='.$id);
        } elseif (empty($address)) {
            if ($is_ajax) { api_response(false, 'Please enter Supplier Address!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Update Supplier', 'Please enter Supplier Address!'));
            redirect(base_url().'setting/editsupplier?id='.$id);
        } else {
            $upd_data = array(
                'name' => $name,
                'tax' => $tax,
                'email' => $email,
                'address' => $address,
                'tel' => $tel,
                'fax' => $fax,
                'status' => $status,
                'updated_user_id' => $us_id,
                'updated_datetime' => $tm,
            );
            if ($this->Constant_model->updateData('suppliers', $upd_data, $id)) {
                if ($is_ajax) { api_response(true, "Successfully Updated Supplier : $name", null, base_url().'setting/suppliers'); return; }
                $this->session->set_flashdata('alert_msg', array('success', 'Update Supplier', "Successfully Updated Supplier : $name"));
                redirect(base_url().'setting/editsupplier?id='.$id);
            }
        }

        if ($is_ajax) { api_response(false, 'Failed to update supplier.'); return; }
        redirect(base_url().'setting/suppliers');
    }

    // Insert New Supplier;
    public function insertSupplier()
    {
        if (!$this->Constant_model->require_perm('settings.suppliers')) {
            return;
        }
        $this->load->helper('api');
        $is_ajax = api_requested();

        $name = strip_tags($this->input->post('name'));
        $email = strip_tags($this->input->post('email'));
        $tel = strip_tags($this->input->post('tel'));
        $fax = strip_tags($this->input->post('fax'));
        $address = strip_tags($this->input->post('address'));
        // `suppliers.tax` is a DOUBLE column: a blank box was posted as '' and
        // MySQL refused the whole save (error 1366, "Incorrect double value").
        $tax = trim((string) strip_tags($this->input->post('tax')));
        $tax = ($tax === '' || !is_numeric($tax)) ? '0' : $tax;

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        if (empty($name)) {
            if ($is_ajax) { api_response(false, 'Please enter Supplier Name!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add Supplier', 'Please enter Supplier Name!', "$name", "$email", "$tel", "$fax", "$address", "$tax"));
            redirect(base_url().'setting/addsupplier');
        } elseif (empty($tel)) {
            if ($is_ajax) { api_response(false, 'Please enter Supplier Telephone Number!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add Supplier', 'Please enter Supplier Telephone Number!', "$name", "$email", "$tel", "$fax", "$address", "$tax"));
            redirect(base_url().'setting/addsupplier');
        } elseif (empty($address)) {
            if ($is_ajax) { api_response(false, 'Please enter Supplier Address!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add Supplier', 'Please enter Supplier Address!', "$name", "$email", "$tel", "$fax", "$address", "$tax"));
            redirect(base_url().'setting/addsupplier');
        } else {
            $ins_data = array(
                    'name' => $name,
                    'tax' => $tax,
                    'email' => $email,
                    'address' => $address,
                    'tel' => $tel,
                    'fax' => $fax,
                    'created_user_id' => $us_id,
                    'created_datetime' => $tm,
                    "updated_user_id"		=>	"0",
                    "updated_datetime"		=>	"0000-00-00 00:00:00",
                    'status' => '1',
            );
            if ($this->Constant_model->insertData('suppliers', $ins_data)) {
                if ($is_ajax) { api_response(true, "Successfully Added New Supplier : $name", null, base_url().'setting/suppliers'); return; }
                $this->session->set_flashdata('alert_msg', array('success', 'Add Supplier', "Successfully Added New Supplier : $name", '', '', '', '', '', ''));
                redirect(base_url().'setting/addsupplier');
            }
        }

        if ($is_ajax) { api_response(false, 'Failed to add supplier.'); return; }
        redirect(base_url().'setting/addsupplier');
    }

    // Update Payment Method;
    public function updatePaymentMethod()
    {
        if (!$this->Constant_model->require_perm('settings.payment_methods')) {
            return;
        }
        $this->load->helper('api');
        $is_ajax = api_requested();

        $id = api_input('id');
        $name = strip_tags(api_input('name'));
        $status = strip_tags(api_input('status'));

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        if (empty($name)) {
            if ($is_ajax) { api_response(false, 'Please enter Payment Method!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Update Payment Method', 'Please enter Payment Method!'));
            redirect(base_url().'setting/editpaymentmethod?id='.$id);
        }

        $upd_data = array(
                'name' => $name,
                'status' => $status,
                'updated_user_id' => $us_id,
                'updated_datetime' => $tm,
        );
        if ($this->Constant_model->updateData('payment_method', $upd_data, $id)) {
            if ($is_ajax) { api_response(true, 'Successfully Updated Payment Method.', null, base_url().'setting/payment_methods'); return; }
            $this->session->set_flashdata('alert_msg', array('success', 'Update Payment Method', 'Successfully Updated Payment Method.'));
            redirect(base_url().'setting/editpaymentmethod?id='.$id);
        }

        if ($is_ajax) { api_response(false, 'Failed to update payment method.'); return; }
        redirect(base_url().'setting/editpaymentmethod?id='.$id);
    }

    // Insert New Payment Method;
    public function insertPaymentMethod()
    {
        if (!$this->Constant_model->require_perm('settings.payment_methods')) {
            return;
        }
        $this->load->helper('api');
        $is_ajax = api_requested();

        $name = strip_tags(api_input('name'));
        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        if (empty($name)) {
            if ($is_ajax) { api_response(false, 'Please enter Payment Method Name!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add New Payment Method', 'Please enter Payment Method Name!'));
            redirect(base_url().'setting/addpaymentmethod');
        }

        $ins_data = array(
                'name' 				=> 	$name,
                'created_user_id' 	=> 	$us_id,
                'created_datetime' 	=> 	$tm,
                "updated_user_id"	=>	"0",
                "updated_datetime"	=>	"0000-00-00 00:00:00",
                'status' 			=> 	'1',
        );
        if ($this->Constant_model->insertData('payment_method', $ins_data)) {
            if ($is_ajax) { api_response(true, 'Successfully Added New Payment Method.', null, base_url().'setting/payment_methods'); return; }
            $this->session->set_flashdata('alert_msg', array('success', 'Add New Payment Method', 'Successfully Added New Payment Method.'));
            redirect(base_url().'setting/addpaymentmethod');
        }

        if ($is_ajax) { api_response(false, 'Failed to add payment method.'); return; }
        redirect(base_url().'setting/addpaymentmethod');
    }

    // Update Password;
    public function updatePassword()
    {
        $this->load->helper('api');
        $is_ajax = api_requested();

        $id = api_input('id');
        $pass = api_input('pass');
        $conpass = api_input('conpass');

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        if (empty($pass)) {
            if ($is_ajax) { api_response(false, 'Please enter your New Password!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Update Password', 'Please enter your New Password!'));
            redirect(base_url().'setting/changePassword?id='.$id);
        } elseif (empty($conpass)) {
            if ($is_ajax) { api_response(false, 'Please enter your Confirm Password!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Update Password', 'Please enter your Confirm Password!'));
            redirect(base_url().'setting/changePassword?id='.$id);
        } elseif ($pass != $conpass) {
            if ($is_ajax) { api_response(false, 'New Password & Confirm Password must be the same!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Update Password', 'New Password &amp; Confirm Password must be the same!'));
            redirect(base_url().'setting/changePassword?id='.$id);
        }

        $password = $this->encryptPassword($pass);

        $upd_data = array(
                'password' => $password,
                'updated_user_id' => $us_id,
                'updated_datetime' => $tm,
        );
        if ($this->Constant_model->updateData('users', $upd_data, $id)) {
            if ($is_ajax) { api_response(true, 'Successfully Updated your New Password.', null, base_url().'setting/users'); return; }
            $this->session->set_flashdata('alert_msg', array('success', 'Update Password', 'Successfully Updated your New Password.'));
            redirect(base_url().'setting/changePassword?id='.$id);
        }

        if ($is_ajax) { api_response(false, 'Failed to update password.'); return; }
        redirect(base_url().'setting/changePassword?id='.$id);
    }

    // Update User;
    public function updateUser()
    {
        if (!$this->Constant_model->require_perm('settings.users')) {
            return;
        }
        $this->load->helper('api');
        $is_ajax = api_requested();

        $id     = api_input('id');
        $fn     = api_input('fullname');
        $email  = api_input('email');
        $role   = api_input('role');
        $outlet = api_input('outlet');
        $status = api_input('status');

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        if ($role == '1') {
            $outlet = '0';
        }

        if (empty($fn)) {
            if ($is_ajax) { api_response(false, 'Please enter Full Name!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Update User', 'Please enter Full Name!'));
            redirect(base_url().'setting/edituser?id='.$id);
        } elseif (empty($email)) {
            if ($is_ajax) { api_response(false, 'Please enter Email Address!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Update User', 'Please enter Email Address!'));
            redirect(base_url().'setting/edituser?id='.$id);
        } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            if ($is_ajax) { api_response(false, 'Invalid Email Address!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Update User', 'Invalid Email Address!'));
            redirect(base_url().'setting/edituser?id='.$id);
        } elseif (empty($role)) {
            if ($is_ajax) { api_response(false, 'Please Choose User Role!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Update User', 'Please Choose User Role!'));
            redirect(base_url().'setting/edituser?id='.$id);
        } else {
            $ckEmailData = $this->Constant_model->twoColumnNotEqual('users', 'email', "$email", 'id', "$id");

            if (count($ckEmailData) == 0) {
                $upd_data = array(
                        'fullname' => $fn,
                        'email' => $email,
                        'role_id' => $role,
                        'outlet_id' => $outlet,
                        'updated_user_id' => $us_id,
                        'updated_datetime' => $tm,
                        'status' => $status,
                );
                if ($this->Constant_model->updateData('users', $upd_data, $id)) {
                    if ($is_ajax) {
                        api_response(true, 'Successfully Updated User Detail.', null, base_url().'setting/users');
                        return;
                    }
                    $this->session->set_flashdata('alert_msg', array('success', 'Update User', 'Successfully Updated User Detail.'));
                    redirect(base_url().'setting/edituser?id='.$id);
                }
            } else {
                if ($is_ajax) { api_response(false, 'Email Address, you updated already existing in the system!'); return; }
                $this->session->set_flashdata('alert_msg', array('failure', 'Update User', 'Email Address, you updated already existing in the system!'));
                redirect(base_url().'setting/edituser?id='.$id);
            }
        }
    }

    // Insert New User;
    public function insertUser()
    {
        if (!$this->Constant_model->require_perm('settings.users')) {
            return;
        }
        $this->load->helper('api');
        $is_ajax = api_requested();

        // Plan limit (stage S9): the plan's max_users is a real limit.
        $this->load->helper('plan');

        if (($plan_block = plan_limit_message('users')) !== null) {
            if ($is_ajax) { api_response(false, $plan_block); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Plan limit', $plan_block));
            redirect(base_url() . 'setting/users');
            return;
        }

        $fn      = api_input('fullname');
        $email   = api_input('email');
        $pass    = api_input('password');
        $conpass = api_input('conpassword');
        $role    = api_input('role');
        $outlet  = api_input('outlet');

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        if (empty($fn)) {
            if ($is_ajax) { api_response(false, 'Please enter Full Name!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add New User', 'Please enter Full Name!'));
            redirect(base_url().'setting/adduser');
        } elseif (empty($email)) {
            if ($is_ajax) { api_response(false, 'Please enter Email Address!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add New User', 'Please enter Email Address!'));
            redirect(base_url().'setting/adduser');
        } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            if ($is_ajax) { api_response(false, 'Invalid Email Address!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add New User', 'Invalid Email Address!'));
            redirect(base_url().'setting/adduser');
        } elseif (empty($pass)) {
            if ($is_ajax) { api_response(false, 'Please enter Password!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add New User', 'Please enter Password!'));
            redirect(base_url().'setting/adduser');
        } elseif (empty($conpass)) {
            if ($is_ajax) { api_response(false, 'Please enter Confirm Password!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add New User', 'Please enter Confirm Password!'));
            redirect(base_url().'setting/adduser');
        } elseif ($pass != $conpass) {
            if ($is_ajax) { api_response(false, 'Password & Confirm Password must be the same!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add New User', 'Password &amp; Confirm Password must be the same!'));
            redirect(base_url().'setting/adduser');
        } elseif (empty($role)) {
            if ($is_ajax) { api_response(false, 'Please Choose User Role!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add New User', 'Please Choose User Role!'));
            redirect(base_url().'setting/adduser');
        } else {
            $ckEmailData = $this->Constant_model->getDataOneColumn('users', 'email', "$email");

            if (count($ckEmailData) == 0) {
                $password = $this->encryptPassword($pass);

                $ins_user_data = array(
                        'fullname' => $fn,
                        'email' => $email,
                        'password' => $password,
                        'role_id' => $role,
                        'outlet_id' => $outlet,
                        'created_user_id' => $us_id,
                        'created_datetime' => $tm,
                        "updated_user_id"		=>	"0",
                        "updated_datetime"		=>	"0000-00-00 00:00:00",
                        'status' => '1',
                );

                if ($this->Constant_model->insertData('users', $ins_user_data)) {
                    if ($is_ajax) {
                        api_response(true, "Successfully Added New User Account with Email : $email.", null, base_url().'setting/users');
                        return;
                    }
                    $this->session->set_flashdata('alert_msg', array('success', 'Add New User', "Successfully Added New User Account with Email : $email."));
                    redirect(base_url().'setting/adduser');
                }
            } else {
                if ($is_ajax) { api_response(false, "Email Address : $email is already registered at the system! Please try another Email Address!"); return; }
                $this->session->set_flashdata('alert_msg', array('failure', 'Add New User', "Email Address : $email is already registered at the system! Please try another Email Address!"));
                redirect(base_url().'setting/adduser');
            }
        }
    }

    // Update Outlet;
    public function updateOutlet()
    {
        if (!$this->Constant_model->require_perm('settings.outlets')) {
            return;
        }
        $this->load->helper('api');
        $is_ajax = api_requested();

        $id = $this->input->post('id');

        $outlet_name = strip_tags($this->input->post('outlet_name'));
        $outlet_address = strip_tags($this->input->post('outlet_address'));
        $outlet_contact = strip_tags($this->input->post('outlet_contact'));

        $receipt_footer = $this->input->post('receipt_footer');

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        if (empty($outlet_name)) {
            if ($is_ajax) { api_response(false, 'Please enter your Outlet Name!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add New Outlet', 'Please enter your Outlet Name!'));
            redirect(base_url().'setting/editoutlet?id='.$id);
        } elseif (empty($outlet_address)) {
            if ($is_ajax) { api_response(false, 'Please enter your Outlet Address!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add New Outlet', 'Please enter your Outlet Address!'));
            redirect(base_url().'setting/editoutlet?id='.$id);
        } elseif (empty($outlet_contact)) {
            if ($is_ajax) { api_response(false, 'Please enter your Outlet Contact!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add New Outlet', 'Please enter your Outlet Contact!'));
            redirect(base_url().'setting/editoutlet?id='.$id);
        }

        $upd_outlet_data = array(
                'name' => $outlet_name,
                'address' => $outlet_address,
                'contact_number' => $outlet_contact,
                'receipt_footer' => $receipt_footer,
                'updated_user_id' => $us_id,
                'updated_datetime' => $tm,
        );
        if ($this->Constant_model->updateData('outlets', $upd_outlet_data, $id)) {
            if ($is_ajax) { api_response(true, "Successfully updated Outlet : $outlet_name.", null, base_url().'setting/outlets'); return; }
            $this->session->set_flashdata('alert_msg', array('success', 'Update Outlet', "Successfully updated Outlet : $outlet_name."));
            redirect(base_url().'setting/editoutlet?id='.$id);
        }

        if ($is_ajax) { api_response(false, 'Failed to update outlet.'); return; }
        redirect(base_url().'setting/editoutlet?id='.$id);
    }

    // Insert New Outlet;
    public function insertOutlet()
    {
        if (!$this->Constant_model->require_perm('settings.outlets')) {
            return;
        }
        $this->load->helper('api');
        $is_ajax = api_requested();

        // Plan limit (stage S9): the plan's max_outlets is a real limit.
        $this->load->helper('plan');

        if (($plan_block = plan_limit_message('outlets')) !== null) {
            if ($is_ajax) { api_response(false, $plan_block); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Plan limit', $plan_block));
            redirect(base_url() . 'setting/outlets');
            return;
        }

        $outlet_name = strip_tags($this->input->post('outlet_name'));
        $outlet_address = strip_tags($this->input->post('outlet_address'));
        $outlet_contact = strip_tags($this->input->post('outlet_contact'));

        //$receipt_header 	= $this->input->post("receipt_header");
        $receipt_footer = $this->input->post('receipt_footer');

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        if (empty($outlet_name)) {
            if ($is_ajax) { api_response(false, 'Please enter your Outlet Name!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add New Outlet', 'Please enter your Outlet Name!'));
            redirect(base_url().'setting/addoutlet');
        } elseif (empty($outlet_address)) {
            if ($is_ajax) { api_response(false, 'Please enter your Outlet Address!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add New Outlet', 'Please enter your Outlet Address!'));
            redirect(base_url().'setting/addoutlet');
        } elseif (empty($outlet_contact)) {
            if ($is_ajax) { api_response(false, 'Please enter your Outlet Contact!'); return; }
            $this->session->set_flashdata('alert_msg', array('failure', 'Add New Outlet', 'Please enter your Outlet Contact!'));
            redirect(base_url().'setting/addoutlet');
        }

        $ins_outlet_data = array(
                'name' 					=> $outlet_name,
                'address' 				=> $outlet_address,
                'contact_number' 		=> $outlet_contact,
                "receipt_header"		=>	"",
                'receipt_footer' 		=> $receipt_footer,
                'created_user_id' 		=> $us_id,
                'created_datetime' 		=> $tm,
                "updated_user_id"		=>	"0",
                "updated_datetime"		=>	"0000-00-00 00:00:00",
                'status' 				=> '1',
        );
        if ($this->Constant_model->insertData('outlets', $ins_outlet_data)) {
            if ($is_ajax) { api_response(true, "Successfully added New Outlet : $outlet_name.", null, base_url().'setting/outlets'); return; }
            $this->session->set_flashdata('alert_msg', array('success', 'Add New Outlet', "Successfully added New Outlet : $outlet_name."));
            redirect(base_url().'setting/addoutlet');
        }

        if ($is_ajax) { api_response(false, 'Failed to add outlet.'); return; }
        redirect(base_url().'setting/addoutlet');
    }

    // Update Site Setting;
    public function updateSiteSetting()
    {
        if (!$this->Constant_model->require_perm('settings.system')) {
            return;
        }
        $site_name = strip_tags($this->input->post('site_name'));
        $timezone = strip_tags($this->input->post('timezone'));
        $pagination = strip_tags($this->input->post('pagination'));
        // `suppliers.tax` is a DOUBLE column: a blank box was posted as '' and
        // MySQL refused the whole save (error 1366, "Incorrect double value").
        $tax = trim((string) strip_tags($this->input->post('tax')));
        $tax = ($tax === '' || !is_numeric($tax)) ? '0' : $tax;
        $currency = strip_tags($this->input->post('currency'));
        $date_format = strip_tags($this->input->post('date_format'));
        $display_product = strip_tags($this->input->post('display_product'));
        $display_keyboard = strip_tags($this->input->post('display_keyboard'));
        $default_customer = strip_tags($this->input->post('default_customer'));

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        if (empty($site_name)) {
            $this->session->set_flashdata('alert_msg', array('failure', 'Update Site Setting', 'Please enter your Site Name!'));
            redirect(base_url().'setting/system_setting');
        } elseif (strlen($tax) == 0) {
            $this->session->set_flashdata('alert_msg', array('failure', 'Update Site Setting', 'Please enter your Government Tax!'));
            redirect(base_url().'setting/system_setting');
        } elseif (!is_numeric($tax)) {
            $this->session->set_flashdata('alert_msg', array('failure', 'Update Site Setting', 'Government Tax must be Numeric Number!'));
            redirect(base_url().'setting/system_setting');
        } else {
            $temp_fn = $_FILES['uploadFile']['name'];
            if (!empty($temp_fn)) {
                $temp_fn_ext = pathinfo($temp_fn, PATHINFO_EXTENSION);

                if (($temp_fn_ext == 'jpg') || ($temp_fn_ext == 'png') || ($temp_fn_ext == 'jpeg')) {
                    if ($_FILES['uploadFile']['size'] > 500000) {
                        $this->session->set_flashdata('alert_msg', array('failure', 'Update Site Setting', 'Upload file size must be less than 500KB!'));
                        redirect(base_url().'setting/system_setting');

                        die();
                    }
                } else {
                    $this->session->set_flashdata('alert_msg', array('failure', 'Update Product', 'Invalid File Format! Please upload JPG, PNG, JPEG File Format for Log In Logo!'));
                    redirect(base_url().'setting/system_setting');

                    die();
                }
            }

            $mainPhoto_fn = $_FILES['uploadFile']['name'];
            if (!empty($mainPhoto_fn)) {
                $main_ext = pathinfo($mainPhoto_fn, PATHINFO_EXTENSION);
                $mainPhoto_name = 'logo.jpg';

                // Main Photo -- START;
                $config['upload_path'] = './assets/img/';
                $config['allowed_types'] = 'jpg|png|jpeg';
                $config['file_name'] = $mainPhoto_name;
                $this->load->library('upload', $config);

                if (!$this->upload->do_upload('uploadFile')) {
                    $error = array('error' => $this->upload->display_errors());
                    //print_r($error);
                    //$this->load->view('upload_form', $error);
                    //$this->session->set_flashdata('alert_msg', array('error','warning','Error',"$error"));
                } else {
                    $width_array = array(200);
                    $height_array = array(200);
                    $dir_array = array('logo');

                    $this->load->library('image_lib');

                    for ($i = 0; $i < count($width_array); ++$i) {
                        $config['image_library'] = 'gd2';
                        $config['source_image'] = "./assets/img/$mainPhoto_name";
                        $config['maintain_ratio'] = true;
                        $config['width'] = $width_array[$i];
                        $config['height'] = $height_array[$i];
                        $config['quality'] = '100%';

                        $config['new_image'] = './assets/img/logo/'.$mainPhoto_name;

                        $this->image_lib->clear();
                        $this->image_lib->initialize($config);
                        $this->image_lib->resize();
                    }

                    $this->load->helper('file');
                    $path = './assets/img/'.$mainPhoto_name;

                    if (unlink($path)) {
                    }
                }
                // Main Photo -- END;
            }// End of File;

            $update_data = array(
                    'site_name' => $site_name,
                    'timezone' => $timezone,
                    'pagination' => $pagination,
                    'tax' => $tax,
                    'currency' => $currency,
                    'datetime_format' => $date_format,
                    'display_product' => $display_product,
                    'display_keyboard' => $display_keyboard,
                    'default_customer_id' => $default_customer,
                    'updated_user_id' => $us_id,
                    'updated_datetime' => $tm,
            );
            if ($this->Constant_model->updateData('site_setting', $update_data, '1')) {
                $this->session->set_flashdata('alert_msg', array('success', 'Update Site Setting', 'Successfully updated Site Setting.'));
                redirect(base_url().'setting/system_setting');
            }
        }
    }

    // View Business Profile (first-launch wizard + anytime editor).
    public function business_profile()
    {
        if (!$this->Constant_model->require_perm('settings.business_profile')) {
            return;
        }
        $user_role = $this->session->userdata('user_role');
        if ($user_role != '1' && $user_role != '2') {
            redirect(base_url().'dashboard');
        }

        $settingData = $this->db->get_where('site_setting', array('id' => '1'))->row();

        $data['site_name']        = isset($settingData->site_name) ? $settingData->site_name : '';
        $data['primary_color']    = isset($settingData->primary_color) ? $settingData->primary_color : '#0F766E';
        $data['business_type']    = isset($settingData->business_type) ? $settingData->business_type : 'general_merchant';
        $data['owner_name']       = isset($settingData->owner_name) ? $settingData->owner_name : '';
        $data['business_phone']   = isset($settingData->business_phone) ? $settingData->business_phone : '';
        $data['business_address'] = isset($settingData->business_address) ? $settingData->business_address : '';
        $data['default_language'] = isset($settingData->default_language) ? $settingData->default_language : 'english';
        $data['price_model']      = isset($settingData->price_model) ? $settingData->price_model : 'purchase_retail';
        $data['low_stock_threshold'] = $this->Constant_model->get_low_stock_threshold();
        $data['expiry_tracking']  = isset($settingData->expiry_tracking) ? $settingData->expiry_tracking : '0';
        $data['auto_product_code'] = isset($settingData->auto_product_code) ? $settingData->auto_product_code : '0';
        $data['show_percentage']  = isset($settingData->show_percentage) ? $settingData->show_percentage : '1';

        // Dashboard visibility — db_upgrade_045. 1 = cards open masked (default),
        // 0 = figures show as soon as the page loads.
        $data['values_hidden'] = isset($settingData->dashboard_values_hidden) ? (string) $settingData->dashboard_values_hidden : '1';

        // POS discount — db_upgrade_032. Master switch for the discount field;
        // WHO may use it is decided per role in Roles & Permissions.
        $data['discount_enabled'] = isset($settingData->discount_enabled) ? $settingData->discount_enabled : '1';

        $data['setup_completed']  = isset($settingData->setup_completed) ? $settingData->setup_completed : '0';

        // Collection (Set) Sale — db_upgrade_030. When off, no Sets menu, no POS tiles.
        $data['collection_sale']  = isset($settingData->collection_sale) ? $settingData->collection_sale : '0';

        // Restaurant (Running Cost) — db_upgrade_031. When off, no menu, no screens.
        $data['restaurant_mode']  = isset($settingData->restaurant_mode) ? $settingData->restaurant_mode : '0';

        // Offline POS (PWA) — db_upgrade_027. When off, the POS behaves exactly
        // as it did before this feature existed.
        $data['offline_pos_enabled']   = isset($settingData->offline_pos_enabled) ? $settingData->offline_pos_enabled : '1';
        $data['offline_stale_minutes'] = isset($settingData->offline_stale_minutes) ? $settingData->offline_stale_minutes : '15';

        // Offline SALES (db_upgrade_039): may a sale be held when the server is
        // unreachable? Kept separate from fast load, which stays on either way.
        $data['pos_offline_sales']        = $this->Offline_model->offline_sales_mode();
        $data['pos_offline_sales_active'] = $this->Offline_model->queue_sales_enabled();
        $data['pos_local_server']         = $this->Offline_model->host_is_local_network();
        // "Always online" deployment mode (db_upgrade_033). 'auto' = local host only.
        // Before the migration the column is absent and the effective mode is 'no'.
        $data['pos_always_online']       = isset($settingData->pos_always_online) ? $settingData->pos_always_online : $this->Offline_model->always_online_mode();
        $data['pos_always_online_active'] = $this->Offline_model->always_online();
        $data['pos_host_is_local']        = $this->Offline_model->host_is_local();
        $data['offline_devices']       = $this->Offline_model->devices();

        // System settings (merged into this single form).
        $data['timezone']           = isset($settingData->timezone) ? $settingData->timezone : '';
        $data['pagination']         = isset($settingData->pagination) ? $settingData->pagination : '10';
        $data['tax']                = isset($settingData->tax) ? $settingData->tax : '0';
        $data['currency']           = isset($settingData->currency) ? $settingData->currency : '';
        $data['datetime_format']    = isset($settingData->datetime_format) ? $settingData->datetime_format : 'Y-m-d';
        $data['display_product']    = isset($settingData->display_product) ? $settingData->display_product : '1';
        $data['display_keyboard']   = isset($settingData->display_keyboard) ? $settingData->display_keyboard : '1';
        $data['default_customer_id'] = isset($settingData->default_customer_id) ? $settingData->default_customer_id : '';
        $data['site_logo']          = isset($settingData->site_logo) ? $settingData->site_logo : '';

        // Online Store settings (additive columns from db_upgrade_015).
        $data['ecommerce_enabled']                 = isset($settingData->ecommerce_enabled) ? $settingData->ecommerce_enabled : '0';
        $data['ecommerce_delivery_fee']            = isset($settingData->ecommerce_delivery_fee) ? $settingData->ecommerce_delivery_fee : '0.00';
        $data['ecommerce_free_delivery_threshold'] = isset($settingData->ecommerce_free_delivery_threshold) ? $settingData->ecommerce_free_delivery_threshold : '0.00';
        $data['ecommerce_low_stock_threshold']     = isset($settingData->ecommerce_low_stock_threshold) ? $settingData->ecommerce_low_stock_threshold : '5';
        $data['ecommerce_checkout_stock_policy']   = isset($settingData->ecommerce_checkout_stock_policy) ? $settingData->ecommerce_checkout_stock_policy : 'block';
        $data['ecommerce_outlet_id']               = isset($settingData->ecommerce_outlet_id) ? $settingData->ecommerce_outlet_id : '0';
        $data['ecommerce_welcome_title']           = isset($settingData->ecommerce_welcome_title) ? $settingData->ecommerce_welcome_title : '';
        $data['ecommerce_welcome_message']         = isset($settingData->ecommerce_welcome_message) ? $settingData->ecommerce_welcome_message : '';
        $data['ecommerce_show_images']             = isset($settingData->ecommerce_show_images) ? $settingData->ecommerce_show_images : '0';
        $data['ecommerce_landing_page']            = isset($settingData->ecommerce_landing_page) ? $settingData->ecommerce_landing_page : 'shop';
        $data['ecommerce_price_mode']              = isset($settingData->ecommerce_price_mode) ? $settingData->ecommerce_price_mode : 'retail';

        // Online Store payment guidelines (additive columns from db_upgrade_019).
        $data['payment_whatsapp_number'] = isset($settingData->payment_whatsapp_number) ? $settingData->payment_whatsapp_number : '';
        $data['payment_bank_name']       = isset($settingData->payment_bank_name) ? $settingData->payment_bank_name : '';
        $data['payment_account_name']    = isset($settingData->payment_account_name) ? $settingData->payment_account_name : '';
        $data['payment_account_number']  = isset($settingData->payment_account_number) ? $settingData->payment_account_number : '';

        $data['timezones']  = $this->Constant_model->getDataAll('timezones', 'timezone', 'ASC');
        $data['currencies'] = $this->Constant_model->getDataAll('currency', 'iso', 'ASC');
        $data['customers']  = $this->Constant_model->getDataAll('customers', 'id', 'ASC');
        $data['outlets']    = $this->Constant_model->getDataAll('outlets', 'id', 'ASC');

        $data['lang_dashboard'] = $this->lang->line('dashboard');
        $data['lang_customers'] = $this->lang->line('customers');
        $data['lang_gift_card'] = $this->lang->line('gift_card');
        $data['lang_add_gift_card'] = $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] = $this->lang->line('list_gift_card');
        $data['lang_debit'] = $this->lang->line('debit');
        $data['lang_sales'] = $this->lang->line('sales');
        $data['lang_today_sales'] = $this->lang->line('today_sales');
        $data['lang_opened_bill'] = $this->lang->line('opened_bill');
        $data['lang_reports'] = $this->lang->line('reports');
        $data['lang_sales_report'] = $this->lang->line('sales_report');
        $data['lang_expenses'] = $this->lang->line('expenses');
        $data['lang_expenses_category'] = $this->lang->line('expenses_category');
        $data['lang_pnl'] = $this->lang->line('pnl');
        $data['lang_pnl_report'] = $this->lang->line('pnl_report');
        $data['lang_pos'] = $this->lang->line('pos');
        $data['lang_return_order'] = $this->lang->line('return_order');
        $data['lang_create_return_order'] = $this->lang->line('create_return_order');
        $data['lang_return_order_report'] = $this->lang->line('return_order_report');
        $data['lang_inventory'] = $this->lang->line('inventory');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_list_products'] = $this->lang->line('list_products');
        $data['lang_print_product_label'] = $this->lang->line('print_product_label');
        $data['lang_product_category'] = $this->lang->line('product_category');
        $data['lang_purchase_order'] = $this->lang->line('purchase_order');
        $data['lang_setting'] = $this->lang->line('setting');
        $data['lang_outlets'] = $this->lang->line('outlets');
        $data['lang_users'] = $this->lang->line('users');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_system_setting'] = $this->lang->line('system_setting');
        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_logout'] = $this->lang->line('logout');

        $data['lang_business_profile'] = $this->lang->line('business_profile');
        $data['lang_business_name'] = $this->lang->line('business_name');
        $data['lang_primary_color'] = $this->lang->line('primary_color');
        $data['lang_primary_color_hint'] = $this->lang->line('primary_color_hint');
        $data['lang_business_type'] = $this->lang->line('business_type');
        $data['lang_owner_name'] = $this->lang->line('owner_name');
        $data['lang_business_phone'] = $this->lang->line('business_phone');
        $data['lang_business_address'] = $this->lang->line('business_address');
        $data['lang_default_language'] = $this->lang->line('default_language');
        $data['lang_price_model'] = $this->lang->line('price_model');
        $data['lang_expiry_tracking'] = $this->lang->line('expiry_tracking');
        $data['lang_auto_product_code'] = $this->lang->line('auto_product_code');
        $data['lang_show_percentage'] = $this->lang->line('show_percentage');
        $data['lang_discount_enabled'] = $this->lang->line('discount_enabled');
        $data['lang_discount_enabled_hint'] = $this->lang->line('discount_enabled_hint');
        $data['lang_dashboard_values_hidden'] = $this->lang->line('dashboard_values_hidden');
        $data['lang_dashboard_values_hidden_hint'] = $this->lang->line('dashboard_values_hidden_hint');
        $data['lang_save'] = $this->lang->line('save');

        // Section groupings for the business profile form.
        $data['lang_business_information'] = $this->lang->line('business_information');
        $data['lang_business_information_hint'] = $this->lang->line('business_information_hint');
        $data['lang_business_preferences'] = $this->lang->line('business_preferences');
        $data['lang_business_preferences_hint'] = $this->lang->line('business_preferences_hint');

        $data['lang_system_settings']      = $this->lang->line('system_setting');
        $data['lang_system_timezone']      = $this->lang->line('system_timezone');
        $data['lang_pagination_per_page']  = $this->lang->line('pagination_per_page');
        $data['lang_tax']                  = $this->lang->line('tax');
        $data['lang_currency']             = $this->lang->line('currency');
        $data['lang_system_date_format']   = $this->lang->line('system_date_format');
        $data['lang_pos_display_product']  = $this->lang->line('pos_display_product');
        $data['lang_pos_display_keyboard'] = $this->lang->line('pos_display_keyboard');
        $data['lang_pos_default_customer'] = $this->lang->line('pos_default_customer');
        $data['lang_logo']                 = $this->lang->line('logo');
        $data['lang_pos_display_settings']      = $this->lang->line('pos_display_settings');
        $data['lang_pos_display_settings_hint'] = $this->lang->line('pos_display_settings_hint');
        $data['lang_system_settings_hint']      = $this->lang->line('system_settings_hint');
        $data['lang_browse']               = $this->lang->line('browse');
        $data['lang_yes']                  = $this->lang->line('yes');
        $data['lang_no']                   = $this->lang->line('no');
        $data['lang_both']                 = $this->lang->line('both');
        $data['lang_photo']                = $this->lang->line('photo');
        $data['lang_name']                 = $this->lang->line('name');

        $this->load->view('business_profile', $data);
    }

    // Save Business Profile (AJAX JSON).
    public function save_business_profile()
    {
        $this->load->helper('api');

        if (!$this->Constant_model->require_perm('settings.business_profile')) {
            return;
        }

        $user_role = $this->session->userdata('user_role');
        if ($user_role != '1' && $user_role != '2') {
            if (api_requested()) {
                api_response(false, 'Unauthorized');
                return;
            }
            redirect(base_url().'dashboard');
        }

        $is_ajax = api_requested();

        $site_name        = api_input('site_name');
        $primary_color    = api_input('primary_color');
        $business_type    = api_input('business_type');
        $owner_name       = api_input('owner_name');
        $business_phone   = api_input('business_phone');
        $business_address = api_input('business_address');
        $default_language = api_input('default_language');
        $price_model      = api_input('price_model');
        $expiry_tracking  = api_input('expiry_tracking');
        $auto_product_code = api_input('auto_product_code');
        $show_percentage  = api_input('show_percentage');
        $discount_enabled = api_input('discount_enabled');
        $values_hidden    = api_input('dashboard_values_hidden');
        $collection_sale  = api_input('collection_sale');
        $restaurant_mode  = api_input('restaurant_mode');

        // System settings (single consolidated form).
        $timezone          = api_input('timezone');
        $pagination        = api_input('pagination');
        $tax               = api_input('tax');
        $currency          = api_input('currency');
        $datetime_format   = api_input('datetime_format');
        $display_product   = api_input('display_product');
        $display_keyboard  = api_input('display_keyboard');
        $default_customer  = api_input('default_customer_id');

        // Online Store settings.
        $ecommerce_enabled                 = api_input('ecommerce_enabled');
        $ecommerce_delivery_fee            = api_input('ecommerce_delivery_fee');
        $ecommerce_free_delivery_threshold = api_input('ecommerce_free_delivery_threshold');
        $ecommerce_low_stock_threshold     = api_input('ecommerce_low_stock_threshold');

        // Low-stock warning level used by the dashboard widgets / lists.
        $low_stock_threshold = api_input('low_stock_threshold');

        // Offline POS.
        $offline_pos_enabled   = api_input('offline_pos_enabled');
        $offline_stale_minutes = api_input('offline_stale_minutes');
        $pos_offline_sales     = (string) api_input('pos_offline_sales');
        // Deployment mode: 'auto' (always online on a local host) | 'yes' | 'no'.
        $pos_always_online     = (string) api_input('pos_always_online');
        $ecommerce_checkout_stock_policy   = api_input('ecommerce_checkout_stock_policy');
        $ecommerce_outlet_id               = api_input('ecommerce_outlet_id');
        $ecommerce_welcome_title           = api_input('ecommerce_welcome_title');
        $ecommerce_welcome_message         = api_input('ecommerce_welcome_message');
        $ecommerce_show_images             = api_input('ecommerce_show_images');
        $ecommerce_landing_page            = api_input('ecommerce_landing_page');
        $ecommerce_price_mode              = api_input('ecommerce_price_mode');

        // Online Store payment guidelines.
        $payment_whatsapp_number = api_input('payment_whatsapp_number');
        $payment_bank_name       = api_input('payment_bank_name');
        $payment_account_name    = api_input('payment_account_name');
        $payment_account_number  = api_input('payment_account_number');

        if (empty($site_name)) {
            if ($is_ajax) {
                api_response(false, 'Please enter your business name.');
                return;
            }
            $this->session->set_flashdata('alert_msg', array('failure', 'Business Profile', 'Please enter your business name.'));
            redirect(base_url().'setting/business_profile');
        }

        $allowed_types = array('general_merchant', 'pharmacy', 'wholesale_distributor', 'restaurant_food', 'fashion_boutique', 'building_materials');
        if (!in_array($business_type, $allowed_types, true)) {
            $business_type = 'general_merchant';
        }

        // One stored accent: a malformed value falls back to the default rather
        // than being written to site_setting and producing broken CSS everywhere.
        if (!is_string($primary_color) || !preg_match('/^#[0-9a-fA-F]{6}$/', $primary_color)) {
            $primary_color = '#0F766E';
        }
        $primary_color = strtoupper($primary_color);

        // `default_customer_id` is NOT NULL. An install with no customers yet
        // sends an empty select, which the old code wrote as NULL and the save
        // died on a database error. Zero means "no default".
        if ($default_customer === null || $default_customer === '') {
            $default_customer = 0;
        } else {
            $default_customer = (int) $default_customer;
        }

        $allowed_langs = array('english', 'french', 'arabic');
        if (!in_array($default_language, $allowed_langs, true)) {
            $default_language = 'english';
        }

        $allowed_price_models = array('purchase_retail', 'purchase_retail_adjust', 'purchase_wholesale_retail');
        if (!in_array($price_model, $allowed_price_models, true)) {
            $price_model = 'purchase_retail';
        }

        $expiry_tracking = ($expiry_tracking === '1' || $expiry_tracking === 'yes' || $expiry_tracking === 'on') ? '1' : '0';
        $auto_product_code = ($auto_product_code === '1' || $auto_product_code === 'yes' || $auto_product_code === 'on') ? '1' : '0';
        $show_percentage = ($show_percentage === '1' || $show_percentage === 'yes' || $show_percentage === 'on') ? '1' : '0';
        $discount_enabled = ($discount_enabled === '1' || $discount_enabled === 'yes' || $discount_enabled === 'on') ? '1' : '0';
        $collection_sale = ($collection_sale === '1' || $collection_sale === 'yes' || $collection_sale === 'on') ? '1' : '0';
        $restaurant_mode = ($restaurant_mode === '1' || $restaurant_mode === 'yes' || $restaurant_mode === 'on') ? '1' : '0';

        // Blank / non-numeric falls back to the historical default of 5.
        if ($low_stock_threshold === null || $low_stock_threshold === '' || !ctype_digit((string) $low_stock_threshold)) {
            $low_stock_threshold = 5;
        } else {
            $low_stock_threshold = (int) $low_stock_threshold;
        }

        // Offline POS: how long a silent till may go before the daily report
        // stops claiming to be complete. Clamped to a sane 1 minute – 24 hours.
        $offline_pos_enabled = ($offline_pos_enabled === '1' || $offline_pos_enabled === 'yes' || $offline_pos_enabled === 'on') ? '1' : '0';
        if ($offline_stale_minutes === null || $offline_stale_minutes === '' || !ctype_digit((string) $offline_stale_minutes)) {
            $offline_stale_minutes = 15;
        } else {
            $offline_stale_minutes = (int) $offline_stale_minutes;
        }
        if ($offline_stale_minutes < 1) {
            $offline_stale_minutes = 1;
        }
        if ($offline_stale_minutes > 1440) {
            $offline_stale_minutes = 1440;
        }

        // Offline sales mode (db_upgrade_039): 'auto' (only when the server is
        // NOT local) | 'yes' | 'no'. Anything unexpected falls back to 'auto'.
        if (!in_array($pos_offline_sales, array('auto', 'yes', 'no'), true)) {
            $pos_offline_sales = 'auto';
        }

        // Offline POS deployment mode: 'auto' (local host only) | 'yes' | 'no'.
        // Anything unexpected falls back to 'auto', the safest default.
        if (!in_array($pos_always_online, array('auto', 'yes', 'no'), true)) {
            $pos_always_online = 'auto';
        }

        $ecommerce_enabled = ($ecommerce_enabled === '1' || $ecommerce_enabled === 'yes' || $ecommerce_enabled === 'on') ? '1' : '0';
        $ecommerce_checkout_stock_policy = ($ecommerce_checkout_stock_policy === 'allow_backorder') ? 'allow_backorder' : 'block';
        $ecommerce_show_images = ($ecommerce_show_images === '1' || $ecommerce_show_images === 'yes' || $ecommerce_show_images === 'on') ? '1' : '0';
        if (!in_array($ecommerce_landing_page, array('shop', 'customer_login', 'admin_login'), true)) {
            $ecommerce_landing_page = 'shop';
        }
        if (!in_array($ecommerce_price_mode, array('retail', 'wholesale'), true)) {
            $ecommerce_price_mode = 'retail';
        }

        if ($ecommerce_delivery_fee !== null && $ecommerce_delivery_fee !== '' && !is_numeric($ecommerce_delivery_fee)) {
            if ($is_ajax) {
                api_response(false, 'Delivery fee must be a numeric value.');
                return;
            }
            $this->session->set_flashdata('alert_msg', array('failure', 'Business Profile', 'Delivery fee must be a numeric value.'));
            redirect(base_url().'setting/business_profile');
        }
        if ($ecommerce_low_stock_threshold !== null && $ecommerce_low_stock_threshold !== '' && !ctype_digit((string) $ecommerce_low_stock_threshold)) {
            if ($is_ajax) {
                api_response(false, 'Low stock threshold must be a whole number.');
                return;
            }
            $this->session->set_flashdata('alert_msg', array('failure', 'Business Profile', 'Low stock threshold must be a whole number.'));
            redirect(base_url().'setting/business_profile');
        }

        if ($tax !== null && $tax !== '' && !is_numeric($tax)) {
            if ($is_ajax) {
                api_response(false, 'Government Tax must be a numeric number.');
                return;
            }
            $this->session->set_flashdata('alert_msg', array('failure', 'Business Profile', 'Government Tax must be a numeric number.'));
            redirect(base_url().'setting/business_profile');
        }

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        // First-launch wizard or a normal edit? A normal edit returns to this same
        // page so the admin can SEE the logo they just uploaded; only the first
        // launch continues into the app.
        $is_first_setup = true;
        if ($this->db->field_exists('setup_completed', 'site_setting')) {
            $setupRow = $this->db->select('setup_completed')->get_where('site_setting', array('id' => '1'))->row();
            $is_first_setup = !($setupRow && (string) $setupRow->setup_completed === '1');
        }

        $uploaded_logo = null;

        // Logo upload (multipart FormData only when a file was selected).
        if (isset($_FILES['uploadFile']) && !empty($_FILES['uploadFile']['name'])) {
            $temp_fn_ext = strtolower(pathinfo($_FILES['uploadFile']['name'], PATHINFO_EXTENSION));

            if (!in_array($temp_fn_ext, array('jpg', 'png', 'jpeg'), true)) {
                if ($is_ajax) {
                    api_response(false, 'Invalid logo format. Please upload a JPG, PNG or JPEG file.');
                    return;
                }
                $this->session->set_flashdata('alert_msg', array('failure', 'Business Profile', 'Invalid logo format. Please upload a JPG, PNG or JPEG file.'));
                redirect(base_url().'setting/business_profile');
            }

            // A phone photo is several MB. The old 500 KB ceiling rejected those
            // SILENTLY (no message, profile still reported success), which looked
            // exactly like "the logo will not change".
            if ($_FILES['uploadFile']['size'] > 5000000) {
                if ($is_ajax) {
                    api_response(false, 'Logo file is too large. Please use an image under 5 MB.');
                    return;
                }
                $this->session->set_flashdata('alert_msg', array('failure', 'Business Profile', 'Logo file is too large. Please use an image under 5 MB.'));
                redirect(base_url().'setting/business_profile');
            }

            $mainPhoto_name = 'logo.jpg';

            $config['upload_path'] = './assets/img/';
            $config['allowed_types'] = 'jpg|png|jpeg';
            $config['file_name'] = $mainPhoto_name;
            // Replace the previous file instead of leaving it in place and
            // writing logo1.jpg next to it.
            $config['overwrite'] = TRUE;
            $this->load->library('upload');
            $this->upload->initialize($config);

            if (!$this->upload->do_upload('uploadFile')) {
                $upload_error = trim(strip_tags($this->upload->display_errors('', '')));
                if ($is_ajax) {
                    api_response(false, 'Logo upload failed. ' . $upload_error);
                    return;
                }
                $this->session->set_flashdata('alert_msg', array('failure', 'Business Profile', 'Logo upload failed. ' . $upload_error));
                redirect(base_url().'setting/business_profile');
            }

            $source = './assets/img/' . $mainPhoto_name;
            $target = './assets/img/logo/' . $mainPhoto_name;

            // Shrink to 200px for the slips. If the host has no GD (or the file
            // is not a real JPEG) the resize fails silently, so fall back to the
            // uploaded file itself — the logo must change either way.
            $resized = false;
            if (function_exists('imagecreatetruecolor')) {
                $this->load->library('image_lib');
                $this->image_lib->clear();
                $this->image_lib->initialize(array(
                    'image_library'  => 'gd2',
                    'source_image'   => $source,
                    'maintain_ratio' => TRUE,
                    'width'          => 200,
                    'height'         => 200,
                    'quality'        => '100%',
                    'new_image'      => $target,
                ));
                $resized = $this->image_lib->resize();
            }

            if (!$resized || !file_exists($target)) {
                @copy($source, $target);
            }

            @unlink($source);

            if (file_exists($target)) {
                $uploaded_logo = $mainPhoto_name;
            } else {
                if ($is_ajax) {
                    api_response(false, 'Logo could not be saved. Check that assets/img/logo is writable.');
                    return;
                }
                $this->session->set_flashdata('alert_msg', array('failure', 'Business Profile', 'Logo could not be saved. Check that assets/img/logo is writable.'));
                redirect(base_url().'setting/business_profile');
            }
        }

        $update_data = array('site_name' => $site_name);
        if ($uploaded_logo !== null && $this->db->field_exists('site_logo', 'site_setting')) {
            $update_data['site_logo'] = $uploaded_logo;
        }

        $extra = array(
            'business_type'    => $business_type,
            'primary_color'    => $primary_color,
            'owner_name'       => $owner_name,
            'business_phone'   => $business_phone,
            'business_address' => $business_address,
            'default_language' => $default_language,
            'price_model'      => $price_model,
            'expiry_tracking'  => $expiry_tracking,
            'auto_product_code' => $auto_product_code,
            'show_percentage'  => $show_percentage,
            'discount_enabled' => $discount_enabled,
            'dashboard_values_hidden' => ($values_hidden === '0') ? '0' : '1',
            'collection_sale'  => $collection_sale,
            'restaurant_mode'  => $restaurant_mode,
            'low_stock_threshold' => $low_stock_threshold,
            'timezone'         => $timezone,
            'pagination'       => $pagination,
            'tax'              => $tax,
            'currency'         => $currency,
            'datetime_format'  => $datetime_format,
            'display_product'  => $display_product,
            'display_keyboard' => $display_keyboard,
            'default_customer_id' => $default_customer,
            'ecommerce_enabled' => $ecommerce_enabled,
            'ecommerce_delivery_fee' => $ecommerce_delivery_fee,
            'ecommerce_free_delivery_threshold' => $ecommerce_free_delivery_threshold,
            'ecommerce_low_stock_threshold' => $ecommerce_low_stock_threshold,
            'low_stock_threshold' => $low_stock_threshold,
            'ecommerce_checkout_stock_policy' => $ecommerce_checkout_stock_policy,
            'ecommerce_outlet_id' => $ecommerce_outlet_id,
            'ecommerce_welcome_title' => $ecommerce_welcome_title,
            'ecommerce_welcome_message' => $ecommerce_welcome_message,
            'ecommerce_show_images' => $ecommerce_show_images,
            'ecommerce_landing_page' => $ecommerce_landing_page,
            'ecommerce_price_mode' => $ecommerce_price_mode,
            'payment_whatsapp_number' => $payment_whatsapp_number,
            'payment_bank_name' => $payment_bank_name,
            'payment_account_name' => $payment_account_name,
            'payment_account_number' => $payment_account_number,
            'offline_pos_enabled'    => $offline_pos_enabled,
            'offline_stale_minutes'  => $offline_stale_minutes,
            'pos_offline_sales'      => $pos_offline_sales,
            'pos_always_online'      => $pos_always_online,
        );
        foreach ($extra as $col => $val) {
            if ($this->db->field_exists($col, 'site_setting')) {
                $update_data[$col] = $val;
            }
        }

        if ($this->db->field_exists('setup_completed', 'site_setting')) {
            $update_data['setup_completed'] = '1';
        }

        $update_data['updated_user_id'] = $us_id;
        $update_data['updated_datetime'] = $tm;

        $this->Constant_model->updateData('site_setting', $update_data, '1');

        if (!empty($default_language)) {
            $this->session->set_userdata('site_lang', $default_language);
        }

        $after_url = $is_first_setup ? base_url().'dashboard' : base_url().'setting/business_profile';

        if ($is_ajax) {
            api_response(true, $this->lang->line('business_profile_saved'), null, $after_url);
            return;
        }

        $this->session->set_flashdata('alert_msg', array('success', 'Business Profile', $this->lang->line('business_profile_saved')));
        redirect($after_url);
    }

    // View Roles & Permissions (super admin only).
    public function roles()
    {
        if ($this->session->userdata('user_role') != '1') {
            redirect(base_url().'dashboard');
        }

        $roles = $this->db->order_by('id', 'ASC')->get('roles')->result();
        foreach ($roles as $r) {
            $r->permissions = array();
            $perms = $this->db->get_where('role_permissions', array('role_id' => $r->id))->result();
            foreach ($perms as $p) {
                $r->permissions[] = $p->permission;
            }
        }

        $data['roles'] = $roles;
        $data['permission_list'] = $this->Constant_model->permission_list();
        $data['permission_catalogue'] = $this->Constant_model->permission_catalogue();

        // How many users sit on each role — shown before saving so the admin sees
        // the blast radius of an edit.
        $user_counts = array();
        if ($this->db->table_exists('users')) {
            $countRows = $this->db->query("SELECT role_id, COUNT(*) AS c FROM users GROUP BY role_id")->result();
            foreach ($countRows as $cr) {
                $user_counts[(string) $cr->role_id] = (int) $cr->c;
            }
            $this->db->save_queries = false;
        }
        $data['user_counts'] = $user_counts;

        $data['lang_dashboard'] = $this->lang->line('dashboard');
        $data['lang_customers'] = $this->lang->line('customers');
        $data['lang_gift_card'] = $this->lang->line('gift_card');
        $data['lang_add_gift_card'] = $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] = $this->lang->line('list_gift_card');
        $data['lang_debit'] = $this->lang->line('debit');
        $data['lang_sales'] = $this->lang->line('sales');
        $data['lang_today_sales'] = $this->lang->line('today_sales');
        $data['lang_opened_bill'] = $this->lang->line('opened_bill');
        $data['lang_reports'] = $this->lang->line('reports');
        $data['lang_sales_report'] = $this->lang->line('sales_report');
        $data['lang_expenses'] = $this->lang->line('expenses');
        $data['lang_expenses_category'] = $this->lang->line('expenses_category');
        $data['lang_pnl'] = $this->lang->line('pnl');
        $data['lang_pnl_report'] = $this->lang->line('pnl_report');
        $data['lang_pos'] = $this->lang->line('pos');
        $data['lang_return_order'] = $this->lang->line('return_order');
        $data['lang_create_return_order'] = $this->lang->line('create_return_order');
        $data['lang_return_order_report'] = $this->lang->line('return_order_report');
        $data['lang_inventory'] = $this->lang->line('inventory');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_list_products'] = $this->lang->line('list_products');
        $data['lang_print_product_label'] = $this->lang->line('print_product_label');
        $data['lang_product_category'] = $this->lang->line('product_category');
        $data['lang_purchase_order'] = $this->lang->line('purchase_order');
        $data['lang_setting'] = $this->lang->line('setting');
        $data['lang_outlets'] = $this->lang->line('outlets');
        $data['lang_users'] = $this->lang->line('users');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_system_setting'] = $this->lang->line('system_setting');
        $data['lang_payment_methods'] = $this->lang->line('payment_methods');
        $data['lang_logout'] = $this->lang->line('logout');
        $data['lang_roles'] = $this->lang->line('roles');
        $data['lang_add_role'] = $this->lang->line('add_role');
        $data['lang_edit_role'] = $this->lang->line('edit_role');
        $data['lang_delete_role'] = $this->lang->line('delete_role');
        $data['lang_save'] = $this->lang->line('save');
        $data['lang_cancel'] = $this->lang->line('cancel');
        $data['lang_name'] = $this->lang->line('name');
        $data['lang_description'] = $this->lang->line('description');
        $data['lang_permissions'] = $this->lang->line('permissions');
        $data['lang_permission_matrix'] = $this->lang->line('permission_matrix');
        $data['lang_permission_matrix_hint'] = $this->lang->line('permission_matrix_hint');
        $data['lang_perm_view'] = $this->lang->line('perm_view');
        $data['lang_perm_add'] = $this->lang->line('perm_add');
        $data['lang_perm_edit'] = $this->lang->line('perm_edit');
        $data['lang_perm_delete'] = $this->lang->line('perm_delete');
        $data['lang_perm_special'] = $this->lang->line('perm_special');
        $data['lang_users_using_role'] = $this->lang->line('users_using_role');
        $data['lang_action'] = $this->lang->line('action');

        $this->load->view('roles', $data);
    }

    // Save a role + its permissions (AJAX JSON, super admin only).
    public function save_role()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url().'dashboard');
        }
        if ($this->session->userdata('user_role') != '1') {
            api_response(false, 'Unauthorized');
            return;
        }

        $id          = api_input('id');
        $name        = api_input('name');
        $description = api_input('description');
        $permissions = api_input('permissions');

        if (empty($name)) {
            api_response(false, 'Please enter a role name.');
            return;
        }

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        if (!empty($id)) {
            $this->db->where('id', $id)->update('roles', array('name' => $name, 'description' => $description));
            $this->db->where('role_id', $id)->delete('role_permissions');
            $role_id = $id;
        } else {
            $this->db->insert('roles', array(
                'name'             => $name,
                'description'      => $description,
                'is_system'        => '0',
                'created_user_id'  => $us_id,
                'created_datetime' => $tm,
            ));
            $role_id = $this->db->insert_id();
        }

        if (is_array($permissions)) {
            foreach ($permissions as $p) {
                $p = strip_tags($p);
                if ($p !== '') {
                    $this->db->insert('role_permissions', array('role_id' => $role_id, 'permission' => $p));
                }
            }
        }

        api_response(true, 'Role saved.', null, base_url().'setting/roles');
    }

    // Delete a role (AJAX JSON, super admin only, not system roles).
    public function delete_role()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url().'dashboard');
        }
        if ($this->session->userdata('user_role') != '1') {
            api_response(false, 'Unauthorized');
            return;
        }

        $id = api_input('id');
        $role = $this->db->get_where('roles', array('id' => $id))->row();

        if (!$role) {
            api_response(false, 'Role not found.');
            return;
        }
        if ($role->is_system == '1') {
            api_response(false, 'System roles cannot be deleted.');
            return;
        }

        $this->db->where('id', $id)->delete('roles');
        $this->db->where('role_id', $id)->delete('role_permissions');

        api_response(true, 'Role deleted.', null, base_url().'setting/roles');
    }

    // ****************************** Action To Database -- END ****************************** //

    public function encryptPassword($password)
    {
        return md5("$password");
    }

    public function editor($path, $width)
    {
        //Loading Library For Ckeditor
        $this->load->library('Ckeditor');
        $this->load->library('Ckfinder');
        //configure base path of ckeditor folder
        $this->ckeditor->basePath = base_url().'assets/ckeditor/';
        $this->ckeditor->config['toolbar'] = 'Full';
        $this->ckeditor->config['language'] = 'en';
        $this->ckeditor->config['width'] = $width;
        //configure ckfinder with ckeditor config
        $this->ckfinder->SetupCKEditor($this->ckeditor, $path);
    }
}
