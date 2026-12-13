<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Reports extends CI_Controller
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

    public function index()
    {
        $this->load->view('dashboard', 'refresh');
    }

    // ****************************** View Page -- START ****************************** //

	// Sold By Products Report;
	public function sold_by_products() {
		$siteSettingData 				= $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $siteSetting_dateformat 		= $siteSettingData[0]->datetime_format;
        $siteSetting_currency 			= $this->Constant_model->currency_symbol($siteSettingData[0]->currency);

        if ($siteSetting_dateformat == 'Y-m-d') {
            $dateformat = 'yyyy-mm-dd';
        }
        if ($siteSetting_dateformat == 'Y.m.d') {
            $dateformat = 'yyyy.mm.dd';
        }
        if ($siteSetting_dateformat == 'Y/m/d') {
            $dateformat = 'yyyy/mm/dd';
        }
        if ($siteSetting_dateformat == 'm-d-Y') {
            $dateformat = 'mm-dd-yyyy';
        }
        if ($siteSetting_dateformat == 'm.d.Y') {
            $dateformat = 'mm.dd.yyyy';
        }
        if ($siteSetting_dateformat == 'm/d/Y') {
            $dateformat = 'mm/dd/yyyy';
        }
        if ($siteSetting_dateformat == 'd-m-Y') {
            $dateformat = 'dd-mm-yyyy';
        }
        if ($siteSetting_dateformat == 'd.m.Y') {
            $dateformat = 'dd.mm.yyyy';
        }
        if ($siteSetting_dateformat == 'd/m/Y') {
            $dateformat = 'dd/mm/yyyy';
        }

        $data['site_dateformat'] 				= $siteSetting_dateformat;
        $data['site_currency'] 					= $siteSetting_currency;
        $data['dateformat'] 					= $dateformat;
        
		$data['lang_dashboard'] 				= $this->lang->line('dashboard');
        $data['lang_customers'] 				= $this->lang->line('customers');
        $data['lang_gift_card'] 				= $this->lang->line('gift_card');
        $data['lang_add_gift_card'] 			= $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] 			= $this->lang->line('list_gift_card');
        $data['lang_debit'] 					= $this->lang->line('debit');
        $data['lang_sales'] 					= $this->lang->line('sales');
        $data['lang_today_sales'] 				= $this->lang->line('today_sales');
        $data['lang_opened_bill'] 				= $this->lang->line('opened_bill');
        $data['lang_reports'] 					= $this->lang->line('reports');
        $data['lang_sales_report'] 				= $this->lang->line('sales_report');
        $data['lang_expenses'] 					= $this->lang->line('expenses');
        $data['lang_expenses_category'] 		= $this->lang->line('expenses_category');
        $data['lang_pnl'] 						= $this->lang->line('pnl');
        $data['lang_pnl_report'] 				= $this->lang->line('pnl_report');
        $data['lang_pos'] 						= $this->lang->line('pos');
        $data['lang_return_order'] 				= $this->lang->line('return_order');
        $data['lang_return_order_report'] 		= $this->lang->line('return_order_report');
        $data['lang_inventory'] 				= $this->lang->line('inventory');
        $data['lang_products'] 					= $this->lang->line('products');
        $data['lang_list_products'] 			= $this->lang->line('list_products');
        $data['lang_print_product_label'] 		= $this->lang->line('print_product_label');
        $data['lang_product_category'] 			= $this->lang->line('product_category');
        $data['lang_purchase_order'] 			= $this->lang->line('purchase_order');
        $data['lang_setting'] 					= $this->lang->line('setting');
        $data['lang_outlets'] 					= $this->lang->line('outlets');
        $data['lang_users'] 					= $this->lang->line('users');
        $data['lang_suppliers'] 				= $this->lang->line('suppliers');
        $data['lang_system_setting'] 			= $this->lang->line('system_setting');
        $data['lang_payment_methods'] 			= $this->lang->line('payment_methods');
        $data['lang_logout'] 					= $this->lang->line('logout');
        $data['lang_point_of_sales'] 			= $this->lang->line('point_of_sales');
        $data['lang_amount'] 					= $this->lang->line('amount');
        $data['lang_monthly_sales_outlet'] 		= $this->lang->line('monthly_sales_outlet');
        $data['lang_no_match_found'] 			= $this->lang->line('no_match_found');
        $data['lang_create_return_order'] 		= $this->lang->line('create_return_order');

        $data['lang_action'] 					= $this->lang->line('action');
        $data['lang_edit']	 					= $this->lang->line('edit');
        $data['lang_status'] 					= $this->lang->line('status');
        $data['lang_add'] 						= $this->lang->line('add');
        $data['lang_back'] 						= $this->lang->line('back');
        $data['lang_update'] 					= $this->lang->line('update');
        $data['lang_active'] 					= $this->lang->line('active');
        $data['lang_inactive'] 					= $this->lang->line('inactive');
        $data['lang_name'] 						= $this->lang->line('name');
        $data['lang_search_product'] 			= $this->lang->line('search_product');
        $data['lang_add_to_list'] 				= $this->lang->line('add_to_list');
        $data['lang_submit'] 					= $this->lang->line('submit');
        $data['lang_receive'] 					= $this->lang->line('receive');
        $data['lang_view'] 						= $this->lang->line('view');
        $data['lang_created'] 					= $this->lang->line('created');
        $data['lang_tax'] 						= $this->lang->line('tax');
        $data['lang_discount_amount'] 			= $this->lang->line('discount_amount');
        $data['lang_total'] 					= $this->lang->line('total');
        $data['lang_totat_payable'] 			= $this->lang->line('totat_payable');
        $data['lang_discount'] 					= $this->lang->line('discount');
        $data['lang_sale_id']		 			= $this->lang->line('sale_id');
        $data['lang_tax_total'] 				= $this->lang->line('tax_total');
        $data['lang_export_to_excel'] 			= $this->lang->line('export_to_excel');
        $data['lang_type'] 						= $this->lang->line('type');
        $data['lang_print'] 					= $this->lang->line('print');

        $data['lang_product_name'] 				= $this->lang->line('product_name');
        $data['lang_product_code'] 				= $this->lang->line('product_code');
        $data['lang_previous_sales'] 			= $this->lang->line('previous_sales');
        $data['lang_customer'] 					= $this->lang->line('customer');
        $data['lang_per_item_price'] 			= $this->lang->line('per_item_price');
        $data['lang_total_items'] 				= $this->lang->line('total_items');
        $data['lang_sub_total'] 				= $this->lang->line('sub_total');
        $data['lang_grand_total'] 				= $this->lang->line('grand_total');
        $data['lang_paid_amt'] 					= $this->lang->line('paid_amt');
        $data['lang_return_change'] 			= $this->lang->line('return_change');
        $data['lang_paid_by'] 					= $this->lang->line('paid_by');
        $data['lang_date'] 						= $this->lang->line('date');
        $data['lang_products'] 					= $this->lang->line('products');
        $data['lang_quantity'] 					= $this->lang->line('quantity');

        $data['lang_all_outlets'] 				= $this->lang->line('all_outlets');
        $data['lang_choose_outlet'] 			= $this->lang->line('choose_outlet');
        $data['lang_choose_paid_by'] 			= $this->lang->line('choose_paid_by');
        $data['lang_all'] 						= $this->lang->line('all');
        $data['lang_start_date'] 				= $this->lang->line('start_date');
        $data['lang_end_date'] 					= $this->lang->line('end_date');
        $data['lang_get_report'] 				= $this->lang->line('get_report');
        $data['lang_outlets'] 					= $this->lang->line('outlets');
        $data['lang_choose_outlet'] 			= $this->lang->line('choose_outlet');
        $data['lang_all_outlets'] 				= $this->lang->line('all_outlets');

        // Load Inventory Model for closing stock calculation
        $this->load->model('Inventory_model');
        
        $this->load->view("sold_product_report", $data);
	}

    // AJAX: sold-by-products report rows + summary as JSON.
    public function sold_by_products_json()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }

        $url_start = $this->input->get('start_date');
        $url_end   = $this->input->get('end_date');
        $url_outlet = $this->input->get('outlet');
        $url_paid_by = $this->input->get('paid');
        $url_include_unsold = $this->input->get('include_unsold');

        if (empty($url_start)) {
            $url_start = date('Y-m-d');
        }
        if (empty($url_end)) {
            $url_end = date('Y-m-d');
        }
        if (empty($url_outlet)) {
            $url_outlet = '-';
        }
        if (empty($url_paid_by)) {
            $url_paid_by = '-';
        }

        $start_dtm = date('Y-m-d', strtotime($url_start)).' 00:00:00';
        $end_dtm   = date('Y-m-d', strtotime($url_end)).' 23:59:59';

        // Sale person filter (same as the old view — filters created_user_id).
        if ($url_paid_by == '-') {
            $paid_sort = ' AND created_user_id > 0 ';
        } else {
            $paid_sort = " AND created_user_id = '$url_paid_by' ";
        }

        $this->load->model('Inventory_model');

        // Product list
        $pcodeArray = array();
        if ($url_include_unsold == '1') {
            if ($url_outlet == '-') {
                $invResult = $this->db->query('SELECT DISTINCT product_code FROM inventory ORDER BY product_code ASC');
            } else {
                $invResult = $this->db->query("SELECT DISTINCT product_code FROM inventory WHERE outlet_id = '$url_outlet' ORDER BY product_code ASC");
            }
        } else {
            $invResult = $this->db->query("SELECT DISTINCT product_code FROM order_items WHERE created_datetime >= '$start_dtm' AND created_datetime <= '$end_dtm' AND status = '1' $paid_sort ORDER BY id DESC ");
        }

        $invData = $invResult->result();
        for ($oit = 0; $oit < count($invData); $oit++) {
            $pcode = $invData[$oit]->product_code;
            if (!in_array("$pcode", $pcodeArray)) {
                array_push($pcodeArray, $pcode);
            }
        }
        unset($invData);
        unset($invResult);

        $opening_date = date('Y-m-d', strtotime($url_start.' -1 day'));

        $number_invoice = 0;
        $invCountResult = $this->db->query("SELECT id FROM orders WHERE created_datetime >= '$start_dtm' AND created_datetime <= '$end_dtm' $paid_sort AND status = '1' ");
        $invCountData   = $invCountResult->result();
        $number_invoice = count($invCountData);
        unset($invCountData);
        unset($invCountResult);

        $rows = array();
        for ($p = 0; $p < count($pcodeArray); $p++) {
            $pcode = $pcodeArray[$p];

            $pname = '-';
            $retail_price = 0;
            $prodDtaResult = $this->db->query("SELECT * FROM products WHERE code = '$pcode' ");
            $prodDtaRows   = $prodDtaResult->num_rows();
            if ($prodDtaRows == 1) {
                $prodDtaData  = $prodDtaResult->result();
                $pname        = $prodDtaData[0]->name;
                $retail_price = $prodDtaData[0]->retail_price;
                unset($prodDtaData);
            }
            unset($prodDtaRows);
            unset($prodDtaResult);

            if ($url_outlet == '-') {
                $opening_qty = 0;
                $closing_qty = 0;
                $outletListData = $this->Constant_model->getDataAll('outlets', 'id', 'ASC');
                foreach ($outletListData as $outletItem) {
                    $opening_qty += $this->Inventory_model->get_stock_at_date($pcode, $outletItem->id, $opening_date);
                    $closing_qty += $this->Inventory_model->get_stock_at_date($pcode, $outletItem->id, $url_end);
                }
                $inv_qty_opening = $opening_qty;
                $inv_qty_closing = $closing_qty;
            } else {
                $inv_qty_opening = $this->Inventory_model->get_stock_at_date($pcode, $url_outlet, $opening_date);
                $inv_qty_closing = $this->Inventory_model->get_stock_at_date($pcode, $url_outlet, $url_end);
            }

            $total_sold_qty = 0;
            $soldItemResult = $this->db->query("SELECT qty FROM order_items WHERE product_code = '$pcode' AND created_datetime >= '$start_dtm' AND created_datetime <= '$end_dtm' $paid_sort AND status = '1' ");
            $soldItemData   = $soldItemResult->result();
            for ($s = 0; $s < count($soldItemData); $s++) {
                $total_sold_qty += $soldItemData[$s]->qty;
            }
            unset($soldItemData);
            unset($soldItemResult);

            $total_returned_qty = 0;
            $returnItemResult = $this->db->query("SELECT ri.qty FROM return_items ri INNER JOIN orders o ON ri.order_id = o.id WHERE ri.product_code = '$pcode' AND o.created_datetime >= '$start_dtm' AND o.created_datetime <= '$end_dtm' $paid_sort");
            $returnItemData   = $returnItemResult->result();
            for ($r = 0; $r < count($returnItemData); $r++) {
                $total_returned_qty += $returnItemData[$r]->qty;
            }
            unset($returnItemData);
            unset($returnItemResult);

            $final_qty_sold = $total_sold_qty - $total_returned_qty;
            $total_amount   = $final_qty_sold * $retail_price;

            $rows[] = array(
                'name'          => $pname,
                'status'        => ($final_qty_sold > 0) ? 'SOLD' : 'NOT SOLD',
                'opening'       => number_format($inv_qty_opening, 2),
                'closing'       => number_format($inv_qty_closing, 2),
                'sold_qty'      => number_format($total_sold_qty, 2),
                'returned_qty'  => number_format($total_returned_qty, 2),
                'final_qty'     => number_format($final_qty_sold, 2),
                'unit_price'    => number_format($retail_price, 2),
                'total_amount'  => number_format($total_amount, 2),
            );
        }

        // ---- summary ----
        $alltotal = 0;
        $orderResult = $this->db->query("SELECT * FROM orders WHERE created_datetime >= '$start_dtm' AND created_datetime <= '$end_dtm' $paid_sort");
        $orderData   = $orderResult->result();
        foreach ($orderData as $data) {
            $alltotal += $data->grandtotal;
        }
        unset($orderData);
        unset($orderResult);

        $dine_in = 0;
        $orderResultDine_in = $this->db->query("SELECT * FROM orders WHERE created_datetime >= '$start_dtm' AND created_datetime <= '$end_dtm'");
        $orderData_dine = $orderResultDine_in->result();
        foreach ($orderData_dine as $data) {
            $dine_in += $data->grandtotal;
        }
        unset($orderData_dine);
        unset($orderResultDine_in);

        $select_user = '';
        if ($url_paid_by != '-' && $url_paid_by != '') {
            $getCostResult = $this->db->query("SELECT fullname FROM users WHERE id = '$url_paid_by' ");
            $getCostData   = $getCostResult->result();
            if (count($getCostData) > 0) {
                $select_user = $getCostData[0]->fullname;
            }
            unset($getCostData);
            unset($getCostResult);
        } else {
            $select_user = 'All Users';
        }

        api_response(true, 'ok', array(
            'rows' => $rows,
            'summary' => array(
                'printed_on'  => date('d-m-Y H:i:s'),
                'sales_total' => number_format($dine_in, 2),
                'user_label'  => $select_user.' ( Total Sales )',
                'user_total'  => number_format($alltotal, 2),
                'completed'   => $number_invoice,
            ),
        ));
    }
	
	public function retail_sales() {
		$siteSettingData 				= $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $siteSetting_dateformat 		= $siteSettingData[0]->datetime_format;
        $siteSetting_currency 			= $this->Constant_model->currency_symbol($siteSettingData[0]->currency);

        if ($siteSetting_dateformat == 'Y-m-d') {
            $dateformat = 'yyyy-mm-dd';
        }
        if ($siteSetting_dateformat == 'Y.m.d') {
            $dateformat = 'yyyy.mm.dd';
        }
        if ($siteSetting_dateformat == 'Y/m/d') {
            $dateformat = 'yyyy/mm/dd';
        }
        if ($siteSetting_dateformat == 'm-d-Y') {
            $dateformat = 'mm-dd-yyyy';
        }
        if ($siteSetting_dateformat == 'm.d.Y') {
            $dateformat = 'mm.dd.yyyy';
        }
        if ($siteSetting_dateformat == 'm/d/Y') {
            $dateformat = 'mm/dd/yyyy';
        }
        if ($siteSetting_dateformat == 'd-m-Y') {
            $dateformat = 'dd-mm-yyyy';
        }
        if ($siteSetting_dateformat == 'd.m.Y') {
            $dateformat = 'dd.mm.yyyy';
        }
        if ($siteSetting_dateformat == 'd/m/Y') {
            $dateformat = 'dd/mm/yyyy';
        }

        $data['site_dateformat'] 				= $siteSetting_dateformat;
        $data['site_currency'] 					= $siteSetting_currency;
        $data['dateformat'] 					= $dateformat;
        
		$data['lang_dashboard'] 				= $this->lang->line('dashboard');
        $data['lang_customers'] 				= $this->lang->line('customers');
        $data['lang_gift_card'] 				= $this->lang->line('gift_card');
        $data['lang_add_gift_card'] 			= $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] 			= $this->lang->line('list_gift_card');
        $data['lang_debit'] 					= $this->lang->line('debit');
        $data['lang_sales'] 					= $this->lang->line('sales');
        $data['lang_today_sales'] 				= $this->lang->line('today_sales');
        $data['lang_opened_bill'] 				= $this->lang->line('opened_bill');
        $data['lang_reports'] 					= $this->lang->line('reports');
        $data['lang_sales_report'] 				= $this->lang->line('sales_report');
        $data['lang_expenses'] 					= $this->lang->line('expenses');
        $data['lang_expenses_category'] 		= $this->lang->line('expenses_category');
        $data['lang_pnl'] 						= $this->lang->line('pnl');
        $data['lang_pnl_report'] 				= $this->lang->line('pnl_report');
        $data['lang_pos'] 						= $this->lang->line('pos');
        $data['lang_return_order'] 				= $this->lang->line('return_order');
        $data['lang_return_order_report'] 		= $this->lang->line('return_order_report');
        $data['lang_inventory'] 				= $this->lang->line('inventory');
        $data['lang_products'] 					= $this->lang->line('products');
        $data['lang_list_products'] 			= $this->lang->line('list_products');
        $data['lang_print_product_label'] 		= $this->lang->line('print_product_label');
        $data['lang_product_category'] 			= $this->lang->line('product_category');
        $data['lang_purchase_order'] 			= $this->lang->line('purchase_order');
        $data['lang_setting'] 					= $this->lang->line('setting');
        $data['lang_outlets'] 					= $this->lang->line('outlets');
        $data['lang_users'] 					= $this->lang->line('users');
        $data['lang_suppliers'] 				= $this->lang->line('suppliers');
        $data['lang_system_setting'] 			= $this->lang->line('system_setting');
        $data['lang_payment_methods'] 			= $this->lang->line('payment_methods');
        $data['lang_logout'] 					= $this->lang->line('logout');
        $data['lang_point_of_sales'] 			= $this->lang->line('point_of_sales');
        $data['lang_amount'] 					= $this->lang->line('amount');
        $data['lang_monthly_sales_outlet'] 		= $this->lang->line('monthly_sales_outlet');
        $data['lang_no_match_found'] 			= $this->lang->line('no_match_found');
        $data['lang_create_return_order'] 		= $this->lang->line('create_return_order');

        $data['lang_action'] 					= $this->lang->line('action');
        $data['lang_edit']	 					= $this->lang->line('edit');
        $data['lang_status'] 					= $this->lang->line('status');
        $data['lang_add'] 						= $this->lang->line('add');
        $data['lang_back'] 						= $this->lang->line('back');
        $data['lang_update'] 					= $this->lang->line('update');
        $data['lang_active'] 					= $this->lang->line('active');
        $data['lang_inactive'] 					= $this->lang->line('inactive');
        $data['lang_name'] 						= $this->lang->line('name');
        $data['lang_search_product'] 			= $this->lang->line('search_product');
        $data['lang_add_to_list'] 				= $this->lang->line('add_to_list');
        $data['lang_submit'] 					= $this->lang->line('submit');
        $data['lang_receive'] 					= $this->lang->line('receive');
        $data['lang_view'] 						= $this->lang->line('view');
        $data['lang_created'] 					= $this->lang->line('created');
        $data['lang_tax'] 						= $this->lang->line('tax');
        $data['lang_discount_amount'] 			= $this->lang->line('discount_amount');
        $data['lang_total'] 					= $this->lang->line('total');
        $data['lang_totat_payable'] 			= $this->lang->line('totat_payable');
        $data['lang_discount'] 					= $this->lang->line('discount');
        $data['lang_sale_id']		 			= $this->lang->line('sale_id');
        $data['lang_tax_total'] 				= $this->lang->line('tax_total');
        $data['lang_export_to_excel'] 			= $this->lang->line('export_to_excel');
        $data['lang_type'] 						= $this->lang->line('type');
        $data['lang_print'] 					= $this->lang->line('print');

        $data['lang_product_name'] 				= $this->lang->line('product_name');
        $data['lang_product_code'] 				= $this->lang->line('product_code');
        $data['lang_previous_sales'] 			= $this->lang->line('previous_sales');
        $data['lang_customer'] 					= $this->lang->line('customer');
        $data['lang_per_item_price'] 			= $this->lang->line('per_item_price');
        $data['lang_total_items'] 				= $this->lang->line('total_items');
        $data['lang_sub_total'] 				= $this->lang->line('sub_total');
        $data['lang_grand_total'] 				= $this->lang->line('grand_total');
        $data['lang_paid_amt'] 					= $this->lang->line('paid_amt');
        $data['lang_return_change'] 			= $this->lang->line('return_change');
        $data['lang_paid_by'] 					= $this->lang->line('paid_by');
        $data['lang_date'] 						= $this->lang->line('date');
        $data['lang_products'] 					= $this->lang->line('products');
        $data['lang_quantity'] 					= $this->lang->line('quantity');

        $data['lang_all_outlets'] 				= $this->lang->line('all_outlets');
        $data['lang_choose_outlet'] 			= $this->lang->line('choose_outlet');
        $data['lang_choose_paid_by'] 			= $this->lang->line('choose_paid_by');
        $data['lang_all'] 						= $this->lang->line('all');
        $data['lang_start_date'] 				= $this->lang->line('start_date');
        $data['lang_end_date'] 					= $this->lang->line('end_date');
        $data['lang_get_report'] 				= $this->lang->line('get_report');
        
        $this->load->view("retail_sales", $data);
	}

    // AJAX: retail sales report (products sold in date range) as JSON.
    public function retail_sales_json()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }

        $url_start = $this->input->get('start_date');
        $url_end   = $this->input->get('end_date');

        if (empty($url_start)) $url_start = date('Y-m-d');
        if (empty($url_end))   $url_end   = date('Y-m-d');

        $start_dtm = date('Y-m-d', strtotime($url_start)).' 00:00:00';
        $end_dtm   = date('Y-m-d', strtotime($url_end)).' 23:59:59';

        $pcodeArray = array();
        $ordItemResult = $this->db->query("SELECT DISTINCT product_code FROM order_items WHERE created_datetime >= '$start_dtm' AND created_datetime <= '$end_dtm' AND status = '1' ORDER BY id DESC ");
        $ordItemData = $ordItemResult->result();
        for ($oit = 0; $oit < count($ordItemData); $oit++) {
            $pc = $ordItemData[$oit]->product_code;
            if (!in_array("$pc", $pcodeArray)) {
                array_push($pcodeArray, $pc);
            }
        }
        unset($ordItemData);
        unset($ordItemResult);

        $rows = array();
        $total_retail_sales = 0;
        for ($p = 0; $p < count($pcodeArray); $p++) {
            $pcode = $pcodeArray[$p];

            $pname = '-';
            $pcat_name = '-';
            $retail_price = 0;
            $prodDtaResult = $this->db->query("SELECT * FROM products WHERE code = '$pcode' ");
            $prodDtaRows   = $prodDtaResult->num_rows();
            if ($prodDtaRows == 1) {
                $prodDtaData  = $prodDtaResult->result();
                $pname        = $prodDtaData[0]->name;
                $retail_price = $prodDtaData[0]->retail_price;
                $pcat_id      = $prodDtaData[0]->category;
                unset($prodDtaData);

                $catNameResult = $this->db->query("SELECT name FROM category WHERE id = '$pcat_id' ");
                $catNameRows   = $catNameResult->num_rows();
                if ($catNameRows == 1) {
                    $catNameData = $catNameResult->result();
                    $pcat_name   = $catNameData[0]->name;
                    unset($catNameData);
                }
                unset($catNameRows);
                unset($catNameResult);
            }
            unset($prodDtaRows);
            unset($prodDtaResult);

            $total_sold_qty = 0;
            $soldItemResult = $this->db->query("SELECT qty FROM order_items WHERE product_category = '9' AND product_code = '$pcode' AND created_datetime >= '$start_dtm' AND created_datetime <= '$end_dtm' AND status = '1'");
            $soldItemData   = $soldItemResult->result();
            for ($s = 0; $s < count($soldItemData); $s++) {
                $total_sold_qty += $soldItemData[$s]->qty;
            }
            unset($soldItemData);
            unset($soldItemResult);

            if ($total_sold_qty > 0) {
                $total_amount = $total_sold_qty * $retail_price;
                $total_retail_sales += $total_amount;
                $rows[] = array(
                    'name'         => $pname,
                    'sold_qty'     => number_format($total_sold_qty, 2),
                    'unit_price'   => number_format($retail_price, 2),
                    'total_amount' => number_format($total_amount, 2),
                    'category'     => $pcat_name,
                );
            }
        }

        api_response(true, 'ok', array(
            'rows'  => $rows,
            'total' => number_format($total_retail_sales, 2),
        ));
    }

    // View Sales Report;
    public function sales_report()
    {
        $siteSettingData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $siteSetting_dateformat = $siteSettingData[0]->datetime_format;
        $siteSetting_currency = $this->Constant_model->currency_symbol($siteSettingData[0]->currency);

        if ($siteSetting_dateformat == 'Y-m-d') {
            $dateformat = 'yyyy-mm-dd';
        }
        if ($siteSetting_dateformat == 'Y.m.d') {
            $dateformat = 'yyyy.mm.dd';
        }
        if ($siteSetting_dateformat == 'Y/m/d') {
            $dateformat = 'yyyy/mm/dd';
        }
        if ($siteSetting_dateformat == 'm-d-Y') {
            $dateformat = 'mm-dd-yyyy';
        }
        if ($siteSetting_dateformat == 'm.d.Y') {
            $dateformat = 'mm.dd.yyyy';
        }
        if ($siteSetting_dateformat == 'm/d/Y') {
            $dateformat = 'mm/dd/yyyy';
        }
        if ($siteSetting_dateformat == 'd-m-Y') {
            $dateformat = 'dd-mm-yyyy';
        }
        if ($siteSetting_dateformat == 'd.m.Y') {
            $dateformat = 'dd.mm.yyyy';
        }
        if ($siteSetting_dateformat == 'd/m/Y') {
            $dateformat = 'dd/mm/yyyy';
        }

        $data['site_dateformat'] = $siteSetting_dateformat;
        $data['site_currency'] = $siteSetting_currency;
        $data['dateformat'] = $dateformat;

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
        $data['lang_discount'] = $this->lang->line('discount');
        $data['lang_sale_id'] = $this->lang->line('sale_id');
        $data['lang_tax_total'] = $this->lang->line('tax_total');
        $data['lang_export_to_excel'] = $this->lang->line('export_to_excel');
        $data['lang_type'] = $this->lang->line('type');
        $data['lang_print'] = $this->lang->line('print');

        $data['lang_product_name'] = $this->lang->line('product_name');
        $data['lang_product_code'] = $this->lang->line('product_code');
        $data['lang_previous_sales'] = $this->lang->line('previous_sales');
        $data['lang_customer'] = $this->lang->line('customer');
        $data['lang_per_item_price'] = $this->lang->line('per_item_price');
        $data['lang_total_items'] = $this->lang->line('total_items');
        $data['lang_sub_total'] = $this->lang->line('sub_total');
        $data['lang_grand_total'] = $this->lang->line('grand_total');
        $data['lang_paid_amt'] = $this->lang->line('paid_amt');
        $data['lang_return_change'] = $this->lang->line('return_change');
        $data['lang_paid_by'] = $this->lang->line('paid_by');
        $data['lang_date'] = $this->lang->line('date');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_quantity'] = $this->lang->line('quantity');

        $data['lang_all_outlets'] = $this->lang->line('all_outlets');
        $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
        $data['lang_choose_paid_by'] = $this->lang->line('choose_paid_by');
        $data['lang_all'] = $this->lang->line('all');
        $data['lang_sales_person'] = $this->lang->line('sales_person');
        $data['lang_start_date'] = $this->lang->line('start_date');
        $data['lang_end_date'] = $this->lang->line('end_date');
        $data['lang_get_report'] = $this->lang->line('get_report');

        $this->load->view('sales_report', $data);
    }

    // AJAX: return the sales report rows + summary totals as JSON.
    public function sales_report_json()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }

        $siteSettingData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $site_dateformat = $siteSettingData[0]->datetime_format;

        // Dates arrive as native <input type="date"> values (Y-m-d).
        $url_start    = $this->input->get('start_date');
        $url_end      = $this->input->get('end_date');
        $url_outlet   = $this->input->get('outlet');
        $url_paid_by  = $this->input->get('paid');
        $url_user     = $this->input->get('user');

        if (empty($url_start)) {
            $url_start = date('Y-m-d');
        }
        if (empty($url_end)) {
            $url_end = date('Y-m-d');
        }
        if (empty($url_outlet)) {
            $url_outlet = '-';
        }
        if (empty($url_paid_by)) {
            $url_paid_by = '-';
        }
        if (empty($url_user)) {
            $url_user = '-';
        }

        $start_date = date('Y-m-d', strtotime($url_start)).' 00:00:00';
        $end_date   = date('Y-m-d', strtotime($url_end)).' 23:59:59';

        // ---- paid filter (same logic as the old view) ----
        $paid_sort = '';
        if ($url_paid_by != '-' && $url_paid_by != '') {
            $ordPayResult = $this->db->query("SELECT order_id FROM order_payments WHERE created_datetime >= '$start_date' AND created_datetime <= '$end_date' AND payment_method_id = '$url_paid_by' ");
            $ordPayData   = $ordPayResult->result();
            for ($k = 0; $k < count($ordPayData); $k++) {
                $paid_sort .= "id = '".$ordPayData[$k]->order_id."' || ";
            }
            unset($ordPayData);
            unset($ordPayResult);

            if (strlen($paid_sort) > 0) {
                $paid_sort = trim($paid_sort, '|| ');
                $paid_sort = '('.$paid_sort.') AND ';
            }
        }

        // ---- outlet filter ----
        if ($url_outlet == '-') {
            $outlet_sort = ' AND outlet_id > 0 ';
        } else {
            $outlet_sort = " AND outlet_id = '$url_outlet' ";
        }

        // ---- sale person (user) filter ----
        if ($url_user == '-') {
            $user_sort = ' AND created_user_id > 0 ';
        } else {
            $user_sort = " AND created_user_id = '$url_user' ";
        }

        // ---- main orders ----
        $rows = array();
        $total_sub_amt     = 0;
        $total_disc_amt    = 0;
        $total_grand_amt   = 0;
        $total_paidAmount  = 0;
        $total_Debit_amt   = 0;
        $total_cash_hand   = 0;

        // Sales AND returns: a return is a document in its own right, so it belongs
        // in the table (a Returns figure with no visible line is unreadable). Its
        // value never enters the sales totals — `status` decides which pot it hits.
        $orderResult = $this->db->query("SELECT * FROM orders WHERE $paid_sort ordered_datetime >= '$start_date' AND ordered_datetime <= '$end_date' AND status IN ('1','2') $outlet_sort $user_sort ORDER BY ordered_datetime DESC ");
        $orderData   = $orderResult->result();

        for ($od = 0; $od < count($orderData); ++$od) {
            $order_id        = $orderData[$od]->id;
            $order_dtm       = date("$site_dateformat H:i A", strtotime($orderData[$od]->ordered_datetime));
            $subTotal        = $orderData[$od]->subtotal;
            $paidAmount      = $orderData[$od]->paid_amt;
            $disc            = $orderData[$od]->discount_total;
            $op_id           = $orderData[$od]->created_user_id;
            $cheque_numb     = $orderData[$od]->cheque_number;
            $cust_name       = $orderData[$od]->customer_name;
            $cust_mobile     = $orderData[$od]->customer_mobile;
            $payment_method_name = $orderData[$od]->payment_method_name;
            $order_type      = $orderData[$od]->status;

            $total_sub_amt    += $subTotal;
            if ($order_type == '1') {
                // Sales totals only. Returns are reported by sales_returns_total().
                $total_disc_amt   += $disc;
                $total_grand_amt  += $orderData[$od]->grandtotal;
                $total_paidAmount += $paidAmount;
            }
            $total_Debit_amt   = $total_paidAmount - $total_sub_amt;
            $total_cash_hand   = $total_paidAmount;

            $staff_name = '';
            $staffData  = $this->Constant_model->getDataOneColumn('users', 'id', $op_id);
            if (count($staffData) > 0) {
                $staff_name = $staffData[0]->fullname;
            }

            $payment_list = '-';
            if ($order_type == '1') {
                $payment_name_list = '';
                $ordPayResult = $this->db->query("SELECT * FROM order_payments WHERE order_id = '$order_id' ORDER BY id ");
                $ordPayData   = $ordPayResult->result();
                for ($op = 0; $op < count($ordPayData); $op++) {
                    $payment_name_list .= $ordPayData[$op]->payment_method_name.', ';
                }
                unset($ordPayData);
                unset($ordPayResult);

                if (strlen($payment_name_list) > 0) {
                    $payment_list = trim($payment_name_list, ', ');
                } else {
                    // A credit sale writes NO payment row — nothing was received —
                    // so the column used to read "-" and looked like missing data.
                    // Name the method the cashier chose instead ("Debit"), which is
                    // exactly what the customer owes.
                    $payment_list = !empty($payment_method_name) ? $payment_method_name : '-';
                }
            } elseif ($order_type == '2') {
                $payment_list = $payment_method_name;
                if (!empty($cheque_numb)) {
                    $payment_list .= " (Cheque No. : $cheque_numb)";
                }
            }

            $receipt_url = '';
            if ($order_type == '1') {
                $receipt_url = base_url().'pos/view_invoice?id='.$order_id;
            } elseif ($order_type == '2') {
                $receipt_url = base_url().'returnorder/printReturn?return_id='.$order_id;
            }

            $rows[] = array(
                'date'        => $order_dtm,
                'sale_id'     => $order_id,
                'customer'    => $cust_name,
                'mobile'      => $cust_mobile,
                'payment'     => $payment_list,
                'subtotal'    => number_format($subTotal, 2),
                'discount'    => number_format($disc, 2, '.', ''),
                'staff'       => $staff_name,
                'receipt_url' => $receipt_url,
                'type_code'   => $order_type,
            );
        }
        unset($orderData);
        unset($orderResult);

        // ---- money buckets (single definition in Constant_model) ----
        // paid + debit == total sales of the period, always. Repayments against an
        // OLD balance are not sales money and are not mixed in here: they have
        // their own page (Repayment List) and their own total.
        $mix = $this->Constant_model->sales_payment_totals($start_date, $end_date, $url_outlet, $url_user);
        $return_total  = $this->Constant_model->sales_returns_total($start_date, $end_date, $url_outlet, $url_user);

        $paid_total  = $mix['paid'];
        $debit_total = $mix['debit'];
        $bucket_sum  = $paid_total + $debit_total;

        api_response(true, 'ok', array(
            'rows' => $rows,
            'totals' => array(
                'discount_total'      => number_format($total_disc_amt, 2),
                'total_amount'        => number_format($total_grand_amt, 2),
                'total_cash'          => number_format($mix['cash'], 2),
                'total_transfer'      => number_format($mix['transfer'], 2),
                'total_pos'           => number_format($mix['pos'], 2),
                'total_deposit_used'  => number_format($mix['deposit_used'], 2),
                'total_other'         => number_format($mix['other'], 2),
                'total_paid'          => number_format($paid_total, 2),
                'total_debit'         => number_format($debit_total, 2),
                'total_return'        => number_format($return_total, 2),
                'reconciles'          => (abs($bucket_sum - (float) $total_grand_amt) < 0.05) ? 1 : 0,
            ),
        ));
    }

    // ****************************** View Page -- END ****************************** //

    // ****************************** Export Excel -- START ****************************** //
    public function exportSalesReport()
    {
        $report = $this->input->get('report');
        $url_start = $this->input->get('start_date');
        $url_end = $this->input->get('end_date');
        $url_outlet = $this->input->get('outlet');
        $url_paid_by = $this->input->get('paid');
        $url_user = $this->input->get('user');

        $siteSettingData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $site_dateformat = $siteSettingData[0]->datetime_format;
        $site_currency = $this->Constant_model->currency_symbol($siteSettingData[0]->currency);

        $this->load->library('excel');

        require_once './application/third_party/PHPExcel.php';
        require_once './application/third_party/PHPExcel/IOFactory.php';

        // Create new PHPExcel object
        $objPHPExcel = new PHPExcel();

        $default_border = array(
            'style' => PHPExcel_Style_Border::BORDER_THIN,
            'color' => array('rgb' => '000000'),
        );

        $acc_default_border = array(
            'style' => PHPExcel_Style_Border::BORDER_THIN,
            'color' => array('rgb' => 'c7c7c7'),
        );
        $outlet_style_header = array(
            'font' => array(
                'color' => array('rgb' => '000000'),
                'size' => 10,
                'name' => 'Arial',
                'bold' => true,
            ),
        );
        $top_header_style = array(
            'borders' => array(
                'bottom' => $default_border,
                'left' => $default_border,
                'top' => $default_border,
                'right' => $default_border,
            ),
            'fill' => array(
                'type' => PHPExcel_Style_Fill::FILL_SOLID,
                'color' => array('rgb' => 'ffff03'),
            ),
            'font' => array(
                'color' => array('rgb' => '000000'),
                'size' => 15,
                'name' => 'Arial',
                'bold' => true,
            ),
            'alignment' => array(
                'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER,
                'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER,
            ),
        );
        $style_header = array(
            'borders' => array(
                'bottom' => $default_border,
                'left' => $default_border,
                'top' => $default_border,
                'right' => $default_border,
            ),
            'fill' => array(
                'type' => PHPExcel_Style_Fill::FILL_SOLID,
                'color' => array('rgb' => 'ffff03'),
            ),
            'font' => array(
                'color' => array('rgb' => '000000'),
                'size' => 12,
                'name' => 'Arial',
                'bold' => true,
            ),
            'alignment' => array(
                'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER,
                'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_LEFT,
            ),
        );
        $account_value_style_header = array(
            'borders' => array(
                'bottom' => $default_border,
                'left' => $default_border,
                'top' => $default_border,
                'right' => $default_border,
            ),
            'font' => array(
                'color' => array('rgb' => '000000'),
                'size' => 12,
                'name' => 'Arial',
            ),
            'alignment' => array(
                'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER,
                'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_LEFT,
            ),
        );
        $text_align_style = array(
            'alignment' => array(
                'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER,
                'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER,
            ),
            'borders' => array(
                'bottom' => $default_border,
                'left' => $default_border,
                'top' => $default_border,
                'right' => $default_border,
            ),
            'fill' => array(
                'type' => PHPExcel_Style_Fill::FILL_SOLID,
                'color' => array('rgb' => 'ffff03'),
            ),
            'font' => array(
                'color' => array('rgb' => '000000'),
                'size' => 12,
                'name' => 'Arial',
                'bold' => true,
            ),
        );

        $lang_sales_report = $this->lang->line('sales_report');
        $lang_date = $this->lang->line('date');
        $lang_sale_id = $this->lang->line('sale_id');
        $lang_type = $this->lang->line('type');
        $lang_outlet_name = $this->lang->line('outlet_name');
        $lang_cust_name = $this->lang->line('customer_name');
        $lang_total_items = $this->lang->line('total_items');
        $lang_sub_total = $this->lang->line('sub_total');
        $lang_tax = $this->lang->line('tax');
        $lang_grand_total = $this->lang->line('grand_total');
        $lang_total = $this->lang->line('total');
        $lang_payment = $this->lang->line('payment');

        $objPHPExcel->setActiveSheetIndex(0)->mergeCells('A1:G1');
        $objPHPExcel->getActiveSheet()->setCellValue('A1', "$lang_sales_report");

        $objPHPExcel->getActiveSheet()->getStyle('A1')->applyFromArray($top_header_style);
        $objPHPExcel->getActiveSheet()->getStyle('B1')->applyFromArray($top_header_style);
        $objPHPExcel->getActiveSheet()->getStyle('C1')->applyFromArray($top_header_style);
        $objPHPExcel->getActiveSheet()->getStyle('D1')->applyFromArray($top_header_style);
        $objPHPExcel->getActiveSheet()->getStyle('E1')->applyFromArray($top_header_style);
        $objPHPExcel->getActiveSheet()->getStyle('F1')->applyFromArray($top_header_style);
        $objPHPExcel->getActiveSheet()->getStyle('G1')->applyFromArray($top_header_style);

        $objPHPExcel->getActiveSheet()->setCellValue('A2', "$lang_date");
        $objPHPExcel->getActiveSheet()->setCellValue('B2', "$lang_sale_id");
        $objPHPExcel->getActiveSheet()->setCellValue('C2', "$lang_outlet_name");
        $objPHPExcel->getActiveSheet()->setCellValue('D2', "$lang_payment");
        $objPHPExcel->getActiveSheet()->setCellValue('E2', "$lang_sub_total ($site_currency)");
        $objPHPExcel->getActiveSheet()->setCellValue('F2', "$lang_tax ($site_currency)");
        $objPHPExcel->getActiveSheet()->setCellValue('G2', "$lang_grand_total ($site_currency)");

        $objPHPExcel->getActiveSheet()->getStyle('A2')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('B2')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('C2')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('D2')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('E2')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('F2')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('G2')->applyFromArray($style_header);

        $objPHPExcel->getActiveSheet()->getColumnDimension('A')->setWidth(25);
        $objPHPExcel->getActiveSheet()->getColumnDimension('B')->setWidth(20);
        $objPHPExcel->getActiveSheet()->getColumnDimension('C')->setWidth(20);
        $objPHPExcel->getActiveSheet()->getColumnDimension('D')->setWidth(20);
        $objPHPExcel->getActiveSheet()->getColumnDimension('E')->setWidth(20);
        $objPHPExcel->getActiveSheet()->getColumnDimension('F')->setWidth(20);
        $objPHPExcel->getActiveSheet()->getColumnDimension('G')->setWidth(20);

        $objPHPExcel->getActiveSheet()->getRowDimension('1')->setRowHeight(30);

        $jj 				= 3;
        $total_sub_amt 		= 0;
        $total_tax_amt 		= 0;
        $total_grand_amt 	= 0;

        $start_date 		= $url_start.' 00:00:00';
        $end_date 			= $url_end.' 23:59:59';

        
        $paid_sort 			= '';
        if($url_paid_by != '-') {
	        
	        $ordPayResult 	= $this->db->query("SELECT order_id FROM order_payments WHERE created_datetime >= '$start_date' AND created_datetime <= '$end_date' AND payment_method_id = '$url_paid_by' ");
	        $ordPayData 	= $ordPayResult->result();
	        for($k = 0; $k < count($ordPayData); $k++) {
		        $ordPay_order_id 	= $ordPayData[$k]->order_id;
		        
		        $paid_sort 			.= "id = '$ordPay_order_id' || ";
		        
		        unset($ordPay_order_id);
	        }
	        unset($ordPayData);
	        unset($ordPayResult);
	        
	        if(strlen($paid_sort) > 0) {
		        $paid_sort 			= trim($paid_sort, "|| ");
		        $paid_sort 			= "($paid_sort) AND ";
	        }
        }
        
        

        $outlet_sort = '';
        if ($url_outlet == '-') {
            $outlet_sort = ' AND outlet_id > 0 ';
        } else {
            $outlet_sort = " AND outlet_id = '$url_outlet' ";
        }

        $user_sort = '';
        if ($url_user == '-' || $url_user == '') {
            $user_sort = ' AND created_user_id > 0 ';
        } else {
            $user_sort = " AND created_user_id = '$url_user' ";
        }

        $orderResult = $this->db->query("SELECT * FROM orders WHERE $paid_sort ordered_datetime >= '$start_date' AND ordered_datetime <= '$end_date' AND status = '1' $outlet_sort $user_sort ORDER BY ordered_datetime DESC ");
        $orderRows = $orderResult->num_rows();
        if ($orderRows > 0) {
            $orderData = $orderResult->result();
            for ($od = 0; $od < count($orderData); ++$od) {
                $order_id 				= $orderData[$od]->id;
                $order_dtm 				= date("$site_dateformat H:i A", strtotime($orderData[$od]->ordered_datetime));
                $outlet_id 				= $orderData[$od]->outlet_id;
                $subTotal 				= $orderData[$od]->subtotal;
                $tax 					= $orderData[$od]->tax;
                $grandTotal 			= $orderData[$od]->grandtotal;
                $pay_method_id			= $orderData[$od]->payment_method;
                $payment_method_name 	= $orderData[$od]->payment_method_name;
                $cheque_numb 			= $orderData[$od]->cheque_number;
                $order_type 			= $orderData[$od]->status;
                $outlet_name 			= $orderData[$od]->outlet_name;

                if (!empty($cheque_numb)) {
                    $payment_method_name = $payment_method_name." (Cheque No. : $cheque_numb)";
                }

                $objPHPExcel->getActiveSheet()->setCellValue("A$jj", "$order_dtm");
                $objPHPExcel->getActiveSheet()->setCellValue("B$jj", "$order_id");
                $objPHPExcel->getActiveSheet()->setCellValue("C$jj", "$outlet_name");
                
                if($order_type == "1") {
	                
	                $payment_name_list		= "";
	            	$ordPayResult 			= $this->db->query("SELECT * FROM order_payments WHERE order_id = '$order_id' ORDER BY id ");
					$ordPayData 			= $ordPayResult->result();
					for($op = 0; $op < count($ordPayData); $op++) {
						$ordPay_name 		= $ordPayData[$op]->payment_method_name;
						$payment_name_list	.= $ordPay_name.", ";
						unset($ordPay_name);
					}
					unset($ordPayData);
					unset($ordPayResult);
					
					if(strlen($payment_name_list) > 0) {
						$payment_name_list 	= trim($payment_name_list, ", ");
					} else {
						$payment_name_list 	= "-";
					}
					
	                $objPHPExcel->getActiveSheet()->setCellValue("D$jj", "$payment_name_list");
                } else if ($order_type == "2") {
	                $objPHPExcel->getActiveSheet()->setCellValue("D$jj", "$payment_method_name");
                }
                
                $objPHPExcel->getActiveSheet()->setCellValue("E$jj", "$subTotal");
                $objPHPExcel->getActiveSheet()->setCellValue("F$jj", "$tax");
                $objPHPExcel->getActiveSheet()->setCellValue("G$jj", "$grandTotal");

                $objPHPExcel->getActiveSheet()->getStyle("A$jj")->applyFromArray($account_value_style_header);
                $objPHPExcel->getActiveSheet()->getStyle("B$jj")->applyFromArray($account_value_style_header);
                $objPHPExcel->getActiveSheet()->getStyle("C$jj")->applyFromArray($account_value_style_header);
                $objPHPExcel->getActiveSheet()->getStyle("D$jj")->applyFromArray($account_value_style_header);
                $objPHPExcel->getActiveSheet()->getStyle("E$jj")->applyFromArray($account_value_style_header);
                $objPHPExcel->getActiveSheet()->getStyle("F$jj")->applyFromArray($account_value_style_header);
                $objPHPExcel->getActiveSheet()->getStyle("G$jj")->applyFromArray($account_value_style_header);

                $total_sub_amt += $subTotal;
                $total_tax_amt += $tax;
                $total_grand_amt += $grandTotal;

                unset($order_dtm);
                unset($outlet_id);
                unset($subTotal);
                unset($tax);
                unset($grandTotal);
                unset($pay_method_id);

                ++$jj;
            }
            unset($orderData);
        }
        unset($orderResult);
        unset($orderRows);

        $objPHPExcel->setActiveSheetIndex(0)->mergeCells("A$jj:D$jj");
        $objPHPExcel->getActiveSheet()->setCellValue("A$jj", "$lang_total");
        $objPHPExcel->getActiveSheet()->setCellValue("E$jj", "$total_sub_amt");
        $objPHPExcel->getActiveSheet()->setCellValue("F$jj", "$total_tax_amt");
        $objPHPExcel->getActiveSheet()->setCellValue("G$jj", "$total_grand_amt");

        $objPHPExcel->getActiveSheet()->getStyle("A$jj")->applyFromArray($text_align_style);
        $objPHPExcel->getActiveSheet()->getStyle("B$jj")->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle("C$jj")->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle("D$jj")->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle("E$jj")->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle("F$jj")->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle("G$jj")->applyFromArray($style_header);

        $objPHPExcel->getActiveSheet()->getRowDimension("$jj")->setRowHeight(30);

        // Redirect output to a client’s web browser (Excel5)
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Sales_Report.xls"');
        header('Cache-Control: max-age=0');
        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
        $objWriter->save('php://output');
    }
    
    public function exportSoldByModelReport() {
	    if(isset($_GET["url_start"]) && isset($_GET["url_end"])) {
		    $url_start 		= strip_tags($this->input->get("url_start"));
		    $url_end 		= strip_tags($this->input->get("url_end"));
		    
		    $pcodeArray 	= array();
			$start_dtm 		= $url_start." 00:00:00";
			$end_dtm 		= $url_end." 23:59:59";
			
			$ordItemResult 	= $this->db->query("SELECT DISTINCT product_code FROM order_items WHERE created_datetime >= '$start_dtm' AND created_datetime <= '$end_dtm' AND status = '1' ORDER BY id DESC ");
			$ordItemData 	= $ordItemResult->result();
			for($oit = 0; $oit < count($ordItemData); $oit++) {
				$ordItem_pcode 		= $ordItemData[$oit]->product_code;
				
				if(in_array("$ordItem_pcode", $pcodeArray)) {
					
				} else {
					array_push($pcodeArray, $ordItem_pcode);
				}
				
				unset($ordItem_pcode);
			}
			unset($ordItemData);
			unset($ordItemResult);
		    
		    
		    
		    
		    $siteSettingData 	= $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
	        $site_dateformat 	= $siteSettingData[0]->datetime_format;
		    
		    $this->load->library('excel');
			require_once './application/third_party/PHPExcel.php';
	        require_once './application/third_party/PHPExcel/IOFactory.php';
	
	        // Create new PHPExcel object
	        $objPHPExcel = new PHPExcel();
	
	        $default_border = array(
	            'style' => PHPExcel_Style_Border::BORDER_THIN,
	            'color' => array('rgb' => '000000'),
	        );
	
	        $acc_default_border = array(
	            'style' => PHPExcel_Style_Border::BORDER_THIN,
	            'color' => array('rgb' => 'c7c7c7'),
	        );
	        $outlet_style_header = array(
	            'font' => array(
	                'color' => array('rgb' => '000000'),
	                'size' => 10,
	                'name' => 'Arial',
	                'bold' => true,
	            ),
	        );
	        $top_header_style = array(
	            'borders' => array(
	                'bottom' => $default_border,
	                'left' => $default_border,
	                'top' => $default_border,
	                'right' => $default_border,
	            ),
	            'fill' => array(
	                'type' => PHPExcel_Style_Fill::FILL_SOLID,
	                'color' => array('rgb' => 'ffff03'),
	            ),
	            'font' => array(
	                'color' => array('rgb' => '000000'),
	                'size' => 15,
	                'name' => 'Arial',
	                'bold' => true,
	            ),
	            'alignment' => array(
	                'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER,
	                'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER,
	            ),
	        );
	        $style_header = array(
	            'borders' => array(
	                'bottom' => $default_border,
	                'left' => $default_border,
	                'top' => $default_border,
	                'right' => $default_border,
	            ),
	            'fill' => array(
	                'type' => PHPExcel_Style_Fill::FILL_SOLID,
	                'color' => array('rgb' => 'ffff03'),
	            ),
	            'font' => array(
	                'color' => array('rgb' => '000000'),
	                'size' => 12,
	                'name' => 'Arial',
	                'bold' => true,
	            ),
	            'alignment' => array(
	                'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER,
	                'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_LEFT,
	            ),
	        );
	        $account_value_style_header = array(
	            'borders' => array(
	                'bottom' => $default_border,
	                'left' => $default_border,
	                'top' => $default_border,
	                'right' => $default_border,
	            ),
	            'font' => array(
	                'color' => array('rgb' => '000000'),
	                'size' => 12,
	                'name' => 'Arial',
	            ),
	            'alignment' => array(
	                'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER,
	                'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_LEFT,
	            ),
	        );
	        $text_align_style = array(
	            'alignment' => array(
	                'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER,
	                'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER,
	            ),
	            'borders' => array(
	                'bottom' => $default_border,
	                'left' => $default_border,
	                'top' => $default_border,
	                'right' => $default_border,
	            ),
	            'fill' => array(
	                'type' => PHPExcel_Style_Fill::FILL_SOLID,
	                'color' => array('rgb' => 'ffff03'),
	            ),
	            'font' => array(
	                'color' => array('rgb' => '000000'),
	                'size' => 12,
	                'name' => 'Arial',
	                'bold' => true,
	            ),
	        );
	        
	        $lang_sold_by_model_title 		= $this->lang->line("sold_by_product_report_title");
	        $lang_product_code 				= $this->lang->line("product_code");
	        $lang_product_name 				= $this->lang->line("product_name");
	        $lang_product_cat_name 			= $this->lang->line("product_category");
	        $lang_total_sold_qty 			= $this->lang->line("sold_by_product_sold_qty");
	        $lang_total 					= $this->lang->line("total");
	        $lang_no_match_found 			= $this->lang->line("no_match_found");
	        
		    $objPHPExcel->setActiveSheetIndex(0)->mergeCells('A1:D1');
			$objPHPExcel->getActiveSheet()->setCellValue('A1', "$lang_sold_by_model_title");
			
			$objPHPExcel->getActiveSheet()->getStyle('A1')->applyFromArray($top_header_style);
	        $objPHPExcel->getActiveSheet()->getStyle('B1')->applyFromArray($top_header_style);
	        $objPHPExcel->getActiveSheet()->getStyle('C1')->applyFromArray($top_header_style);
	        $objPHPExcel->getActiveSheet()->getStyle('D1')->applyFromArray($top_header_style);
	        
	        $objPHPExcel->getActiveSheet()->getRowDimension('1')->setRowHeight(30);
	        
	        $objPHPExcel->getActiveSheet()->setCellValue('A2', "$lang_product_code");
	        $objPHPExcel->getActiveSheet()->setCellValue('B2', "$lang_product_name");
	        $objPHPExcel->getActiveSheet()->setCellValue('C2', "$lang_product_cat_name");
	        $objPHPExcel->getActiveSheet()->setCellValue('D2', "$lang_total_sold_qty");
	        
	        $objPHPExcel->getActiveSheet()->getStyle('A2')->applyFromArray($style_header);
	        $objPHPExcel->getActiveSheet()->getStyle('B2')->applyFromArray($style_header);
	        $objPHPExcel->getActiveSheet()->getStyle('C2')->applyFromArray($style_header);
	        $objPHPExcel->getActiveSheet()->getStyle('D2')->applyFromArray($style_header);
	        
	        $objPHPExcel->getActiveSheet()->getRowDimension('2')->setRowHeight(30);
	        
	        $objPHPExcel->getActiveSheet()->getColumnDimension('A')->setWidth(25);
	        $objPHPExcel->getActiveSheet()->getColumnDimension('B')->setWidth(25);
	        $objPHPExcel->getActiveSheet()->getColumnDimension('C')->setWidth(25);
	        $objPHPExcel->getActiveSheet()->getColumnDimension('D')->setWidth(25);
			
			$jj 						= 3;
			if(count($pcodeArray) > 0) {
				$all_total_qty 			= 0;
				
				for($p = 0; $p < count($pcodeArray); $p++) {
					$pcode 				= $pcodeArray[$p];
					
					$pname 				= "-";
					$pcat_name 			= "-";
					$prodDtaResult		= $this->db->query("SELECT * FROM products WHERE code = '$pcode' ");
					$prodDtaRows 		= $prodDtaResult->num_rows();
					if($prodDtaRows == 1) {
						$prodDtaData	= $prodDtaResult->result();
						$pname 			= $prodDtaData[0]->name;
						$pcat_id 		= $prodDtaData[0]->category;
						unset($prodDtaData);
						
						$catNameResult	= $this->db->query("SELECT name FROM category WHERE id = '$pcat_id' ");
						$catNameRows 	= $catNameResult->num_rows();
						if($catNameRows == 1) {
							$catNameData= $catNameResult->result();
							$pcat_name	= $catNameData[0]->name;
							unset($catNameData);
						}
						unset($catNameRows);
						unset($catNameResult);
					}
					unset($prodDtaRows);
					unset($prodDtaResult);
					
					$total_sold_qty 	= 0;
					$soldItemResult 	= $this->db->query("SELECT qty FROM order_items WHERE product_code = '$pcode' AND created_datetime >= '$start_dtm' AND created_datetime <= '$end_dtm' AND status = '1' ");
					$soldItemData 		= $soldItemResult->result();
					for($s = 0; $s < count($soldItemData); $s++) {
						$soldItem_qty	= $soldItemData[$s]->qty;
						
						$total_sold_qty += $soldItem_qty;
						
						unset($soldItem_qty);
					}
					unset($soldItemData);
					unset($soldItemResult);
					
					$objPHPExcel->getActiveSheet()->setCellValue("A$jj", "$pcode");
	                $objPHPExcel->getActiveSheet()->setCellValue("B$jj", "$pname");
	                $objPHPExcel->getActiveSheet()->setCellValue("C$jj", "$pcat_name");
	                $objPHPExcel->getActiveSheet()->setCellValue("D$jj", "$total_sold_qty");
	                
	                $objPHPExcel->getActiveSheet()->getStyle("A$jj")->applyFromArray($account_value_style_header);
	                $objPHPExcel->getActiveSheet()->getStyle("B$jj")->applyFromArray($account_value_style_header);
	                $objPHPExcel->getActiveSheet()->getStyle("C$jj")->applyFromArray($account_value_style_header);
	                $objPHPExcel->getActiveSheet()->getStyle("D$jj")->applyFromArray($account_value_style_header);
					
					$objPHPExcel->getActiveSheet()->getRowDimension("$jj")->setRowHeight(25);
					
					$all_total_qty 		+= $total_sold_qty;
					
					$jj++;
				}
				
				$objPHPExcel->setActiveSheetIndex(0)->mergeCells("A$jj:C$jj");
				$objPHPExcel->getActiveSheet()->setCellValue("A$jj", "$lang_total");
				$objPHPExcel->getActiveSheet()->setCellValue("D$jj", "$all_total_qty");
				
				$objPHPExcel->getActiveSheet()->getStyle("A$jj")->applyFromArray($style_header);
		        $objPHPExcel->getActiveSheet()->getStyle("B$jj")->applyFromArray($style_header);
		        $objPHPExcel->getActiveSheet()->getStyle("C$jj")->applyFromArray($style_header);
		        $objPHPExcel->getActiveSheet()->getStyle("D$jj")->applyFromArray($style_header);
				
				$objPHPExcel->getActiveSheet()->getRowDimension("$jj")->setRowHeight(25);
			} else {
				$objPHPExcel->setActiveSheetIndex(0)->mergeCells("A$jj:D$jj");
				$objPHPExcel->getActiveSheet()->setCellValue("A$jj", "$lang_no_match_found");
				
				$objPHPExcel->getActiveSheet()->getStyle("A$jj")->applyFromArray($account_value_style_header);
		        $objPHPExcel->getActiveSheet()->getStyle("B$jj")->applyFromArray($account_value_style_header);
		        $objPHPExcel->getActiveSheet()->getStyle("C$jj")->applyFromArray($account_value_style_header);
		        $objPHPExcel->getActiveSheet()->getStyle("D$jj")->applyFromArray($account_value_style_header);
				
				$objPHPExcel->getActiveSheet()->getRowDimension("$jj")->setRowHeight(25);
			}
		    
		    // Redirect output to a client’s web browser (Excel5)
	        header('Content-Type: application/vnd.ms-excel');
	        header('Content-Disposition: attachment;filename="Sold_By_Model_Report.xls"');
	        header('Cache-Control: max-age=0');
	        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
	        $objWriter->save('php://output');
	    }
    }
    // ****************************** Export Excel -- END ****************************** //

    // In application/controllers/Reports.php

    public function daily_stock()
    {
        // 1. Setup Permissions/Auth (Based on your code style)
        $siteSettingData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $data['site_currency'] = $this->Constant_model->currency_symbol($siteSettingData[0]->currency);
        $data['site_dateformat'] = $siteSettingData[0]->datetime_format;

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
        $data['lang_discount'] = $this->lang->line('discount');
        $data['lang_sale_id'] = $this->lang->line('sale_id');
        $data['lang_tax_total'] = $this->lang->line('tax_total');
        $data['lang_export_to_excel'] = $this->lang->line('export_to_excel');
        $data['lang_type'] = $this->lang->line('type');
        $data['lang_print'] = $this->lang->line('print');

        $data['lang_product_name'] = $this->lang->line('product_name');
        $data['lang_product_code'] = $this->lang->line('product_code');
        $data['lang_previous_sales'] = $this->lang->line('previous_sales');
        $data['lang_customer'] = $this->lang->line('customer');
        $data['lang_per_item_price'] = $this->lang->line('per_item_price');
        $data['lang_total_items'] = $this->lang->line('total_items');
        $data['lang_sub_total'] = $this->lang->line('sub_total');
        $data['lang_grand_total'] = $this->lang->line('grand_total');
        $data['lang_paid_amt'] = $this->lang->line('paid_amt');
        $data['lang_return_change'] = $this->lang->line('return_change');
        $data['lang_paid_by'] = $this->lang->line('paid_by');
        $data['lang_date'] = $this->lang->line('date');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_quantity'] = $this->lang->line('quantity');

        $data['lang_all_outlets'] = $this->lang->line('all_outlets');
        $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
        $data['lang_choose_paid_by'] = $this->lang->line('choose_paid_by');
        $data['lang_all'] = $this->lang->line('all');
        $data['lang_start_date'] = $this->lang->line('start_date');
        $data['lang_end_date'] = $this->lang->line('end_date');
        $data['lang_get_report'] = $this->lang->line('get_report');
        
        // 2. Get Input Data
        $selected_date = $this->input->get('search_date');
        $outlet_id     = $this->input->get('outlet_id');

        // Default to today if not set
        if (empty($selected_date)) {
            $selected_date = date('Y-m-d');
        }
        if (empty($outlet_id)) {
            // Default to first outlet
            $outlet_id = 1; 
        }

        // 3. Fetch Data
        $data['selected_date'] = $selected_date;
        $data['selected_outlet'] = $outlet_id;
        
        // Get all products that exist in inventory
        $this->db->select('products.code, products.name, products.retail_price, inventory.qty as current_qty');
        $this->db->from('inventory');
        $this->db->join('products', 'products.code = inventory.product_code');
        
        // If specific outlet selected, filter by it. Otherwise get all
        if ($outlet_id != '-') {
            $this->db->where('inventory.outlet_id', $outlet_id);
        }
        
        $data['products'] = $this->db->get()->result();

        // Load Model
        $this->load->model('Inventory_model');

        // 4. Load View
        $data['lang_dashboard'] = 'Dashboard';
        $data['lang_reports']   = 'Reports';
        
        $this->load->view('daily_stock_report', $data);
    }

    // AJAX: daily stock history report as JSON.
    public function daily_stock_json()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }

        $siteSettingData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $site_currency   = $this->Constant_model->currency_symbol($siteSettingData[0]->currency);

        $selected_date = $this->input->get('search_date');
        $outlet_id     = $this->input->get('outlet_id');

        if (empty($selected_date)) $selected_date = date('Y-m-d');
        if (empty($outlet_id))     $outlet_id = '-';

        $this->load->model('Inventory_model');

        // Aggregate current stock per product (one row per product).
        $this->db->select('product_code, SUM(qty) AS total_qty');
        if ($outlet_id != '-') {
            $this->db->where('outlet_id', $outlet_id);
        }
        $this->db->group_by('product_code');
        $invRows = $this->db->get('inventory')->result();

        $current_qty_map = array();
        $codes = array();
        foreach ($invRows as $inv) {
            $current_qty_map[$inv->product_code] = (float) $inv->total_qty;
            $codes[] = $inv->product_code;
        }

        $outletListData = $this->Constant_model->getDataAll('outlets', 'id', 'ASC');

        $rows = array();
        $total_value = 0;

        if (!empty($codes)) {
            $this->db->where_in('code', $codes);
            $this->db->order_by('name', 'ASC');
            $products = $this->db->get('products')->result();

            foreach ($products as $row) {
                $code = $row->code;
                $current_qty = isset($current_qty_map[$code]) ? $current_qty_map[$code] : 0;

                if ($outlet_id == '-') {
                    $history_qty = 0;
                    foreach ($outletListData as $outletItem) {
                        $history_qty += $this->Inventory_model->get_stock_at_date($code, $outletItem->id, $selected_date);
                    }
                } else {
                    $history_qty = $this->Inventory_model->get_stock_at_date($code, $outlet_id, $selected_date);
                }

                $row_value = $history_qty * (float) $row->retail_price;
                $total_value += $row_value;

                $rows[] = array(
                    'name'        => $row->name,
                    'price'       => number_format($row->retail_price, 2),
                    'current_qty' => number_format($current_qty, 2),
                    'history_qty' => number_format($history_qty, 2),
                    'value'       => number_format($row_value, 2),
                );
            }
        }

        api_response(true, 'ok', array(
            'rows'        => $rows,
            'total_value' => number_format($total_value, 2),
            'currency'    => $site_currency,
            'date_label'  => date('d M Y', strtotime($selected_date)),
            'date_short'  => date('d-M', strtotime($selected_date)),
        ));
    }

    public function product_movement() {
		$siteSettingData 				= $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $siteSetting_dateformat 		= $siteSettingData[0]->datetime_format;
        $siteSetting_currency 			= $this->Constant_model->currency_symbol($siteSettingData[0]->currency);

        if ($siteSetting_dateformat == 'Y-m-d') {
            $dateformat = 'yyyy-mm-dd';
        }
        if ($siteSetting_dateformat == 'Y.m.d') {
            $dateformat = 'yyyy.mm.dd';
        }
        if ($siteSetting_dateformat == 'Y/m/d') {
            $dateformat = 'yyyy/mm/dd';
        }
        if ($siteSetting_dateformat == 'm-d-Y') {
            $dateformat = 'mm-dd-yyyy';
        }
        if ($siteSetting_dateformat == 'm.d.Y') {
            $dateformat = 'mm.dd.yyyy';
        }
        if ($siteSetting_dateformat == 'm/d/Y') {
            $dateformat = 'mm/dd/yyyy';
        }
        if ($siteSetting_dateformat == 'd-m-Y') {
            $dateformat = 'dd-mm-yyyy';
        }
        if ($siteSetting_dateformat == 'd.m.Y') {
            $dateformat = 'dd.mm.yyyy';
        }
        if ($siteSetting_dateformat == 'd/m/Y') {
            $dateformat = 'dd/mm/yyyy';
        }

        $data['site_dateformat'] 				= $siteSetting_dateformat;
        $data['site_currency'] 					= $siteSetting_currency;
        $data['dateformat'] 					= $dateformat;
        
		$data['lang_dashboard'] 				= $this->lang->line('dashboard');
        $data['lang_customers'] 				= $this->lang->line('customers');
        $data['lang_gift_card'] 				= $this->lang->line('gift_card');
        $data['lang_add_gift_card'] 			= $this->lang->line('add_gift_card');
        $data['lang_list_gift_card'] 			= $this->lang->line('list_gift_card');
        $data['lang_debit'] 					= $this->lang->line('debit');
        $data['lang_sales'] 					= $this->lang->line('sales');
        $data['lang_today_sales'] 				= $this->lang->line('today_sales');
        $data['lang_opened_bill'] 				= $this->lang->line('opened_bill');
        $data['lang_reports'] 					= $this->lang->line('reports');
        $data['lang_sales_report'] 				= $this->lang->line('sales_report');
        $data['lang_expenses'] 					= $this->lang->line('expenses');
        $data['lang_expenses_category'] 		= $this->lang->line('expenses_category');
        $data['lang_pnl'] 						= $this->lang->line('pnl');
        $data['lang_pnl_report'] 				= $this->lang->line('pnl_report');
        $data['lang_pos'] 						= $this->lang->line('pos');
        $data['lang_return_order'] 				= $this->lang->line('return_order');
        $data['lang_return_order_report'] 		= $this->lang->line('return_order_report');
        $data['lang_inventory'] 				= $this->lang->line('inventory');
        $data['lang_products'] 					= $this->lang->line('products');
        $data['lang_list_products'] 			= $this->lang->line('list_products');
        $data['lang_print_product_label'] 		= $this->lang->line('print_product_label');
        $data['lang_product_category'] 			= $this->lang->line('product_category');
        $data['lang_purchase_order'] 			= $this->lang->line('purchase_order');
        $data['lang_setting'] 					= $this->lang->line('setting');
        $data['lang_outlets'] 					= $this->lang->line('outlets');
        $data['lang_users'] 					= $this->lang->line('users');
        $data['lang_suppliers'] 				= $this->lang->line('suppliers');
        $data['lang_system_setting'] 			= $this->lang->line('system_setting');
        $data['lang_payment_methods'] 			= $this->lang->line('payment_methods');
        $data['lang_logout'] 					= $this->lang->line('logout');
        $data['lang_point_of_sales'] 			= $this->lang->line('point_of_sales');
        $data['lang_amount'] 					= $this->lang->line('amount');
        $data['lang_monthly_sales_outlet'] 		= $this->lang->line('monthly_sales_outlet');
        $data['lang_no_match_found'] 			= $this->lang->line('no_match_found');
        $data['lang_create_return_order'] 		= $this->lang->line('create_return_order');

        $data['lang_action'] 					= $this->lang->line('action');
        $data['lang_edit']	 					= $this->lang->line('edit');
        $data['lang_status'] 					= $this->lang->line('status');
        $data['lang_add'] 						= $this->lang->line('add');
        $data['lang_back'] 						= $this->lang->line('back');
        $data['lang_update'] 					= $this->lang->line('update');
        $data['lang_active'] 					= $this->lang->line('active');
        $data['lang_inactive'] 					= $this->lang->line('inactive');
        $data['lang_name'] 						= $this->lang->line('name');
        $data['lang_search_product'] 			= $this->lang->line('search_product');
        $data['lang_add_to_list'] 				= $this->lang->line('add_to_list');
        $data['lang_submit'] 					= $this->lang->line('submit');
        $data['lang_receive'] 					= $this->lang->line('receive');
        $data['lang_view'] 						= $this->lang->line('view');
        $data['lang_created'] 					= $this->lang->line('created');
        $data['lang_tax'] 						= $this->lang->line('tax');
        $data['lang_discount_amount'] 			= $this->lang->line('discount_amount');
        $data['lang_total'] 					= $this->lang->line('total');
        $data['lang_totat_payable'] 			= $this->lang->line('totat_payable');
        $data['lang_discount'] 					= $this->lang->line('discount');
        $data['lang_sale_id']		 			= $this->lang->line('sale_id');
        $data['lang_tax_total'] 				= $this->lang->line('tax_total');
        $data['lang_export_to_excel'] 			= $this->lang->line('export_to_excel');
        $data['lang_type'] 						= $this->lang->line('type');
        $data['lang_print'] 					= $this->lang->line('print');

        $data['lang_product_name'] 				= $this->lang->line('product_name');
        $data['lang_product_code'] 				= $this->lang->line('product_code');
        $data['lang_previous_sales'] 			= $this->lang->line('previous_sales');
        $data['lang_customer'] 					= $this->lang->line('customer');
        $data['lang_per_item_price'] 			= $this->lang->line('per_item_price');
        $data['lang_total_items'] 				= $this->lang->line('total_items');
        $data['lang_sub_total'] 				= $this->lang->line('sub_total');
        $data['lang_grand_total'] 				= $this->lang->line('grand_total');
        $data['lang_paid_amt'] 					= $this->lang->line('paid_amt');
        $data['lang_return_change'] 			= $this->lang->line('return_change');
        $data['lang_paid_by'] 					= $this->lang->line('paid_by');
        $data['lang_date'] 						= $this->lang->line('date');
        $data['lang_products'] 					= $this->lang->line('products');
        $data['lang_quantity'] 					= $this->lang->line('quantity');

        $data['lang_all_outlets'] 				= $this->lang->line('all_outlets');
        $data['lang_choose_outlet'] 			= $this->lang->line('choose_outlet');
        $data['lang_choose_paid_by'] 			= $this->lang->line('choose_paid_by');
        $data['lang_all'] 						= $this->lang->line('all');
        $data['lang_start_date'] 				= $this->lang->line('start_date');
        $data['lang_end_date'] 					= $this->lang->line('end_date');
        $data['lang_get_report'] 				= $this->lang->line('get_report');

        // The report's own labels (F3.3 layout).
        $data['lang_product_movement'] 			= $this->lang->line('product_movement');
        $data['lang_product'] 					= $this->lang->line('product');
        $data['lang_product_name'] 				= $this->lang->line('product_name');
        $data['lang_product_description'] 		= $this->lang->line('product_description');
        $data['lang_customer'] 					= $this->lang->line('customer');
        $data['lang_all_customers'] 			= $this->lang->line('all_customers');
        $data['lang_sale_out'] 					= $this->lang->line('sale_out');
        $data['lang_stock_in'] 					= $this->lang->line('stock_in');
        $data['lang_gross_profit'] 				= $this->lang->line('gross_profit');
        $data['lang_by_product'] 				= $this->lang->line('by_product');
        $data['lang_units'] 					= $this->lang->line('units');
        $data['lang_net'] 						= $this->lang->line('net');
        $data['lang_margin'] 					= $this->lang->line('margin');
        $data['lang_cost_amount'] 				= $this->lang->line('cost_amount');
        $data['lang_sale_amount'] 				= $this->lang->line('sale_amount');
        $data['lang_sale_price'] 				= $this->lang->line('sale_price');
        $data['lang_cost_price'] 				= $this->lang->line('cost_price');
        $data['lang_current_qty'] 				= $this->lang->line('current_qty');
        $data['lang_ordered_date'] 				= $this->lang->line('ordered_date');
        $data['lang_qty'] 						= $this->lang->line('qty');
        $data['lang_total'] 					= $this->lang->line('total');
        $data['lang_no_match_found'] 			= $this->lang->line('no_match_found');
        $data['lang_custom_range'] 				= $this->lang->line('custom_range');
        $data['lang_today'] 					= $this->lang->line('today');
        $data['lang_last_7_days'] 				= $this->lang->line('last_7_days');
        $data['lang_last_30_days'] 				= $this->lang->line('last_30_days');
        $data['lang_this_month'] 				= $this->lang->line('this_month');
        $data['lang_last_month'] 				= $this->lang->line('last_month');
        $data['lang_export'] 					= $this->lang->line('export');
        $data['lang_print'] 					= $this->lang->line('print');

        $this->load->view("product_movement_list", $data);
	}

    // AJAX: product movement (sale out + stock in) as JSON.
    //
    // F3.3 — the three things that made this report return nothing are gone:
    //
    //   1. `AND oi.product_code > 0` compared a VARCHAR with a number, so with
    //      alphanumeric codes ('DEMO001') MySQL read 0 and filtered EVERY row out.
    //   2. `AND o.customer_id > 0` (added whenever no customer was chosen) hid
    //      every walk-in sale — most counter sales — from a stock report.
    //   3. The dates, product code and customer id were concatenated straight into
    //      the SQL. They are bound parameters now.
    //
    // The totals are computed from the same rows the tables render, so a card can
    // never disagree with the list under it.
    public function product_movement_json()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }

        $url_start    = $this->input->get('start_date');
        $url_end      = $this->input->get('end_date');
        $url_paid_by  = $this->input->get('paid');      // product code
        $url_customer = $this->input->get('customer');  // customer id

        if (empty($url_start)) $url_start = date('Y-m-d');
        if (empty($url_end))   $url_end   = date('Y-m-d');

        $start_dtm = date('Y-m-d', strtotime($url_start)).' 00:00:00';
        $end_dtm   = date('Y-m-d', strtotime($url_end)).' 23:59:59';

        // A backwards range is a typo, not an empty report.
        if ($start_dtm > $end_dtm) {
            $swap = $start_dtm;
            $start_dtm = date('Y-m-d', strtotime($end_dtm)).' 00:00:00';
            $end_dtm = date('Y-m-d', strtotime($swap)).' 23:59:59';
        }

        $code = trim((string) $url_paid_by);
        $filter_code = ($code === '' || $code === '-') ? null : $code;
        $filter_customer = ($url_customer === null || $url_customer === '' || $url_customer === '-')
            ? 0
            : max(0, (int) $url_customer);

        $siteSettingData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $site_dateformat = $siteSettingData[0]->datetime_format;

        // ---- Sale Out ----
        $sale_sql = "SELECT oi.id, oi.order_id, oi.created_datetime, oi.product_code, oi.product_name,"
            . " oi.qty, oi.cost, oi.price, o.customer_name, o.customer_mobile"
            . " FROM order_items oi"
            . " LEFT JOIN orders o ON o.id = oi.order_id"
            . " WHERE oi.created_datetime >= ? AND oi.created_datetime <= ?";
        $sale_params = array($start_dtm, $end_dtm);

        if ($filter_code !== null) {
            $sale_sql .= " AND oi.product_code = ?";
            $sale_params[] = $filter_code;
        }

        if ($filter_customer > 0) {
            $sale_sql .= " AND o.customer_id = ?";
            $sale_params[] = $filter_customer;
        }

        $sale_sql .= " ORDER BY oi.created_datetime ASC, oi.id ASC";

        $sale_rows = array();
        $sale_out = 0;
        $total_cost_amount = 0;
        $total_sale_amount = 0;
        $by_product = array();

        $orderData = $this->db->query($sale_sql, $sale_params)->result();

        foreach ($orderData as $row) {
            $qty = (float) $row->qty;
            $cost_price = (float) $row->cost;
            $sale_price = (float) $row->price;
            $cost_amount = $qty * $cost_price;
            $sale_amount = $qty * $sale_price;
            $margin = $sale_amount - $cost_amount;

            $sale_out += $qty;
            $total_cost_amount += $cost_amount;
            $total_sale_amount += $sale_amount;

            $sale_rows[] = array(
                'id'          => (int) $row->id,
                'order_id'    => (int) $row->order_id,
                'date'        => date("$site_dateformat H:i", strtotime($row->created_datetime)),
                'customer'    => !empty($row->customer_name) ? $row->customer_name : $this->lang->line('walk_in_customer_name'),
                'mobile'      => (string) $row->customer_mobile,
                'product'     => $row->product_name,
                'code'        => (string) $row->product_code,
                'qty'         => $qty,
                'cost_price'  => $cost_price,
                'sale_price'  => $sale_price,
                'cost_amount' => $cost_amount,
                'sale_amount' => $sale_amount,
                'margin'      => $margin,
            );

            $key = (string) $row->product_code;

            if (!isset($by_product[$key])) {
                $by_product[$key] = array(
                    'code' => $key, 'product' => (string) $row->product_name,
                    'in_qty' => 0.0, 'out_qty' => 0.0,
                    'cost_amount' => 0.0, 'sale_amount' => 0.0, 'margin' => 0.0,
                );
            }

            $by_product[$key]['out_qty'] += $qty;
            $by_product[$key]['cost_amount'] += $cost_amount;
            $by_product[$key]['sale_amount'] += $sale_amount;
            $by_product[$key]['margin'] += $margin;
        }

        unset($orderData);

        // ---- Stock In ----
        // `purchase_items_report` is a KEYLESS log table: no id column, so it is
        // ordered by its timestamp alone. It is also absent on installs that never
        // received a purchase, and a missing table would exit the request — hence
        // the table_exists() guard rather than a try/catch.
        $stock_sql = "SELECT created_datetime, product_code, name, received_qty, cost, price"
            . " FROM purchase_items_report WHERE created_datetime >= ? AND created_datetime <= ?";
        $stock_params = array($start_dtm, $end_dtm);

        if ($filter_code !== null) {
            $stock_sql .= " AND product_code = ?";
            $stock_params[] = $filter_code;
        }

        $stock_sql .= " ORDER BY created_datetime ASC";

        $stock_rows = array();
        $stock_in = 0;

        $stockData = $this->db->table_exists('purchase_items_report')
            ? $this->db->query($stock_sql, $stock_params)->result()
            : array();

        foreach ($stockData as $index => $row) {
            $qty = (float) $row->received_qty;
            $cost_price = (float) $row->cost;
            $cost_amount = $qty * $cost_price;
            $stock_in += $qty;

            $stock_rows[] = array(
                'id'          => $index + 1,
                'date'        => date("$site_dateformat H:i", strtotime($row->created_datetime)),
                'product'     => $row->name,
                'code'        => (string) $row->product_code,
                'qty'         => $qty,
                'cost_price'  => $cost_price,
                'sale_price'  => (float) $row->price,
                'cost_amount' => $cost_amount,
            );

            $key = (string) $row->product_code;

            if (!isset($by_product[$key])) {
                $by_product[$key] = array(
                    'code' => $key, 'product' => (string) $row->name,
                    'in_qty' => 0.0, 'out_qty' => 0.0,
                    'cost_amount' => 0.0, 'sale_amount' => 0.0, 'margin' => 0.0,
                );
            }

            $by_product[$key]['in_qty'] += $qty;
        }

        unset($stockData);

        // ---- By product ----
        $qty_sql = "SELECT COALESCE(SUM(qty), 0) AS total_qty FROM inventory WHERE qty > 0";
        $qty_params = array();

        if ($filter_code !== null) {
            $qty_sql .= " AND product_code = ?";
            $qty_params[] = $filter_code;
        }

        $qty_row = $this->db->query($qty_sql, $qty_params)->row();
        $qty_in = $qty_row ? (float) $qty_row->total_qty : 0.0;

        $products = array();

        foreach ($by_product as $line) {
            $line['net_qty'] = $line['in_qty'] - $line['out_qty'];
            $line['margin_percent'] = $line['sale_amount'] > 0
                ? round($line['margin'] / $line['sale_amount'] * 100, 1)
                : 0.0;
            $products[] = $line;
        }

        usort($products, function ($a, $b) {
            if ($a['sale_amount'] == $b['sale_amount']) {
                return strcmp($a['product'], $b['product']);
            }

            return $a['sale_amount'] < $b['sale_amount'] ? 1 : -1;
        });

        $gross_profit = $total_sale_amount - $total_cost_amount;

        api_response(true, 'ok', array(
            'sale_rows'  => $sale_rows,
            'stock_rows' => $stock_rows,
            'by_product' => $products,
            'summary' => array(
                'sale_out'          => $sale_out,
                'stock_in'          => $stock_in,
                'sale_amount'       => $total_sale_amount,
                'cost_amount'       => $total_cost_amount,
                'margin'            => $gross_profit,
                'margin_percent'    => $total_sale_amount > 0
                    ? round($gross_profit / $total_sale_amount * 100, 1)
                    : 0.0,
                'current_qty'       => $qty_in,
                'sale_lines'        => count($sale_rows),
                'stock_lines'       => count($stock_rows),
                'printed_on'        => date('d-m-Y H:i:s'),
            ),
            'range' => array('from' => $url_start, 'to' => $url_end),
        ));
    }

	// ****************************** Multi-Branch Report -- START ****************************** //
    
    // ****************************** Multi-Branch Report (Updated) -- START ****************************** //
    
    public function multi_branch_sales()
    {
        // 1. Setup Basic Data
        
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
        $data['lang_discount'] = $this->lang->line('discount');
        $data['lang_sale_id'] = $this->lang->line('sale_id');
        $data['lang_tax_total'] = $this->lang->line('tax_total');
        $data['lang_export_to_excel'] = $this->lang->line('export_to_excel');
        $data['lang_type'] = $this->lang->line('type');
        $data['lang_print'] = $this->lang->line('print');

        $data['lang_product_name'] = $this->lang->line('product_name');
        $data['lang_product_code'] = $this->lang->line('product_code');
        $data['lang_previous_sales'] = $this->lang->line('previous_sales');
        $data['lang_customer'] = $this->lang->line('customer');
        $data['lang_per_item_price'] = $this->lang->line('per_item_price');
        $data['lang_total_items'] = $this->lang->line('total_items');
        $data['lang_sub_total'] = $this->lang->line('sub_total');
        $data['lang_grand_total'] = $this->lang->line('grand_total');
        $data['lang_paid_amt'] = $this->lang->line('paid_amt');
        $data['lang_return_change'] = $this->lang->line('return_change');
        $data['lang_paid_by'] = $this->lang->line('paid_by');
        $data['lang_date'] = $this->lang->line('date');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_quantity'] = $this->lang->line('quantity');

        $data['lang_all_outlets'] = $this->lang->line('all_outlets');
        $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
        $data['lang_choose_paid_by'] = $this->lang->line('choose_paid_by');
        $data['lang_all'] = $this->lang->line('all');
        $data['lang_start_date'] = $this->lang->line('start_date');
        $data['lang_end_date'] = $this->lang->line('end_date');
        $data['lang_get_report'] = $this->lang->line('get_report');
        $data['lang_branches_unreachable'] = $this->lang->line('branches_unreachable');
        $siteSettingData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $siteSetting_dateformat = $siteSettingData[0]->datetime_format;
        $data['site_currency'] = $this->Constant_model->currency_symbol($siteSettingData[0]->currency);
        $data['dateformat'] = $siteSetting_dateformat; // simplified for view

        // 2. Handle Inputs
        $url_start  = $this->input->get('start_date');
        $url_end    = $this->input->get('end_date');
        $url_branch = $this->input->get('branch_id'); // New Input

        if (empty($url_start)) {
            $url_start = date('Y-m-d');
            $url_end   = date('Y-m-d');
        }

        // Format dates for Database (Y-m-d)
        // Adjust this parsing if your datepicker format is different (e.g. d/m/Y)
        $start_date_db = date('Y-m-d', strtotime($url_start));
        $end_date_db   = date('Y-m-d', strtotime($url_end));
        
        // Calculate "Yesterday" for Opening Stock
        $opening_date_target = date('Y-m-d', strtotime($start_date_db . ' -1 day'));

        $data['url_start'] = $url_start;
        $data['url_end']   = $url_end;
        $data['url_branch'] = $url_branch;

        // 3. Define Branch Databases
        $all_branches = [
            'db_kofarguga' => 'Head Branch',
            'db_duara'     => 'Goruba Branch',
            'db_jibia'     => 'Malunfashi Branch',
            'db_dutsinma'  => 'Jibia Branch',
           
        ];
        
        // Filter: If user selected a specific branch, only use that one. Otherwise use all.
        $target_branches = [];
        if (!empty($url_branch) && $url_branch != 'all') {
            if (isset($all_branches[$url_branch])) {
                $target_branches[$url_branch] = $all_branches[$url_branch];
            }
        } else {
            $target_branches = $all_branches;
        }
        
        // Pass list to view for the dropdown
        $data['all_branches'] = $all_branches;

        $consolidated_data = [];
        $grand_total_sales = 0;

        // 4. MAIN LOOP: Iterate through selected branches
        if ($this->input->get('report')) {
            foreach ($target_branches as $db_group => $branch_name) {
                
                // Connect to Remote DB
                $remote_db = $this->load->database($db_group, TRUE);

                if ($remote_db->conn_id) {
                    
                    // A. Get list of products sold in this date range
                    $sql = "SELECT 
                                product_code, 
                                product_name, 
                                SUM(qty) as total_sold_qty, 
                                price 
                            FROM order_items 
                            WHERE created_datetime >= ? 
                            AND created_datetime <= ? 
                            AND status = '1' 
                            GROUP BY product_code";

                    $query = $remote_db->query($sql, array($start_date_db . ' 00:00:00', $end_date_db . ' 23:59:59'));
                    $results = $query->result();

                    // B. Loop through sold items to calculate Opening/Closing Stock
                    foreach ($results as $row) {
                        
                        // Calculate Opening Stock (Stock at end of Yesterday)
                        $opening_qty = $this->_get_remote_stock_calculation($remote_db, $row->product_code, $opening_date_target);

                        // Calculate Closing Stock (Stock at end of Today/End Date)
                        $closing_qty = $this->_get_remote_stock_calculation($remote_db, $row->product_code, $end_date_db);

                        $subtotal = $row->total_sold_qty * $row->price;

                        $consolidated_data[] = [
                            'branch_name'   => $branch_name,
                            'product_code'  => $row->product_code,
                            'product_name'  => $row->product_name,
                            'opening_qty'   => $opening_qty,  // New
                            'closing_qty'   => $closing_qty,  // New
                            'qty_sold'      => $row->total_sold_qty,
                            'price'         => $row->price,
                            'subtotal'      => $subtotal
                        ];
                        $grand_total_sales += $subtotal;
                    }
                    
                    $remote_db->close();
                }
            }
        }

        $data['sales_data'] = $consolidated_data;
        $data['grand_total'] = $grand_total_sales;
        
        $this->load->view('multi_branch_report', $data);
    }

    // AJAX: multi-branch sales report as JSON.
    public function multi_branch_sales_json()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }

        $siteSettingData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $site_currency   = $this->Constant_model->currency_symbol($siteSettingData[0]->currency);

        $url_start  = $this->input->get('start_date');
        $url_end    = $this->input->get('end_date');
        $url_branch = $this->input->get('branch_id');

        if (empty($url_start)) {
            $url_start = date('Y-m-d');
            $url_end   = date('Y-m-d');
        }
        if (empty($url_end)) {
            $url_end = $url_start;
        }

        $start_date_db = date('Y-m-d', strtotime($url_start));
        $end_date_db   = date('Y-m-d', strtotime($url_end));
        $opening_date_target = date('Y-m-d', strtotime($start_date_db.' -1 day'));

        $all_branches = array(
            'db_kofarguga' => 'Head Branch',
            'db_duara'     => 'Goruba Branch',
            'db_jibia'     => 'Malunfashi Branch',
            'db_dutsinma'  => 'Jibia Branch',
        );

        $target_branches = array();
        if (!empty($url_branch) && $url_branch != 'all') {
            if (isset($all_branches[$url_branch])) {
                $target_branches[$url_branch] = $all_branches[$url_branch];
            }
        } else {
            $target_branches = $all_branches;
        }

        $consolidated_data = array();
        $grand_total_sales = 0;
        $unavailable = array();

        foreach ($target_branches as $db_group => $branch_name) {
            $remote_db = $this->_connect_branch($db_group);

            if ($remote_db) {
                $sql = "SELECT product_code, product_name, SUM(qty) as total_sold_qty, price FROM order_items WHERE created_datetime >= ? AND created_datetime <= ? AND status = '1' GROUP BY product_code";
                $query = $remote_db->query($sql, array($start_date_db.' 00:00:00', $end_date_db.' 23:59:59'));
                $results = $query->result();

                foreach ($results as $row) {
                    $opening_qty = $this->_get_remote_stock_calculation($remote_db, $row->product_code, $opening_date_target);
                    $closing_qty = $this->_get_remote_stock_calculation($remote_db, $row->product_code, $end_date_db);
                    $subtotal = $row->total_sold_qty * $row->price;

                    $consolidated_data[] = array(
                        'branch_name' => $branch_name,
                        'product_name' => $row->product_name,
                        'opening_qty' => number_format($opening_qty, 0),
                        'closing_qty' => number_format($closing_qty, 0),
                        'qty_sold' => $row->total_sold_qty,
                        'price' => number_format($row->price, 2),
                        'subtotal' => number_format($subtotal, 2),
                    );
                    $grand_total_sales += $subtotal;
                }
                $remote_db->close();
            } else {
                $unavailable[] = $branch_name;
            }
        }

        api_response(true, 'ok', array(
            'rows'        => $consolidated_data,
            'grand_total' => number_format($grand_total_sales, 2),
            'currency'    => $site_currency,
            'unavailable' => $unavailable,
        ));
    }

    /**
     * Connect to one branch database group without letting a dead branch take
     * the whole report down. CodeIgniter's loader calls show_error() (an exit)
     * when a connection fails, so probe the credentials with mysqli first.
     *
     * @return object|null  CI database object, or null when unreachable
     */
    private function _connect_branch($group)
    {
        $configs = array();
        include APPPATH . 'config/database.php';
        if (isset($db) && is_array($db)) {
            $configs = $db;
        }

        if (!isset($configs[$group])) {
            return null;
        }

        $cfg = $configs[$group];

        if (function_exists('mysqli_connect')) {
            $link = @mysqli_connect(
                isset($cfg['hostname']) ? $cfg['hostname'] : 'localhost',
                isset($cfg['username']) ? $cfg['username'] : '',
                isset($cfg['password']) ? $cfg['password'] : '',
                isset($cfg['database']) ? $cfg['database'] : ''
            );

            if (!$link) {
                return null;
            }
            mysqli_close($link);
        }

        $remote_db = $this->load->database($group, TRUE);

        return ($remote_db && $remote_db->conn_id) ? $remote_db : null;
    }

    /**
     * PRIVATE HELPER: Calculates Stock for a REMOTE database connection
     * Mirrors the logic from Inventory_model::get_stock_at_date
     */
    private function _get_remote_stock_calculation($remote_db, $product_code, $date)
    {
       
       
        $target_date_end = date('Y-m-d 23:59:59', strtotime($date));

        // 1. Get CURRENT Quantity from Remote DB
        $remote_db->select_sum('qty'); // Sum across all outlets in that branch DB to be safe
        $remote_db->where('product_code', $product_code);
        $query = $remote_db->get('inventory');
        $current_qty = ($query->num_rows() > 0) ? $query->row()->qty : 0;

        // 2. Add back SALES after date
        $remote_db->select_sum('oi.qty');
        $remote_db->from('order_items as oi');
        $remote_db->join('orders as o', 'o.id = oi.order_id');
        $remote_db->where('oi.product_code', $product_code);
        $remote_db->where('o.ordered_datetime >', $target_date_end);
        $remote_db->where('o.status', 1);
        $sales_after = $remote_db->get()->row()->qty ?? 0;

        // 3. Subtract PURCHASES after date
        $remote_db->select_sum('poi.received_qty');
        $remote_db->from('purchase_order_items as poi');
        $remote_db->join('purchase_order as po', 'po.id = poi.po_id');
        $remote_db->where('poi.product_code', $product_code);
        $remote_db->where('po.received_datetime >', $target_date_end);
        $purchases_after = $remote_db->get()->row()->received_qty ?? 0;

        // 4. Subtract RETURNS after date
        $remote_db->select_sum('ri.qty');
        $remote_db->from('return_items as ri');
        $remote_db->join('orders as o', 'o.id = ri.order_id');
        $remote_db->where('ri.product_code', $product_code);
        $remote_db->where('o.updated_datetime >', $target_date_end);
        $returns_after = $remote_db->get()->row()->qty ?? 0;

        return max(0, $current_qty + $sales_after - $purchases_after - $returns_after);
    }
}
