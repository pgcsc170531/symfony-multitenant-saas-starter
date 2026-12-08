<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Purchase_order extends CI_Controller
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
        $this->load->model('Purchaseorder_model');
	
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

    // Unified response for PO create/update/receive/delete (AJAX JSON or legacy redirect).
    // $data is extra JSON payload for the AJAX caller (ignored on the redirect flow).
    private function po_respond($is_ajax, $success, $message, $redirect = null, $data = null)
    {
        if ($is_ajax) {
            api_response($success, $message, $data, $redirect);
        } else {
            $status = $success ? 'success' : 'failure';
            $this->session->set_flashdata('alert_msg', array($status, 'Purchase Order', $message));
            redirect($redirect ? $redirect : base_url().'purchase_order/po_view');
        }
    }

    // ****************************** View Page -- START ****************************** //
	// View purchase reports
	// View Purchase Order;
    public function po_report()
    {
        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $pagination_limit = $paginationData[0]->pagination;
        $setting_dateformat = $paginationData[0]->datetime_format;

        $config = array();
        $config['base_url'] = base_url().'purchase_order/po_view/';

        $config['display_pages'] = true;
        $config['first_link'] = 'First';

        $config['total_rows'] = $this->Purchaseorder_model->record_po_count();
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

        $data['results'] = $this->Purchaseorder_model->fetch_po_data($config['per_page'], $page);

        $data['links'] = $this->pagination->create_links();

        if ($page == 0) {
            $have_count = $this->Purchaseorder_model->record_po_count();
            
            $start_point 		= 0;
            if($have_count > 0) {
	            $start_point 	= "1";
            }
            
            $sh_text = "Showing $start_point to ".count($data['results']).' of '.$this->Purchaseorder_model->record_po_count().' entries';
        } else {
            $start_sh = $page + 1;
            $end_sh = $page + count($data['results']);
            $sh_text = "Showing $start_sh to $end_sh of ".$this->Purchaseorder_model->record_po_count().' entries';
        }

        $data['dateformat'] = $setting_dateformat;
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
        $data['lang_send_to_supplier'] = $this->lang->line('send_to_supplier');
        $data['lang_received_from_supplier'] = $this->lang->line('received_from_supplier');

        $data['lang_purchase_order_number'] = $this->lang->line('purchase_order_number');
        $data['lang_created_date'] = $this->lang->line('created_date');
        $data['lang_create_purchase_order'] = $this->lang->line('create_purchase_order');
        $data['lang_note'] = $this->lang->line('note');
        $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
        $data['lang_choose_supplier'] = $this->lang->line('choose_supplier');

        $this->load->view('po_report', $data);
    }
	
    // View Purchase Order;
    public function po_view()
    {
        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $pagination_limit = $paginationData[0]->pagination;
        $setting_dateformat = $paginationData[0]->datetime_format;

        $config = array();
        $config['base_url'] = base_url().'purchase_order/po_view/';

        $config['display_pages'] = true;
        $config['first_link'] = 'First';

        $config['total_rows'] = $this->Purchaseorder_model->record_po_count();
        $config['per_page'] = $pagination_limit;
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

        $data['results'] = $this->Purchaseorder_model->fetch_po_data($config['per_page'], $page);

        $data['links'] = $this->pagination->create_links();

        if ($page == 0) {
            $have_count = $this->Purchaseorder_model->record_po_count();
            
            $start_point 		= 0;
            if($have_count > 0) {
	            $start_point 	= "1";
            }
            
            $sh_text = "Showing $start_point to ".count($data['results']).' of '.$this->Purchaseorder_model->record_po_count().' entries';
        } else {
            $start_sh = $page + 1;
            $end_sh = $page + count($data['results']);
            $sh_text = "Showing $start_sh to $end_sh of ".$this->Purchaseorder_model->record_po_count().' entries';
        }

        $data['dateformat'] = $setting_dateformat;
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
        $data['lang_send_to_supplier'] = $this->lang->line('send_to_supplier');
        $data['lang_received_from_supplier'] = $this->lang->line('received_from_supplier');

        $data['lang_purchase_order_number'] = $this->lang->line('purchase_order_number');
        $data['lang_created_date'] = $this->lang->line('created_date');
        $data['lang_create_purchase_order'] = $this->lang->line('create_purchase_order');
        $data['lang_note'] = $this->lang->line('note');
        $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
        $data['lang_choose_supplier'] = $this->lang->line('choose_supplier');

        $this->load->view('purchase_order_list', $data);
    }
	
    // purchase order report
        // View Purchase Order;
        public function report()
        {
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
            $data['lang_send_to_supplier'] = $this->lang->line('send_to_supplier');
            $data['lang_received_from_supplier'] = $this->lang->line('received_from_supplier');

            $data['lang_purchase_order_number'] = $this->lang->line('purchase_order_number');
            $data['lang_created_date'] = $this->lang->line('created_date');
            $data['lang_create_purchase_order'] = $this->lang->line('create_purchase_order');
            $data['lang_note'] = $this->lang->line('note');
            $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
            $data['lang_choose_supplier'] = $this->lang->line('choose_supplier');
    
            $this->load->view('po_report', $data);
        }

    // AJAX: purchase order report rows for a date range.
    public function purchase_report_json()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }

        $start = api_input('start_date');
        $end   = api_input('end_date');

        $siteSetting = $this->db->get_where('site_setting')->row();
        $currency    = $this->Constant_model->currency_symbol($siteSetting->currency);
        $dateformat  = $siteSetting->datetime_format;

        $start_dtm = $start . ' 00:00:00';
        $end_dtm   = $end . ' 23:59:59';

        $lang_created  = $this->lang->line('created');
        $lang_checked  = $this->lang->line('checked_by_audit');
        $lang_received = $this->lang->line('received_instock');
        $lang_edit     = $this->lang->line('edit');
        $lang_receive  = $this->lang->line('receive');
        $lang_view     = $this->lang->line('view');
        $lang_delete   = $this->lang->line('delete');

        $user_role = $this->session->userdata('user_role');

        $rows = array();
        $po_total = 0;
        $po_sale  = 0;

        $q = $this->db->query("SELECT * FROM purchase_order WHERE created_datetime >= ? AND created_datetime <= ? ORDER BY created_datetime DESC", array($start_dtm, $end_dtm));
        foreach ($q->result() as $po) {
            $id        = $po->id;
            $po_numb   = $po->po_number;
            $status_id = $po->status;

            if ($status_id == '1') {
                $status_label = $lang_created;
            } elseif ($status_id == '2') {
                $status_label = $lang_checked;
            } else {
                $status_label = $lang_received;
            }

            $po_total += $po->grandTotal;
            $po_sale  += $po->sale_value;

            $actions = '';
            if ($status_id == '1') {
                $actions .= '<a href="' . base_url() . 'purchase_order/editpo?id=' . $id . '" class="font-medium text-blue-600 hover:text-blue-800">' . $lang_edit . '</a>';
            } elseif ($status_id == '2') {
                $actions .= '<a href="' . base_url() . 'purchase_order/receivepo?id=' . $id . '" class="font-medium text-gray-700 hover:text-gray-900">' . $lang_receive . '</a>';
                $actions .= ' <a href="' . base_url() . 'purchase_order/viewpo?id=' . $id . '" class="ml-3 font-medium text-gray-700 hover:text-gray-900">' . $lang_view . '</a>';
                if ($user_role < 3) {
                    $actions .= ' <button type="button" onclick="poReportDelete(\'' . $id . '\', \'' . addslashes($po_numb) . '\')" class="ml-3 font-medium text-red-600 hover:text-red-800">' . $lang_delete . '</button>';
                }
            } else {
                $actions .= '<a href="' . base_url() . 'purchase_order/viewpo?id=' . $id . '" class="font-medium text-gray-700 hover:text-gray-900">' . $lang_view . '</a>';
            }

            $rows[] = array(
                'id'           => $id,
                'po_number'    => $po_numb,
                'supplier'     => $po->supplier_name,
                'created'      => date($dateformat . ' h:i A', strtotime($po->created_datetime)),
                'grandtotal'   => number_format($po->grandTotal, 2),
                'sale_value'   => number_format($po->sale_value, 2),
                'status_id'    => $status_id,
                'status_label' => $status_label,
                'is_edited'    => isset($po->is_edited) ? $po->is_edited : 0,
                'actions'      => $actions,
            );
        }

        api_response(true, 'ok', array(
            'currency' => $currency,
            'rows'     => $rows,
            'po_total' => number_format($po_total, 2),
            'po_sale'  => number_format($po_sale, 2),
            'margin'   => number_format($po_sale - $po_total, 2),
        ));
    }

    // Purchase Product Report page (items actually received, searchable by date range).
    public function product_report()
    {
        if (!$this->Constant_model->can('purchase_order')) {
            redirect(base_url().'dashboard');
        }

        $siteSettingData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $data['site_dateformat'] = $siteSettingData[0]->datetime_format;
        $data['site_currency']   = $this->Constant_model->currency_symbol($siteSettingData[0]->currency);

        $data['lang_purchase_product_report'] = $this->lang->line('purchase_product_report');

        $this->load->view('po_product_report', $data);
    }

    // AJAX: received product rows for the Purchase Product Report.
    public function product_report_json()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }

        $start    = $this->input->get('start_date');
        $end      = $this->input->get('end_date');
        $supplier = $this->input->get('supplier');

        if (empty($start)) { $start = date('Y-m-d'); }
        if (empty($end))   { $end   = date('Y-m-d'); }

        $siteSetting = $this->db->get_where('site_setting')->row();
        $dateformat  = $siteSetting->datetime_format;

        $start_dtm = $start . ' 00:00:00';
        $end_dtm   = $end . ' 23:59:59';

        $where  = 'poi.received_qty > 0 AND po.received_datetime >= ? AND po.received_datetime <= ?';
        $params = array($start_dtm, $end_dtm);

        if (!empty($supplier) && $supplier !== '-') {
            $where   .= ' AND po.supplier_id = ?';
            $params[] = $supplier;
        }

        $sql = "SELECT
                    poi.product_code,
                    MAX(COALESCE(p.name, poi.product_code)) AS product_name,
                    SUM(poi.received_qty) AS total_qty,
                    SUM(poi.received_qty * poi.cost) AS total_cost,
                    SUM(poi.received_qty * poi.price) AS total_sales_value,
                    MAX(poi.cost) AS unit_cost,
                    MAX(poi.price) AS unit_price,
                    MAX(po.received_datetime) AS last_received,
                    GROUP_CONCAT(DISTINCT po.supplier_name SEPARATOR ', ') AS suppliers
                FROM purchase_order_items poi
                JOIN purchase_order po ON po.id = poi.po_id
                LEFT JOIN products p ON p.code = poi.product_code
                WHERE $where
                GROUP BY poi.product_code
                ORDER BY last_received DESC";

        $q = $this->db->query($sql, $params);

        $rows        = array();
        $total_qty   = 0;
        $total_cost  = 0;
        $total_value = 0;

        foreach ($q->result() as $r) {
            $total_qty   += (float) $r->total_qty;
            $total_cost  += (float) $r->total_cost;
            $total_value += (float) $r->total_sales_value;

            $rows[] = array(
                'product_name'  => $r->product_name,
                'product_code'  => $r->product_code,
                'suppliers'     => $r->suppliers,
                'total_qty'     => number_format((float) $r->total_qty, 2),
                'unit_cost'     => number_format((float) $r->unit_cost, 2),
                'total_cost'    => number_format((float) $r->total_cost, 2),
                'unit_price'    => number_format((float) $r->unit_price, 2),
                'total_value'   => number_format((float) $r->total_sales_value, 2),
                'last_received' => date($dateformat . ' h:i A', strtotime($r->last_received)),
            );
        }

        api_response(true, 'ok', array(
            'rows'        => $rows,
            'total_qty'   => number_format($total_qty, 2),
            'total_cost'  => number_format($total_cost, 2),
            'total_value' => number_format($total_value, 2),
        ));
    }

	// View Purchase Order;
    public function return_po_view()
    {
        if (!$this->Constant_model->can('return_purchase_order')) {
            redirect(base_url().'dashboard');
        }

        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $pagination_limit = $paginationData[0]->pagination;
        $setting_dateformat = $paginationData[0]->datetime_format;

        $config = array();
        $config['base_url'] = base_url().'purchase_order/return_po_view/';

        $config['display_pages'] = true;
        $config['first_link'] = 'First';

        $config['total_rows'] = $this->Purchaseorder_model->record_return_po_count();
        $config['per_page'] = $pagination_limit;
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

        $data['results'] = $this->Purchaseorder_model->fetch_return_po_data($config['per_page'], $page);

        $data['links'] = $this->pagination->create_links();

        if ($page == 0) {
            $have_count = $this->Purchaseorder_model->record_return_po_count();
            
            $start_point 		= 0;
            if($have_count > 0) {
	            $start_point 	= "1";
            }
            
            $sh_text = "Showing $start_point to ".count($data['results']).' of '.$this->Purchaseorder_model->record_return_po_count().' entries';
        } else {
            $start_sh = $page + 1;
            $end_sh = $page + count($data['results']);
            $sh_text = "Showing $start_sh to $end_sh of ".$this->Purchaseorder_model->record_return_po_count().' entries';
        }

        $data['dateformat'] = $setting_dateformat;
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
        $data['lang_send_to_supplier'] = $this->lang->line('send_to_supplier');
        $data['lang_received_from_supplier'] = $this->lang->line('received_from_supplier');

        $data['lang_purchase_order_number'] = $this->lang->line('purchase_order_number');
        $data['lang_created_date'] = $this->lang->line('created_date');
        $data['lang_create_purchase_order'] = $this->lang->line('create_purchase_order');
        $data['lang_note'] = $this->lang->line('note');
        $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
        $data['lang_choose_supplier'] = $this->lang->line('choose_supplier');

        $this->load->view('return_po_list', $data);
    }

    // Create Purchase Order;
    public function create_purchase_order()
    {
        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();

        $setting_dateformat = $settingData->datetime_format;

        $data['dateformat'] = $setting_dateformat;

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

        $data['lang_purchase_order_number'] = $this->lang->line('purchase_order_number');
        $data['lang_created_date'] = $this->lang->line('created_date');
        $data['lang_create_purchase_order'] = $this->lang->line('create_purchase_order');
        $data['lang_note'] = $this->lang->line('note');
        $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
        $data['lang_choose_supplier'] = $this->lang->line('choose_supplier');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_search_product_by_namecode'] = $this->lang->line('search_product_by_namecode');

        $data['lang_product_name'] = $this->lang->line('product_name');
        $data['lang_product_code'] = $this->lang->line('product_code');
        $data['lang_order_qty'] = $this->lang->line('order_qty');

        $this->load->view('po_create', $data);
    }

    // Create Purchase Order;
    public function return_purchase_order()
    {
        if (!$this->Constant_model->can('return_purchase_order')) {
            redirect(base_url().'dashboard');
        }

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();

        $setting_dateformat = $settingData->datetime_format;

        $data['dateformat'] = $setting_dateformat;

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

        $data['lang_purchase_order_number'] = $this->lang->line('purchase_order_number');
        $data['lang_created_date'] = $this->lang->line('created_date');
        $data['lang_create_purchase_order'] = $this->lang->line('create_purchase_order');
        $data['lang_note'] = $this->lang->line('note');
        $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
        $data['lang_choose_supplier'] = $this->lang->line('choose_supplier');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_search_product_by_namecode'] = $this->lang->line('search_product_by_namecode');

        $data['lang_product_name'] = $this->lang->line('product_name');
        $data['lang_product_code'] = $this->lang->line('product_code');
        $data['lang_order_qty'] = $this->lang->line('order_qty');

        $this->load->view('return_po_create', $data);
    }

	// Edit Purchase Order;
    public function editpo()
    {
        $id = $this->input->get('id');

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();

        $setting_dateformat = $settingData->datetime_format;

        $data['dateformat'] = $setting_dateformat;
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

        $data['lang_send_to_supplier'] = $this->lang->line('send_to_supplier');
        $data['lang_received_from_supplier'] = $this->lang->line('received_from_supplier');
        $data['lang_purchase_order_number'] = $this->lang->line('purchase_order_number');
        $data['lang_created_date'] = $this->lang->line('created_date');
        $data['lang_create_purchase_order'] = $this->lang->line('create_purchase_order');
        $data['lang_note'] = $this->lang->line('note');
        $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
        $data['lang_choose_supplier'] = $this->lang->line('choose_supplier');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_search_product_by_namecode'] = $this->lang->line('search_product_by_namecode');
        $data['lang_product_name'] = $this->lang->line('product_name');
        $data['lang_product_code'] = $this->lang->line('product_code');
        $data['lang_order_qty'] = $this->lang->line('order_qty');
        $data['lang_update_purchase_order'] = $this->lang->line('update_purchase_order');
        $data['lang_edit_po_before_sent'] = $this->lang->line('edit_po_before_sent');
        $data['lang_purchase_order_status'] = $this->lang->line('purchase_order_status');
        $data['lang_print_purchase_order'] = $this->lang->line('print_purchase_order');
        $data['lang_sent_to_supplier'] = $this->lang->line('sent_to_supplier');

        $this->load->view('po_edit', $data);
    }

    // Receive PO;
    public function receivepo()
    {
        $id = $this->input->get('id');

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();

        $setting_dateformat = $settingData->datetime_format;

        $data['dateformat'] = $setting_dateformat;
        $data['currency'] = $this->Constant_model->currency_symbol($settingData->currency);
        $data['id'] = $id;

        // Dual pricing: show the wholesale price column when enabled.
        $price_model = isset($settingData->price_model) ? $settingData->price_model : 'purchase_retail';
        $business_type = isset($settingData->business_type) ? $settingData->business_type : 'general_merchant';
        $data['show_wholesale'] = ($price_model == 'purchase_wholesale_retail') || ($business_type == 'wholesale_distributor');

        // Expiry tracking: show the expiry date column when enabled.
        $data['show_expiry'] = ($this->Constant_model->get_expiry_tracking() || $business_type == 'pharmacy');

        // Get Supplier Tax;
        $poDtaData = $this->Constant_model->getDataOneColumn('purchase_order', 'id', "$id");
        $poSupplier_id = $poDtaData[0]->supplier_id;

        $supplierData = $this->Constant_model->getDataOneColumn('suppliers', 'id', "$poSupplier_id");
        $supplier_tax = $supplierData[0]->tax;

        $data['tax'] = $supplier_tax;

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

        $data['lang_send_to_supplier'] = $this->lang->line('send_to_supplier');
        $data['lang_received_from_supplier'] = $this->lang->line('received_from_supplier');
        $data['lang_purchase_order_number'] = $this->lang->line('purchase_order_number');
        $data['lang_created_date'] = $this->lang->line('created_date');
        $data['lang_create_purchase_order'] = $this->lang->line('create_purchase_order');
        $data['lang_note'] = $this->lang->line('note');
        $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
        $data['lang_choose_supplier'] = $this->lang->line('choose_supplier');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_search_product_by_namecode'] = $this->lang->line('search_product_by_namecode');
        $data['lang_product_name'] = $this->lang->line('product_name');
        $data['lang_product_code'] = $this->lang->line('product_code');
        $data['lang_order_qty'] = $this->lang->line('order_qty');
        $data['lang_update_purchase_order'] = $this->lang->line('update_purchase_order');
        $data['lang_edit_po_before_sent'] = $this->lang->line('edit_po_before_sent');
        $data['lang_purchase_order_status'] = $this->lang->line('purchase_order_status');
        $data['lang_print_purchase_order'] = $this->lang->line('print_purchase_order');
        $data['lang_sent_to_supplier'] = $this->lang->line('sent_to_supplier');
        $data['lang_receive_from_supplier'] = $this->lang->line('receive_from_supplier');
        $data['lang_received_from_supplier'] = $this->lang->line('received_from_supplier');
        $data['lang_ordered_quantity'] = $this->lang->line('ordered_quantity');
        $data['lang_received_quantity'] = $this->lang->line('received_quantity');
        $data['lang_each_cost'] = $this->lang->line('each_cost');

        // "Were these items paid?" — the question asked when the receive completes and
        // a payable is posted. Today's date is the default answer for the payment date.
        $data['payment_methods'] = $this->Constant_model->getDataOneColumn('payment_method', 'status', '1');
        $data['today'] = date('Y-m-d');
        $data['lang_paid_question'] = $this->lang->line('paid_question');
        $data['lang_paid_question_help'] = $this->lang->line('paid_question_help');
        $data['lang_paid_in_full'] = $this->lang->line('paid_in_full');
        $data['lang_not_paid_later'] = $this->lang->line('not_paid_later');
        $data['lang_payment_method'] = $this->lang->line('payment_method');
        $data['lang_payment_date'] = $this->lang->line('payment_date');
        $data['lang_print'] = $this->lang->line('print_small_receipt');
        $data['lang_done'] = $this->lang->line('done');
        $data['lang_pay_supplier'] = $this->lang->line('pay_supplier');

        $this->load->view('po_receive', $data);
    }

    // View PO;
    public function viewpo()
    {
        $id = $this->input->get('id');

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();

        $setting_dateformat = $settingData->datetime_format;

        $data['dateformat'] = $setting_dateformat;
        $data['currency'] = $this->Constant_model->currency_symbol($settingData->currency);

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

        $data['lang_send_to_supplier'] = $this->lang->line('send_to_supplier');
        $data['lang_received_from_supplier'] = $this->lang->line('received_from_supplier');
        $data['lang_purchase_order_number'] = $this->lang->line('purchase_order_number');
        $data['lang_created_date'] = $this->lang->line('created_date');
        $data['lang_create_purchase_order'] = $this->lang->line('create_purchase_order');
        $data['lang_note'] = $this->lang->line('note');
        $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
        $data['lang_choose_supplier'] = $this->lang->line('choose_supplier');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_search_product_by_namecode'] = $this->lang->line('search_product_by_namecode');
        $data['lang_product_name'] = $this->lang->line('product_name');
        $data['lang_product_code'] = $this->lang->line('product_code');
        $data['lang_order_qty'] = $this->lang->line('order_qty');
        $data['lang_update_purchase_order'] = $this->lang->line('update_purchase_order');
        $data['lang_edit_po_before_sent'] = $this->lang->line('edit_po_before_sent');
        $data['lang_purchase_order_status'] = $this->lang->line('purchase_order_status');
        $data['lang_print_purchase_order'] = $this->lang->line('print_purchase_order');
        $data['lang_sent_to_supplier'] = $this->lang->line('sent_to_supplier');
        $data['lang_receive_from_supplier'] = $this->lang->line('receive_from_supplier');
        $data['lang_received_from_supplier'] = $this->lang->line('received_from_supplier');
        $data['lang_ordered_quantity'] = $this->lang->line('ordered_quantity');
        $data['lang_received_quantity'] = $this->lang->line('received_quantity');
        $data['lang_each_cost'] = $this->lang->line('each_cost');

        $this->load->view('po_detail', $data);
    }
	
	public function return_viewpo()
    {
        if (!$this->Constant_model->can('return_purchase_order')) {
            redirect(base_url().'dashboard');
        }

        $id = $this->input->get('id');

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();

        $setting_dateformat = $settingData->datetime_format;

        $data['dateformat'] = $setting_dateformat;
        $data['currency'] = $this->Constant_model->currency_symbol($settingData->currency);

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

        $data['lang_send_to_supplier'] = $this->lang->line('send_to_supplier');
        $data['lang_received_from_supplier'] = $this->lang->line('received_from_supplier');
        $data['lang_purchase_order_number'] = $this->lang->line('purchase_order_number');
        $data['lang_created_date'] = $this->lang->line('created_date');
        $data['lang_create_purchase_order'] = $this->lang->line('create_purchase_order');
        $data['lang_note'] = $this->lang->line('note');
        $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
        $data['lang_choose_supplier'] = $this->lang->line('choose_supplier');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_search_product_by_namecode'] = $this->lang->line('search_product_by_namecode');
        $data['lang_product_name'] = $this->lang->line('product_name');
        $data['lang_product_code'] = $this->lang->line('product_code');
        $data['lang_order_qty'] = $this->lang->line('order_qty');
        $data['lang_update_purchase_order'] = $this->lang->line('update_purchase_order');
        $data['lang_edit_po_before_sent'] = $this->lang->line('edit_po_before_sent');
        $data['lang_purchase_order_status'] = $this->lang->line('purchase_order_status');
        $data['lang_print_purchase_order'] = $this->lang->line('print_purchase_order');
        $data['lang_sent_to_supplier'] = $this->lang->line('sent_to_supplier');
        $data['lang_receive_from_supplier'] = $this->lang->line('receive_from_supplier');
        $data['lang_received_from_supplier'] = $this->lang->line('received_from_supplier');
        $data['lang_ordered_quantity'] = $this->lang->line('ordered_quantity');
        $data['lang_received_quantity'] = $this->lang->line('received_quantity');
        $data['lang_each_cost'] = $this->lang->line('each_cost');

        $this->load->view('return_po_detail', $data);
    }

    // ****************************** View Page -- END ****************************** //

    // ****************************** Action To Database -- START ****************************** //

    // Delete Purchase Order;
    public function deletePO()
    {
        $this->load->helper('api');
        $is_ajax = api_requested();

        $id = $this->input->get('id');
        $po_numb = $this->input->get('po_numb');

        $ckExistResult = $this->db->query("SELECT * FROM purchase_order WHERE id = '$id' ");
        $ckExistRows = $ckExistResult->num_rows();

        if ($ckExistRows == 1) {
            if ($this->Constant_model->deleteData('purchase_order', $id)) {
                $this->Constant_model->deleteByColumn('purchase_order_items', 'po_id', $id);

                $this->po_respond($is_ajax, true, "Successfully Deleted Purchase Order : $po_numb");
                return;
            }
        }
        $this->po_respond($is_ajax, false, 'Purchase Order not found.');
    }

    // Receive Items From Supplier;
    public function ReceiveItemsPO()
    {
        $this->load->helper('api');
        $is_ajax = api_requested();

        $id = $this->input->post('id');
        $outlet_id = $this->input->post('outlet_id');

        $discount = $this->input->post('discount');
        $subTotal = $this->input->post('subTotal');
        $tax = $this->input->post('tax');
        $grandTotal = $this->input->post('grandTotal');
		$return_change = $this->input->post('return_change');

        $supplier_tax_per = $this->input->post('dbtax');

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        $existItemResult = $this->db->query("SELECT * FROM purchase_order_items WHERE po_id = '$id' ORDER BY id ASC ");
        $existItemData = $existItemResult->result();

        // Validate BEFORE updating: every item with a received qty must have cost + sales price.
        for ($ex = 0; $ex < count($existItemData); ++$ex) {
            $ex_item_id = $existItemData[$ex]->id;
            if (isset($_POST["receiveQty_$ex_item_id"])) {
                $v_qty = (float) $this->input->post("receiveQty_$ex_item_id");
                if ($v_qty > 0) {
                    $v_cost = $this->input->post("receiveCost_$ex_item_id");
                    $v_price = $this->input->post("receivePrice_$ex_item_id");
                    if ($v_cost === null || $v_cost === '' || (float) $v_cost <= 0) {
                        return $this->po_respond($is_ajax, false, $this->lang->line('enter_cost_price'));
                    }
                    if ($v_price === null || $v_price === '' || (float) $v_price <= 0) {
                        return $this->po_respond($is_ajax, false, $this->lang->line('enter_sales_price'));
                    }
                }
            }
        }

        for ($ex = 0; $ex < count($existItemData); ++$ex) {
            $ex_item_id = $existItemData[$ex]->id;
            $ex_pcode = $existItemData[$ex]->product_code;
            $old_rec_qty = (float) $existItemData[$ex]->received_qty;

            if (isset($_POST["receiveQty_$ex_item_id"]) && isset($_POST["receiveCost_$ex_item_id"])) {
                $rec_qty = $this->input->post("receiveQty_$ex_item_id");
                $rec_cost = $this->input->post("receiveCost_$ex_item_id");
				$rec_price = $this->input->post("receivePrice_$ex_item_id");

                // Dual pricing: optional wholesale selling price (second price).
                $rec_wholesale = $this->input->post("receiveWholesale_$ex_item_id");
                if ($rec_wholesale === null || $rec_wholesale === '') {
                    $rec_wholesale = 0;
                }

                // Optional expiry date (when expiry tracking is enabled).
                $rec_exp_date = $this->input->post("receiveExp_$ex_item_id");
                if ($rec_exp_date === null || $rec_exp_date === '') {
                    $rec_exp_date = null;
                }

                if ($rec_qty > 0) {
                    $upd_po_item_data = array(
                            'received_qty' => $rec_qty,
                            'cost' => $rec_cost,
							'price' => $rec_price,
                            'wholesale_price' => $rec_wholesale,
                    );
                    if ($this->db->field_exists('exp_date', 'purchase_order_items')) {
                        $upd_po_item_data['exp_date'] = $rec_exp_date;
                    }

                    $this->Constant_model->updateData('purchase_order_items', $upd_po_item_data, $ex_item_id);

                    // Update Product Cost;
                    $pcodeIdResult = $this->db->query("SELECT * FROM products WHERE code = '$ex_pcode' ");
                    $pcodeIdData = $pcodeIdResult->result();
                    $pcode_id = $pcodeIdData[0]->id;

                    $upd_product_cost_data = array(
                                'purchase_price' => $rec_cost,
								'retail_price' => $rec_price,
                    );
                    if ((float) $rec_wholesale > 0) {
                        $upd_product_cost_data['wholesale_price'] = $rec_wholesale;
                    }
                    if (!empty($rec_exp_date)) {
                        $upd_product_cost_data['exp_date'] = $rec_exp_date;
                    }
                    $this->Constant_model->updateData('products', $upd_product_cost_data, $pcode_id);

                    // Update Product Inventory;
                    // >= 1, not == 1: a product that already carries more than one
                    // inventory row used to fall into the else-branch below and gain
                    // yet ANOTHER row on every receipt. The oldest row is the one
                    // every other screen reads, so the receipt writes to it.
                    $ckInvResult = $this->db->query("SELECT * FROM inventory WHERE product_code = '$ex_pcode' AND outlet_id = '$outlet_id' ORDER BY id ASC ");
                    $ckInvRows = $ckInvResult->num_rows();
                    if ($ckInvRows >= 1) {
                        $ckInvData = $ckInvResult->result();
                        $ckInv_id = $ckInvData[0]->id;
                        $ckInv_qty = $ckInvData[0]->qty;

                        $combine_qty = $ckInv_qty + ($rec_qty - $old_rec_qty);

                        $upd_inv_data = array(
                                'qty' => $combine_qty,
                        );
                        $this->Constant_model->updateData('inventory', $upd_inv_data, $ckInv_id);
                    } else {
                        // Receiving a PO for a product this outlet has never stocked
                        // creates the stock row — and `inventory.new_qty`,
                        // `.new_qty_date` and `.updatetime` are NOT NULL with no
                        // default, so the three-column insert was refused (error 1364)
                        // and the receipt could not be completed. The received
                        // quantity IS the new quantity for today.
                        $ins_inv_data = array(
                                'product_code' => $ex_pcode,
                                'outlet_id' => $outlet_id,
                                'qty' => $rec_qty,
                                'new_qty' => $rec_qty,
                                'new_qty_date' => date('Y-m-d H:i:s', time()),
                                'updatetime' => date('Y-m-d H:i:s', time()),
                        );
                        $this->Constant_model->insertData('inventory', $ins_inv_data);
                    }
                    unset($ckInvResult);
                    unset($ckInvRows);
                }
            }
        }
        unset($existItemResult);
        unset($existItemData);

        // Check Item Received or Not;
        $ckAllItemResult = $this->db->query("SELECT * FROM purchase_order_items WHERE po_id = '$id' AND received_qty = '0' ");
        $ckAllItemRows = $ckAllItemResult->num_rows();

        $po_became_complete = false;

        if ($ckAllItemRows == 0) {
            // Read the order BEFORE the update: its supplier, and whether it was
            // already complete. A second "receive" click must not owe the money twice.
            $po_before = $this->db->get_where('purchase_order', array('id' => $id))->row();

            $upd_data = array(
                    'status' => '3',
                    'received_user_id' => $us_id,
                    'received_datetime' => $tm,
                    'discount_amount' => $discount,
                    'subTotal' => $subTotal,
                    'tax' => $tax,
                    'grandTotal' => $grandTotal,
					'return_change' =>	$return_change,
                    'supplier_tax' => $supplier_tax_per,
            );
            $this->Constant_model->updateData('purchase_order', $upd_data, $id);

            $po_became_complete = ($po_before && (string) $po_before->status !== '3');
        }

        // SUPPLIER PAYABLE — the goods are in and the bill is final, so what we owe
        // this supplier is now a fact of the ledger. ONE debit per purchase order,
        // keyed by 'PO-<id>': receiving the same order twice cannot owe it twice.
        // The supplier is settled later (fully or in part) from the supplier ledger.
        $payable_amount  = 0;
        $payable_balance = null;
        $payable_supplier_name = '';
        $payable_po_number = '';

        if ($po_became_complete && $this->Constant_model->supplier_ledger_ready()) {
            $supplier_id = (int) $po_before->supplier_id;
            $reference   = 'PO-' . (int) $id;
            $amount      = round((float) $grandTotal, 2);

            $already = $this->db->query(
                "SELECT COUNT(*) AS n FROM supplier_ledger WHERE reference_id = ?",
                array($reference)
            )->row();

            if ($supplier_id > 0 && $amount > 0 && (!$already || (int) $already->n === 0)) {
                $this->Constant_model->post_supplier_ledger_entry(array(
                    'supplier_id'         => $supplier_id,
                    'entry_type'          => 'debit',
                    'amount'              => $amount,
                    'payment_method_id'   => null,
                    'payment_method_name' => '',
                    'reference_id'        => $reference,
                    'note'                => 'Goods received - PO ' . $po_before->po_number,
                    'created_user_id'     => $us_id,
                    'created_datetime'    => $tm,
                ));

                $payable_amount  = $amount;
                $payable_balance = $this->Constant_model->supplier_balance($supplier_id);
                $payable_po_number = $po_before->po_number;

                $supplier_row = $this->db->get_where('suppliers', array('id' => $supplier_id))->row();
                $payable_supplier_name = $supplier_row ? $supplier_row->name : $po_before->supplier_name;
            }
        }

        // The view uses these to ask "were these items paid?" — and only when there is
        // something to settle.
        $this->po_respond($is_ajax, true, 'Successfully Received Item(s) from Supplier.', null, array(
            'po_id'           => (int) $id,
            'po_number'       => $payable_po_number,
            'supplier_name'   => $payable_supplier_name,
            'payable_amount'  => $payable_amount,
            'payable_balance' => $payable_balance,
        ));
        return;
    }

    // Settle the payable a RECEIVED purchase order created — the answer to the
    // receive screen's "were these items paid?" question.
    //
    // ReceiveItemsPO() already posted the DEBIT (we owe for the goods). This posts the
    // matching CREDIT, keyed by the same 'PO-<id>' reference, so the statement shows
    // the two lines together and no order can ever be settled twice. Nothing else
    // about the money changes: the ledger balance is the only thing that moves.
    public function settleReceivedPO()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
            return;
        }

        // Receiving is what grants this step — whoever may receive the goods may say
        // how they were paid for; it is not a supplier-settings action.
        if (!$this->Constant_model->can('purchase_order')) {
            api_response(false, $this->lang->line('not_allowed'));
            return;
        }

        if (!$this->Constant_model->supplier_ledger_ready()) {
            api_response(false, $this->lang->line('supplier_ledger_not_ready'));
            return;
        }

        $po_id             = (int) api_input('id');
        $payment_method_id = api_input('payment_method_id');
        $note              = api_input('note');
        $payment_date      = $this->Constant_model->payment_date_or_today(api_input('payment_date'));

        if ($payment_date === '') {
            api_response(false, $this->lang->line('enter_valid_payment_date'));
            return;
        }

        $payable = $this->Constant_model->supplier_po_payable($po_id);

        if (!$payable || $payable['amount'] <= 0) {
            api_response(false, $this->lang->line('no_received_payable'));
            return;
        }

        if ($payable['settled']) {
            api_response(false, $this->lang->line('po_already_settled'));
            return;
        }

        $po = $this->db->get_where('purchase_order', array('id' => $po_id))->row();

        $pay_name = '';
        if (!empty($payment_method_id)) {
            $pm = $this->db->get_where('payment_method', array('id' => $payment_method_id))->row();
            if ($pm) {
                $pay_name = $pm->name;
            }
        }

        $payment_note = 'Paid on receipt - PO ' . ($po ? $po->po_number : '');
        if (!empty($note)) {
            $payment_note .= ' - ' . strip_tags($note);
        }

        $ledger_id = $this->Constant_model->post_supplier_ledger_entry(array(
            'supplier_id'         => $payable['supplier_id'],
            'entry_type'          => 'credit',
            'amount'              => $payable['amount'],
            'payment_method_id'   => ($payment_method_id === '' || $payment_method_id === null) ? null : (int) $payment_method_id,
            'payment_method_name' => $pay_name,
            'reference_id'        => 'PO-' . $po_id,
            'note'                => $payment_note,
            'payment_date'        => $payment_date,
            'created_user_id'     => $this->session->userdata('user_id'),
            'created_datetime'    => date('Y-m-d H:i:s', time()),
        ));

        if (!$ledger_id) {
            api_response(false, $this->lang->line('supplier_payment_failed'));
            return;
        }

        api_response(true, $this->lang->line('supplier_payment_saved'), array(
            'receipt' => $this->Constant_model->supplier_payment_receipt($ledger_id),
        ));
    }

    // Update Purchase Order;
    public function updatePO()
    {
        $this->load->helper('api');
        $is_ajax = api_requested();

        $id = $this->input->post('id');
        $status = $this->input->post('po_status');

        $po_numb = strip_tags($this->input->post('po_number'));
        $outlet = strip_tags($this->input->post('outlet'));
        $supplier = strip_tags($this->input->post('supplier'));
        $po_date = strip_tags($this->input->post('po_date'));
        $note = strip_tags($this->input->post('note'));

        $row_count = $this->input->post('row_count');

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        if (empty($po_numb)) {
            return $this->po_respond($is_ajax, false, 'Please enter Purchase Order Number!');
        } elseif (empty($outlet)) {
            return $this->po_respond($is_ajax, false, 'Please select Outlet for Purchase Order!');
        } elseif (empty($supplier)) {
            return $this->po_respond($is_ajax, false, 'Please select Supplier for Purchase Order!');
        } else {

            // Check PO Number;
            $ckPOResult = $this->db->query("SELECT * FROM purchase_order WHERE po_number = '$po_numb' AND id != '$id' ");
            $ckPORows = $ckPOResult->num_rows();
            if ($ckPORows > 0) {
                return $this->po_respond($is_ajax, false, "Purchase Order Number : $po_numb is already existing in the system! Please try another one!");
            } else {
                $supplierDtaData = $this->Constant_model->getDataOneColumn('suppliers', 'id', $supplier);

                $supplier_name = $supplierDtaData[0]->name;
                $supplier_email = $supplierDtaData[0]->email;
                $supplier_address = $supplierDtaData[0]->address;
                $supplier_tel = $supplierDtaData[0]->tel;
                $supplier_fax = $supplierDtaData[0]->fax;

                $outletDtaData = $this->Constant_model->getDataOneColumn('outlets', 'id', $outlet);
                $outlet_name = $outletDtaData[0]->name;
                $outlet_address = $outletDtaData[0]->address;
                $outlet_contact = $outletDtaData[0]->contact_number;

                $upd_po_data = array(
                        'po_number' => $po_numb,
                        'supplier_id' => $supplier,
                        'supplier_name' => $supplier_name,
                        'supplier_email' => $supplier_email,
                        'supplier_address' => $supplier_address,
                        'supplier_tel' => $supplier_tel,
                        'supplier_fax' => $supplier_fax,
                        'outlet_id' => $outlet,
                        'outlet_name' => $outlet_name,
                        'outlet_address' => $outlet_address,
                        'outlet_contact' => $outlet_contact,
                        'note' => $note,
                        'updated_user_id' => $us_id,
                        'updated_datetime' => $tm,
                        'status' => $status,
                );
                $this->Constant_model->updateData('purchase_order', $upd_po_data, $id);

                // Update Existing Item -- START;
                $existItemResult = $this->db->query("SELECT * FROM purchase_order_items WHERE po_id = '$id' ORDER BY id ASC ");
                $existItemData = $existItemResult->result();
                for ($ex = 0; $ex < count($existItemData); ++$ex) {
                    $ex_item_id = $existItemData[$ex]->id;

                    $ex_upd_qty = $this->input->post("existQty_$ex_item_id");

                    $upd_po_item_data = array(
                            'ordered_qty' => $ex_upd_qty,
                    );
                    $this->Constant_model->updateData('purchase_order_items', $upd_po_item_data, $ex_item_id);
                }
                unset($existItemResult);
                unset($existItemData);
                // Update Existing Item -- END;

                // New Item -- START;
                // PO Items;
                for ($i = 1; $i < $row_count; ++$i) {
                    $pcode = $this->input->post("pcode_$i");
                    $qty = $this->input->post("qty_$i");

                    if ($qty > 0) {
                        // `purchase_order_items.received_qty`, `.cost` and `.price`
                        // are NOT NULL with no default, so a line added while editing
                        // refused the insert (error 1364). Nothing has been received
                        // for a new line and its price is set when it arrives.
                        $ins_po_item_data = array(
                                'po_id' => $id,
                                'product_code' => $pcode,
                                'ordered_qty' => $qty,
                                'received_qty' => 0,
                                'cost' => 0,
                                'price' => 0,
                        );
                        $this->Constant_model->insertData('purchase_order_items', $ins_po_item_data);
                    }
                }
                // New Item -- END;

                return $this->po_respond($is_ajax, true, 'Successfully Updated Purchase Order');
            }
        }
    }

    // Insert New Purchase Order;
    public function insertNewPO()
    {
        $this->load->helper('api');
        $is_ajax = api_requested();

        $po_numb = strip_tags($this->input->post('po_number'));
        $outlet = strip_tags($this->input->post('outlet'));
        $supplier = strip_tags($this->input->post('supplier'));
        $po_date = strip_tags($this->input->post('po_date'));
        $note = strip_tags($this->input->post('note'));

        $row_count = $this->input->post('row_count');

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        $po_date = date('Y-m-d', time());

        if (empty($po_numb)) {
            return $this->po_respond($is_ajax, false, 'Please enter Purchase Order Number!');
        } elseif (empty($outlet)) {
            return $this->po_respond($is_ajax, false, 'Please select Outlet for Purchase Order!');
        } elseif (empty($supplier)) {
            return $this->po_respond($is_ajax, false, 'Please select Supplier for Purchase Order!');
        } else {

            /*
            $temp_fn 	= $_FILES['uploadFile']['name'];
            if(!empty($temp_fn)){
                if ($_FILES['uploadFile']['size'] > 2048000 ){
                    $this->session->set_flashdata('alert_msg', array('failure', 'Create Purchase Order', "Upload file size must be less than 2MB!"));
                    redirect(base_url().'purchase_order/create_purchase_order');
                    die();
                }
            }
            */

            // Check PO Number;
            $ckPOResult = $this->db->query("SELECT * FROM purchase_order WHERE po_number = '$po_numb' ");
            $ckPORows = $ckPOResult->num_rows();
            if ($ckPORows > 0) {
                return $this->po_respond($is_ajax, false, "Purchase Order Number : $po_numb is already existing in the system! Please try another one!");
            } else {
                $supplierDtaData = $this->Constant_model->getDataOneColumn('suppliers', 'id', $supplier);

                $supplier_name = $supplierDtaData[0]->name;
                $supplier_email = $supplierDtaData[0]->email;
                $supplier_address = $supplierDtaData[0]->address;
                $supplier_tel = $supplierDtaData[0]->tel;
                $supplier_fax = $supplierDtaData[0]->fax;

                $outletDtaData = $this->Constant_model->getDataOneColumn('outlets', 'id', $outlet);
                $outlet_name = $outletDtaData[0]->name;
                $outlet_address = $outletDtaData[0]->address;
                $outlet_contact = $outletDtaData[0]->contact_number;

                $ins_po_data = array(
                        'po_number' 			=> 	$po_numb,
                        "discount_amount"			=>	"0",
                        "discount_percentage"		=>	"",
                        "subTotal"					=>	"0.00",
                        "tax"						=>	"0.00",
                        "grandTotal"				=>	"0.00",
                        'supplier_id' 				=> 	$supplier,
                        "supplier_tax"				=>	"0",
                        'supplier_name' 			=> 	$supplier_name,
                        'supplier_email' 			=> 	$supplier_email,
                        'supplier_address' 			=> 	$supplier_address,
                        'supplier_tel' 				=> 	$supplier_tel,
                        'supplier_fax' 				=> 	$supplier_fax,
                        'outlet_id' 				=> 	$outlet,
                        'outlet_name' 				=> 	$outlet_name,
                        'outlet_address' 			=> 	$outlet_address,
                        'outlet_contact' 			=> 	$outlet_contact,
                        'po_date' 					=> 	$po_date,
                        "attachment_file"			=>	"",
                        'note' 						=> 	$note,
                        'created_user_id' 			=> 	$us_id,
                        'created_datetime' 			=> 	$tm,
                        "updated_user_id"			=>	"0",
                        "updated_datetime"			=>	"0000-00-00 00:00:00",
                        "received_user_id"			=>	"0",
                        "received_datetime"			=>	"0000-00-00 00:00:00",
                        'status' 					=> 	'2',
                
                        // `purchase_order.sale_value` and `.return_change` are NOT NULL
                        // with no default: leaving them out refused the whole insert
                        // (error 1364), so a purchase order could not be created.
                        'sale_value'    => '0.00',
                        'return_change' => '0.00',
                );
                $po_id = $this->Constant_model->insertDataReturnLastId('purchase_order', $ins_po_data);

                /*
                $mainPhoto_fn 		= $_FILES['uploadFile']['name'];
                if(!empty($mainPhoto_fn)){
                    $main_ext 			= pathinfo($mainPhoto_fn, PATHINFO_EXTENSION);
                    $mainPhoto_name 	= $po_id."_".time().".$main_ext";

                    // Main Photo -- START;
                    $config['upload_path'] = './assets/upload/po/';
                    $config['allowed_types'] = '*';
                    $config['file_name'] = $mainPhoto_name;
                    $this->load->library('upload', $config);

                    if ( ! $this->upload->do_upload("uploadFile")) {
                        $error = array('error' => $this->upload->display_errors());
                    } else {

                        $upd_file_name_data 	= array(
                                "attachment_file"		=>	$mainPhoto_name
                        );
                        $this->Constant_model->updateData("purchase_order", $upd_file_name_data, $po_id);

                    }
                }
                */

                // PO Items;
                for ($i = 1; $i < $row_count; ++$i) {
                    $pcode = $this->input->post("pcode_$i");
                    $qty = $this->input->post("qty_$i");

                    if ($qty > 0) {
                        $ins_po_item_data = array(
                                'po_id' 			=> 	$po_id,
                                'product_code' 		=> 	$pcode,
                                'ordered_qty' 		=> 	$qty,
                                "received_qty"		=>	"0",
                                "cost"				=>	"0.00",
                                // `price` is NOT NULL too; the buying price is filled in when
                                // the goods actually arrive (receivepo).
                                'price'                         =>      0
                        );
                        $this->Constant_model->insertData('purchase_order_items', $ins_po_item_data);
                    }
                }

                return $this->po_respond($is_ajax, true, "Successfully Created Purchase Order : $po_numb");
            }
            unset($ckPOResult);
            unset($ckPORows);
        }
    }
	
	 // Insert New Purchase Order (return from an existing PO);
    public function insertReturnPO()
    {
        $this->load->helper('api');
        $is_ajax = api_requested();

        if (!$this->Constant_model->can('return_purchase_order')) {
            $this->po_respond($is_ajax, false, 'Permission denied.');
            return;
        }

        $orig_po_number = strip_tags($this->input->post('po_number'));
        $orig_po_id     = strip_tags($this->input->post('orig_po_id'));
        $outlet = strip_tags($this->input->post('outlet'));
        $supplier = strip_tags($this->input->post('supplier'));
        $po_date = strip_tags($this->input->post('po_date'));
        $note = strip_tags($this->input->post('note'));

        $row_count = $this->input->post('row_count');

        $us_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());

        $po_date = date('Y-m-d', time());

        if (empty($orig_po_number)) {
            $this->po_respond($is_ajax, false, 'Please enter Purchase Order Number!', base_url().'purchase_order/return_purchase_order');
            return;
        } elseif (empty($outlet)) {
            $this->po_respond($is_ajax, false, 'Please select Outlet for Purchase Order!', base_url().'purchase_order/return_purchase_order');
            return;
        } elseif (empty($supplier)) {
            $this->po_respond($is_ajax, false, 'Please select Supplier for Purchase Order!', base_url().'purchase_order/return_purchase_order');
            return;
        } else {

            /*
            $temp_fn 	= $_FILES['uploadFile']['name'];
            if(!empty($temp_fn)){
                if ($_FILES['uploadFile']['size'] > 2048000 ){
                    $this->session->set_flashdata('alert_msg', array('failure', 'Create Purchase Order', "Upload file size must be less than 2MB!"));
                    redirect(base_url().'purchase_order/create_purchase_order');
                    die();
                }
            }
            */

            // Generate a unique return PO number based on the original PO.
            $base_po = 'R-' . $orig_po_number;
            $po_numb = $base_po;
            $ret_suffix = 2;
            while ($this->db->get_where('return_purchases', array('po_number' => $po_numb))->num_rows() > 0) {
                $po_numb = $base_po . '-' . $ret_suffix;
                $ret_suffix++;
            }

            if (true) {
                $supplierDtaData = $this->Constant_model->getDataOneColumn('suppliers', 'id', $supplier);

                $supplier_name = $supplierDtaData[0]->name;
                $supplier_email = $supplierDtaData[0]->email;
                $supplier_address = $supplierDtaData[0]->address;
                $supplier_tel = $supplierDtaData[0]->tel;
                $supplier_fax = $supplierDtaData[0]->fax;

                $outletDtaData = $this->Constant_model->getDataOneColumn('outlets', 'id', $outlet);
                $outlet_name = $outletDtaData[0]->name;
                $outlet_address = $outletDtaData[0]->address;
				$outlet_id = $outletDtaData[0]->id;
                $outlet_contact = $outletDtaData[0]->contact_number;

                $ins_po_data = array(
                        'po_number' 			=> 	$po_numb,
                        "discount_amount"			=>	"0",
                        "discount_percentage"		=>	"",
                        "subTotal"					=>	"0.00",
                        "tax"						=>	"0.00",
                        "grandTotal"				=>	"0.00",
                        'supplier_id' 				=> 	$supplier,
                        "supplier_tax"				=>	"0",
                        'supplier_name' 			=> 	$supplier_name,
                        'supplier_email' 			=> 	$supplier_email,
                        'supplier_address' 			=> 	$supplier_address,
                        'supplier_tel' 				=> 	$supplier_tel,
                        'supplier_fax' 				=> 	$supplier_fax,
                        'outlet_id' 				=> 	$outlet,
                        'outlet_name' 				=> 	$outlet_name,
                        'outlet_address' 			=> 	$outlet_address,
                        'outlet_contact' 			=> 	$outlet_contact,
                        'po_date' 					=> 	$po_date,
                        "attachment_file"			=>	"",
                        'note' 						=> 	$note,
                        'created_user_id' 			=> 	$us_id,
                        'created_datetime' 			=> 	$tm,
                        "updated_user_id"			=>	"0",
                        "updated_datetime"			=>	"0000-00-00 00:00:00",
                        "received_user_id"			=>	"0",
                        "received_datetime"			=>	"0000-00-00 00:00:00",
                        'status' 					=> 	'2',
                
                        // Same NOT NULL drift as purchase_order above.
                        'return_change' => '0.00',
                );
                $po_id = $this->Constant_model->insertDataReturnLastId('return_purchases', $ins_po_data);

                /*
                $mainPhoto_fn 		= $_FILES['uploadFile']['name'];
                if(!empty($mainPhoto_fn)){
                    $main_ext 			= pathinfo($mainPhoto_fn, PATHINFO_EXTENSION);
                    $mainPhoto_name 	= $po_id."_".time().".$main_ext";

                    // Main Photo -- START;
                    $config['upload_path'] = './assets/upload/po/';
                    $config['allowed_types'] = '*';
                    $config['file_name'] = $mainPhoto_name;
                    $this->load->library('upload', $config);

                    if ( ! $this->upload->do_upload("uploadFile")) {
                        $error = array('error' => $this->upload->display_errors());
                    } else {

                        $upd_file_name_data 	= array(
                                "attachment_file"		=>	$mainPhoto_name
                        );
                        $this->Constant_model->updateData("purchase_order", $upd_file_name_data, $po_id);

                    }
                }
                */

                // PO Items;
                for ($i = 1; $i < $row_count; ++$i) {
                    $pcode = $this->input->post("pcode_$i");
                    $qty = $this->input->post("qty_$i");
					$price = $this->input->post("price_$i");

                    if ($qty > 0) {
                        $ins_po_item_data = array(
                                'po_id' 			=> 	$po_id,
                                'product_code' 		=> 	$pcode,
                                'ordered_qty' 		=> 	$qty,
                                "received_qty"		=>	"0",
                                "cost"				=>	$price,
                        );
                        $this->Constant_model->insertData('return_purchase_order_items', $ins_po_item_data);

                        // Correct the original PO item cost + product purchase price.
                        if (!empty($orig_po_id) && !empty($price)) {
                            $this->db->where('po_id', $orig_po_id);
                            $this->db->where('product_code', $pcode);
                            $this->db->update('purchase_order_items', array('cost' => $price));

                            $this->db->where('code', $pcode);
                            $this->db->update('products', array('purchase_price' => $price));
                        }

                    // Update Product Inventory;
                    // >= 1 + ORDER BY id: a product may carry several rows for this
                    // outlet; the return is taken off the oldest one.
                    $ckInvResult = $this->db->query("SELECT * FROM inventory WHERE product_code = '$pcode' AND outlet_id = '$outlet_id' ORDER BY id ASC ");
                    $ckInvRows = $ckInvResult->num_rows();
                    if ($ckInvRows >= 1) {
                        $ckInvData = $ckInvResult->result();
                        $ckInv_id = $ckInvData[0]->id;
                        $ckInv_qty = $ckInvData[0]->qty;

                        $combine_qty = $ckInv_qty - $qty;

                        $upd_inv_data = array(
                                'qty' => $combine_qty,
                        );
                        $this->Constant_model->updateData('inventory', $upd_inv_data, $ckInv_id);
                    }
                    unset($ckInvResult);
                    unset($ckInvRows);
					}
					
                }

                $this->po_respond($is_ajax, true, "Successfully Created Return Purchase Order : $po_numb", base_url().'purchase_order/return_po_view');
                return;
            }
        }
    }

	
    // ****************************** Action To Database -- END ****************************** //

    public function searchProduct()
    {
        $q = $this->input->get('q');

        $array = array();

        $searchResult = $this->db->query("SELECT * FROM products WHERE code LIKE '$q%' OR name LIKE '%$q%' ");
        $searchData = $searchResult->result();

        for ($s = 0; $s < count($searchData); ++$s) {
            $search_pcode = $searchData[$s]->code;
            $search_pname = $searchData[$s]->name;

            //$search_combile 	= $search_pcode." ($search_pname)";

            $search_combile = $search_pcode;

            $array[] = $search_combile;
        }
        unset($searchResult);
        unset($searchData);

        echo json_encode($array);
    }

    // AJAX: search products by name or code for the PO product picker.
    public function search_products_ajax()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }

        $term = api_input('term');

        $this->db->select('code, name');
        if (!empty($term)) {
            $this->db->group_start();
            $this->db->like('code', $term);
            $this->db->or_like('name', $term);
            $this->db->group_end();
            // Exact code match first so the top result is the scanned/typed product.
            $this->db->order_by('(code = ' . $this->db->escape($term) . ')', 'DESC', false);
        }
        $this->db->order_by('name', 'ASC');
        $this->db->limit(20);
        $products = $this->db->get('products')->result_array();

        api_response(true, 'ok', array('products' => $products));
    }

    // AJAX: fetch a purchase order + its items for the Return PO form.
    public function get_po_json()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url());
        }

        if (!$this->Constant_model->can('return_purchase_order')) {
            api_response(false, 'Permission denied.');
            return;
        }

        $po_number = $this->input->get('po_number');
        if (empty($po_number)) {
            api_response(false, 'Please enter a Purchase Order Number.');
            return;
        }

        $poData = $this->db->get_where('purchase_order', array('po_number' => $po_number))->row();
        if (!$poData) {
            api_response(false, 'Purchase Order not found.');
            return;
        }

        $items = array();
        $itemResult = $this->db->query("SELECT * FROM purchase_order_items WHERE po_id = '" . $this->db->escape_str($poData->id) . "' ORDER BY id ASC");
        foreach ($itemResult->result() as $it) {
            $pname = '';
            $purchase_price = $it->cost;
            $p = $this->db->get_where('products', array('code' => $it->product_code))->row();
            if ($p) {
                $pname = $p->name;
                if (empty($purchase_price) || (float) $purchase_price <= 0) {
                    $purchase_price = $p->purchase_price;
                }
            }
            $items[] = array(
                'id'           => $it->id,
                'product_code' => $it->product_code,
                'product_name' => $pname,
                'ordered_qty'  => $it->ordered_qty,
                'received_qty' => $it->received_qty,
                'cost'         => $purchase_price,
            );
        }

        api_response(true, 'ok', array(
            'id'            => $poData->id,
            'po_number'     => $poData->po_number,
            'supplier_id'   => $poData->supplier_id,
            'supplier_name' => $poData->supplier_name,
            'outlet_id'     => $poData->outlet_id,
            'outlet_name'   => $poData->outlet_name,
            'status'        => $poData->status,
            'items'         => $items,
        ));
    }

    public function checkPcode()
    {
        $pcode = $this->input->get('pcode');

        $ckPcodeResult = $this->db->query("SELECT * FROM products WHERE code = '$pcode' ");
        $ckPcodeRows = $ckPcodeResult->num_rows();

        if ($ckPcodeRows == 0) {
            $response = array(
                'errorMsg' => 'failure',
                'name' => '',
            );
        } else {
            $ckPcodeData = $ckPcodeResult->result();
            $ckPcode_name = $ckPcodeData[0]->name;

            $response = array(
                'errorMsg' => 'success',
                'name' => $ckPcode_name,
            );
        }
        echo json_encode($response);
    }

    public function deletePOItem()
    {
        $this->load->helper('api');
        $is_ajax = api_requested();

        if (!$this->Constant_model->can('purchase_order')) {
            $this->po_respond($is_ajax, false, 'Permission denied.');
            return;
        }

        $po_item_id = $this->input->get('po_item_id');
        $po_id = $this->input->get('po_id');

        $ckFirstData = $this->Constant_model->getDataOneColumn('purchase_order_items', 'id', $po_item_id);
        if (count($ckFirstData) == 1) {
            $item_pcode = $ckFirstData[0]->product_code;
            $item_rec_qty = $ckFirstData[0]->received_qty;

            // Deduct the received quantity back out of inventory.
            if ($item_rec_qty > 0) {
                $poData = $this->Constant_model->getDataOneColumn('purchase_order', 'id', $po_id);
                if (count($poData) == 1) {
                    $po_outlet_id = $poData[0]->outlet_id;

                    $ckInvResult = $this->db->query("SELECT * FROM inventory WHERE product_code = '$item_pcode' AND outlet_id = '$po_outlet_id' ORDER BY id ASC ");
                    $ckInvRows = $ckInvResult->num_rows();
                    if ($ckInvRows >= 1) {
                        $ckInvData = $ckInvResult->result();
                        $ckInv_id = $ckInvData[0]->id;
                        $ckInv_qty = $ckInvData[0]->qty;

                        $combine_qty = $ckInv_qty - $item_rec_qty;

                        $upd_inv_data = array('qty' => $combine_qty);
                        $this->Constant_model->updateData('inventory', $upd_inv_data, $ckInv_id);
                    }
                    unset($ckInvResult);
                    unset($ckInvRows);
                }
            }

            if ($this->Constant_model->deleteData('purchase_order_items', $po_item_id)) {
                // Recompute the PO totals from the remaining items and flag the PO as edited.
                $poRow = $this->db->get_where('purchase_order', array('id' => $po_id))->row();
                if ($poRow) {
                    $discount = (float) $poRow->discount_amount;
                    $supplier_tax = (float) $poRow->supplier_tax;

                    $gross = 0;
                    $sale_value = 0;
                    $remainItems = $this->db->get_where('purchase_order_items', array('po_id' => $po_id))->result();
                    foreach ($remainItems as $rit) {
                        $gross += ((float) $rit->received_qty * (float) $rit->cost);
                        $sale_value += ((float) $rit->received_qty * (float) $rit->price);
                    }
                    $gross -= $discount;
                    $taxTotal = $gross * ($supplier_tax / 100);
                    $subTotal = $gross - $taxTotal;
                    $grandTotal = $gross;

                    $upd_po_data = array(
                        'subTotal'         => $subTotal,
                        'tax'              => $taxTotal,
                        'grandTotal'       => $grandTotal,
                        'sale_value'       => $sale_value,
                        'updated_user_id'  => $this->session->userdata('user_id'),
                        'updated_datetime' => date('Y-m-d H:i:s', time()),
                    );
                    if ($this->db->field_exists('is_edited', 'purchase_order')) {
                        $upd_po_data['is_edited'] = 1;
                    }

                    $this->db->where('id', $po_id);
                    $this->db->update('purchase_order', $upd_po_data);
                }

                $this->po_respond($is_ajax, true, 'Successfully Deleted Purchase Order Item.', base_url().'purchase_order/editpo?id='.$po_id);
                return;
            }
        }

        $this->po_respond($is_ajax, false, 'Error on deleting Purchase Order Item!', base_url().'purchase_order/editpo?id='.$po_id);
    }

    // Export Purchase Order to PDF;
    public function exportPurchaseOrder()
    {
        $id = $this->input->get('id');

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();

        $setting_dateformat = $settingData->datetime_format;

        $data['dateformat'] = $setting_dateformat;
        $data['currency'] = $this->Constant_model->currency_symbol($settingData->currency);
        $data['id'] = $id;

        // Get Supplier Tax;
        $poDtaData = $this->Constant_model->getDataOneColumn('purchase_order', 'id', "$id");
        $poSupplier_id = $poDtaData[0]->supplier_id;

        $supplierData = $this->Constant_model->getDataOneColumn('suppliers', 'id', "$poSupplier_id");
        $supplier_tax = $supplierData[0]->tax;

        $data['tax'] = $supplier_tax;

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

        $data['lang_send_to_supplier'] = $this->lang->line('send_to_supplier');
        $data['lang_received_from_supplier'] = $this->lang->line('received_from_supplier');
        $data['lang_purchase_order_number'] = $this->lang->line('purchase_order_number');
        $data['lang_created_date'] = $this->lang->line('created_date');
        $data['lang_create_purchase_order'] = $this->lang->line('create_purchase_order');
        $data['lang_note'] = $this->lang->line('note');
        $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
        $data['lang_choose_supplier'] = $this->lang->line('choose_supplier');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_search_product_by_namecode'] = $this->lang->line('search_product_by_namecode');
        $data['lang_product_name'] = $this->lang->line('product_name');
        $data['lang_product_code'] = $this->lang->line('product_code');
        $data['lang_order_qty'] = $this->lang->line('order_qty');
        $data['lang_update_purchase_order'] = $this->lang->line('update_purchase_order');
        $data['lang_edit_po_before_sent'] = $this->lang->line('edit_po_before_sent');
        $data['lang_purchase_order_status'] = $this->lang->line('purchase_order_status');
        $data['lang_print_purchase_order'] = $this->lang->line('print_purchase_order');
        $data['lang_sent_to_supplier'] = $this->lang->line('sent_to_supplier');
        $data['lang_receive_from_supplier'] = $this->lang->line('receive_from_supplier');
        $data['lang_received_from_supplier'] = $this->lang->line('received_from_supplier');
        $data['lang_ordered_quantity'] = $this->lang->line('ordered_quantity');
        $data['lang_received_quantity'] = $this->lang->line('received_quantity');
        $data['lang_each_cost'] = $this->lang->line('each_cost');



       

        $data['lang_purchase_order'] = $this->lang->line('purchase_order');
        $data['lang_purchase_order_number'] = $this->lang->line('purchase_order_number');
        $data['lang_suppliers'] = $this->lang->line('suppliers');
        $data['lang_created_date'] = $this->lang->line('created_date');
        $data['lang_product_name'] = $this->lang->line('product_name');
        $data['lang_product_code'] = $this->lang->line('product_code');
        $data['lang_ordered_quantity'] = $this->lang->line('ordered_quantity');
        $data['lang_note'] = $this->lang->line('note');
        $data['lang_outlets'] = $this->lang->line('outlets');
        $data['lang_address'] = $this->lang->line('address');
        $data['lang_telephone'] = $this->lang->line('telephone');
        $data['lang_fax'] = $this->lang->line('fax');
        $data['lang_email'] = $this->lang->line('email');
        $data['lang_ship_to'] = $this->lang->line('ship_to');
        $data['lang_authorized_by'] = $this->lang->line('authorized_by');
        $data['lang_signature'] = $this->lang->line('signature');

        $this->load->view('po_print', $data);
    }
}
