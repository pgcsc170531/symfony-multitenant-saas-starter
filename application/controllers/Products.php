<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Products extends CI_Controller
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
        $this->load->model('Products_model');
        $this->load->model('Constant_model');
        $this->load->library('form_validation');
        $this->load->helper('form');
        $this->load->helper('url');
        $this->load->library('pagination');
       

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();

        $setting_timezone = $settingData->timezone;

        date_default_timezone_set("$setting_timezone");
    }

    // Unified response for product create/update/delete (AJAX JSON or legacy redirect).
    private function product_respond($is_ajax, $success, $message, $redirect = null)
    {
        if ($is_ajax) {
            api_response($success, $message, null, $redirect);
        } else {
            $status = $success ? 'success' : 'failure';
            $this->session->set_flashdata('alert_msg', array($status, 'Product', $message));
            redirect($redirect ? $redirect : base_url().'products/list_products');
        }
    }

    /**
     * The expiry date as the database should store it.
     *
     * `products.exp_date` is a DATE column, so an empty string is not "no date" —
     * MySQL in strict mode rejects it outright ("Incorrect date value: ''") and the
     * whole product save fails. NULL is what "no expiry" means.
     *
     * @return string|null
     */
    private function _posted_exp_date()
    {
        $raw = trim((string) strip_tags($this->input->post('exp_date')));

        if ($raw === '' || $raw === '0000-00-00') {
            return null;
        }

        return $raw;
    }

    /**
     * A posted money field as the database should store it.
     *
     * Decimal columns reject '' outright in strict mode ("Incorrect decimal
     * value"), and an optional price box left blank is the normal case — a shop
     * with no wholesale price still has to be able to save the product. Blank or
     * unreadable becomes 0.
     *
     * @param string $field
     * @return string
     */
    private function _posted_decimal($field)
    {
        $raw = trim((string) strip_tags((string) $this->input->post($field)));

        return ($raw === '' || !is_numeric($raw)) ? '0' : $raw;
    }

    /**
     * A complete `inventory` row from the three values a caller has.
     *
     * `inventory.new_qty`, `.new_qty_date` and `.updatetime` are NOT NULL with no
     * default, so inserting only (product_code, outlet_id, qty) was refused with
     * error 1364 — the product was created but the screen reported a database
     * error and the stock row for the new product was missing. Every stock row
     * starts with its opening count as "the new quantity" for today, which is
     * exactly what those three columns mean.
     *
     * @param array $row product_code, outlet_id, qty
     * @return array
     */
    private function _inventory_row(array $row)
    {
        $qty = isset($row['qty']) ? $row['qty'] : 0;

        $row['new_qty'] = $qty;
        $row['new_qty_date'] = date('Y-m-d H:i:s', time());
        $row['updatetime'] = date('Y-m-d H:i:s', time());

        return $row;
    }

    public function index()
    {
        $this->load->view('dashboard', 'refresh');
    }

    // ****************************** View Page -- START ****************************** //

    // View Product Category;
    public function product_category()
    {
        if (!$this->Constant_model->require_perm('products.category')) {
            return;
        }
        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');

        $config = array();
        $config['base_url'] = base_url().'products/product_category/';
        $config['total_rows'] = $this->Products_model->record_category_count();
        $config['per_page'] = $paginationData[0]->pagination;
        $config['uri_segment'] = 3;

        $config['full_tag_open'] = "<div class='mt-4 flex flex-wrap items-center gap-1'>";
        $config['full_tag_close'] = '</div>';
        $config['num_tag_open'] = '';
        $config['num_tag_close'] = '';
        $config['anchor_class'] = 'rounded-md border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50';
        $config['cur_tag_open'] = "<span class='rounded-md bg-gray-900 px-3 py-1.5 text-sm font-medium text-white'>";
        $config['cur_tag_close'] = '</span>';
        $config['next_tag_open'] = '';
        $config['next_tag_close'] = '';
        $config['prev_tag_open'] = '';
        $config['prev_tag_close'] = '';
        $config['first_tag_open'] = '';
        $config['first_tag_close'] = '';
        $config['last_tag_open'] = '';
        $config['last_tag_close'] = '';

        $this->pagination->initialize($config);

        $page = ($this->uri->segment(3)) ? $this->uri->segment(3) : 0;

        $data['results'] = $this->Products_model->fetch_category_data($config['per_page'], $page);

        $data['links'] = $this->pagination->create_links();

        if ($page == 0) {
            $have_count 		= $this->Products_model->record_category_count();
            
            $start_point 		= 0;
            if($have_count > 0) {
	            $start_point 	= "1";
            }
            
            $sh_text = "Showing $start_point to ".count($data['results']).' of '.$this->Products_model->record_category_count().' entries';
        } else {
            $start_sh = $page + 1;
            $end_sh = $page + count($data['results']);
            $sh_text = "Showing $start_sh to $end_sh of ".$this->Products_model->record_category_count().' entries';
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
        $data['lang_name'] = $this->lang->line('name');
        $data['lang_search_product'] = $this->lang->line('search_product');
        $data['lang_add_to_list'] = $this->lang->line('add_to_list');
        $data['lang_submit'] = $this->lang->line('submit');
        $data['lang_receive'] = $this->lang->line('receive');
        $data['lang_view'] = $this->lang->line('view');
        $data['lang_created'] = $this->lang->line('created');
        $data['lang_tax'] = $this->lang->line('tax');
        $data['lang_discount_amount'] = $this->lang->line('discount_amount');
        $data['lang_total'] = $this->lang->line('total');
        $data['lang_totat_payable'] = $this->lang->line('totat_payable');

        $data['lang_add_product_category'] = $this->lang->line('add_product_category');

        $this->load->view('category_list', $data);
    }

    // Add New Product Category;
    public function addproductcategory()
    {
        if (!$this->Constant_model->require_perm('products.category')) {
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
        $data['lang_search_product'] = $this->lang->line('search_product');
        $data['lang_add_to_list'] = $this->lang->line('add_to_list');
        $data['lang_submit'] = $this->lang->line('submit');
        $data['lang_receive'] = $this->lang->line('receive');
        $data['lang_view'] = $this->lang->line('view');
        $data['lang_created'] = $this->lang->line('created');
        $data['lang_tax'] = $this->lang->line('tax');
        $data['lang_discount_amount'] = $this->lang->line('discount_amount');
        $data['lang_total'] = $this->lang->line('total');
        $data['lang_totat_payable'] = $this->lang->line('totat_payable');

        $data['lang_add_product_category'] = $this->lang->line('add_product_category');

        $this->load->view('product_category_add', $data);
    }

    // Edit Product Category;
    public function editproductcategory()
    {
        if (!$this->Constant_model->require_perm('products.category')) {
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
        $data['lang_search_product'] = $this->lang->line('search_product');
        $data['lang_add_to_list'] = $this->lang->line('add_to_list');
        $data['lang_submit'] = $this->lang->line('submit');
        $data['lang_receive'] = $this->lang->line('receive');
        $data['lang_view'] = $this->lang->line('view');
        $data['lang_created'] = $this->lang->line('created');
        $data['lang_tax'] = $this->lang->line('tax');
        $data['lang_discount_amount'] = $this->lang->line('discount_amount');
        $data['lang_total'] = $this->lang->line('total');
        $data['lang_totat_payable'] = $this->lang->line('totat_payable');

        $data['lang_add_product_category'] = $this->lang->line('add_product_category');
        $data['lang_delete_product_category'] = $this->lang->line('delete_product_category');
        $data['lang_edit_product_category'] = $this->lang->line('edit_product_category');

        $this->load->view('product_category_edit', $data);
    }

    // View Products;
    // =========================================================================
    // COLLECTION SALE — SETS  (Products ▸ Sets)
    // -------------------------------------------------------------------------
    // A set is a MEMBERSHIP LIST of real products. It owns no stock and no price:
    // it sells at the sum of its members' own prices and the members' own
    // inventory is what gets deducted.
    //
    // This screen is the office view — which sets can be sold, WHY not, and how
    // many complete sets we hold — plus the editor for the list itself.
    // Availability comes from Constant_model::sets_for_outlet(), the same call the
    // POS tiles use, so the office and the till can never disagree.
    // =========================================================================

    // Feature on + permission check. $manage = may define/edit/delete sets.
    private function _sets_allowed($manage = false)
    {
        if (empty($this->session->userdata('user_id'))) {
            return false;
        }
        if (!$this->Constant_model->get_collection_sale()) {
            return false;
        }
        if ($manage && !$this->Constant_model->can('collection_sale_manage')) {
            return false;
        }

        return true;
    }

    // Which outlet the Sets screens report on: the user's own, else the first active.
    private function _sets_outlet($requested = 0)
    {
        $requested = (int) $requested;

        if ($requested > 0) {
            return $requested;
        }

        $own = (int) $this->session->userdata('user_outlet');
        if ($own > 0) {
            return $own;
        }

        $first = $this->db->query(
            "SELECT id FROM outlets WHERE status = '1' ORDER BY name ASC LIMIT 1"
        )->row();

        return $first ? (int) $first->id : 0;
    }

    // The Sets landing page.
    public function sets()
    {
        if (!$this->_sets_allowed()) {
            $this->session->set_flashdata('alert_msg', array('failure', 'Collection Sale', 'Collection sale is not enabled in the business profile.'));
            redirect(base_url().'products/list_products');
        }

        $outlet = $this->_sets_outlet($this->input->get('outlet'));

        $data['lang_products']          = $this->lang->line('products');
        $data['lang_collection_sets']   = $this->lang->line('collection_sets');
        $data['lang_set_name']          = $this->lang->line('set_name');
        $data['lang_set_code']          = $this->lang->line('set_code');
        $data['lang_set_members']       = $this->lang->line('set_members');
        $data['lang_sets_available']    = $this->lang->line('sets_available');
        $data['lang_sellable']          = $this->lang->line('sellable');
        $data['lang_not_sellable']      = $this->lang->line('not_sellable');
        $data['lang_disabled']          = $this->lang->line('inactive');
        $data['lang_why_not']           = $this->lang->line('why_not_sellable');
        $data['lang_required_per_set']  = $this->lang->line('required_per_set');
        $data['lang_in_stock']          = $this->lang->line('in_stock');
        $data['lang_sets_supported']    = $this->lang->line('sets_supported');
        $data['lang_shortfall']         = $this->lang->line('shortfall');
        $data['lang_fix_set']           = $this->lang->line('fix_set');
        $data['lang_disable']           = $this->lang->line('disable');
        $data['lang_enable']            = $this->lang->line('active');
        $data['lang_delete']            = $this->lang->line('delete');
        $data['lang_add_set']           = $this->lang->line('add_set');
        $data['lang_edit']              = $this->lang->line('edit');
        $data['lang_action']            = $this->lang->line('action');
        $data['lang_status']            = $this->lang->line('status');
        $data['lang_name']              = $this->lang->line('name');
        $data['lang_qty']               = $this->lang->line('qty');
        $data['lang_total']             = $this->lang->line('total');
        $data['lang_submit']            = $this->lang->line('submit');
        $data['lang_cancel']            = $this->lang->line('cancel');
        $data['lang_category']          = $this->lang->line('product_category');
        $data['lang_description']       = $this->lang->line('description');
        $data['lang_optional']          = $this->lang->line('optional');
        $data['lang_add_member']        = $this->lang->line('add_member');
        $data['lang_search_product']    = $this->lang->line('search_product');
        $data['lang_no_match_found']    = $this->lang->line('no_match_found');
        $data['lang_set_not_a_product'] = $this->lang->line('set_not_a_product_hint');
        $data['lang_set_code_hint']     = $this->lang->line('set_code_hint');
        $data['lang_outlet']            = $this->lang->line('outlet');
        $data['lang_sets_sellable']     = $this->lang->line('sets_sellable');
        $data['lang_sets_attention']    = $this->lang->line('sets_need_attention');
        $data['lang_sets_disabled']     = $this->lang->line('sets_disabled_count');
        $data['lang_no_sets']           = $this->lang->line('no_sets_yet');

        $data['view_outlet']  = $outlet;
        $data['outlets']      = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');
        $data['can_manage']   = $this->Constant_model->can('collection_sale_manage');
        $data['sets']         = $this->Constant_model->sets_for_outlet($outlet);

        $categories = array();
        foreach ($this->db->get_where('category', array('status' => '1'))->result() as $c) {
            $categories[] = array('id' => (int) $c->id, 'name' => $c->name);
        }
        $data['categories'] = $categories;

        $this->load->view('product_sets', $data);
    }

    // JSON: one set for the editor (members + availability), or a blank shell for a new one.
    public function set_json()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }
        if (!$this->_sets_allowed()) {
            api_response(false, 'Not allowed.');
            return;
        }

        $id     = (int) api_input('id');
        $outlet = $this->_sets_outlet(api_input('outlet_id'));

        $set = array(
            'id' => 0, 'code' => '', 'name' => '', 'description' => '',
            'category' => '', 'status' => 1, 'members' => array(),
        );

        if ($id > 0) {
            $row = $this->db->query(
                "SELECT * FROM product_sets WHERE id = ? AND deleted_at IS NULL",
                array($id)
            )->row();

            if (!$row) {
                api_response(false, 'Set not found.');
                return;
            }

            $detail = $this->Constant_model->set_detail($id, $outlet);

            $set = array(
                'id'          => (int) $row->id,
                'code'        => $row->code,
                'name'        => $row->name,
                'description' => (string) $row->description,
                'category'    => (string) $row->category,
                'status'      => (int) $row->status,
                'members'     => array(),
            );

            if ($detail) {
                $set['sets_available'] = $detail['sets_available'];
                $set['sellable']       = $detail['sellable'];
                $set['reason']         = $detail['reason'];
                foreach ($detail['members'] as $m) {
                    $set['members'][] = array(
                        'pcode'        => $m['pcode'],
                        'name'         => $m['name'],
                        'qty'          => $m['required_qty'],
                        'retail'       => $m['retail'],
                        'in_stock'     => $m['in_stock'],
                        'sets_supported' => $m['sets_supported'],
                        'short'        => $m['short'],
                        'active'       => $m['active'],
                    );
                }
            }
        }

        api_response(true, 'ok', array(
            'set'          => $set,
            'can_manage'   => $this->Constant_model->can('collection_sale_manage'),
            'next_code'    => '',
        ));
    }

    // JSON: product candidates for the member picker (by name or code).
    public function set_product_search()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }
        if (!$this->_sets_allowed()) {
            api_response(false, 'Not allowed.');
            return;
        }

        $term   = trim((string) api_input('term'));
        $outlet = $this->_sets_outlet(api_input('outlet_id'));

        $rows = array();

        if ($term !== '') {
            $like = '%' . $this->db->escape_like_str($term) . '%';

            $res = $this->db->query(
                "SELECT pc.code, pc.product_name, pc.retail_price,
                        COALESCE(inv.qty, 0) AS in_stock
                   FROM product_cat pc
                   LEFT JOIN (SELECT product_code, SUM(qty) AS qty
                                FROM inventory WHERE outlet_id = ?
                               GROUP BY product_code) inv ON inv.product_code = pc.code
                  WHERE pc.product_name LIKE ? OR pc.code LIKE ?
                  ORDER BY pc.product_name ASC
                  LIMIT 25",
                array($outlet, $like, $like)
            );

            foreach ($res->result() as $r) {
                $rows[] = array(
                    'code'     => $r->code,
                    'name'     => $r->product_name,
                    'price'    => (float) $r->retail_price,
                    'in_stock' => (float) $r->in_stock,
                );
            }
        }

        api_response(true, 'ok', array('products' => $rows));
    }

    // Create / update a set (AJAX JSON). Members are replaced wholesale.
    public function set_save()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }
        if (!$this->_sets_allowed(true)) {
            api_response(false, 'Not allowed.');
            return;
        }

        $id          = (int) api_input('id');
        $name        = trim((string) api_input('name'));
        $code        = trim((string) api_input('code'));
        $description = trim((string) api_input('description'));
        $category    = trim((string) api_input('category'));
        $status      = ((string) api_input('status', false) === '0') ? 0 : 1;

        // Arrays travel in the JSON body — api_input() returns them as-is.
        $codes = api_input('member_code', false);
        $qtys  = api_input('member_qty', false);

        if ($name === '') {
            api_response(false, 'Please give the set a name.');
            return;
        }

        if ($code === '') {
            $code = $this->Constant_model->next_set_code($name);
        }

        // A set code may never collide with another set or with a PRODUCT code —
        // that is what used to let a "set" behave like an item and wreck stock.
        if ($this->Constant_model->set_code_taken($code, $id)) {
            api_response(false, 'That code is already used by a product or another set. Please choose another.');
            return;
        }

        // Members: collapse duplicates (same product twice = quantities added),
        // never trust the browser for the product code, always re-check it exists.
        $members = array();
        if (is_array($codes)) {
            foreach ($codes as $i => $mcode) {
                $mcode = trim(strip_tags((string) $mcode));
                if ($mcode === '') {
                    continue;
                }

                $qty = isset($qtys[$i]) ? (int) $qtys[$i] : 1;
                if ($qty < 1) {
                    $qty = 1;
                }

                if (isset($members[$mcode])) {
                    $members[$mcode] += $qty;
                } else {
                    $members[$mcode] = $qty;
                }
            }
        }

        if (count($members) === 0) {
            api_response(false, 'A set needs at least one item. Search and add the products that make up the set.');
            return;
        }

        $valid = array();
        foreach ($members as $mcode => $qty) {
            $prod = $this->db->query("SELECT id FROM products WHERE code = ?", array($mcode))->row();
            if (!$prod) {
                api_response(false, 'This item is not in your products any more: ' . $mcode . '. Remove it from the set.');
                return;
            }
            $valid[$mcode] = $qty;
        }

        $user_id = $this->session->userdata('user_id');
        $tm      = date('Y-m-d H:i:s', time());

        $save = array(
            'code'             => $code,
            'name'             => $name,
            'description'      => ($description === '') ? null : $description,
            'category'         => ($category === '') ? null : (int) $category,
            'status'           => $status,
            'updated_user_id'  => $user_id,
            'updated_datetime' => $tm,
        );

        if ($id > 0) {
            $exists = $this->db->query(
                "SELECT id FROM product_sets WHERE id = ? AND deleted_at IS NULL",
                array($id)
            )->row();
            if (!$exists) {
                api_response(false, 'Set not found.');
                return;
            }

            $this->db->where('id', $id);
            $this->db->update('product_sets', $save);
        } else {
            $save['created_user_id']  = $user_id;
            $save['created_datetime'] = $tm;

            $this->db->insert('product_sets', $save);
            $id = (int) $this->db->insert_id();
        }

        // Replace the membership list.
        $this->db->delete('product_set_items', array('set_id' => $id));

        $sort = 0;
        foreach ($valid as $mcode => $qty) {
            $this->db->insert('product_set_items', array(
                'set_id'       => $id,
                'product_code' => $mcode,
                'qty'          => $qty,
                'sort_order'   => $sort++,
            ));
        }

        $this->db->save_queries = false;

        api_response(true, 'Set saved.', array('id' => $id, 'code' => $code));
    }

    // Enable / disable a set without deleting it (the reversible "take it off the POS").
    public function set_toggle()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }
        if (!$this->_sets_allowed(true)) {
            api_response(false, 'Not allowed.');
            return;
        }

        $id     = (int) api_input('id');
        $status = ((string) api_input('status', false) === '0') ? 0 : 1;

        $row = $this->db->query("SELECT id FROM product_sets WHERE id = ? AND deleted_at IS NULL", array($id))->row();
        if (!$row) {
            api_response(false, 'Set not found.');
            return;
        }

        $this->db->where('id', $id);
        $this->db->update('product_sets', array(
            'status'           => $status,
            'updated_user_id'  => $this->session->userdata('user_id'),
            'updated_datetime' => date('Y-m-d H:i:s', time()),
        ));

        $this->db->save_queries = false;

        api_response(true, $status === 1 ? 'Set enabled.' : 'Set disabled.', array('id' => $id, 'status' => $status));
    }

    // Delete a set definition (hard delete of the list only — order history keeps
    // the set_code string on the sold lines and is never touched).
    public function set_delete()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }
        if (!$this->_sets_allowed(true)) {
            api_response(false, 'Not allowed.');
            return;
        }

        $id = (int) api_input('id');

        $row = $this->db->query("SELECT id, name FROM product_sets WHERE id = ? AND deleted_at IS NULL", array($id))->row();
        if (!$row) {
            api_response(false, 'Set not found.');
            return;
        }

        $this->db->delete('product_set_items', array('set_id' => $id));
        $this->db->delete('product_sets', array('id' => $id));

        $this->db->save_queries = false;

        api_response(true, 'Set deleted.', array('id' => $id));
    }

    public function list_products()
    {
        if (!$this->Constant_model->require_perm('products.view')) {
            return;
        }
        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');

        $business_type = $this->Constant_model->get_business_type();
        $price_model   = $paginationData[0]->price_model;
        $data['business_type']  = $business_type;
        $data['price_model']    = $price_model;
        $data['show_wholesale'] = ($price_model === 'purchase_wholesale_retail') || ($business_type === 'wholesale_distributor');
        $data['show_purchase']  = true;
        $data['show_expiry']    = ($this->Constant_model->get_expiry_tracking() || $business_type === 'pharmacy');

        // Expiry filter (months): 0 = all, 1/2/3/4 = expiring within N months.
        $expiry_months = (int) $this->input->get('expiry');
        if (!in_array($expiry_months, array(1, 2, 3, 4), true)) {
            $expiry_months = 0;
        }
        $data['expiry_months'] = $expiry_months;

        $config = array();
        $config['base_url'] = base_url().'products/list_products/';
        $config['total_rows'] = $this->Products_model->record_product_count($expiry_months);
        $config['per_page'] = $paginationData[0]->pagination;
        $config['uri_segment'] = 3;
        if ($expiry_months > 0) {
            $config['suffix'] = '?expiry='.$expiry_months;
        }

        $config['full_tag_open'] = "<div class='mt-4 flex flex-wrap items-center gap-1'>";
        $config['full_tag_close'] = '</div>';
        $config['num_tag_open'] = '';
        $config['num_tag_close'] = '';
        $config['anchor_class'] = 'rounded-md border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50';
        $config['cur_tag_open'] = "<span class='rounded-md bg-gray-900 px-3 py-1.5 text-sm font-medium text-white'>";
        $config['cur_tag_close'] = '</span>';
        $config['next_tag_open'] = '';
        $config['next_tag_close'] = '';
        $config['prev_tag_open'] = '';
        $config['prev_tag_close'] = '';
        $config['first_tag_open'] = '';
        $config['first_tag_close'] = '';
        $config['last_tag_open'] = '';
        $config['last_tag_close'] = '';

        $this->pagination->initialize($config);

        $page = ($this->uri->segment(3)) ? $this->uri->segment(3) : 0;

        $data['results'] = $this->Products_model->fetch_product_data($config['per_page'], $page, $expiry_months);

        $data['links'] = $this->pagination->create_links();

        if ($page == 0) {
            $have_count = $this->Products_model->record_product_count();
            
            $start_point 		= 0;
            if($have_count > 0) {
	            $start_point 	= "1";
            }
            
            $sh_text = "Showing $start_point to ".count($data['results']).' of '.$this->Products_model->record_product_count().' entries';
        } else {
            $start_sh = $page + 1;
            $end_sh = $page + count($data['results']);
            $sh_text = "Showing $start_sh to $end_sh of ".$this->Products_model->record_product_count().' entries';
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
        $data['lang_name'] = $this->lang->line('name');
        $data['lang_search_product'] = $this->lang->line('search_product');
        $data['lang_add_to_list'] = $this->lang->line('add_to_list');
        $data['lang_submit'] = $this->lang->line('submit');
        $data['lang_receive'] = $this->lang->line('receive');
        $data['lang_view'] = $this->lang->line('view');
        $data['lang_created'] = $this->lang->line('created');
        $data['lang_tax'] = $this->lang->line('tax');
        $data['lang_discount_amount'] = $this->lang->line('discount_amount');
        $data['lang_total'] = $this->lang->line('total');
        $data['lang_totat_payable'] = $this->lang->line('totat_payable');

        $data['lang_product_name'] = $this->lang->line('product_name');
        $data['lang_product_code'] = $this->lang->line('product_code');
        $data['lang_code'] = $this->lang->line('code');
        $data['lang_image'] = $this->lang->line('image');
        $data['lang_category'] = $this->lang->line('category');
        $data['lang_cost'] = $this->lang->line('cost');
        $data['lang_price'] = $this->lang->line('price');
        $data['lang_add_product'] = $this->lang->line('add_product');
        $data['lang_print_price_list'] = $this->lang->line('print_price_list');

        $this->load->view('products_list', $data);
    }

    // AJAX product search (lightweight, for the list view).
    public function ajax_search()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }

        $term = strip_tags((string) $this->input->get('term'));

        $this->db->select('id, code, name, category, purchase_price, retail_price, wholesale_price, exp_date, status');
        if (!empty($term)) {
            $this->db->group_start();
            $this->db->like('name', $term);
            $this->db->or_like('code', $term);
            $this->db->group_end();
        }
        $this->db->order_by('id', 'DESC');
        $this->db->limit(100);
        $products = $this->db->get('products')->result_array();

        $out = array();
        foreach ($products as $p) {
            $cat_name = '';
            $cat = $this->db->get_where('category', array('id' => $p['category']))->row();
            if ($cat) {
                $cat_name = $cat->name;
            }

            $qty = 0;
            $last_update = '';
            $inv = $this->db->query("SELECT COALESCE(SUM(qty), 0) AS qty, MAX(new_qty_date) AS upd FROM inventory WHERE product_code = '".$p['code']."'")->row();
            if ($inv) {
                $qty = (float) $inv->qty;
                $last_update = $inv->upd;
            }

            $out[] = array(
                'id'             => $p['id'],
                'code'           => $p['code'],
                'name'           => $p['name'],
                'category'       => $cat_name,
                'purchase_price' => (float) $p['purchase_price'],
                'retail_price'   => (float) $p['retail_price'],
                'wholesale_price'=> (float) $p['wholesale_price'],
                'exp_date'       => $p['exp_date'],
                'status'         => $p['status'],
                'qty'            => $qty,
                'last_update'    => $last_update,
            );
        }

        $this->db->save_queries = false;

        api_response(true, 'ok', array('products' => $out));
    }

    // JSON payload for the inline "Edit product" modal on the product list.
    // Keeps the list's active search/filter intact (no full page navigation).
    public function product_json()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }

        if (empty($this->session->userdata('user_id'))) {
            api_response(false, 'Not authenticated.', array());
            return;
        }

        // Accept either ?id=<products.id> or ?code=<products.code>.
        $id = (int) $this->input->get('id');
        $code = trim((string) $this->input->get('code'));

        if ($id > 0) {
            $prodData = $this->Constant_model->getDataOneColumn('products', 'id', $id);
        } elseif ($code !== '') {
            $prodData = $this->Constant_model->getDataOneColumn('products', 'code', $code);
        } else {
            $prodData = array();
        }

        if (count($prodData) == 0) {
            api_response(false, 'Product not found.', array());
            return;
        }
        $p = $prodData[0];

        $categories = array();
        foreach ($this->db->get_where('category', array('status' => '1'))->result() as $c) {
            $categories[] = array('id' => (int) $c->id, 'name' => $c->name);
        }

        $safe_code = $this->db->escape_str($p->code);
        $outlets = array();
        foreach ($this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC') as $o) {
            $cur_qty = 0;
            // Sum, not one row: `inventory` may hold several rows per product/outlet.
            $inv = $this->db->query("SELECT COALESCE(SUM(qty), 0) AS qty FROM inventory WHERE product_code = '$safe_code' AND outlet_id = '".(int) $o->id."' ")->row();
            if ($inv) {
                $cur_qty = (float) $inv->qty;
            }
            $outlets[] = array('id' => (int) $o->id, 'name' => $o->name, 'qty' => $cur_qty);
        }

        $setting = $this->db->get_where('site_setting')->row();
        $price_model = isset($setting->price_model) ? $setting->price_model : 'purchase_retail';
        $business_type = $this->Constant_model->get_business_type();

        $this->db->save_queries = false;

        api_response(true, 'ok', array(
            'product' => array(
                'id'               => (int) $p->id,
                'code'             => $p->code,
                'name'             => $p->name,
                'category'         => (string) $p->category,
                'purchase_price'   => (string) $p->purchase_price,
                'retail_price'     => (string) $p->retail_price,
                'wholesale_price'  => isset($p->wholesale_price) ? (string) $p->wholesale_price : '',
                'percentage'       => isset($p->percentage) ? (string) $p->percentage : '',
                'exp_date'         => (string) $p->exp_date,
                'status'           => (string) $p->status,
                'thumbnail'        => isset($p->thumbnail) ? $p->thumbnail : '',
            ),
            'categories'     => $categories,
            'outlets'        => $outlets,
            'show_wholesale' => (($price_model === 'purchase_wholesale_retail') || ($business_type === 'wholesale_distributor')),
            'show_expiry'    => ($this->Constant_model->get_expiry_tracking() || $business_type === 'pharmacy'),
            'show_percentage'=> $this->Constant_model->get_show_percentage(),
            'update_ten'     => ($price_model === 'purchase_retail'),
        ));
    }

    // Add Product;
    public function addproduct()
    {
        if (!$this->Constant_model->require_perm('products.add')) {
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
        $data['lang_search_product'] = $this->lang->line('search_product');
        $data['lang_add_to_list'] = $this->lang->line('add_to_list');
        $data['lang_submit'] = $this->lang->line('submit');
        $data['lang_receive'] = $this->lang->line('receive');
        $data['lang_view'] = $this->lang->line('view');
        $data['lang_created'] = $this->lang->line('created');
        $data['lang_tax'] = $this->lang->line('tax');
        $data['lang_discount_amount'] = $this->lang->line('discount_amount');
        $data['lang_total'] = $this->lang->line('total');
        $data['lang_totat_payable'] = $this->lang->line('totat_payable');

        $data['lang_product_name'] = $this->lang->line('product_name');
        $data['lang_product_code'] = $this->lang->line('product_code');
        $data['lang_code'] = $this->lang->line('code');
        $data['lang_image'] = $this->lang->line('image');
        $data['lang_category'] = $this->lang->line('category');
        $data['lang_cost'] = $this->lang->line('cost');
        $data['lang_price'] = $this->lang->line('price');
        $data['lang_add_product'] = $this->lang->line('add_product');
        $data['lang_select_product_category'] = $this->lang->line('select_product_category');
        $data['lang_purchase_price'] = $this->lang->line('purchase_price');
        $data['lang_retail_price'] = $this->lang->line('retail_price');
        $data['lang_product_image'] = $this->lang->line('product_image');
        $data['lang_browse'] = $this->lang->line('browse');

        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $business_type = $this->Constant_model->get_business_type();
        $price_model   = $paginationData[0]->price_model;
        $data['business_type']  = $business_type;
        $data['price_model']    = $price_model;
        $data['show_wholesale'] = ($price_model === 'purchase_wholesale_retail') || ($business_type === 'wholesale_distributor');
        $data['show_expiry']    = ($this->Constant_model->get_expiry_tracking() || $business_type === 'pharmacy');
        $data['show_percentage'] = $this->Constant_model->get_show_percentage();
        $data['auto_product_code'] = $this->Constant_model->get_auto_product_code();
        $data['outlets'] = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');

        $this->load->view('product_add', $data);
    }

    // Edit Product;
    public function editproduct()
    {
        if (!$this->Constant_model->require_perm('products.edit')) {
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
        $data['lang_search_product'] = $this->lang->line('search_product');
        $data['lang_add_to_list'] = $this->lang->line('add_to_list');
        $data['lang_submit'] = $this->lang->line('submit');
        $data['lang_receive'] = $this->lang->line('receive');
        $data['lang_view'] = $this->lang->line('view');
        $data['lang_created'] = $this->lang->line('created');
        $data['lang_tax'] = $this->lang->line('tax');
        $data['lang_discount_amount'] = $this->lang->line('discount_amount');
        $data['lang_total'] = $this->lang->line('total');
        $data['lang_totat_payable'] = $this->lang->line('totat_payable');

        $data['lang_product_name'] = $this->lang->line('product_name');
        $data['lang_product_code'] = $this->lang->line('product_code');
        $data['lang_code'] = $this->lang->line('code');
        $data['lang_image'] = $this->lang->line('image');
        $data['lang_category'] = $this->lang->line('category');
        $data['lang_cost'] = $this->lang->line('cost');
        $data['lang_price'] = $this->lang->line('price');
        $data['lang_add_product'] = $this->lang->line('add_product');
        $data['lang_select_product_category'] = $this->lang->line('select_product_category');
        $data['lang_purchase_price'] = $this->lang->line('purchase_price');
        $data['lang_retail_price'] = $this->lang->line('retail_price');
        $data['lang_product_image'] = $this->lang->line('product_image');
        $data['lang_browse'] = $this->lang->line('browse');
        $data['lang_edit_product'] = $this->lang->line('edit_product');
        $data['lang_delete_product'] = $this->lang->line('delete_product');
        $data['lang_inventory_by_outlet'] = $this->lang->line('inventory_by_outlet');
        $data['lang_inventory_count'] = $this->lang->line('inventory_count');

        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $business_type = $this->Constant_model->get_business_type();
        $price_model   = $paginationData[0]->price_model;
        $data['business_type']  = $business_type;
        $data['price_model']    = $price_model;
        $data['show_wholesale'] = ($price_model === 'purchase_wholesale_retail') || ($business_type === 'wholesale_distributor');
        $data['show_expiry']    = ($this->Constant_model->get_expiry_tracking() || $business_type === 'pharmacy');
        $data['show_percentage'] = $this->Constant_model->get_show_percentage();
        $data['outlets'] = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');

        $this->load->view('product_edit', $data);
    }

    // Print Label;
    public function print_label()
    {
        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $pagination_limit = $paginationData[0]->pagination;

        $config = array();
        $config['base_url'] = base_url().'products/print_label/';

        $config['display_pages'] = true;
        $config['first_link'] = 'First';

        $config['total_rows'] = $this->Products_model->record_label_count();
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

        $data['results'] = $this->Products_model->fetch_label_data($config['per_page'], $page);

        $data['links'] = $this->pagination->create_links();

        if ($page == 0) {
            $have_count = $this->Products_model->record_label_count();
            $sh_text = 'Showing 1 to '.count($data['results']).' of '.$this->Products_model->record_label_count().' entries';
        } else {
            $start_sh = $page + 1;
            $end_sh = $page + count($data['results']);
            $sh_text = "Showing $start_sh to $end_sh of ".$this->Products_model->record_label_count().' entries';
        }

        $data['displayshowingentries'] = $sh_text;
        $data['lang_print_label_header'] = $this->lang->line('print_label_header');

        $this->load->view('print_label', $data);
    }

    // Search Product;
    public function searchProduct()
    {
        $code = $this->input->get('code');
        $name = $this->input->get('name');
        $category = $this->input->get('category');

        $data['search_code'] = $code;
        $data['search_name'] = $name;
        $data['search_category'] = $category;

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
        $data['lang_search_product'] = $this->lang->line('search_product');
        $data['lang_add_to_list'] = $this->lang->line('add_to_list');
        $data['lang_submit'] = $this->lang->line('submit');
        $data['lang_receive'] = $this->lang->line('receive');
        $data['lang_view'] = $this->lang->line('view');
        $data['lang_created'] = $this->lang->line('created');
        $data['lang_tax'] = $this->lang->line('tax');
        $data['lang_discount_amount'] = $this->lang->line('discount_amount');
        $data['lang_total'] = $this->lang->line('total');
        $data['lang_totat_payable'] = $this->lang->line('totat_payable');

        $data['lang_product_name'] = $this->lang->line('product_name');
        $data['lang_product_code'] = $this->lang->line('product_code');
        $data['lang_code'] = $this->lang->line('code');
        $data['lang_image'] = $this->lang->line('image');
        $data['lang_category'] = $this->lang->line('category');
        $data['lang_cost'] = $this->lang->line('cost');
        $data['lang_price'] = $this->lang->line('price');
        $data['lang_add_product'] = $this->lang->line('add_product');

        $this->load->view('search_product', $data);
    }

    // ****************************** View Page -- END ****************************** //

    // ****************************** Action To Database -- START ****************************** //

    // Delete Product;
    public function deleteProduct()
    {
        if (!$this->Constant_model->require_perm('products.delete')) {
            return;
        }

        $prod_id   = (int) $this->input->post('prod_id');
        $prod_name = trim((string) $this->input->post('prod_name'));

        /*
         * Every dependent table keys on the product CODE (inventory.product_code,
         * product_set_items.product_code, pos_item's view join), yet the delete
         * form on product_edit.php posts only prod_id + prod_name. The old code
         * read `prod_code` from the post anyway, got NULL, and ran
         *   DELETE FROM inventory WHERE product_code IS NULL
         * which matched nothing — so the product vanished and its stock rows
         * stayed behind forever (and a later product re-using that code silently
         * inherited the old quantity).
         *
         * The code is therefore read from the product itself. Never from the
         * request: a posted code could point at a different product's stock.
         */
        $prodRow = $this->Constant_model->getDataOneColumn('products', 'id', $prod_id);

        if (count($prodRow) === 0) {
            $this->session->set_flashdata('alert_msg', array('failure', 'Delete Product', 'This product no longer exists.'));
            redirect(base_url().'products/list_products');
            return;
        }

        $prod_code = (string) $prodRow[0]->code;
        if ($prod_name === '') {
            $prod_name = (string) $prodRow[0]->name;
        }

        // Stock rows have no owner once the product is gone -> remove them first.
        // This is the only table that must be cleared: order_items,
        // purchase_order_items, return_items and suspend_items are HISTORY and are
        // never touched (the printed documents read their own snapshot).
        $this->Constant_model->deleteInvData('inventory', $prod_code);

        $this->Constant_model->deleteData('products', $prod_id);

        $this->session->set_flashdata('alert_msg', array('success', 'Delete Product', "Successfully Deleted Product : $prod_name."));
        redirect(base_url().'products/list_products');
    }

    // Delete Product Category;
    public function deleteproductcategory()
    {
        if (!$this->Constant_model->require_perm('products.category')) {
            return;
        }
        $cat_id = $this->input->post('cat_id');
        $cat_name = $this->input->post('cat_name');

        if ($this->Constant_model->deleteData('category', $cat_id)) {
            $this->session->set_flashdata('alert_msg', array('success', 'Delete Product Category', "Successfully Deleted Product Category : $cat_name."));
            redirect(base_url().'products/product_category');
        }
    }

    // Update Product;
    public function updateProduct()
    {
        if (!$this->Constant_model->require_perm('products.edit')) {
            return;
        }
        $this->load->helper('api');
        $is_ajax = api_requested();

        $id = $this->input->post('id');
        $code = strip_tags($this->input->post('code'));
        $name = strip_tags($this->input->post('name'));
        $category = strip_tags($this->input->post('category'));
        $purchase = strip_tags($this->input->post('purchase'));
        $retail = strip_tags($this->input->post('retail'));
        $percentage = ($this->input->post('percentage') !== null) ? strip_tags($this->input->post('percentage')) : null;
        if ($percentage !== null && !is_numeric($percentage)) {
            $percentage = '0';
        }
        $qty_map = $this->input->post('qty');
		
        $status = strip_tags($this->input->post('status'));

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        if (empty($code)) {
            return $this->product_respond($is_ajax, false, 'Please enter Product Code!');
        } elseif (empty($name)) {
            return $this->product_respond($is_ajax, false, 'Please enter Product Name!');
        } elseif (empty($category)) {
            return $this->product_respond($is_ajax, false, 'Please choose Product Category!');
        } elseif (empty($purchase)) {
            return $this->product_respond($is_ajax, false, 'Please enter Purchase Price!');
        } elseif (empty($retail)) {
            return $this->product_respond($is_ajax, false, 'Please enter Retail Price!');
        } else {
            $temp_fn = isset($_FILES['uploadFile']['name']) ? $_FILES['uploadFile']['name'] : '';
            if (!empty($temp_fn)) {
                $temp_fn_ext = pathinfo($temp_fn, PATHINFO_EXTENSION);

                if (($temp_fn_ext == 'jpg') || ($temp_fn_ext == 'png') || ($temp_fn_ext == 'jpeg')) {
                    if ($_FILES['uploadFile']['size'] > 2048000) {
                        $this->session->set_flashdata('alert_msg', array('failure', 'Update Product', 'Upload file size must be less than 2MB!'));
                        redirect(base_url().'products/editproduct?id='.$id);

                        die();
                    }
                } else {
                    $this->session->set_flashdata('alert_msg', array('failure', 'Update Product', 'Invalid File Format! Please upload JPG, PNG, JPEG File Format for Product Image!'));
                    redirect(base_url().'products/editproduct?id='.$id);

                    die();
                }
            }

            $upd_data = array(
                    'name' => $name,
                    'category' => $category,
                    'purchase_price' => $purchase,
                    'retail_price' => $retail,
                    'wholesale_price' => $this->_posted_decimal('wholesale'),
                    // A blank expiry date is "no expiry", and `exp_date` is a DATE
                    // column: sending '' makes MySQL (strict mode) refuse the whole
                    // save with "Incorrect date value: ''". NULL is the honest value.
                    'exp_date' => $this->_posted_exp_date(),
                    'updated_user_id' => $us_id,
                    'updated_datetime' => $tm,

                    'status' => $status,
            );
            if ($percentage !== null) {
                $upd_data['percentage'] = $percentage;
            }
            $this->Constant_model->updateData('products', $upd_data, $id);

            $outlets = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');
            foreach ($outlets as $outlet) {
                $outlet_id = $outlet->id;
                $add = (is_array($qty_map) && isset($qty_map[$outlet_id])) ? (float) $qty_map[$outlet_id] : 0;
                // Oldest row first: `inventory` may hold several rows for the same
                // product/outlet, and ->row() alone could pick a different row on
                // every call, so the added qty landed on a row nobody reads.
                $inv = $this->db->query("SELECT id, qty FROM inventory WHERE product_code = '$code' AND outlet_id = '$outlet_id' ORDER BY id ASC LIMIT 1")->row();
                if ($inv) {
                    $new_qty = (float) $inv->qty + $add;
                    $this->Constant_model->updateData('inventory', array('qty' => $new_qty), $inv->id);
                } else {
                    $this->Constant_model->insertData('inventory', array('product_code' => $code, 'outlet_id' => $outlet_id, 'qty' => $add));
                }
            }

            $mainPhoto_fn = isset($_FILES['uploadFile']['name']) ? $_FILES['uploadFile']['name'] : '';
            if (!empty($mainPhoto_fn)) {
                $main_ext = pathinfo($mainPhoto_fn, PATHINFO_EXTENSION);
                $mainPhoto_name = $code.".$main_ext";

                // Main Photo -- START;
                $config['upload_path'] = './assets/upload/products/';
                $config['allowed_types'] = 'jpg|png|jpeg';
                $config['file_name'] = $mainPhoto_name;
                $this->load->library('upload', $config);

                if (!$this->upload->do_upload('uploadFile')) {
                    $error = array('error' => $this->upload->display_errors());
                    //print_r($error);
                    //$this->load->view('upload_form', $error);
                    //$this->session->set_flashdata('alert_msg', array('error','warning','Error',"$error"));
                } else {
                    $width_array = array(100, 200);
                    $height_array = array(100, 200);
                    $dir_array = array('xsmall', 'small');

                    $this->load->library('image_lib');

                    for ($i = 0; $i < count($width_array); ++$i) {
                        $config['image_library'] = 'gd2';
                        $config['source_image'] = "./assets/upload/products/$mainPhoto_name";
                        $config['maintain_ratio'] = true;
                        $config['width'] = $width_array[$i];
                        $config['height'] = $height_array[$i];
                        $config['quality'] = '100%';

                        if (!file_exists('./assets/upload/products/'.$dir_array[$i].'/'.$code)) {
                            mkdir('./assets/upload/products/'.$dir_array[$i].'/'.$code, 0777, true);
                        }

                        $config['new_image'] = './assets/upload/products/'.$dir_array[$i].'/'.$code.'/'.$mainPhoto_name;

                        $this->image_lib->clear();
                        $this->image_lib->initialize($config);
                        $this->image_lib->resize();
                    }

                    $this->load->helper('file');
                    $path = './assets/upload/products/'.$mainPhoto_name;

                    if (unlink($path)) {
                    }
                    
                    $upd_file_data = array(
                            'thumbnail' => $mainPhoto_name,
                    );
                    $this->Constant_model->updateData('products', $upd_file_data, $id);
                }
                // Main Photo -- END;
            }// End of File;

            return $this->product_respond($is_ajax, true, "Successfully Updated Product : $name ($code).");
        }
    }

    // Insert New Product;
    public function insertProduct()
    {
        if (!$this->Constant_model->require_perm('products.add')) {
            return;
        }
        $this->load->helper('api');
        $is_ajax = api_requested();

        // Plan limit (stage S9): the plan's max_products is a real limit.
        $this->load->helper('plan');

        if (($plan_block = plan_limit_message('products')) !== null) {
            return $this->product_respond($is_ajax, false, $plan_block);
        }

        $code = strip_tags($this->input->post('code'));
        $name = strip_tags($this->input->post('name'));
        $category = strip_tags($this->input->post('category'));
        $purchase = strip_tags($this->input->post('purchase'));
        $retail = strip_tags($this->input->post('retail'));
        $percentage = ($this->input->post('percentage') !== null) ? strip_tags($this->input->post('percentage')) : '';
        $percentage = (is_numeric($percentage)) ? $percentage : '0';
        $qty_map = $this->input->post('qty');
		
		$item_qty = strip_tags($this->input->post('item_qty'));
        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        // The product code IS the barcode on the packet.
        //
        // A shop buys goods that already carry a manufacturer's barcode and scans it
        // at the till — that number is what the scanner will send, so an invented
        // code would never match the item in the customer's hand. Generating a code
        // only makes sense for a business that makes its own products, which is why
        // it happens ONLY when the shop turned that setting on AND left the field
        // empty. A code the operator scanned or typed is never replaced.
        if (empty($code) && $this->Constant_model->get_auto_product_code()) {
            $code = $this->Constant_model->next_product_code();
        }

        if (empty($code)) {
            return $this->product_respond($is_ajax, false, $this->lang->line('product_code_required'));
        } elseif (!preg_match('#^[a-zA-Z0-9._-]+$#', $code)) {
            // Real barcodes occasionally carry a dash, a dot or an underscore. A
            // slash is still refused: the code becomes a file name for the barcode
            // image and the upload folder.
            return $this->product_respond($is_ajax, false, $this->lang->line('product_code_invalid'));
        } elseif (empty($name)) {
            return $this->product_respond($is_ajax, false, 'Please enter Product Name!');
        } elseif (empty($category)) {
            return $this->product_respond($is_ajax, false, 'Please choose Product Category!');
        } elseif (empty($purchase)) {
            return $this->product_respond($is_ajax, false, 'Please enter Purchase Price!');
        } elseif (empty($retail)) {
            return $this->product_respond($is_ajax, false, 'Please enter Retail Price!');
        } else {
            $temp_fn = isset($_FILES['uploadFile']['name']) ? $_FILES['uploadFile']['name'] : '';
            if (!empty($temp_fn)) {
                $temp_fn_ext = pathinfo($temp_fn, PATHINFO_EXTENSION);

                if (($temp_fn_ext == 'jpg') || ($temp_fn_ext == 'png') || ($temp_fn_ext == 'jpeg')) {
                    if ($_FILES['uploadFile']['size'] > 2048000) {
                        $this->session->set_flashdata('alert_msg', array('failure', 'Add New Product', 'Upload file size must be less than 2MB!'));
                        redirect(base_url().'products/addproduct');

                        die();
                    }
                } else {
                    $this->session->set_flashdata('alert_msg', array('failure', 'Add New Product', 'Invalid File Format! Please upload JPG, PNG, JPEG File Format for Product Image!'));
                    redirect(base_url().'products/addproduct');

                    die();
                }
            }

            $ckPcodeData = $this->Constant_model->getDataOneColumn('products', 'code', "$code");

            if (count($ckPcodeData) == 0) {
                $this->load->library('Barcode39');
                // set Barcode39 object
                $bc = new Barcode39("$code");
                // set text size
                $bc->barcode_text_size = 1;

                // display new barcode
                $bc->draw('./assets/barcode/'.$code.'.gif');

                $ins_data = array(
                        'code' => $code,
                        'name' => $name,
                        'category' => $category,
                        'purchase_price' => $purchase,
                        'retail_price' => $retail,
                        // A blank wholesale box used to reach MySQL as '' and be refused
                        // (error 1366, "Incorrect decimal value") — so a shop that does
                        // not sell wholesale could not save a product at all. Blank
                        // means "no wholesale price", which is 0.
                        'wholesale_price' => $this->_posted_decimal('wholesale'),
                        'percentage' => $percentage,
                        'exp_date' => $this->_posted_exp_date(),
                        'thumbnail' => 'no_image.jpg',
                        'created_user_id' => $us_id,
                        'created_datetime' => $tm,
                        "updated_user_id"	=>	"0",
                        "updated_datetime"	=>	"0000-00-00 00:00:00",
						
                        'status' => '1',
                        // `products.required_qty` and `.suppliers` are NOT NULL with no
                        // default, so leaving them out aborted the insert (error 1364)
                        // after the barcode had already been drawn: the screen showed a
                        // database error and the product was never created.
                        'required_qty' => 0,
                        'suppliers' => '',
                );
				
                $pcode_id = $this->Constant_model->insertDataReturnLastId('products', $ins_data);
				
				$ins_data = array(
                            'product_code' => $code,
                            'outlet_id' => "2",
                            'qty' => (is_array($qty_map) && isset($qty_map['2'])) ? $qty_map['2'] : 0,
                    );
                    $last_inv_id = $this->Constant_model->insertDataReturnLastId('inventory', $this->_inventory_row($ins_data));

                    $outlets = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');
                    foreach ($outlets as $outlet) {
                        $outlet_id = $outlet->id;
                        if ($outlet_id == '2') { continue; }
                        $qty = (is_array($qty_map) && isset($qty_map[$outlet_id])) ? $qty_map[$outlet_id] : 0;
                        $this->Constant_model->insertData('inventory', $this->_inventory_row(array(
                            'product_code' => $code,
                            'outlet_id' => $outlet_id,
                            'qty' => $qty,
                        )));
                    }

                $mainPhoto_fn = isset($_FILES['uploadFile']['name']) ? $_FILES['uploadFile']['name'] : '';
                if (!empty($mainPhoto_fn)) {
                    $main_ext = pathinfo($mainPhoto_fn, PATHINFO_EXTENSION);
                    $mainPhoto_name = $code.".$main_ext";

                    // Main Photo -- START;
                    $config['upload_path'] = './assets/upload/products/';
                    $config['allowed_types'] = 'jpg|png|jpeg';
                    $config['file_name'] = $mainPhoto_name;
                    $this->load->library('upload', $config);

                    if (!$this->upload->do_upload('uploadFile')) {
                        $error = array('error' => $this->upload->display_errors());
                        //print_r($error);
                        //$this->load->view('upload_form', $error);
                        //$this->session->set_flashdata('alert_msg', array('error','warning','Error',"$error"));
                    } else {
                        $width_array = array(100, 200);
                        $height_array = array(100, 200);
                        $dir_array = array('xsmall', 'small');

                        $this->load->library('image_lib');

                        for ($i = 0; $i < count($width_array); ++$i) {
                            $config['image_library'] = 'gd2';
                            $config['source_image'] = "./assets/upload/products/$mainPhoto_name";
                            $config['maintain_ratio'] = true;
                            $config['width'] = $width_array[$i];
                            $config['height'] = $height_array[$i];
                            $config['quality'] = '100%';

                            if (!file_exists('./assets/upload/products/'.$dir_array[$i].'/'.$code)) {
                                mkdir('./assets/upload/products/'.$dir_array[$i].'/'.$code, 0777, true);
                            }

                            $config['new_image'] = './assets/upload/products/'.$dir_array[$i].'/'.$code.'/'.$mainPhoto_name;

                            $this->image_lib->clear();
                            $this->image_lib->initialize($config);
                            $this->image_lib->resize();
                        }

                        $this->load->helper('file');
                        $path = './assets/upload/products/'.$mainPhoto_name;

                        if (unlink($path)) {
                        }

                        $upd_file_data = array(
                                'thumbnail' => $mainPhoto_name,
                        );
                        $this->Constant_model->updateData('products', $upd_file_data, $pcode_id);
                    }
                    // Main Photo -- END;
                }// End of File;

                // Send the user back to the (now empty) Add Product form so the next
                // product can be entered straight away.
                return $this->product_respond($is_ajax, true, "Successfully Added New Product : $name ($code).", base_url().'products/addproduct');
            } else {
                return $this->product_respond($is_ajax, false, "Product Code : $code already exists in the System! Please try another one.");
            }
        }
    }

    // Update Product Category;
    public function updateProductCategory()
    {
        if (!$this->Constant_model->require_perm('products.category')) {
            return;
        }
        $id = $this->input->post('id');
        $category = strip_tags($this->input->post('category'));
        $status = strip_tags($this->input->post('status'));

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        if (empty($category)) {
            $this->session->set_flashdata('alert_msg', array('failure', 'Update Product Category', 'Please enter Product Category Name!'));
            redirect(base_url().'products/editproductcategory?id='.$id);
        } else {
            $update_data = array(
                    'name' => $category,
                    'updated_user_id' => $us_id,
                    'updated_datetime' => $tm,
                    'status' => $status,
            );
            if ($this->Constant_model->updateData('category', $update_data, $id)) {
                $this->session->set_flashdata('alert_msg', array('success', 'Update Product Category', "Successfully Updated Product Category : $category."));
                redirect(base_url().'products/editproductcategory?id='.$id);
            }
        }
    }

    // Insert New Product Category;
    public function insertProductCategory()
    {
        if (!$this->Constant_model->require_perm('products.category')) {
            return;
        }
        $category = strip_tags($this->input->post('category'));

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        if (empty($category)) {
            $this->session->set_flashdata('alert_msg', array('failure', 'New Product Category', 'Please enter New Product Category Name!'));
            redirect(base_url().'products/addproductcategory');
        } else {
            $ins_data = array(
                    'name' 					=> 	$category,
                    'created_user_id' 		=> 	$us_id,
                    'created_datetime' 		=> 	$tm,
                    "updated_user_id"		=>	"0",
                    "updated_datetime"		=>	"0000-00-00 00:00:00",
                    'status' 				=> '1'
            );
            if ($this->Constant_model->insertData('category', $ins_data)) {
                $this->session->set_flashdata('alert_msg', array('success', 'New Product Category', "Successfully Added New Product Category : $category."));
                redirect(base_url().'products/addproductcategory');
            }
        }
    }

    // ****************************** Action To Database -- END ****************************** //

    // Print Price List -- START;
    public function print_price_list()
    {
        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');

        $business_type = $this->Constant_model->get_business_type();
        $price_model   = isset($paginationData[0]->price_model) ? $paginationData[0]->price_model : 'purchase_retail';

        $data['show_wholesale'] = ($price_model === 'purchase_wholesale_retail') || ($business_type === 'wholesale_distributor');
        $data['site_name'] = $paginationData[0]->site_name;
        $data['currency']  = $this->Constant_model->currency_symbol($paginationData[0]->currency);
        $data['date']      = date('Y-m-d');
        $data['results']   = $this->Products_model->fetch_price_list_data();

        $this->load->view('print_price_list', $data);
    }
    // Print Price List -- END;

    // Print Barcode -- START;
    public function printBarcode()
    {
        $pcode = $this->input->get('pcode');

        $ckPcodeData = $this->Constant_model->getDataOneColumn('products', 'code', $pcode);

        if (count($ckPcodeData) == 1) {
            $data['pcode'] = $pcode;
            
            $user_outlet = $this->session->userdata('user_outlet');
            $outlet_name = '';
            
            if (!empty($user_outlet)) {
                $outletDtaData = $this->Constant_model->getDataOneColumn('outlets', 'id', $user_outlet);
                if (count($outletDtaData) > 0) {
                    $outlet_name = $outletDtaData[0]->name;
                }
            }
            
            if (empty($outlet_name)) {
                $settingResult = $this->db->get_where('site_setting');
                $settingData = $settingResult->row();
                $outlet_name = $settingData->site_name;
            }
            $data['outlet_name'] = $outlet_name;
            
            $this->load->view('print_barcode', $data);
        } else {
            $this->session->set_flashdata('alert_msg', array('failure', 'Wrong Product Code', 'Invalid Product Code!!'));
            redirect(base_url().'products/list_products');
        }
    }

    // Print Barcode -- END;
}
