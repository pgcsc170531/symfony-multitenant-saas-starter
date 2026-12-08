<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Stock_take extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('session');
        $this->load->model('Reports_model');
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

    // 1. Landing Page (Lists all previous and current stock takes)
    public function index()
    {   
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
        $data['title'] = 'Stock Take Management';
        $outlet_id = $this->session->userdata('user_outlet');
        
        // Fetch all stock takes for this outlet
        $this->db->order_by('id', 'DESC');
        $data['stock_takes'] = $this->db->get_where('stock_takes', array('outlet_id' => $outlet_id))->result();
        
        $this->load->view('stock_index', $data); // We will create this view next
    }

    // 2. Start a new Stock Take Session
    public function start_new()
    {   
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
        $outlet_id = $this->session->userdata('user_outlet');
        $user_id = $this->session->userdata('user_id');
        $date = date('Y-m-d H:i:s');
        $ref_no = 'ST-' . date('YmdHis'); // Unique Reference

        // Create Header Record
        $ins_data = array(
            'reference_no' => $ref_no,
            'outlet_id' => $outlet_id,
            'status' => 0, // 0 = In Progress
            'created_user_id' => $user_id,
            'created_datetime' => $date
        );
        
        $stock_take_id = $this->Constant_model->insertDataReturnLastId('stock_takes', $ins_data);
        
        redirect(base_url() . 'stock_take/count_interface?id=' . $stock_take_id);
    }

    // 3. The Counting Interface (DataTable with Scanner)
    public function count_interface()
    {    $data['lang_dashboard'] = $this->lang->line('dashboard');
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
        $stock_take_id = $this->input->get('id');
        $data['stock_take_id'] = $stock_take_id;

        // ---- Determine the active outlet for counting ----
        $user_outlet = (int) $this->session->userdata('user_outlet');
        $is_admin = ($user_outlet === 0);

        if ($is_admin) {
            $sel_outlet = (int) $this->input->get('outlet');
            if ($sel_outlet > 0) {
                $this->session->set_userdata('stock_take_outlet', $sel_outlet);
            }
            $active_outlet = (int) $this->session->userdata('stock_take_outlet');
            if ($active_outlet <= 0) {
                $first = $this->db->order_by('id', 'ASC')->get_where('outlets', array('status' => '1'))->row();
                $active_outlet = $first ? (int) $first->id : 0;
                $this->session->set_userdata('stock_take_outlet', $active_outlet);
            }
        } else {
            $active_outlet = $user_outlet;
        }

        $data['is_admin'] = $is_admin;
        $data['active_outlet'] = $active_outlet;
        $data['outlets'] = $this->db->order_by('id', 'ASC')->get_where('outlets', array('status' => '1'))->result();

        // Pre-fetch items already counted in this session.
        $this->db->where('stock_take_id', $stock_take_id);
        $st_items = $this->db->get('stock_take_items')->result();
        $counted = array();
        foreach ($st_items as $itm) {
            $counted[$itm->product_code] = $itm;
        }
        $data['counted'] = $counted;

        // Load active products with current qty for the ACTIVE outlet.
        $this->db->where('status', '1');
        $this->db->order_by('name', 'ASC');
        $products = $this->db->get('products')->result();

        $qty_map = array();
        $qty_rows = $this->db->select('product_code, COALESCE(SUM(qty), 0) AS qty', false)
                             ->where('outlet_id', $active_outlet)
                             ->group_by('product_code')
                             ->get('inventory')->result();
        foreach ($qty_rows as $q) {
            $qty_map[$q->product_code] = (float) $q->qty;
        }
        foreach ($products as $p) {
            $p->current_qty = isset($qty_map[$p->code]) ? $qty_map[$p->code] : 0;
        }
        $data['products'] = $products;

        $this->load->view('count', $data);
    }

    // 4. AJAX Call: Triggered exactly when staff hits "Confirm" on a product row
    public function save_count()
    {
        if (!$this->Constant_model->require_perm('inventory.stock_take')) {
            return;
        }
        $this->load->helper('api');

        $stock_take_id = $this->input->post('stock_take_id');
        $product_code = $this->input->post('product_code');
        $counted_qty = (float) $this->input->post('counted_qty');
        $user_id = $this->session->userdata('user_id');

        // Determine the active outlet (regular user -> their outlet; admin -> selected outlet).
        $user_outlet = (int) $this->session->userdata('user_outlet');
        $active_outlet = $user_outlet;
        if ($active_outlet === 0) {
            $active_outlet = (int) $this->session->userdata('stock_take_outlet');
        }

        // Never let a count land on outlet 0: a session that expired (or a scan
        // sent before the counting screen set the outlet) used to write inventory
        // rows for a non-existent outlet, invisible to every stock screen.
        if ($active_outlet <= 0) {
            $firstOutlet = $this->db->order_by('id', 'ASC')->get_where('outlets', array('status' => '1'))->row();
            $active_outlet = $firstOutlet ? (int) $firstOutlet->id : 0;
            $this->session->set_userdata('stock_take_outlet', $active_outlet);
        }

        // Product cost price (for financial variance value).
        $cost_price = 0;
        $prodData = $this->db->get_where('products', array('code' => $product_code))->row();
        if ($prodData) {
            $cost_price = (float) $prodData->purchase_price;
        }

        $r = $this->_save_count_row($stock_take_id, $product_code, $active_outlet, $counted_qty, $cost_price, $user_id);

        api_response(true, 'Saved', array('outlet_id' => $active_outlet, 'variance' => $r['variance'], 'system_qty' => $r['system_qty']));
    }

    // Save (or update) one stock-take count row for a single outlet.
    // Returns array('system_qty' => ..., 'variance' => ...).
    private function _save_count_row($stock_take_id, $product_code, $outlet_id, $counted_qty, $cost_price, $user_id)
    {
        // LIVE system quantity for THIS outlet at this exact second.
        $system_qty = 0;
        $this->db->select('COALESCE(SUM(qty), 0) AS t', false);
        $this->db->where('product_code', $product_code);
        $this->db->where('outlet_id', $outlet_id);
        $invQty = $this->db->get('inventory')->row();
        if ($invQty) {
            $system_qty = (float) $invQty->t;
        }

        $variance = $counted_qty - $system_qty;
        $variance_value = $variance * $cost_price; // Negative = Loss, Positive = Gain

        $existing = $this->db->get_where('stock_take_items', array('stock_take_id' => $stock_take_id, 'product_code' => $product_code, 'outlet_id' => $outlet_id))->row();

        $row = array(
            'system_qty'         => $system_qty,
            'counted_qty'        => $counted_qty,
            'variance'           => $variance,
            'cost_price'         => $cost_price,
            'variance_value'     => $variance_value,
            'counted_by_user_id' => $user_id,
            'counted_datetime'   => date('Y-m-d H:i:s'),
            'status'             => 1 // 1 = Stock Taken
        );

        if ($existing) {
            $this->db->where('id', $existing->id);
            $this->db->update('stock_take_items', $row);
        } else {
            $row['stock_take_id'] = $stock_take_id;
            $row['product_code']  = $product_code;
            $row['outlet_id']     = $outlet_id;
            $this->db->insert('stock_take_items', $row);
        }

        return array('system_qty' => $system_qty, 'variance' => $variance);
    }

    // 5. Manager clicks "Apply to Live Inventory"
    public function apply_inventory()
    {
        $stock_take_id = $this->input->post('stock_take_id');
        $user_outlet = (int) $this->session->userdata('user_outlet');
        
        // Get all items counted in this session
        $items = $this->db->get_where('stock_take_items', array('stock_take_id' => $stock_take_id, 'status' => 1))->result();

        foreach ($items as $item) {
            // Apply the variance to the outlet it was counted for.
            $item_outlet = (int) $item->outlet_id;
            if ($item_outlet <= 0) {
                $item_outlet = $user_outlet;
            }

            if ($item->variance != 0) {
                // SAFE UPDATE: We ADD the variance to the current live qty, preserving any sales that just happened!
                // ONE row only — `inventory` may hold several rows for the same
                // product/outlet, and an update without an id applied the same
                // variance to every row, multiplying the correction.
                $invRow = $this->db->query(
                    'SELECT id FROM inventory WHERE product_code = ? AND outlet_id = ? ORDER BY id ASC LIMIT 1',
                    array($item->product_code, $item_outlet)
                )->row();

                if ($invRow) {
                    $this->db->set('qty', 'qty + ' . (float)$item->variance, FALSE);
                    $this->db->where('id', $invRow->id);
                    $this->db->update('inventory');
                } else {
                    $this->db->insert('inventory', array(
                        'product_code' => $item->product_code,
                        'outlet_id'    => $item_outlet,
                        'qty'          => (float)$item->variance,
                    ));
                }
            }

            // Mark this item as fully applied
            $this->db->where('id', $item->id);
            $this->db->update('stock_take_items', array('status' => 2)); // 2 = Inventory Updated
        }

        // Mark Header as Closed
        $this->db->where('id', $stock_take_id);
        $this->db->update('stock_takes', array(
            'status' => 1, // 1 = Completed
            'closed_datetime' => date('Y-m-d H:i:s')
        ));

        $this->session->set_flashdata('alert_msg', array('success', 'Success', $this->lang->line('inventory_updated')));
        redirect(base_url() . 'stock_take/index');
    }

    // 6. View Final Report with Financial Loss/Gain
    public function view_report()
    {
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
        $stock_take_id = (int) $this->input->get('id');
        $data['stock_take_id'] = $stock_take_id;

        // Fetch Header Details
        $stock_take = $this->db->get_where('stock_takes', array('id' => $stock_take_id))->row();

        // A report belongs to ONE count. Opening this link without an id — an old
        // bookmark, or a count deleted between the list and the click — used to
        // reach the view with `$stock_take = null` and print three PHP notices
        // (with a full backtrace) over the page. Send the operator back to the
        // list, which is the only place the report can be opened from.
        if (!$stock_take) {
            $this->session->set_flashdata('alert_msg', array(
                'danger',
                $this->lang->line('view_report'),
                $this->lang->line('stock_take_not_found'),
            ));
            redirect(base_url() . 'stock_take/index', 'refresh');
            return;
        }

        $data['stock_take'] = $stock_take;

        // Fetch Items (Joined with products to get names)
        $this->db->select('stock_take_items.*, products.name');
        $this->db->from('stock_take_items');
        $this->db->join('products', 'products.code = stock_take_items.product_code', 'left');
        $this->db->where('stock_take_items.stock_take_id', $stock_take_id);
        $data['items'] = $this->db->get()->result();

        $this->load->view('report', $data);
    }
}
?>