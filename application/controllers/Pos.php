<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Pos extends CI_Controller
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

    /**
     * Offline POS — import context.
     * -----------------------------------------------------------------
     * When this is NOT null, insertSale() is being replayed for a sale that was
     * rung while the till had no internet (see docs/OFFLINE_POS_PROPOSAL.md).
     *
     * Why replay instead of a second insert routine: the proposal requires ONE
     * writer for a sale (§13.1). Refactoring this 450-line method would put the
     * business logic at risk, so the importer instead populates $_POST exactly
     * as the online form would have and re-enters insertSale(). Only three
     * things differ, and each is a one-line guard:
     *   • which user is credited          -> _sale_user_id()
     *   • the timestamp written           -> _sale_datetime()
     *   • return the id instead of a redirect
     * When it is null nothing changes at all for the online flow.
     *
     * @var array|null ['user_id' => int, 'created_datetime' => 'Y-m-d H:i:s']
     */
    private $_offline_import = null;

    /**
     * The payment method that turns a sale into credit ("Debit").
     * Mirrors DEBIT_METHOD_ID in views/pos_tw.php: the till hides it for a walk-in
     * buyer and this constant is the server-side twin of that rule.
     */
    const DEBIT_METHOD_ID = '6';

    /** Acting user for a sale — an offline replay wins over the session. */
    private function _sale_user_id()
    {
        if ($this->_offline_import !== null) {
            return (int) $this->_offline_import['user_id'];
        }

        return $this->session->userdata('user_id');
    }

    /**
     * Timestamp written onto a sale.
     * For an offline replay this is the moment the sale actually happened on
     * the till, NOT the sync time — so orders.ordered_datetime and
     * daily_inventory land on the correct day (§10 #8).
     */
    private function _sale_datetime()
    {
        if ($this->_offline_import !== null) {
            return $this->_offline_import['created_datetime'];
        }

        return date('Y-m-d H:i:s', time());
    }

    /**
     * The purchase price is a HARD FLOOR: a sale may never be priced below what the
     * product cost the shop. Walks the posted lines and returns the FIRST offender,
     * or null when every line sits at or above cost. A product with no purchase price
     * on file (0) has no floor — the shop has never told us what it paid.
     *
     * @return array|null ['code' => string, 'name' => string, 'cost' => float, 'price' => float]
     */
    private function _first_line_below_cost($row_count)
    {
        for ($i = 1; $i <= $row_count; ++$i) {
            $pcode = $this->input->post("pcode_$i");

            if (empty($pcode)) {
                continue;
            }

            $prodData = $this->Constant_model->getDataOneColumn('products', 'code', $pcode);
            if (count($prodData) == 0) {
                continue;
            }

            $cost  = (float) $prodData[0]->purchase_price;
            $price = (float) $this->input->post("price_$i");

            if ($cost > 0 && $price < $cost) {
                return array(
                    'code'  => $pcode,
                    'name'  => $prodData[0]->name,
                    'cost'  => $cost,
                    'price' => $price,
                );
            }
        }

        return null;
    }

    /**
     * The purchase price is also a floor for a DISCOUNT, not only for a price.
     *
     * The per-line clamp in _first_line_below_cost() stops one price dropping under
     * cost, but a cashier could keep every line at list price and then take the
     * profit — and more than the profit — out of the cart total instead. The rule is
     * the same one the shop applies to a price: a sale may reduce profit, never turn
     * into a loss.
     *
     * `$dis_amt` arrives either as an amount ("250") or as a percentage ("10%"), the
     * same two shapes the till shows.
     *
     * @return array|null ['cost' => float, 'net' => float, 'max' => float]
     */
    private function _discount_below_cost($row_count, $sub_total, $dis_amt)
    {
        $cost = 0.0;

        for ($i = 1; $i <= $row_count; ++$i) {
            $pcode = $this->input->post("pcode_$i");

            if (empty($pcode)) {
                continue;
            }

            $prodData = $this->Constant_model->getDataOneColumn('products', 'code', $pcode);
            if (count($prodData) == 0) {
                continue;
            }

            $cost += (float) $prodData[0]->purchase_price * (float) $this->input->post("qty_$i");
        }

        // Nothing on file to protect: no purchase prices, no floor.
        if ($cost <= 0) {
            return null;
        }

        $gross    = (float) $sub_total;
        $discount = 0.0;
        $raw      = trim((string) $dis_amt);

        if ($raw !== '') {
            if (strpos($raw, '%') !== false) {
                $discount = $gross * ((float) str_replace('%', '', $raw) / 100);
            } else {
                $discount = (float) $raw;
            }
        }

        $net = $gross - $discount;

        // The 0.004 tolerance absorbs a rounded cent; anything larger is a real loss.
        if ($net + 0.004 < $cost) {
            return array(
                'cost' => $cost,
                'net'  => $net,
                'max'  => max(0, round($gross - $cost, 2)),
            );
        }

        return null;
    }

    public function __construct()
    {
        // Call the Model constructor
        parent::__construct();
        $this->load->library('session');
        $this->load->model('Pos_model');
        $this->load->model('Constant_model');
      //  $this->load->model('Wallet_model');
        $this->load->library('form_validation');
        $this->load->helper('form');
        $this->load->helper('url');
        $this->load->library('pagination');
        $this->load->helper('email');
        $this->load->helper('api');
        // Receipt views (print_invoice, print_invoice_a4, print_hold) format
        // quantities with qty_to_fraction(); without this the receipt dies
        // mid-render with a 500.
        $this->load->helper('qty');
        $this->load->model('Offline_model');

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();

        $setting_timezone = $settingData->timezone;
        $default_cus_id = $settingData->default_customer_id;

        date_default_timezone_set("$setting_timezone");
    }

    public function index()
    {
        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();

        $setting_tax = $settingData->tax;
        $setting_image = $settingData->display_product;

        $data['tax'] = $setting_tax;
        $data['display_prod'] = $setting_image;
        $data['keyboard'] = $settingData->display_keyboard;
        $data['pos_dateformat'] = $settingData->datetime_format;

        // Check Outlet & Role;
        $user_role = $this->session->userdata('user_role');
        $user_outlet = $this->session->userdata('user_outlet');

        $data['lang_add_customer'] = $this->lang->line('add_customer');
        $data['lang_scan_barcode'] = $this->lang->line('scan_barcode');
        $data['lang_hold'] = $this->lang->line('hold');
        $data['lang_cancel'] = $this->lang->line('cancel');
        $data['lang_qty'] = $this->lang->line('qty');
        $data['lang_per_item'] = $this->lang->line('per_item');
        $data['lang_payment'] = $this->lang->line('payment');
        $data['lang_today_sales'] = $this->lang->line('today_sales');
        $data['lang_opened_hold'] = $this->lang->line('opened_hold');
        $data['lang_total_items'] = $this->lang->line('total_items');
        $data['lang_total'] = $this->lang->line('total');
        $data['lang_discount'] = $this->lang->line('discount');
        $data['lang_tax'] = $this->lang->line('tax');
        $data['lang_total_payable'] = $this->lang->line('total_payable');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_logout'] = $this->lang->line('logout');
        $data['lang_dis_amt'] = $this->lang->line('dis_amt');
        $data['lang_search_product_by_namecode'] = $this->lang->line('search_product_by_namecode');
        $data['lang_add_new_customer'] = $this->lang->line('add_new_customer');
        $data['lang_customer_name'] = $this->lang->line('customer_name');
        $data['lang_customer_email'] = $this->lang->line('customer_email');
        $data['lang_customer_mobile'] = $this->lang->line('customer_mobile');
        $data['lang_add_customer'] = $this->lang->line('add_customer');
        $data['lang_success_add_cust'] = $this->lang->line('successfully_add_new_cust');
        $data['lang_opened_bill'] = $this->lang->line('opened_bill');
        $data['lang_search_opened_bills'] = $this->lang->line('search_opened_bills');
        $data['lang_ref_number'] = $this->lang->line('ref_number');
        $data['lang_date'] = $this->lang->line('date');
        $data['lang_save_to_opened_bill'] = $this->lang->line('save_to_opened_bill');
        $data['lang_hold_ref_number'] = $this->lang->line('hold_ref_number');
        $data['lang_submit'] = $this->lang->line('submit');
        $data['lang_customers'] = $this->lang->line('customers');
        $data['lang_please_add_product'] = $this->lang->line('please_add_product');
        $data['lang_total_payable_amt'] = $this->lang->line('total_payable_amt');
        $data['lang_total_purchase_items'] = $this->lang->line('total_purchase_items');
        $data['lang_paid_by'] = $this->lang->line('paid_by');
        $data['lang_cheque_number'] = $this->lang->line('cheque_number');
        $data['lang_card_number'] = $this->lang->line('card_number');
        $data['lang_paid_amt'] = $this->lang->line('paid_amt');
        $data['lang_gift_card_number'] = $this->lang->line('gift_card_number');
        $data['lang_return_change'] = $this->lang->line('return_change');
        $data['lang_submit'] = $this->lang->line('submit');
        $data['lang_out_of_stock'] = $this->lang->line('out_of_stock');
        $data['lang_please_update_inven'] = $this->lang->line('please_update_inven');
        // The scan box's "no such product" modal. The partial has always read these
        // two, and the controller has never set them, so every till printed a PHP
        // Notice (with a full backtrace) over the receipt area.
        $data['lang_product_not_found']      = $this->lang->line('product_not_found');
        $data['lang_product_not_found_hint'] = $this->lang->line('product_not_found_hint');

        // Offline POS (PWA). When disabled the POS is exactly what it is today.
        $offline = $this->Offline_model->settings();
        $data['offline_enabled']       = $offline['enabled'];
        $data['offline_stale_minutes'] = $offline['stale_minutes'];

        // The shop's walk-in account (Settings -> Customer). The till opens on it:
        // most counter sales go to a face, not to a file, and a sale billed to
        // whoever happens to be first in the list lands on the wrong person's
        // ledger. Passing the ID means the till never has to guess the account
        // from a name a shop is free to rename.
        $data['walk_in_id'] = (int) $settingData->default_customer_id;

        // The "Opened Hold" modal shows its list immediately, before any AJAX
        // has answered — a till with a slow link, or the cached offline page,
        // would otherwise open a search box with nothing under it. Rendered by
        // the same helper the AJAX endpoint uses.
        $data['opened_bills_html'] = $this->_opened_bill_cards(
            $this->_opened_bills(),
            $settingData->datetime_format
        );

        if ($user_role == '1') {
            if (isset($_COOKIE['outlet'])) {
                $data['outlet'] = $_COOKIE['outlet'];
                $this->load->view('pos_tw', $data);
            } else {
                $data['lang_choose_outlet'] = $this->lang->line('choose_outlet');
                $data['lang_address'] = $this->lang->line('address');
                $data['lang_telephone'] = $this->lang->line('telephone');
                $this->load->view('choose_outlet_pos', $data);
            }
        } else {
            $data['outlet'] = $user_outlet;
            $this->load->view('pos_tw', $data);
        }
    }

    /**
     * Held bills visible at this till.
     *
     * The head office (role 1) sees every outlet; a till sees its own outlet
     * only, so a bill held at another branch can never be completed here by
     * accident. Used by BOTH the first page render (the "Opened Hold" modal's
     * initial body) and the AJAX search, so the two can never disagree.
     */
    private function _opened_bills($search = '')
    {
        $role_id   = (string) $this->session->userdata('user_role');
        $outlet_id = $this->session->userdata('user_outlet');

        $sql  = "SELECT * FROM suspend WHERE status = '0'";
        $bind = array();

        $search = trim((string) $search);
        if ($search !== '') {
            $sql .= ' AND (ref_number LIKE ? OR fullname LIKE ? OR email LIKE ? OR mobile LIKE ?)';
            $like = '%' . $search . '%';
            $bind = array($like, $like, $like, $like);
        }

        if ($role_id !== '1') {
            $sql .= ' AND outlet_id = ?';
            $bind[] = $outlet_id;
        }

        $sql .= ' ORDER BY created_datetime DESC';

        return $this->db->query($sql, $bind)->result();
    }

    // View Invoice;
    public function view_invoice()
    {
        $id = $this->input->get('id');

        $data['order_id'] = $id;

        $data['lang_address'] = $this->lang->line('address');
        $data['lang_telephone'] = $this->lang->line('telephone');
        $data['lang_sale_id'] = $this->lang->line('sale_id');
        $data['lang_date'] = $this->lang->line('date');
        $data['lang_customer_name'] = $this->lang->line('customer_name');
        $data['lang_mobile'] = $this->lang->line('mobile');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_qty'] = $this->lang->line('qty');
        $data['lang_per_item'] = $this->lang->line('per_item');
        $data['lang_total'] = $this->lang->line('total');
        $data['lang_total_items'] = $this->lang->line('total_items');
        $data['lang_sub_total'] = $this->lang->line('sub_total');
        $data['lang_tax'] = $this->lang->line('tax');
        $data['lang_grand_total'] = $this->lang->line('grand_total');
        $data['lang_paid_amt'] = $this->lang->line('paid_amt');
        $data['lang_paid_by'] = $this->lang->line('paid_by');
        $data['lang_card_number'] = $this->lang->line('card_number');
        $data['lang_cheque_number'] = $this->lang->line('cheque_number');
        $data['lang_discount'] = $this->lang->line('discount');
        $data['lang_return_change'] = $this->lang->line('return_change');
        $data['lang_unpaid_amount'] = $this->lang->line('unpaid_amount');
        $data['lang_paid_by'] = $this->lang->line('paid_by');
        $data['lang_back_to_pos'] = $this->lang->line('back_to_pos');
        $data['lang_print_small_receipt'] = $this->lang->line('print_small_receipt');
        $data['lang_email'] = $this->lang->line('email');
        $data['lang_print_a4'] = $this->lang->line('print_a4');

        $this->load->view('print_invoice', $data);
    }

    public function view_hold()
    {
        $id = $this->input->get('id');

        $data['sus_id'] = $id;

        $data['lang_address'] = $this->lang->line('address');
        $data['lang_telephone'] = $this->lang->line('telephone');
        $data['lang_sale_id'] = $this->lang->line('sale_id');
        $data['lang_date'] = $this->lang->line('date');
        $data['lang_customer_name'] = $this->lang->line('customer_name');
        $data['lang_mobile'] = $this->lang->line('mobile');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_qty'] = $this->lang->line('qty');
        $data['lang_per_item'] = $this->lang->line('per_item');
        $data['lang_total'] = $this->lang->line('total');
        $data['lang_total_items'] = $this->lang->line('total_items');
        $data['lang_sub_total'] = $this->lang->line('sub_total');
        $data['lang_tax'] = $this->lang->line('tax');
        $data['lang_grand_total'] = $this->lang->line('grand_total');
        $data['lang_paid_amt'] = $this->lang->line('paid_amt');
        $data['lang_paid_by'] = $this->lang->line('paid_by');
        $data['lang_card_number'] = $this->lang->line('card_number');
        $data['lang_cheque_number'] = $this->lang->line('cheque_number');
        $data['lang_discount'] = $this->lang->line('discount');
        $data['lang_return_change'] = $this->lang->line('return_change');
        $data['lang_unpaid_amount'] = $this->lang->line('unpaid_amount');
        $data['lang_paid_by'] = $this->lang->line('paid_by');
        $data['lang_back_to_pos'] = $this->lang->line('back_to_pos');
        $data['lang_print_small_receipt'] = $this->lang->line('print_small_receipt');
        $data['lang_email'] = $this->lang->line('email');
        $data['lang_print_a4'] = $this->lang->line('print_a4');

        $this->load->view('print_hold', $data);
    }

// View Deposit Slip;
    public function deposit()
    {
        $id = $this->input->get('id');

        $data['order_id'] = $id;

        $data['lang_address'] = $this->lang->line('address');
        $data['lang_telephone'] = $this->lang->line('telephone');
        $data['lang_sale_id'] = $this->lang->line('sale_id');
        $data['lang_date'] = $this->lang->line('date');
        $data['lang_customer_name'] = $this->lang->line('customer_name');
        $data['lang_mobile'] = $this->lang->line('mobile');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_qty'] = $this->lang->line('qty');
        $data['lang_per_item'] = $this->lang->line('per_item');
        $data['lang_total'] = $this->lang->line('total');
        $data['lang_total_items'] = $this->lang->line('total_items');
        $data['lang_sub_total'] = $this->lang->line('sub_total');
        $data['lang_tax'] = $this->lang->line('tax');
        $data['lang_grand_total'] = $this->lang->line('grand_total');
        $data['lang_paid_amt'] = $this->lang->line('paid_amt');
        $data['lang_paid_by'] = $this->lang->line('paid_by');
        $data['lang_card_number'] = $this->lang->line('card_number');
        $data['lang_cheque_number'] = $this->lang->line('cheque_number');
        $data['lang_discount'] = $this->lang->line('discount');
        $data['lang_return_change'] = $this->lang->line('return_change');
        $data['lang_unpaid_amount'] = $this->lang->line('unpaid_amount');
        $data['lang_paid_by'] = $this->lang->line('paid_by');
        $data['lang_back_to_pos'] = $this->lang->line('back_to_pos');
        $data['lang_print_small_receipt'] = $this->lang->line('print_small_receipt');
        $data['lang_email'] = $this->lang->line('email');
        $data['lang_print_a4'] = $this->lang->line('print_a4');

        $this->load->view('print_deposit', $data);
    }
    // View Invoice A4;
    public function view_invoice_a4()
    {
        $id = $this->input->get('id');

        $data['order_id'] = $id;

        $data['lang_address'] = $this->lang->line('address');
        $data['lang_telephone'] = $this->lang->line('telephone');
        $data['lang_sale_id'] = $this->lang->line('sale_id');
        $data['lang_date'] = $this->lang->line('date');
        $data['lang_customer_name'] = $this->lang->line('customer_name');
        $data['lang_mobile'] = $this->lang->line('mobile');
        $data['lang_products'] = $this->lang->line('products');
        $data['lang_qty'] = $this->lang->line('qty');
        $data['lang_per_item'] = $this->lang->line('per_item');
        $data['lang_total'] = $this->lang->line('total');
        $data['lang_total_items'] = $this->lang->line('total_items');
        $data['lang_sub_total'] = $this->lang->line('sub_total');
        $data['lang_tax'] = $this->lang->line('tax');
        $data['lang_grand_total'] = $this->lang->line('grand_total');
        $data['lang_paid_amt'] = $this->lang->line('paid_amt');
        $data['lang_paid_by'] = $this->lang->line('paid_by');
        $data['lang_card_number'] = $this->lang->line('card_number');
        $data['lang_cheque_number'] = $this->lang->line('cheque_number');
        $data['lang_discount'] = $this->lang->line('discount');
        $data['lang_return_change'] = $this->lang->line('return_change');
        $data['lang_unpaid_amount'] = $this->lang->line('unpaid_amount');
        $data['lang_paid_by'] = $this->lang->line('paid_by');
        $data['lang_back_to_pos'] = $this->lang->line('back_to_pos');
        $data['lang_print_small_receipt'] = $this->lang->line('print_small_receipt');
        $data['lang_email'] = $this->lang->line('email');
        $data['lang_print_a4'] = $this->lang->line('print_a4');

        $this->load->view('print_invoice_a4', $data);
    }

    // ****************************** View Page -- START ****************************** //

    // ****************************** View Page -- END ****************************** //

    // ****************************** Action To Database -- START ****************************** //

    // Update Outlet;
    public function updateOwnerOutlet()
    {
        $outlet_id = $this->input->get('outlet_id');

        $this->input->set_cookie('outlet', $outlet_id, 10800);
        redirect(base_url().'pos', 'refresh');
    }

    // Create Sales;
    public function insertSale()
    {
        if (isset($_POST['hold_bill_submit'])) {
            $customer = $this->input->post('customer');
            $hold_ref = $this->input->post('hold_ref');
            $des_text = $this->input->post('des_text');

            $row_count = $this->input->post('row_count');
            $subTotal = $this->input->post('subTotal');
            $dis_amt = $this->input->post('dis_amt');
            $grandTotal = $this->input->post('final_total_payable');
            $total_item_qty = $this->input->post('final_total_qty');
            $taxTotal = $this->input->post('tax_amt');

            $user_id = $this->session->userdata('user_id');
            $user_outlet = $this->input->post('outlet');
            $tm = date('Y-m-d H:i:s', time());

            if (empty($dis_amt)) {
                $dis_amt = 0;
            } elseif (strpos($dis_amt, '%') > 0) {
                $temp_dis_Array = explode('%', $dis_amt);
                $temp_dis = $temp_dis_Array[0];

                $temp_item_price = 0;

                for ($i = 1; $i <= $row_count; ++$i) {
                    $pcode = $this->input->post("pcode_$i");
                    $price = $this->input->post("price_$i");
                    $qty = $this->input->post("qty_$i");

                    if (!empty($pcode)) {
                        $temp_item_price += ($price * $qty);
                    }
                }

                $dis_amt = number_format(($temp_item_price * ($temp_dis / 100)), 2, '.', '');
            }

            // Get Customer Detail;
            $custDtaData = $this->Constant_model->getDataOneColumn('customers', 'id', $customer);
            $custDta_fn = $custDtaData[0]->fullname;
            $custDta_email = $custDtaData[0]->email;
            $custDta_mb = $custDtaData[0]->mobile;

            $ins_sus_data = array(
                    'customer_id' 		=> 	$customer,
                    'fullname' 			=> 	$custDta_fn,
                    'email' 			=> 	$custDta_email,
                    'mobile' 			=> 	$custDta_mb,
                    'ref_number' 		=> 	$hold_ref,
                    'des_text' 		    => 	$des_text,
                    'outlet_id' 		=> 	$user_outlet,
                    'subtotal' 			=> 	$subTotal,
                    'discount_total' 	=> 	$dis_amt,
                    'tax' 				=> 	$taxTotal,
                    'grandtotal' 		=> 	$grandTotal,
                    'total_items' 		=> 	$total_item_qty,
                    'created_user_id' 	=> 	$user_id,
                    'created_datetime' 	=> 	$tm,
                    "updated_user_id"	=>	"0",
                    "updated_datetime"	=>	"0000-00-00 00:00:00",
                    'status' 			=> 	'0',
            );
            $sus_id = $this->Constant_model->insertDataReturnLastId('suspend', $ins_sus_data);

            // Order Item -- START;
            for ($i = 1; $i <= $row_count; ++$i) {
                $pcode = $this->input->post("pcode_$i");
                $price = $this->input->post("price_$i");
                $qty = $this->input->post("qty_$i");

                if (!empty($pcode)) {
                    $pcodeDtaData = $this->Constant_model->getDataOneColumn('products', 'code', $pcode);
                    $pcode_name = $pcodeDtaData[0]->name;
                    $pcode_categeory_id = $pcodeDtaData[0]->category;
                    $pcode_cost = $pcodeDtaData[0]->purchase_price;

                    $ins_sus_item_data = array(
                            'suspend_id' => $sus_id,
                            'product_code' => $pcode,
                            'product_name' => $pcode_name,
                            'product_category' => $pcode_categeory_id,
                            'product_cost' => $pcode_cost,
                            'qty' => $qty,
                            'product_price' => $price,
                    );
                    $this->Constant_model->insertData('suspend_items', $ins_sus_item_data);
                }
            }

            // The POS holds a bill with fetch(), so the answer MUST be JSON. This
            // branch used to redirect() unconditionally: the browser then followed
            // the 302 and the till received the hold-slip HTML where it expected
            // JSON, so "Save to Opened Bills" always ended in an error toast even
            // though the suspend row was written. A non-AJAX post (no-JS fallback)
            // keeps the old redirect behaviour.
            if (api_requested()) {
                api_response(
                    true,
                    'Bill held.',
                    array('suspend_id' => $sus_id, 'ref_number' => $hold_ref),
                    base_url().'pos/view_hold?id='.$sus_id
                );

                return;
            }

            $this->session->set_flashdata('alert_msg', array('success', 'Add Opened Bill', 'Successfully Added to Opened Bill.'));
            redirect(base_url().'pos/view_hold?id='.$sus_id, 'refresh');
        } elseif (isset($_POST['add_prod_submit'])) {
            $pop_pcode = $this->input->post('pop_pcode');
            $pop_pname = $this->input->post('pop_pname');
            $pop_pcate = $this->input->post('pop_pcate');
            $pop_price = $this->input->post('pop_price');

            $user_id = $this->session->userdata('user_id');
            $tm = date('Y-m-d H:i:s', time());

            $ckProdCodeResult = $this->db->query("SELECT * FROM products WHERE code = '$pop_pcode' ");
            $ckProdCodeRows = $ckProdCodeResult->num_rows();

            if ($ckProdCodeRows > 0) {
                ?>
				<script type="text/javascript">
					alert("Product Code : <?php echo $pop_pcode; ?>is already existing in the system! Please try another one");
					window.location.href = "<?=base_url()?>pos";
				</script>
		<?php

            } else {
                $ins_prod_data = array(
                        'code' => $pop_pcode,
                        'name' => $pop_pname,
                        'category' => $pop_pcate,
                        'retail_price' => $pop_price,
                        'thumbnail' => 'no_image.jpg',
                        'created_user_id' => $user_id,
                        'created_datetime' => $tm,
                        'status' => '1',
                );
                $this->Constant_model->insertData('products', $ins_prod_data);

                $this->session->set_flashdata('alert_msg', array('success', 'Add New Product', 'Successfully Added New Product.'));
                redirect(base_url().'pos');
            }
        } else {    // Sales;

            $addi_card_numb = $this->input->post('addi_card_numb');

            $suspend_id = $this->input->post('suspend_id');
            $row_count = $this->input->post('row_count');
            $card_numb = $this->input->post('card_numb');

            $subTotal = $this->input->post('subTotal');
            $dis_amt = $this->input->post('dis_amt');
            $grandTotal = $this->input->post('final_total_payable');
			$transfer_paid_amt_bank = $this->input->post('transfer_paid_bank');
            $total_item_qty = $this->input->post('final_total_qty');
            $taxTotal = $this->input->post('tax_amt');
			
            $customer_id = $this->input->post('customer');
            $paid_by = $this->input->post('paid_by');
            $cheque = $this->input->post('cheque');
            $paid_amt = $this->input->post('paid');
			$transfer_paid_amt = $this->input->post('transfer_paid');
			$wcustmer_name = $this->input->post('wcustmer_name');
            $return_change = $this->input->post('returned_change');
			$deposit_used = $this->input->post('deposit_used');

            // `orders.gift_card` / `orders.card_number` are NOT NULL. A request that
            // omits the fields (offline replay, API client) used to reach the INSERT
            // as NULL and abort the whole sale with a database error.
            $card_numb      = (string) $card_numb;
            $addi_card_numb = (string) $addi_card_numb;
            $cheque         = (string) $cheque;

            $user_id = $this->_sale_user_id();
            $user_outlet = $this->input->post('outlet');
            $tm = $this->_sale_datetime();

            // PRICE FLOOR — never sell below the purchase price. The till clamps its price
            // and adjust fields, so this only catches a request the POS did not make. It
            // runs BEFORE anything is written: a refusal half-way through the item loop
            // would leave an order with no items behind. Offline replays are exempt —
            // that money was already taken at the counter (same rule as offline credit).
            if ($this->_offline_import === null) {
                $belowCost = $this->_first_line_below_cost($row_count);

                if ($belowCost !== null) {
                    $msg = $this->lang->line('price_below_cost') . ': '
                         . $belowCost['name'] . ' (' . number_format($belowCost['cost'], 2) . ')';

                    if (api_requested()) {
                        api_response(false, $msg);
                        return;
                    }

                    $this->session->set_flashdata('alert_msg', array('danger', 'Sale', $msg));
                    redirect(base_url() . 'pos');
                    return;
                }

                // DISCOUNT FLOOR — the same rule applied to the cart total. A cashier
                // may give away profit, never the cost of the goods.
                $discountBelowCost = $this->_discount_below_cost($row_count, $subTotal, $dis_amt);

                if ($discountBelowCost !== null) {
                    $msg = $this->lang->line('discount_below_cost') . ' '
                         . $this->lang->line('discount_max_allowed') . ': '
                         . number_format($discountBelowCost['max'], 2);

                    if (api_requested()) {
                        api_response(false, $msg);
                        return;
                    }

                    $this->session->set_flashdata('alert_msg', array('danger', 'Sale', $msg));
                    redirect(base_url() . 'pos');
                    return;
                }
            }

            $custDtaData = $this->Constant_model->getDataOneColumn('customers', 'id', $customer_id);
            $cust_full_name = $custDtaData[0]->fullname;
            $cust_email = $custDtaData[0]->email;
            $cust_mobile = $custDtaData[0]->mobile;
            $branch  = $custDtaData[0]->branch;

            $pay_name = '';
            $payNameData = $this->Constant_model->getDataOneColumn('payment_method', 'id', $paid_by);
            if (count($payNameData) == 1) {
                $pay_name = $payNameData[0]->name;
            }

			// Customer credit available — THE single ledger rule (Constant_model::
			// customer_balance). A balance below zero is money the shop is holding;
			// outstanding balances and opening balances carried over from the previous
			// software leave nothing to spend.
			$cust_deposit = max(0, -1 * (float) $this->Constant_model->customer_balance($customer_id));

			$deposit_used = (float) $deposit_used;
			if ($deposit_used < 0) {
				$deposit_used = 0;
			}
			if ($deposit_used > $cust_deposit) {
				$deposit_used = $cust_deposit;
			}
			// Credit can only pay for what this sale is worth: anything left over stays
			// on the account as credit instead of being swallowed. The ledger debit
			// written below mirrors this exact figure, so the two can never diverge.
			if ($deposit_used > round((float) $grandTotal, 2)) {
				$deposit_used = round((float) $grandTotal, 2);
			}
			
			
			
            $outlet_name = '';
            $outlet_address = '';
            $outlet_contact = '';
            $outlet_footer = '';

            $outletDtaData = $this->Constant_model->getDataOneColumn('outlets', 'id', $user_outlet);
            $outlet_name = $outletDtaData[0]->name;
            $outlet_address = $outletDtaData[0]->address;
            $outlet_contact = $outletDtaData[0]->contact_number;
            $outlet_footer = $outletDtaData[0]->receipt_footer;
			
            $discount_percentage = '';

            $defult_name = '';

            // The shop's walk-in account. `index()` reads it when it renders the
            // till, but this method is a separate request: without the lookup the
            // comparison below raised a Notice, the Notice was printed INTO the
            // response, and the till never finished a cash sale.
            $defaultRow     = $this->db->get_where('site_setting', array('id' => '1'))->row();
            $default_cus_id = isset($defaultRow->default_customer_id) ? $defaultRow->default_customer_id : 0;

            // CREDIT NEEDS AN ACCOUNT. A debit sale is a promise that somebody pays
            // later, so it can only be billed to a customer the shop can chase: the
            // walk-in account is a counter name with no file, no statement and nobody
            // to call, so a balance parked on it could never be tracked — which is
            // the whole point of the ledger. The till hides Debit for a walk-in
            // buyer; this is the server-side refusal behind that rule, for a stale
            // page or a hand-made request. Offline replays are exempt for the same
            // reason as the price floor: that money was taken at the counter.
            if ($this->_offline_import === null
                && (string) $paid_by === self::DEBIT_METHOD_ID
                && ((int) $customer_id === (int) $default_cus_id || (int) $customer_id === 0)) {
                $msg = $this->lang->line('walk_in_credit_needs_account');

                if (api_requested()) {
                    api_response(false, $msg);
                    return;
                }

                $this->session->set_flashdata('alert_msg', array('danger', 'Sale', $msg));
                redirect(base_url() . 'pos');
                return;
            }

            // The name printed on the receipt and filed with the order.
            //
            // A named customer is filed under their own name. The walk-in account
            // has no name of its own to file, and the old code answered that by
            // filing '' — so every anonymous sale reached the sales list, the
            // customer ledger and the receipt blank, and the walk-in account's
            // history read like a list of sales to nobody. It now falls back to the
            // account's own label ("Walk-in Customer"), or to the name the cashier
            // typed when they typed one.
            if (!empty($wcustmer_name)) {
                $defult_name = $wcustmer_name;
            } else {
                $defult_name = $cust_full_name;
            }

            if (empty($dis_amt)) {
                $dis_amt = 0;
            } elseif (strpos($dis_amt, '%') > 0) {
                $discount_percentage = $dis_amt;

                $temp_dis_Array = explode('%', $dis_amt);
                $temp_dis = $temp_dis_Array[0];

                $temp_item_price = 0;

                for ($i = 1; $i <= $row_count; ++$i) {
                    $pcode = $this->input->post("pcode_$i");
                    $price = $this->input->post("price_$i");
                    $qty = $this->input->post("qty_$i");

                    if (!empty($pcode)) {
                        $temp_item_price += ($price * $qty);
                    }
                }

                $dis_amt = number_format(($temp_item_price * ($temp_dis / 100)), 2, '.', '');
            }
				 $all_paid = (float) $transfer_paid_amt + (float) $paid_amt + (float) $transfer_paid_amt_bank + $deposit_used;
				 $all_paid = round($all_paid, 2);

				 // vt_status: '0' = open/unpaid (debit or partial), '1' = fully paid.
				 $vt_status = ($all_paid >= round((float) $grandTotal, 2)) ? '1' : '0';
           // Insert Into Order;
            $ins_order_data = array(
                    'customer_id' 			=> 	$customer_id,
                    // `orders.fullname` and `orders.current_balance` are NOT NULL
                    // with no default in the schema, so both must be stated or
                    // (in strict mode) the whole sale is refused. `current_balance`
                    // is overwritten a few lines below with the frozen receipt
                    // figure; `fullname` is the name printed on the receipt.
                    'fullname' 				=> 	substr((string) $defult_name, 0, 100),
                    'current_balance' 		=> 	'',
                    'customer_name' 		=> 	$defult_name,
                    'customer_email' 		=> 	$cust_email,
                    'customer_mobile' 		=> 	$cust_mobile,
                    'ordered_datetime' 		=> 	$tm,
                    'outlet_id' 			=> 	$user_outlet,
                    'outlet_name' 			=> 	$outlet_name,
                    'outlet_address' 		=> 	$outlet_address,
                    'outlet_contact' 		=> 	$outlet_contact,
                    'outlet_receipt_footer' => 	$outlet_footer,
                    'gift_card' 			=> 	$card_numb,
                    'subtotal' 				=> 	$subTotal,
                    'discount_total' 		=> 	$dis_amt,
                    'discount_percentage' 	=> 	$discount_percentage,
                    'tax' 					=> 	$taxTotal,
                    'grandtotal' 			=> 	$grandTotal,
                    'total_items' 			=> 	$total_item_qty,
                    'payment_method' 		=> 	$paid_by,
                    'payment_method_name' 	=> 	$pay_name,
					//'order_id_type' 		=> 	$eat_type,
                   // 'order_type' 			=> 	$order_name,
                    'cheque_number' 		=> 	$cheque,
                    'paid_amt' 				=> 	$all_paid,
                    'return_change' 		=> 	$return_change,
                    'created_user_id' 		=> 	$user_id,
                    'created_datetime' 		=> 	$tm,
                    "updated_user_id"		=>	"0",
                    "updated_datetime"		=>	"0000-00-00 00:00:00",
                    'vt_status' 			=> 	$vt_status,
                    'status' 				=> 	'1',
                    "refund_status"			=>	"0",
                    "remark"				=>	"",
                    'card_number' 			=> 	$addi_card_numb,
            );
            $order_id 		= $this->Constant_model->insertDataReturnLastId('orders', $ins_order_data);
			
			
			
// Order Payment -- START (only record non-zero amounts);
            // `order_payments.unpaid_amt` is NOT NULL with no default: the old
            // debit screens read it. One figure for the sale, written on every
            // payment row of this order.
            $unpaid_after = max(0, round((float) $grandTotal - (float) $all_paid, 2));
            $order_pay_amt 			= (float) $paid_amt;
			$transfer_amount 		= (float) $transfer_paid_amt;
		    $transfer_amount_all 	= (float) $transfer_paid_amt_bank;

            $order_pay_number = "";
            if (($paid_by == "3") || ($paid_by == "4")) {
	            $order_pay_number = $addi_card_numb;
            } elseif ($paid_by == "5") {
	            $order_pay_number = $cheque;
            } elseif ($paid_by == "7") {
	            $order_pay_number = $card_numb;
            }

            if ($order_pay_amt > 0) {
	            $ins_order_payment_data = array(
	        		"order_id"				=>	$order_id,
	        		"payment_method_id"		=>	$paid_by,
	        		"payment_method_name"	=>	$pay_name,
	        		"payment_amount"		=>	$order_pay_amt,
                                "unpaid_amt"                    =>      $unpaid_after,
	        		"number"				=>	$order_pay_number,
	        		"created_user_id"		=>	$user_id,
	        		"created_datetime"		=>	$tm,
	        		"updated_user_id"		=>	"0",
	        		"updated_datetime"		=>	"0000-00-00 00:00:00",
	        		"status"				=>	"1"
	            );
	            $this->Constant_model->insertData("order_payments", $ins_order_payment_data);
            }

			if ($transfer_amount > 0) {
				$ins_order_payment_data = array(
	        		"order_id"				=>	$order_id,
	        		"payment_method_id"		=>	"10",
	        		"payment_method_name"	=>	"POS",
	        		"payment_amount"		=>	$transfer_amount,
                                "unpaid_amt"                    =>      $unpaid_after,
	        		"number"				=>	$order_pay_number,
	        		"created_user_id"		=>	$user_id,
	        		"created_datetime"		=>	$tm,
	        		"updated_user_id"		=>	"0",
	        		"updated_datetime"		=>	"0000-00-00 00:00:00",
	        		"status"				=>	"1"
	            );
				$this->Constant_model->insertData("order_payments", $ins_order_payment_data);
			}

			if ($transfer_amount_all > 0) {
				$ins_order_payment_data = array(
	        		"order_id"				=>	$order_id,
	        		"payment_method_id"		=>	"8",
	        		"payment_method_name"	=>	"BANK TRANSFER",
	        		"payment_amount"		=>	$transfer_amount_all,
                                "unpaid_amt"                    =>      $unpaid_after,
	        		"number"				=>	$order_pay_number,
	        		"created_user_id"		=>	$user_id,
	        		"created_datetime"		=>	$tm,
	        		"updated_user_id"		=>	"0",
	        		"updated_datetime"		=>	"0000-00-00 00:00:00",
	        		"status"				=>	"1"
	            );
				$this->Constant_model->insertData("order_payments", $ins_order_payment_data);
			}

			if ($deposit_used > 0) {
				$ins_order_payment_data = array(
	        		"order_id"				=>	$order_id,
	        		"payment_method_id"		=>	"99",
	        		"payment_method_name"	=>	"DEPOSIT",
	        		"payment_amount"		=>	$deposit_used,
                                "unpaid_amt"                    =>      $unpaid_after,
	        		"number"				=>	"",
	        		"created_user_id"		=>	$user_id,
	        		"created_datetime"		=>	$tm,
	        		"updated_user_id"		=>	"0",
	        		"updated_datetime"		=>	"0000-00-00 00:00:00",
	        		"status"				=>	"1"
	            );
				$this->Constant_model->insertData("order_payments", $ins_order_payment_data);

				// Deposit deduction (debit). Goes through the shared funnel so the customer's
				// old vt_status balance is recorded on their first deposit, and so this row
				// stores the outstanding it produced.
				$this->Constant_model->post_ledger_entry(array(
					'customer_id' => $customer_id,
					'entry_type' => 'debit',
					'amount' => $deposit_used,
					'payment_method_id' => '99',
					'payment_method_name' => 'DEPOSIT',
					'reference_id' => 'SALE-' . $order_id,
					'note' => 'Deposit used for sale #' . $order_id,
					'created_user_id' => $user_id,
					'created_datetime' => $tm,
				));
			}
            // Order Payment -- END;

            // Freeze this sale's receipt figure: the outstanding the sale produced.
            // A reprint reads it back verbatim, so an old receipt can never start
            // showing today's balance. (`orders.current_balance` is the column the
            // previous software used for exactly this.)
            $this->db->where('id', $order_id);
            $this->db->update('orders', array(
                'current_balance' => $this->Constant_model->customer_balance($customer_id),
            ));
            // Order Item -- START;
            for ($i = 1; $i <= $row_count; ++$i) {
                $pcode = $this->input->post("pcode_$i");
                $price = $this->input->post("price_$i");
                $qty = $this->input->post("qty_$i");

                if (!empty($pcode)) {
                    $pcode_name = '';
                    $pcode_category = '0';
                    $cost = 0;

                    // Collection Sale attribution: the set this line was loaded from
                    // (empty when the cashier added the item directly).
                    $set_ref = strip_tags((string) $this->input->post("set_$i"));

                    $pcodeDtaData = $this->Constant_model->getDataOneColumn('products', 'code', $pcode);
                    if (count($pcodeDtaData) == 1) {
                        $pcode_name = $pcodeDtaData[0]->name;
                        $pcode_category = $pcodeDtaData[0]->category;
                        $cost = $pcodeDtaData[0]->purchase_price;
                    } else {
                        if ($suspend_id > 0) {
                            $ckSusItemResult = $this->db->query("SELECT * FROM suspend_items WHERE suspend_id = '$suspend_id' AND product_code = '$pcode' ");
                            $ckSusItemRows = $ckSusItemResult->num_rows();
                            if ($ckSusItemRows == 1) {
                                $ckSusItemData = $ckSusItemResult->result();

                                $pcode_name = $ckSusItemData[0]->product_name;
                                $pcode_category = $ckSusItemData[0]->product_category;
                                $cost = $ckSusItemData[0]->product_cost;

                                unset($ckSusItemData);
                            }
                            unset($ckSusItemResult);
                            unset($ckSusItemRows);
                        }
                    }

                    $ins_order_item_data = array(
                            "order_id" 				=> 	$order_id,
                            "product_code"		 	=> 	$pcode,
                            "product_name" 			=> 	$pcode_name,
                            "product_category"	 	=> 	$pcode_category,
                            "cost" 					=> 	$cost,
                            "price" 				=> 	$price,
                            "qty" 					=> 	$qty,
							//'order_id_type' 		=> 	$eat_type,
							//'order_type' 			=> 	$order_name,
                            "created_user_id"		=>	$user_id,
                            "created_datetime"		=>	$tm,
                            "updated_user_id"		=>	"0",
                            "updated_datetime"		=>	"0000-00-00 00:00:00",
                            "status"				=>	"1"
                    );

                    // Attribution only: money, cost and stock all use the columns above,
                    // so an un-migrated install keeps working unchanged.
                    if ($this->db->field_exists('set_code', 'order_items')) {
                        $ins_order_item_data['set_code'] = ($set_ref !== '') ? $set_ref : null;
                    }

                    $this->Constant_model->insertData('order_items', $ins_order_item_data);


                    // Deduction Inventory -- START;
                    

                    // Deduction Inventory -- START;
                    
					
                    $date = $this->_sale_datetime();
                    $ex_qty = 0;

                    // `inventory` may hold several rows for one product/outlet; the
                    // old `count(...) == 1` gate silently skipped the deduction on
                    // those shops (the sale went through, the shelf never moved).
                    $this->_inventory_deduct($pcode, $user_outlet, $qty);
                    $this->Constant_model->update_daily_count($pcode, $date, $this->_inventory_total($pcode, $user_outlet));

                    // Deduction Inventory -- END;
                }
            }
            // Order Item -- END;

            if ($suspend_id > 0) {
                $ckSusData = $this->Constant_model->getDataOneColumn('suspend', 'id', $suspend_id);

                if (count($ckSusData) == 1) {
                    $upd_data = array(
                            'updated_user_id' => $user_id,
                            'updated_datetime' => $tm,
                            'status' => '1',
                    );
                    $this->Constant_model->updateData('suspend', $upd_data, $suspend_id);
                }
            }

            // Gift Card;
            if (!empty($card_numb)) {
                $ckGiftResult = $this->db->query("SELECT * FROM gift_card WHERE card_number = '$card_numb' ");
                $ckGiftRows = $ckGiftResult->num_rows();
                if ($ckGiftRows == 1) {
                    $ckGiftData = $ckGiftResult->result();

                    $ckGift_id = $ckGiftData[0]->id;

                    $upd_gift_data = array(
                              'status' => '1',
                              'updated_user_id' => $user_id,
                              'updated_datetime' => $tm,
                    );
                    $this->Constant_model->updateData('gift_card', $upd_gift_data, $ckGift_id);

                    unset($ckGiftData);
                }
                unset($ckGiftResult);
                unset($ckGiftRows);
            }

            // Offline replay: hand the new id back to the importer instead of
            // redirecting to the receipt page (see _offline_import above).
            if ($this->_offline_import !== null) {
                return $order_id;
            }

            // AJAX caller (the offline-capable POS): return the id and let the
            // client navigate, so a network failure on a sale can be caught and
            // the sale queued instead of lost (§3, fail-over on write).
            // A plain form post keeps today's redirect flow byte-for-byte.
            if (api_requested()) {
                api_response(true, 'Saved', array('order_id' => (int) $order_id), base_url().'pos/view_invoice?id='.$order_id);

                return;
            }

            redirect(base_url().'pos/view_invoice?id='.$order_id, 'refresh');
        }
    }

    // ****************************** Action To Database -- END ****************************** //

    // ****************************** Edit Sale -- START ****************************** //

    // Load an editable sale into the POS edit screen (super admin only).
    public function edit_sale()
    {
        $user_role = $this->session->userdata('user_role');
        if ($user_role != '1') {
            redirect(base_url().'dashboard');
        }

        $order_id = (int) $this->input->get('id');
        $orderData = $this->Constant_model->getDataOneColumn('orders', 'id', $order_id);
        if (count($orderData) == 0) {
            $this->session->set_flashdata('alert_msg', array('failure', 'Edit Sale', 'Sale not found.'));
            redirect(base_url().'pos');
        }

        $order = $orderData[0];

        $items = array();
        $itemResult = $this->db->query("SELECT * FROM order_items WHERE order_id = '$order_id' AND status = '1' ORDER BY id ");
        foreach ($itemResult->result() as $it) {
            $items[] = array(
                'pcode'    => $it->product_code,
                'name'     => $it->product_name,
                'category' => '',
                'price'    => (float) $it->price,
                'qty'      => (float) $it->qty,
            );
        }

        // Category labels so the add-product search can show them, exactly like the POS screen.
        $categoryMap = array();
        $catResult = $this->db->query("SELECT code, category_name FROM product_cat");
        foreach ($catResult->result() as $cat) {
            $categoryMap[$cat->code] = $cat->category_name;
        }
        unset($catResult);

        $productList = array();
        $prodResult = $this->db->query("SELECT code, name, retail_price, COALESCE(wholesale_price, 0) AS wholesale_price FROM products WHERE status = '1' ORDER BY name ");
        foreach ($prodResult->result() as $p) {
            $productList[] = array(
                'code'      => $p->code,
                'name'      => $p->name,
                'category'  => isset($categoryMap[$p->code]) ? $categoryMap[$p->code] : '',
                'price'     => (float) $p->retail_price,
                'wholesale' => (float) $p->wholesale_price,
            );
        }

        $settingRow = $this->db->get_where('site_setting')->row();
        $price_model = isset($settingRow->price_model) ? $settingRow->price_model : 'purchase_retail';

        $data['order'] = $order;
        $data['items'] = $items;
        $data['productList'] = $productList;
        $data['allow_price_adjust'] = ($price_model === 'purchase_retail_adjust');
        $data['currency'] = $this->Constant_model->currency_symbol(isset($settingRow->currency) ? $settingRow->currency : '');
        $data['setting_site_name'] = isset($settingRow->site_name) ? $settingRow->site_name : '';

        // Data needed by the "balance impact" panel in the edit screen.
        $data['was_paid'] = ((string) $order->vt_status === '1');
        $data['old_paid_amt'] = (float) $order->paid_amt;
        $data['old_grandtotal'] = (float) $order->grandtotal;
        $data['tax_percent'] = isset($settingRow->tax) ? (float) $settingRow->tax : 0;
        $data['discount_total'] = (float) $order->discount_total;
        $data['discount_percentage'] = trim((string) $order->discount_percentage);
        $data['paymentMethods'] = $this->db
            ->query("SELECT id, name FROM payment_method WHERE status = '1' ORDER BY id")
            ->result();

        $this->load->view('pos_edit_sale', $data);
    }

    // Save an edited sale (super admin only; paid and unpaid sales are both allowed).
    public function updateSale()
    {
        $user_role = $this->session->userdata('user_role');
        if ($user_role != '1') {
            redirect(base_url().'dashboard');
        }

        $order_id = (int) $this->input->post('order_id');
        $row_count = (int) $this->input->post('row_count');

        $orderData = $this->Constant_model->getDataOneColumn('orders', 'id', $order_id);
        if (count($orderData) == 0) {
            $this->session->set_flashdata('alert_msg', array('failure', 'Edit Sale', 'Sale not found.'));
            redirect(base_url().'pos');
        }
        $order = $orderData[0];

        // Money that was actually received for this sale before the edit.
        $was_paid = ((string) $order->vt_status === '1');
        $old_paid_amt = (float) $order->paid_amt;

        $user_id = $this->session->userdata('user_id');
        $tm = date('Y-m-d H:i:s', time());
        $outlet_id = $order->outlet_id;

        // Snapshot the "before" state for the audit log.
        $before_items = array();
        $oldResult = $this->db->query("SELECT * FROM order_items WHERE order_id = '$order_id' AND status = '1' ORDER BY id ");
        foreach ($oldResult->result() as $it) {
            $before_items[] = array(
                'product_code' => $it->product_code,
                'product_name' => $it->product_name,
                'price' => (float) $it->price,
                'qty' => (float) $it->qty,
            );
        }
        $old_grandtotal = (float) $order->grandtotal;

        // 1) Reverse the inventory of the existing items.
        foreach ($before_items as $it) {
            $pcode = $it['product_code'];
            $qty = (float) $it['qty'];

            $this->_inventory_restore($pcode, $outlet_id, $qty);
            $this->Constant_model->update_daily_count($pcode, $tm, $this->_inventory_total($pcode, $outlet_id));
        }

        // 2) Remove the old item rows.
        $this->db->query("DELETE FROM order_items WHERE order_id = '$order_id' ");

        // 3) Re-insert the edited items + deduct inventory.
        $subTotal = 0;
        $total_item_qty = 0;
        $after_items = array();

        for ($i = 1; $i <= $row_count; ++$i) {
            $pcode = $this->input->post("pcode_$i");
            $price = (float) $this->input->post("price_$i");
            $qty = (float) $this->input->post("qty_$i");

            if (empty($pcode) || $qty <= 0) {
                continue;
            }

            $pcode_name = '';
            $pcode_category = '0';
            $cost = 0;
            $pcodeDtaData = $this->Constant_model->getDataOneColumn('products', 'code', $pcode);
            if (count($pcodeDtaData) == 1) {
                $pcode_name = $pcodeDtaData[0]->name;
                $pcode_category = $pcodeDtaData[0]->category;
                $cost = $pcodeDtaData[0]->purchase_price;
            }

            $this->Constant_model->insertData('order_items', array(
                'order_id' => $order_id,
                'product_code' => $pcode,
                'product_name' => $pcode_name,
                'product_category' => $pcode_category,
                'cost' => $cost,
                'price' => $price,
                'qty' => $qty,
                'created_user_id' => $user_id,
                'created_datetime' => $tm,
                'updated_user_id' => '0',
                'updated_datetime' => '0000-00-00 00:00:00',
                'status' => '1',
            ));

            $after_items[] = array(
                'product_code' => $pcode,
                'product_name' => $pcode_name,
                'price' => $price,
                'qty' => $qty,
            );

            $subTotal += ($price * $qty);
            $total_item_qty += $qty;

            $this->_inventory_deduct($pcode, $outlet_id, $qty);
            $this->Constant_model->update_daily_count($pcode, $tm, $this->_inventory_total($pcode, $outlet_id));
        }

        // 4) Recompute totals (tax from site setting; keep the original discount).
        $gross = $subTotal;
        $dis_amt = 0;
        $pct = trim((string) $order->discount_percentage);
        if ($pct !== '' && $pct !== '0' && (float) $pct > 0) {
            $dis_amt = $gross * ((float) $pct / 100);
        } elseif ((float) $order->discount_total > 0) {
            $dis_amt = min((float) $order->discount_total, $gross);
        }

        $settingRow = $this->db->get_where('site_setting')->row();
        $tax_percent = isset($settingRow->tax) ? (float) $settingRow->tax : 0;
        $taxable = $gross - $dis_amt;
        $taxTotal = $taxable * ($tax_percent / 100);
        $grandTotal = $taxable + $taxTotal;

        // 5) Settle the difference.
        //
        // The customer balance is DERIVED (see print_invoice.php / customers_balance.php):
        //     outstanding = SUM(orders.grandtotal - orders.paid_amt)
        //                   - SUM(customer_ledger credits)
        //                   + SUM(customer_ledger debits)
        //
        // So changing grandtotal ALREADY moves the customer balance by the difference:
        //   - total went UP   -> the customer owes the difference
        //   - total went DOWN -> the difference becomes a customer credit
        // We therefore never write an extra customer_ledger row here (that would double
        // count). We only touch paid_amt + order_payments when money physically changes
        // hands at the counter.
        $difference = round($grandTotal - $old_grandtotal, 2);
        $paid_amt = $old_paid_amt;
        $settle_note = '';
        $settle_mode_saved = '';

        if ($was_paid && $difference > 0) {
            if ($this->input->post('settle_mode') === 'collect') {
                $settle_method_id = (int) $this->input->post('settle_payment_method');
                $settle_method_name = '';
                $pmData = $this->Constant_model->getDataOneColumn('payment_method', 'id', $settle_method_id);
                if (count($pmData) == 1) {
                    $settle_method_name = $pmData[0]->name;
                }
                $paid_amt = $old_paid_amt + $difference;
                $this->Constant_model->insertData('order_payments', array(
                    'order_id' => $order_id,
                    'payment_method_id' => $settle_method_id,
                    'payment_method_name' => $settle_method_name,
                    'payment_amount' => $difference,
                    'number' => '',
                    'created_user_id' => $user_id,
                    'created_datetime' => $tm,
                    'updated_user_id' => '0',
                    'updated_datetime' => '0000-00-00 00:00:00',
                    'status' => '1',
                ));
                $settle_note = 'Diff collected (' . $settle_method_name . ')';
                $settle_mode_saved = 'collect';
            } else {
                $settle_note = 'Diff added to customer balance';
                $settle_mode_saved = 'account';
            }
        } elseif ($was_paid && $difference < 0) {
            if ($this->input->post('settle_mode') === 'refund') {
                $paid_amt = max(0, $old_paid_amt + $difference);
                $settle_note = 'Diff refunded to customer';
                $settle_mode_saved = 'refund';
            } else {
                $settle_note = 'Diff kept as customer credit';
                $settle_mode_saved = 'credit';
            }
        } elseif (!$was_paid && $difference != 0) {
            $settle_note = 'Unpaid sale; balance adjusted by edit';
            $settle_mode_saved = 'account';
        }

        $vt_status = ($paid_amt >= round($grandTotal, 2)) ? '1' : '0';

        $this->Constant_model->updateData('orders', array(
            'subtotal' => $taxable,
            'discount_total' => $dis_amt,
            'tax' => $taxTotal,
            'grandtotal' => $grandTotal,
            'total_items' => $total_item_qty,
            'paid_amt' => $paid_amt,
            'vt_status' => $vt_status,
            'updated_user_id' => $user_id,
            'updated_datetime' => $tm,
        ), $order_id);

        // 6) Audit log.
        if ($this->db->table_exists('sale_edits')) {
            $note = 'Sale edited from POS';
            if ($difference != 0) {
                $note .= ' | Diff: ' . number_format($difference, 2, '.', '');
            }
            if ($settle_note != '') {
                $note .= ' | ' . $settle_note;
            }

            $edit_row = array(
                'order_id' => $order_id,
                'edited_user_id' => $user_id,
                'edited_datetime' => $tm,
                'old_grandtotal' => $old_grandtotal,
                'new_grandtotal' => $grandTotal,
                'before_json' => json_encode($before_items),
                'after_json' => json_encode($after_items),
                'note' => substr($note, 0, 255),
            );

            // Record HOW the difference was settled (db_upgrade_025) so the reprinted
            // receipt can state it. Guarded so the code still works without the column.
            if ($this->db->field_exists('settle_mode', 'sale_edits')) {
                $edit_row['settle_mode'] = ($settle_mode_saved !== '') ? $settle_mode_saved : null;
            }

            $this->db->insert('sale_edits', $edit_row);
        }

        $this->session->set_flashdata('alert_msg', array('success', 'Edit Sale', 'Sale updated successfully.'));
        redirect(base_url().'pos/view_invoice?id='.$order_id, 'refresh');
    }

    // Audit landing page: all edited sales.
    public function sale_edits()
    {
        $user_role = $this->session->userdata('user_role');
        if ($user_role != '1') {
            redirect(base_url().'dashboard');
        }

        $settingRow = $this->db->get_where('site_setting')->row();
        $data['setting_site_name'] = isset($settingRow->site_name) ? $settingRow->site_name : '';
        $data['currency'] = $this->Constant_model->currency_symbol(isset($settingRow->currency) ? $settingRow->currency : '');

        $edits = array();
        if ($this->db->table_exists('sale_edits')) {
            $sql = "SELECT se.*, o.customer_name, o.outlet_name, u.fullname AS edited_by
                    FROM sale_edits se
                    LEFT JOIN orders o ON o.id = se.order_id
                    LEFT JOIN users u ON u.id = se.edited_user_id
                    ORDER BY se.id DESC LIMIT 300";
            $edits = $this->db->query($sql)->result();
        }
        $data['edits'] = $edits;

        $this->load->view('sale_edits_list', $data);
    }

    // ****************************** Edit Sale -- END ****************************** //

    // Get Product Detail;
    public function getProductDetail()
    {
        $pcode = $this->input->get('pcode');
        $outlet_id = $this->input->get('outlet_id');

        $pcodeDtaData = $this->Constant_model->getDataOneColumn('product_cat', 'code', $pcode);

        $prod_name = $pcodeDtaData[0]->product_name;
        $prod_price = $pcodeDtaData[0]->retail_price;
		$product_category = $pcodeDtaData[0]->category_name;

        $wholesale_price = 0;
        $wpData = $this->Constant_model->getDataOneColumn('products', 'code', $pcode);
        if (count($wpData) > 0) {
            $wholesale_price = isset($wpData[0]->wholesale_price) ? (float) $wpData[0]->wholesale_price : 0;
        }

        // Check Inv;
        $qty = 0;
        $ckInvData = $this->Constant_model->getDataTwoColumn('inventory', 'product_code', $pcode, 'outlet_id', $outlet_id);
        if (count($ckInvData) > 0) {
            $qty = $ckInvData[0]->qty;
        }

        $response = array(
            'prod_name' => $prod_name,
            'price' => $prod_price,
            'wholesale_price' => $wholesale_price,
			'product_category' => $product_category,
            'qty' => $qty,
        );

        echo json_encode($response);
    }

    // Collection Sale: the members of one set, priced for the POS.
    // Mirrors getProductDetail() so the POS JS treats a set and a product the same way.
    //
    // A set owns no stock and no price: the members are returned with their own
    // price (retail / wholesale) and their own stock, and the set is refused outright
    // when any member is short of the quantity the set requires — a set is never
    // added to the cart partially, so nobody is sent away missing one book.
    public function getSetDetail()
    {
        $code      = $this->input->get('code');
        $outlet_id = $this->input->get('outlet_id');

        $dead = array('set_name' => '', 'sellable' => false, 'reason' => '');

        if (!$this->Constant_model->get_collection_sale()) {
            echo json_encode($dead);
            return;
        }

        $set = $this->Constant_model->set_detail($code, $outlet_id);

        if (!$set) {
            $dead['reason'] = 'Set not found.';
            echo json_encode($dead);
            return;
        }

        if (!$set['sellable']) {
            $dead['reason'] = $set['reason'];
            $dead['sets_available'] = (int) $set['sets_available'];
            echo json_encode($dead);
            return;
        }

        $items = array();
        foreach ($set['members'] as $m) {
            $items[] = array(
                'pcode'           => $m['pcode'],
                'name'            => $m['name'],
                'price'           => $m['retail'],
                'wholesale_price' => $m['wholesale'],
                'qty'             => (int) $m['required_qty'],
                'in_stock'        => $m['in_stock'],
            );
        }

        echo json_encode(array(
            'set_name'       => $set['name'],
            'set_code'       => $set['code'],
            'sellable'       => true,
            'sets_available' => (int) $set['sets_available'],
            'items'          => $items,
        ));
    }

    // Search Opened Bill by AJAX;
    public function getopenedBill()
    {
        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();

        echo $this->_opened_bill_cards(
            $this->_opened_bills($this->input->get('q')),
            $settingData->datetime_format
        );
    }

    // Cards for the POS "Opened Hold" modal: one card per held bill, linking to
    // the same pos?suspend_id= URL the old markup used.
    private function _opened_bill_cards($rows, $pos_dateformat)
    {
        if (empty($rows)) {
            return '<p class="py-8 text-center text-sm text-gray-400">'
                . html_escape($this->lang->line('no_held_bill')) . '</p>';
        }

        $html = '<div class="grid grid-cols-1 gap-2 sm:grid-cols-2">';

        foreach ($rows as $row) {
            $when = date("$pos_dateformat H:i A", strtotime($row->created_datetime));

            $html .= '<a href="' . base_url() . 'pos?suspend_id=' . $row->id . '"'
                . ' class="block rounded-lg border border-gray-200 bg-white p-3 text-sm transition hover:border-gray-400 hover:bg-gray-50">';
            $html .= '<div class="flex items-baseline justify-between">'
                . '<span class="font-semibold text-gray-900">#' . html_escape($row->ref_number) . '</span>'
                . '<span class="font-semibold text-gray-900">' . number_format((float) $row->grandtotal, 2) . '</span>'
                . '</div>';
            $html .= '<div class="mt-1 truncate text-xs text-gray-600">' . html_escape($row->fullname) . '</div>';
            $html .= '<div class="mt-0.5 text-[11px] text-gray-400">' . $when . ' &middot; '
                . html_escape($row->total_items) . ' item(s)</div>';
            $html .= '</a>';
        }

        $html .= '</div>';

        return $html;
    }
    // Send Email;
    public function send_invoice() {
        $settingResult 		= $this->db->get_where('site_setting');
        $settingData 		= $settingResult->row();

        $site_dateformat 	= $settingData->datetime_format;
        $site_name 			= $settingData->site_name;
        $setting_site_logo 	= $settingData->site_logo;

        $email 				= strip_tags($this->input->post('email'));
        $id 				= strip_tags($this->input->post('id'));

        $orderData 			= $this->Constant_model->getDataOneColumn('orders', 'id', $id);
        $ordered_dtm 		= date("$site_dateformat H:i A", strtotime($orderData[0]->ordered_datetime));
        $cust_fullname 		= $orderData[0]->customer_name;
        $cust_mobile 		= $orderData[0]->customer_mobile;
        $outlet_id 			= $orderData[0]->outlet_id;
        $subTotal 			= $orderData[0]->subtotal;
        $dis_amt 			= $orderData[0]->discount_total;
        $tax_amt 			= $orderData[0]->tax;
        $grandTotal 		= $orderData[0]->grandtotal;
        $us_id 				= $orderData[0]->created_user_id;
        $pay_method_id 		= $orderData[0]->payment_method;
        $pay_method_name 	= $orderData[0]->payment_method_name;
        $paid_amt 			= $orderData[0]->paid_amt;
        $return_change 		= $orderData[0]->return_change;
        $cheque_numb 		= $orderData[0]->cheque_number;
        $dis_percentage 	= $orderData[0]->discount_percentage;

        $card_numb 			= $orderData[0]->gift_card;

        $outlet_name 		= $orderData[0]->outlet_name;
        $outlet_address 	= $orderData[0]->outlet_address;
        $outlet_contact 	= $orderData[0]->outlet_contact;

        $receipt_header 	= '';
        $receipt_footer 	= $orderData[0]->outlet_receipt_footer;

        $staff_name 		= '';
        $staffData 			= $this->Constant_model->getDataOneColumn('users', 'id', $us_id);
        $staff_name 		= $staffData[0]->fullname;

        if ($pay_method_id == '5') {
            $pay_method_name = $pay_method_name." (Cheque No. : $cheque_numb)";
        }

        if ($pay_method_id == '7') {
            $pay_method_name = $pay_method_name." (Card No. : $card_numb)";
        }

        if (empty($cust_mobile)) {
            $cust_mobile = '-';
        }

        $unpaid_amt 		= 0;
	    $total_paid_amt 	= 0;
	    
	    $orderPaymentResult	= $this->db->query("SELECT * FROM order_payments WHERE order_id = '$id' ");
	    $orderPaymentData 	= $orderPaymentResult->result();
	    for($opd = 0; $opd < count($orderPaymentData); $opd++) {
		    $total_paid_amt	+= $orderPaymentData[$opd]->payment_amount;
	    }
	    unset($orderPaymentData);
	    unset($orderPaymentResult);
	    
	    $unpaid_amt 		= $total_paid_amt - $grandTotal;
	    

        // Send Email -- START;
        $this->load->library('email');
        $fromemail 			= 'noreply@pos.prosoft-apps.com';
        $toemail 			= "$email";
        $subject 			= "Receipt from $site_name";
        $mesg	 			= '
	<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
	<html xmlns="http://www.w3.org/1999/xhtml">
	<head>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<title>Point Of Sales</title>
	<style type="text/css">
	@media only screen and (max-width: 550px), screen and (max-device-width: 550px) {
		body[yahoo] .hide {display: none!important;}
		body[yahoo] .buttonwrapper {background-color: transparent!important;}
		body[yahoo] .button {padding: 0px!important;}
		body[yahoo] .button a {background-color: #e05443; padding: 15px 15px 13px!important;}
		body[yahoo] .unsubscribe {display: block; margin-top: 20px; padding: 10px 50px; background: #2f3942; border-radius: 5px; text-decoration: none!important; font-weight: bold;}
	}
	/*@media only screen and (min-device-width: 601px) {
	.content {width: 600px !important;}
	.col425 {width: 425px!important;}
	.col380 {width: 380px!important;}
	}*/
	
	body { 
		max-width: 300px; 
		margin:0 auto; 
		text-align:center; 
		color:#000; 
		font-family: Arial, Helvetica, sans-serif; 
		font-size:12px; 
	}
	#wrapper { 
		min-width: 250px; 
		margin: 0px auto; 
	}
	#wrapper img { 
		max-width: 300px; 
		width: auto; 
	}

	h2, h3, p { 
		margin: 5px 0;
	}
	.left { 
		width:100%; 
		float: right; 
		text-align: right; 
		margin-bottom: 3px;
		margin-top: 3px;
	}
	.right { 
		width:40%; 
		float:right; 
		text-align:right; 
		margin-bottom: 3px; 
	}
	.table, .totals { 
		width: 100%; 
		margin:10px 0; 
	}
	.table th { 
		border-top: 1px solid #000; 
		border-bottom: 1px solid #000; 
		padding-top: 4px;
		padding-bottom: 4px;
	}
	.table td { 
		padding:0; 
	}
	.totals td { 
		width: 24%; 
		padding:0; 
	}
	.table td:nth-child(2) { 
		overflow:hidden; 
	}
	
	</style>
	</head>
	
	<body yahoo bgcolor="#f6f8f1" style="margin: 0; padding: 0; min-width: 100% !important;">
		<table width="100%" bgcolor="#f6f8f1" border="0" cellpadding="0" cellspacing="0">
			<tr>
				<td>
				<!--[if (gte mso 9)|(IE)]>
				<table width="600" align="center" cellpadding="0" cellspacing="0" border="0">
				<tr>
				<td>
				<![endif]-->     
					<table bgcolor="#ffffff" align="center" cellpadding="0" cellspacing="0" border="0" style="font-family: Arial, Helvetica, sans-serif; width: 100%; max-width: 600px;">
						<tr>
							<td style="padding: 30px 20px 30px 20px;">
								<table width="100%" border="0" cellspacing="0" cellpadding="0">
									<tr>
										<td style="font-size: 13px; line-height: 22px;">



<div id="wrapper">
    <table border="0" style="border-collapse: collapse; width: 100%; height: auto;">
		<tr>
		    <td width="100%" align="center">
			    <center>
			    	<img src="'.base_url().'assets/img/logo/'.$setting_site_logo.'" style="width: 80px;" />
			    </center>
		    </td>
	    </tr>
	    <tr>
		    <td width="100%" align="center">
			    <h2 style="padding-top: 0px; font-size: 24px;"><strong>'.$outlet_name.'</strong></h2>
		    </td>
	    </tr>
		<tr>
			<td width="100%">
				<span style="width:100%; float:right; text-align:left; margin-bottom: 3px; margin-top: 3px;">Address : '.$outlet_address.'</span>	
				<span style="width:100%; float:right; text-align:left; margin-bottom: 3px; margin-top: 3px;">Tel : '.$outlet_contact.'</span> 
				<span style="width:100%; float:right; text-align:left; margin-bottom: 3px; margin-top: 3px;">Sale Id : '.$id.'</span>
				<span style="width:100%; float:right; text-align:left; margin-bottom: 3px; margin-top: 3px;">Date : '.$ordered_dtm.'</span>
				<span style="width:100%; float:right; text-align:left; margin-bottom: 3px; margin-top: 3px;">Customer Name &nbsp;: '.$cust_fullname.'</span>
				<span style="width:100%; float:right; text-align:left; margin-bottom: 3px; margin-top: 3px;">Customer Phone : '.$cust_mobile.'</span>
			</td>
		</tr>   
    </table>
    
	 
	    
	<div style="clear:both;"></div>
    <table class="table" cellspacing="0"  border="0"> 
		<thead> 
			<tr> 
				<th width="10%" style="border-top:1px solid #000; border-bottom: 1px solid #000;"><em>#</em></th> 
				<th width="35%" style="border-top:1px solid #000; border-bottom: 1px solid #000;" align="left">Product</th>
				<th width="10%" style="border-top:1px solid #000; border-bottom: 1px solid #000;">Quantity</th>
				<th width="25%" style="border-top:1px solid #000; border-bottom: 1px solid #000;">Per Item</th>
				<th width="20%" style="border-top:1px solid #000; border-bottom: 1px solid #000;" align="right">Subtotal</th> 
			</tr> 
		</thead> 
		<tbody>';

        $total_item_amt = 0;
        $total_item_qty = 0;

        $orderItemResult = $this->db->query("SELECT * FROM order_items WHERE order_id = '$id' ORDER BY id ");
        $orderItemData = $orderItemResult->result();
        for ($i = 0; $i < count($orderItemData); ++$i) {
            $pcode = $orderItemData[$i]->product_code;
            $name = $orderItemData[$i]->product_name;
            $qty = $orderItemData[$i]->qty;
            $price = $orderItemData[$i]->price;

            $each_row_price = 0;
            $each_row_price = $qty * $price;

            $total_item_amt += $each_row_price;

            $mesg .= '
				<tr>
	            	<td style="text-align:center; width:30px;" valign="top">'.($i + 1).'</td>
	                <td style="text-align:left; width:130px; padding-bottom: 10px" valign="top">'.$name.'<br />['.$pcode.']</td>
	                <td style="text-align:center; width:50px;" valign="top">'.$qty.'</td>
	                <td style="text-align:center; width:50px;" valign="top">'.number_format($price, 2).'</td>
	                <td style="text-align:right; width:70px;" valign="top">'.number_format($each_row_price, 2).'</td>
				</tr>';

            $total_item_qty += $qty;

            unset($pcode);
            unset($name);
            unset($qty);
            unset($price);
        }
        unset($orderItemResult);
        unset($orderItemData);

        $mesg .= '	 
    	</tbody> 
	</table> 
	
    
    <table class="totals" cellspacing="0" border="0" style="margin-bottom:5px; border-top: 1px solid #000;" width="100%">
    	<tbody>
			<tr>
				<td style="text-align:left; padding-top: 5px;" width="25%">Total Items</td>
				<td style="text-align:right; padding-right:1.5%; border-right: 1px solid #000;font-weight:bold;" width="25%">'.$total_item_qty.'</td>
				<td style="text-align:left; padding-left:1.5%;" width="25%">Total</td>
				<td style="text-align:right;font-weight:bold;" width="25%">'.number_format($total_item_amt, 2).'</td>
			</tr>';

        if ($dis_amt > 0) {
            $mesg .= '
					<tr>
						<td style="text-align:left;"></td>
						<td style="text-align:right; padding-right:1.5%; border-right: 1px solid #000;font-weight:bold;"></td>
						<td style="text-align:left; padding-left:1.5%; padding-bottom: 5px;">Discount';

            if (!empty($dis_percentage)) {
                $mesg .= ' ('.$dis_percentage.')';
            }

            $mesg .= '
						</td>
						<td style="text-align:right;font-weight:bold;">-'.number_format($dis_amt, 2).'</td>
					</tr>';
        }

        $mesg .= '
			<tr>
				<td style="text-align:left; padding-top: 5px;">&nbsp;</td>
				<td style="text-align:right; padding-right:1.5%; border-right: 1px solid #000;font-weight:bold;">&nbsp;</td>
				<td style="text-align:left; padding-left:1.5%;">Sub Total</td>
				<td style="text-align:right;font-weight:bold;">'.number_format($subTotal, 2).'</td>
			</tr>
			<tr>
				<td style="text-align:left; padding-top: 5px;">&nbsp;</td>
				<td style="text-align:right; padding-right:1.5%; border-right: 1px solid #000;font-weight:bold;">&nbsp;</td>
				<td style="text-align:left; padding-left:1.5%;">Tax</td>
				<td style="text-align:right;font-weight:bold;">'.number_format($tax_amt, 2).'</td>
			</tr>
			<tr>
				<td colspan="2" style="text-align:left; font-weight:bold; border-top:1px solid #000; padding-top:5px;">Grand Total</td>
				<td colspan="2" style="border-top:1px solid #000; padding-top:5px; text-align:right; font-weight:bold;">'.number_format($grandTotal, 2).'</td>
    		</tr>
    		
			<tr>    
				<td colspan="2" style="text-align:left; font-weight:bold; padding-top:5px;">Paid</td>
				<td colspan="2" style="padding-top:5px; text-align:right; font-weight:bold;">'.number_format($total_paid_amt, 2).'</td>
    		</tr>';

        if ($return_change > 0) {
            $mesg .= '
				    	<tr>
							<td colspan="2" style="text-align:left; font-weight:bold; padding-top:5px;">Change</td>
							<td colspan="2" style="padding-top:5px; text-align:right; font-weight:bold;">'.number_format($return_change, 2).'</td>
			    		</tr>
					';
        }

        if ($unpaid_amt < 0) {
            $mesg .= '
				    	<tr>
							<td colspan="2" style="text-align:left; font-weight:bold; padding-top:5px;">Unpaid</td>
							<td colspan="2" style="padding-top:5px; text-align:right; font-weight:bold;">'.number_format($unpaid_amt, 2).'</td>
			    		</tr>
					';
        }
        
        $ordPayResult 		= $this->db->query("SELECT * FROM order_payments WHERE order_id = '$id' ORDER BY id ");
		$ordPayData 		= $ordPayResult->result();
		for($op = 0; $op < count($ordPayData); $op++) {
			$ordPay_key 	= $ordPayData[$op]->payment_method_id;
			$ordPay_name 	= $ordPayData[$op]->payment_method_name;
			$ordPay_amt 	= $ordPayData[$op]->payment_amount;
			$ordPay_number 	= $ordPayData[$op]->number;
			$ordPay_date 	= date("$site_dateformat", strtotime($ordPayData[$op]->created_datetime));
			
			$display_card_numb 		= "";
			if( ($ordPay_key == "3") || ($ordPay_key == "4") ) {
				$display_card_numb 	= "Card Number : $ordPay_number";
			} else if ($ordPay_key == "5") {
				$display_card_numb 	= "Cheque Number : $ordPay_number";
			} else if ($ordPay_key == "7") {
				$display_card_numb 	= "Gift Card Number : $ordPay_number";
			}
			
			$mesg			.= '
			<tr>
				<td colspan="3" style="text-align:left; border-top: 1px solid #000; padding-top: 5px; padding-bottom: 5px;">
					<b>'.$this->lang->line("paid_by").' :</b> '.$ordPay_name.' ['.$ordPay_date.']';
					
						if(strlen($display_card_numb) > 0) {
							$mesg	.= "<br />[$display_card_numb]";
						}
						
			$mesg 			.= '	
				</td>
				<td style="text-align:right; border-top: 1px solid #000; padding-top: 5px; padding-bottom: 5px;">'.number_format($ordPay_amt, 2).'</td>
			</tr>
			';
			
			unset($ordPay_date);
			unset($ordPay_number);
			unset($ordPay_amt);
			unset($ordPay_name);
			unset($ordPay_key);
		}
		unset($ordPayData);
		unset($ordPayResult);
        

        $mesg .= '
    </tbody>
    </table>
    <center>
    <div style="border-top:1px solid #000; padding-top:0px;">'.$receipt_footer.'</div>
    </center>
</div>


										</td>
									</tr>
									<tr>
										<td height="20px"></td>
									</tr>
									<tr>
										<td style="font-size: 13px; line-height: 22px;">
											Sincerely,
											<Br />
											- '.$site_name.' 
										</td>
									</tr>
								</table>
							</td>
						</tr>
						
	
					</table>
				<!--[if (gte mso 9)|(IE)]>
				</td>
				</tr>
				</table>
				<![endif]-->
				</td>
			</tr>
		</table>
	</body>
	</html>	
		';

        $this->load->library('email');
        $config = array(
            'charset' => 'utf-8',
            'wordwrap' => true,
            'mailtype' => 'html',
        );
        $this->email->initialize($config);
        $this->email->to($toemail);
        $this->email->from($fromemail, "$site_name");
        $this->email->subject($subject);
        $this->email->message($mesg);
        $mail = $this->email->send();
        // Send Email -- END;

        return true;
    }

    /**
     * Create a customer from the till.
     *
     * POST + JSON (stage S10): this used to be a GET that wrote a row, which
     * made it reachable from an <img src="..."> on any page the cashier had
     * open. CSRF only checks POST, so a write had to become one.
     *
     * `current_balance` is NOT NULL with no default in the schema, so the insert
     * must state it — without it MySQL (strict mode) refuses the row and the till
     * showed "Network error" instead of the new customer.
     */
    public function addNewCustomer()
    {
        $this->load->helper('api');

        if (strtoupper($this->input->method()) !== 'POST') {
            api_response(false, 'Use POST for this action.');
            return;
        }

        $fn = trim(strip_tags((string) api_input('fn')));
        $em = trim(strip_tags((string) api_input('em')));
        $mb = trim(strip_tags((string) api_input('mb')));

        if ($fn === '') {
            api_response(false, $this->lang->line('enter_customer_name'));
            return;
        }

        $ins_data = array(
            'fullname'         => $fn,
            'email'            => $em,
            'mobile'           => $mb,
            'current_balance'  => 0,
            'created_user_id'  => (int) $this->session->userdata('user_id'),
            'created_datetime' => date('Y-m-d H:i:s', time()),
            'branch'           => 0,
        );

        if ($this->db->field_exists('shop_access_status', 'customers')) {
            $ins_data['shop_access_status'] = 'none';
        }

        $this->Constant_model->insertData('customers', $ins_data);
        $cust_id = (int) $this->db->insert_id();

        if ($cust_id <= 0) {
            api_response(false, $this->lang->line('supplier_payment_failed'));
            return;
        }

        api_response(true, $this->lang->line('successfully_add_new_cust'), array(
            'cust_id'   => $cust_id,
            'cust_name' => $fn,
        ));
    }

    public function loadCustomer()
    {
        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();

        $site_default_cust_id = $settingData->default_customer_id;

        $getLastCustResult = $this->db->query('SELECT * FROM customers ORDER BY id DESC LIMIT 0,1');
        $getLastCustData = $getLastCustResult->result();

        $getLastCust_dtm = date('Y-m-d H:i:s', strtotime($getLastCustData[0]->created_datetime));

        unset($getLastCustResult);
        unset($getLastCustData);

        $current_date = date('Y-m-d H:i:s', time());

        
       
            $custResult = $this->db->query("select * from customers order by case when id = '$site_default_cust_id' then 1 else 2 end ");
            $custData = $custResult->result();

        // Deposit / balance per customer — THE single ledger rule
        // (Constant_model::customer_balances), opening balances included.
        $deposits = array();
        foreach ($this->Constant_model->customer_balances() as $cid => $parts) {
            $deposits[$cid] = $parts['balance'];
        }

        $response = array('categories' => array());

        for ($i = 0; $i < count($custData); ++$i) {
            $cust_id = $custData[$i]->id;
            $cust_na = $custData[$i]->fullname;

            $balance = isset($deposits[$cust_id]) ? $deposits[$cust_id] : 0;

            $dataRow = array(
                'cust_id' => $cust_id,
                'cust_name' => $cust_na,
                'cust_balance' => $balance,
                'cust_deposit' => $balance < 0 ? abs($balance) : 0,
            );
            array_push($response['categories'], $dataRow);
        }

        $response['success'] = 'true';
        echo json_encode($response);
    }

    public function loadGiftCardValue()
    {
        $card_numb = trim((string) $this->input->get('card_numb'));

        header('Content-Type: application/json');

        $response = array('value' => '0', 'errorMsg' => 'failure');

        if ($card_numb !== '') {
            // Gift cards live in `gift_card` (card_number / value / expiry_date /
            // status). The old code queried a `wallet_card` table that does not
            // exist, so this endpoint answered HTTP 500 at the till.
            $card = $this->db->get_where('gift_card', array('card_number' => $card_numb))->row();

            if ($card) {
                $today = date('Y-m-d');

                if ((string) $card->status === '1') {
                    $response = array('value' => '0', 'errorMsg' => 'used');
                } elseif (!empty($card->expiry_date) && $card->expiry_date < $today) {
                    $response = array('value' => '0', 'errorMsg' => 'expired');
                } else {
                    $response = array(
                        'value'    => number_format((float) $card->value, 2, '.', ''),
                        'errorMsg' => 'success',
                        'expiry'   => $card->expiry_date,
                    );
                }
            }
        }

        echo json_encode($response);
    }

    public function loadTodaySales()
    {
        $outlet_id = $this->input->get('outlet_id');

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();
        $setting_dateformat = $settingData->datetime_format;

        $today_date = date("$setting_dateformat", time());

        $today_start = date('Y-m-d 00:00:00', time());
        $today_end = date('Y-m-d 23:59:59', time());

        $total_cash 	= 0;
        $total_nett 	= 0;
        $total_visa 	= 0;
        $total_master 	= 0;
        $total_cheque 	= 0;
        $total_amt 		= 0;

        
        $orderPayResult	= $this->db->query("SELECT * FROM order_payments WHERE created_datetime >= '$today_start' AND created_datetime <= '$today_end' AND status = '1' ");
        $orderPayData 	= $orderPayResult->result();
        for($d = 0; $d < count($orderPayData); $d++) {
	        $orderPay_order_id 		= $orderPayData[$d]->order_id;
	        $orderPay_meth_key 		= $orderPayData[$d]->payment_method_id;
	        $orderPay_amount 		= $orderPayData[$d]->payment_amount;
	        
	        $orderResult 			= $this->db->query("SELECT id FROM orders WHERE id = '$orderPay_order_id' AND outlet_id = '$outlet_id' ");
	        $orderRows 				= $orderResult->num_rows();
	        if($orderRows == 1) {
		        
		        if($orderPay_meth_key == "1") {		// Cash;
			        $total_cash			+= $orderPay_amount;
		        }
		        if($orderPay_meth_key == "2") {		// NETT;
			        $total_nett			+= $orderPay_amount;
		        }
		        if($orderPay_meth_key == "3") {		// VISA;
			        $total_visa 		+= $orderPay_amount;
		        }
		        if($orderPay_meth_key == "4") {		// Master;
			        $total_master		+= $orderPay_amount;
		        }
		        if($orderPay_meth_key == "5") {		// Cheque;
			        $total_cheque 		+= $orderPay_amount;
		        }
		        
		        $total_amt 				+= $orderPay_amount;
	        }
	        unset($orderRows);
	        unset($orderResult);
	        
	        unset($orderPay_amount);
	        unset($orderPay_meth_key);
	        unset($orderPay_order_id);
        }
        unset($orderPayData);
        unset($orderPayResult);
        

        $response = array(
            'errorMsg' => 'success',
            'todaydate' => $today_date,
            'totalCash' => $total_cash,
            'totalNett' => $total_nett,
            'totalVisa' => $total_visa,
            'totalMaster' => $total_master,
            'totalCheque' => $total_cheque,
            'totalAmt' => $total_amt,
        );
        echo json_encode($response);
    }

    // ****************************** Offline POS (PWA) -- START ****************************** //
    //
    // Server side of docs/OFFLINE_POS_PROPOSAL.md.
    //
    // Endpoints (URLs are NEW, so nothing existing can break):
    //   GET  pos/offline_bootstrap   catalogue + customers + settings to cache
    //   POST pos/device_ping        60-second heartbeat -> pos_devices
    //   POST pos/offline_sync       batch import of queued offline sales
    //   GET  pos/offline_queue      "what is still on this till?" (client-side)
    //   GET  pos/offline_imports    admin import audit (§4.3)
    //   GET  pos/offline_conflicts  products pushed negative by an import (§6.4)
    //   GET  pos/devices            admin device registry (§4A.4)
    //
    // The sale itself is NOT written here. _import_one_offline_sale() replays
    // Pos::insertSale() so that there is exactly one writer — see §13.1.
    // ****************************** Offline POS (PWA) -- END ****************************** //

    /** Reject the request early when the caller has no session. */
    private function _offline_guard()
    {
        $user_id = $this->session->userdata('user_id');

        if (empty($user_id)) {
            // 401 (not 200) so the device KEEPS its queue and asks for a
            // re-login instead of silently dropping unsynced sales (§7.4).
            $this->output->set_status_header(401);
            api_response(false, 'Not authenticated. Please sign in again to sync your pending sales.');

            return 0;
        }

        return (int) $user_id;
    }

    // ---------------- GET pos/ping ----------------
    // Cheap reachability probe. navigator.onLine lies on captive portals, so the
    // client confirms with a real round trip before trusting a "back online"
    // event (§3).
    public function ping()
    {
        api_response(true, 'ok', array(
            'time'    => date('Y-m-d H:i:s', time()),
            'enabled' => $this->Offline_model->is_enabled(),
        ));
    }

    // ---------------- GET pos/offline_bootstrap ----------------
    public function offline_bootstrap()
    {
        $user_id = $this->_offline_guard();
        if (!$user_id) {
            return;
        }

        if (!$this->Offline_model->is_enabled()) {
            api_response(false, 'Offline mode is switched off for this installation.', array('enabled' => false));

            return;
        }

        $outlet_id = (int) $this->input->get('outlet_id');
        if ($outlet_id <= 0) {
            $outlet_id = (int) $this->session->userdata('user_outlet');
        }

        if ($outlet_id <= 0) {
            api_response(false, 'No outlet selected.');

            return;
        }

        $payload = $this->Offline_model->bootstrap_payload($outlet_id, $user_id);

        // The device registers itself the first time it asks for a bootstrap,
        // not on its first offline sale — otherwise a till that has never gone
        // offline would be invisible to the registry (§4A.1.4).
        $device_uuid = $this->input->get('device_uuid');
        if (!empty($device_uuid)) {
            $this->Offline_model->register_device(array(
                'device_uuid'   => $device_uuid,
                'device_label'  => $this->input->get('device_label'),
                'outlet_id'     => $outlet_id,
                'user_id'       => $user_id,
                'pending_count' => (int) $this->input->get('pending_count'),
                'app_version'   => $this->input->get('app_version'),
            ));

            // Hand the registry's label back (e.g. "Till 3") so the device can
            // report it from now on instead of an empty string.
            $device = $this->Offline_model->device_by_uuid($device_uuid);
            if ($device) {
                $payload['device_label'] = (string) $device->device_label;
            }
        }

        api_response(true, 'Ready', $payload);
    }

    // ---------------- POST pos/device_ping ----------------
    public function device_ping()
    {
        $user_id = $this->_offline_guard();
        if (!$user_id) {
            return;
        }

        // Before the migration is applied this feature is inert; answer softly
        // instead of raising a database error.
        if (!$this->Offline_model->is_enabled()) {
            api_response(true, 'ok', array('enabled' => false));

            return;
        }

        $device_uuid = api_input('device_uuid');

        $id = $this->Offline_model->register_device(array(
            'device_uuid'   => $device_uuid,
            'device_label'  => api_input('device_label'),
            'outlet_id'     => (int) api_input('outlet_id'),
            'user_id'       => $user_id,
            'pending_count' => (int) api_input('pending_count'),
            'app_version'   => api_input('app_version'),
        ));

        if ($id === false) {
            api_response(true, 'ok', array(
                'enabled' => false,
                'note'    => 'Device registry is not available yet.',
            ));

            return;
        }

        api_response(true, 'ok', array(
            'device_id'     => $id,
            'stale_minutes' => $this->Offline_model->stale_minutes(),
            'server_time'   => date('Y-m-d H:i:s', time()),
        ));
    }

    // ---------------- POST pos/offline_sync ----------------
    public function offline_sync()
    {
        $user_id = $this->_offline_guard();
        if (!$user_id) {
            return;
        }

        if (!$this->Offline_model->is_enabled()) {
            api_response(false, 'Offline mode is switched off on the server.');

            return;
        }

        $sales = api_input('sales', false);

        if (!is_array($sales) || count($sales) === 0) {
            api_response(false, 'Nothing to sync.');

            return;
        }

        // Hard cap: one runaway device must not hold the request open.
        if (count($sales) > 200) {
            $sales = array_slice($sales, 0, 200);
        }

        $device_uuid  = (string) api_input('device_uuid');
        $device_label = (string) api_input('device_label');

        // A device that has only ever registered through a heartbeat has no
        // label of its own yet, but the registry does ("Till 3"). Use it, so
        // the audit trail says which till produced the sale.
        if ($device_label === '' && $device_uuid !== '') {
            $device = $this->Offline_model->device_by_uuid($device_uuid);
            if ($device) {
                $device_label = (string) $device->device_label;
            }
        }

        /*
         * Clock skew = how far the DEVICE's clock is from the server's clock
         * right now. It is deliberately NOT "how old is this sale": a till that
         * was offline for two days is perfectly normal, and flagging that would
         * make the flag useless. What matters is whether the timestamps the till
         * writes can be trusted at all.
         */
        $device_time = (string) api_input('device_time');
        $skew_seconds = 0;
        if ($device_time !== '' && strtotime($device_time) !== false) {
            $skew_seconds = abs(time() - strtotime($device_time));
        } else {
            // Older clients do not send it; fall back to the newest queued sale
            // so a badly wrong clock is still caught.
            $skew_seconds = 0;
        }

        $results = array();
        foreach ($sales as $sale) {
            if (!is_array($sale)) {
                continue;
            }
            $results[] = $this->_import_one_offline_sale($sale, $device_uuid, $device_label, $user_id, $skew_seconds);
        }

        $this->Offline_model->mark_synced($device_uuid);

        $imported = 0;
        foreach ($results as $r) {
            if ($r['status'] !== 'error') {
                ++$imported;
            }
        }

        api_response(true, 'Processed ' . $imported . ' of ' . count($results), array(
            'results' => $results,
        ));
    }

    /**
     * Turn the queued payload back into the exact field set the online POS form
     * posts, so insertSale() cannot tell the difference apart from the three
     * guarded lines (_sale_user_id / _sale_datetime / return-not-redirect).
     */
    private function _build_sale_post(array $sale, array $items, $outlet_id)
    {
        $post = array(
            'outlet'              => $outlet_id,
            'suspend_id'          => 0,
            'row_count'           => count($items) + 1,
            'subTotal'            => isset($sale['subtotal']) ? $sale['subtotal'] : '0',
            'dis_amt'             => isset($sale['discount_total']) ? $sale['discount_total'] : '0',
            'final_total_payable' => isset($sale['grandtotal']) ? $sale['grandtotal'] : '0',
            'final_total_qty'     => isset($sale['total_items']) ? $sale['total_items'] : '0',
            'tax_amt'             => isset($sale['tax']) ? $sale['tax'] : '0',
            'customer'            => isset($sale['customer_id']) ? $sale['customer_id'] : '',
            'wcustmer_name'       => isset($sale['walk_in_name']) ? $sale['walk_in_name'] : '',
            'paid_by'             => isset($sale['payment_method']) ? $sale['payment_method'] : '',
            'cheque'              => isset($sale['cheque_number']) ? $sale['cheque_number'] : '',
            'card_numb'           => isset($sale['gift_card']) ? $sale['gift_card'] : '',
            'addi_card_numb'      => isset($sale['card_number']) ? $sale['card_number'] : '',
            'paid'                => isset($sale['paid']) ? $sale['paid'] : 0,
            'transfer_paid'       => isset($sale['transfer_paid']) ? $sale['transfer_paid'] : 0,
            'transfer_paid_bank'  => isset($sale['transfer_paid_bank']) ? $sale['transfer_paid_bank'] : 0,
            'deposit_used'        => isset($sale['deposit_used']) ? $sale['deposit_used'] : 0,
            'returned_change'     => isset($sale['returned_change']) ? $sale['returned_change'] : 0,
        );

        $i = 0;
        foreach ($items as $it) {
            ++$i;
            $post['pcode_' . $i] = isset($it['pcode']) ? $it['pcode'] : '';
            $post['price_' . $i] = isset($it['price']) ? $it['price'] : 0;
            $post['qty_' . $i]   = isset($it['qty']) ? $it['qty'] : 0;
        }

        return $post;
    }

    /**
     * Import ONE queued offline sale.
     *
     * Contract with the device: an item is only removed from the queue on
     * 'imported' or 'duplicate'. Anything else keeps it on the till (§5.4).
     *
     * @return array {ref, status: imported|duplicate|error, order_id, message, flags}
     */
    protected function _import_one_offline_sale(array $sale, $device_uuid, $device_label, $user_id, $clock_skew_seconds = 0)
    {
        $ref = isset($sale['offline_ref']) ? trim((string) $sale['offline_ref']) : '';

        if ($ref === '') {
            return array('ref' => '', 'status' => 'error', 'message' => 'Missing offline reference.');
        }

        // ---- Idempotency: a retry after a timeout must not double-post ----
        $existing = $this->Offline_model->find_order_by_ref($ref);
        if ($existing || $this->Offline_model->has_sync_log($ref)) {
            return array(
                'ref'      => $ref,
                'status'   => 'duplicate',
                'order_id' => $existing ? (int) $existing->id : null,
                'message'  => 'Already imported.',
            );
        }

        // ---- Shape checks ----
        $items = (isset($sale['items']) && is_array($sale['items'])) ? $sale['items'] : array();

        $valid_items = array();
        foreach ($items as $it) {
            if (is_array($it) && !empty($it['pcode'])) {
                $valid_items[] = $it;
            }
        }
        $items = $valid_items;

        if (empty($items)) {
            return array('ref' => $ref, 'status' => 'error', 'message' => 'Sale has no line items.');
        }

        $grand_total = round((float) (isset($sale['grandtotal']) ? $sale['grandtotal'] : 0), 2);
        if ($grand_total <= 0) {
            return array('ref' => $ref, 'status' => 'error', 'message' => 'Sale total is zero.');
        }

        $outlet_id = isset($sale['outlet_id']) ? (int) $sale['outlet_id'] : 0;
        if ($outlet_id <= 0) {
            return array('ref' => $ref, 'status' => 'error', 'message' => 'Unknown outlet.');
        }

        // The sale's real time on the till — NOT the sync time (§10 #8).
        $offline_dt = isset($sale['created_datetime']) ? trim((string) $sale['created_datetime']) : '';
        if ($offline_dt === '' || strtotime($offline_dt) === false) {
            $offline_dt = date('Y-m-d H:i:s', time());
        } else {
            $offline_dt = date('Y-m-d H:i:s', strtotime($offline_dt));
        }

        // ---- Conflict flags -------------------------------------------------
        $flags = array();

        $paid_total = round(
            (float) (isset($sale['paid']) ? $sale['paid'] : 0)
            + (float) (isset($sale['transfer_paid']) ? $sale['transfer_paid'] : 0)
            + (float) (isset($sale['transfer_paid_bank']) ? $sale['transfer_paid_bank'] : 0)
            + (float) (isset($sale['deposit_used']) ? $sale['deposit_used'] : 0),
            2
        );

        // Credit / partial payment / deposit are blocked on the till (§7.1),
        // but if one ever arrives we IMPORT AND FLAG it — never discard a
        // completed sale (same principle as negative stock).
        if ($paid_total + 0.01 < $grand_total) {
            $flags[] = Offline_model::FLAG_OFFLINE_CREDIT;
        }
        if ((float) (isset($sale['deposit_used']) ? $sale['deposit_used'] : 0) > 0) {
            $flags[] = 'offline_deposit';
        }

        // Clock skew is measured once per sync batch, against the device's own
        // current clock — never against the age of the queued sale (§10 #13).
        if ((int) $clock_skew_seconds > Offline_model::CLOCK_SKEW_SECONDS) {
            $flags[] = Offline_model::FLAG_CLOCK_SKEW;
        }

        // ---- Replay the sale through the ONE writer --------------------------
        $post = $this->_build_sale_post($sale, $items, $outlet_id);

        $codes = array();
        foreach ($items as $it) {
            $codes[] = (string) $it['pcode'];
        }

        $original_post = $_POST;
        $original_flag = $this->_offline_import;

        $this->_offline_import = array('user_id' => $user_id, 'created_datetime' => $offline_dt);
        $_POST = $post;

        $order_id = 0;
        $failed   = false;

        $this->db->trans_begin();

        // Take the inventory locks BEFORE insertSale() reads them, so two tills
        // flushing at the same moment cannot both read the same stock level and
        // lose each other's deduction (§6.3).
        $this->Offline_model->lock_inventory($codes, $outlet_id);

        $order_id = $this->insertSale();

        if (!$order_id) {
            $failed = true;
        }

        if ($failed || $this->db->trans_status() === false) {
            $this->db->trans_rollback();
        } else {
            $this->db->trans_commit();
        }

        // Always restore the request context, even on failure.
        $_POST = $original_post;
        $this->_offline_import = $original_flag;

        if ($failed || !$order_id) {
            $this->Offline_model->log_sync_result($ref, 'error', array(
                'outlet_id'       => $outlet_id,
                'device_uuid'     => $device_uuid,
                'device_label'    => $device_label,
                'message'         => 'Import failed while writing the sale. The sale is still on the till.',
                'conflict_flags'  => $flags ? implode(',', $flags) : null,
                'payload_json'    => json_encode($sale),
                'created_user_id' => $user_id,
            ));

            return array(
                'ref'     => $ref,
                'status'  => 'error',
                'message' => 'Import failed. The sale is still queued on your device.',
                'flags'   => $flags,
            );
        }

        // ---- Bookkeeping (outside the transaction) ---------------------------
        $this->Offline_model->stamp_offline_order($order_id, array(
            'offline_ref'              => $ref,
            'device_label'             => $device_label,
            'offline_credit'           => in_array(Offline_model::FLAG_OFFLINE_CREDIT, $flags, true) ? 1 : 0,
            'offline_created_datetime' => $offline_dt,
            'synced_datetime'          => date('Y-m-d H:i:s', time()),
        ));

        // Anything the sale pushed below zero is recorded so a manager can see
        // it on the conflict screen and clear it at the next stock take (§6.4).
        $snapshot = $this->Offline_model->inventory_snapshot($codes, $outlet_id);
        $negative = array();
        foreach ($snapshot as $code => $qty) {
            if ($qty < 0) {
                $negative[$code] = $qty;
            }
        }

        if (!empty($negative)) {
            $flags[] = Offline_model::FLAG_NEGATIVE_STOCK;
            $this->Offline_model->record_conflicts($ref, $order_id, $negative, $outlet_id, $device_label);
        }

        $this->Offline_model->log_sync_result($ref, 'imported', array(
            'outlet_id'       => $outlet_id,
            'device_uuid'     => $device_uuid,
            'device_label'    => $device_label,
            'order_id'        => (int) $order_id,
            'message'         => 'Imported.',
            'conflict_flags'  => $flags ? implode(',', $flags) : null,
            'payload_json'    => json_encode($sale),
            'created_user_id' => $user_id,
        ));

        return array(
            'ref'      => $ref,
            'status'   => 'imported',
            'order_id' => (int) $order_id,
            'message'  => 'Imported.',
            'flags'    => $flags,
        );
    }

    // ---------------- GET pos/offline_queue ----------------
    // The queue lives on the till (IndexedDB), so this page is a shell that the
    // offline script fills in. It deliberately reuses the POS header.
    public function offline_queue()
    {
        $user_id = $this->session->userdata('user_id');
        if (empty($user_id)) {
            redirect(base_url(), 'refresh');
        }

        $data['offline_enabled'] = $this->Offline_model->is_enabled();

        $this->load->view('pos_offline_queue', $data);
    }

    // ---------------- GET pos/offline_imports ----------------
    public function offline_imports()
    {
        $user_id = $this->session->userdata('user_id');
        if (empty($user_id)) {
            redirect(base_url(), 'refresh');
        }

        // Manager level and above, matching the rest of the admin screens.
        if ((int) $this->session->userdata('user_role') >= 3) {
            redirect(base_url() . 'dashboard', 'refresh');
        }

        $filters = array(
            'q'         => strip_tags((string) $this->input->get('q')),
            'status'    => strip_tags((string) $this->input->get('status')),
            'flag'      => strip_tags((string) $this->input->get('flag')),
            'outlet_id' => (int) $this->input->get('outlet_id'),
            'from'      => strip_tags((string) $this->input->get('from')),
            'to'        => strip_tags((string) $this->input->get('to')),
        );

        $per_page = 50;
        $page     = max(1, (int) $this->input->get('page'));
        $offset   = ($page - 1) * $per_page;

        $data['logs']        = $this->Offline_model->import_logs($filters, $per_page, $offset);
        $data['total']       = $this->Offline_model->import_logs_count($filters);
        $data['page']        = $page;
        $data['per_page']    = $per_page;
        $data['filters']     = $filters;
        $data['outlets']     = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');
        $data['conflicts']   = count($this->Offline_model->conflicts());
        $data['active']      = 'offline_imports';

        $this->load->view('pos_offline_imports', $data);
    }

    // ---------------- GET pos/offline_conflicts ----------------
    public function offline_conflicts()
    {
        $user_id = $this->session->userdata('user_id');
        if (empty($user_id)) {
            redirect(base_url(), 'refresh');
        }

        if ((int) $this->session->userdata('user_role') >= 3) {
            redirect(base_url() . 'dashboard', 'refresh');
        }

        $data['rows']     = $this->Offline_model->conflicts((int) $this->input->get('outlet_id'));
        $data['outlets']  = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');
        $data['active']   = 'offline_conflicts';

        $this->load->view('pos_offline_conflicts', $data);
    }

    // ---------------- GET pos/devices ----------------
    public function devices()
    {
        $user_id = $this->session->userdata('user_id');
        if (empty($user_id)) {
            redirect(base_url(), 'refresh');
        }

        if ((int) $this->session->userdata('user_role') >= 3) {
            redirect(base_url() . 'dashboard', 'refresh');
        }

        $stale_cutoff = time() - ($this->Offline_model->stale_minutes() * 60);

        $data['devices']       = $this->Offline_model->devices();
        $data['stale_cutoff']  = $stale_cutoff;
        $data['stale_minutes'] = $this->Offline_model->stale_minutes();
        $data['outlets']       = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');
        $data['active']        = 'devices';

        $this->load->view('pos_devices', $data);
    }

    // ---------------- POST pos/device_save ----------------
    // Rename a till, or retire/revive it.
    public function device_save()
    {
        $user_id = $this->_offline_guard();
        if (!$user_id) {
            return;
        }

        if ((int) $this->session->userdata('user_role') >= 3) {
            $this->output->set_status_header(403);
            api_response(false, 'Not allowed.');

            return;
        }

        $id = (int) api_input('id');
        if ($id <= 0) {
            api_response(false, 'Missing device.');

            return;
        }

        $device = $this->Offline_model->device($id);
        if (!$device) {
            api_response(false, 'Device not found.');

            return;
        }

        $action = (string) api_input('action');

        if ($action === 'retire') {
            $this->Offline_model->retire_device($id, (string) api_input('note'));
            api_response(true, 'Device retired. It no longer raises the report flag.', array('id' => $id));
        } elseif ($action === 'revive') {
            $this->Offline_model->revive_device($id);
            api_response(true, 'Device restored.', array('id' => $id));
        } elseif ($action === 'rename') {
            $label = trim((string) api_input('label'));
            if ($label === '') {
                api_response(false, 'Please enter a name.');

                return;
            }
            $this->Offline_model->update_device($id, array('device_label' => substr($label, 0, 64)));
            api_response(true, 'Renamed.', array('id' => $id, 'label' => $label));
        }

        api_response(false, 'Unknown action.');
    }

    // ---------------------------------------------------------------------
    // Inventory helpers.
    //
    // `inventory` keeps several rows per (product_code, outlet_id) on installs
    // that ran the old code, so stock must be read as SUM(qty). Never gate on
    // `count($rows) == 1`: that silently skipped deductions/restores.
    // ---------------------------------------------------------------------

    // Total stock for a product at one outlet (0 when there is no row).
    private function _inventory_total($pcode, $outlet_id)
    {
        $row = $this->db->query(
            'SELECT COALESCE(SUM(qty), 0) AS t FROM inventory WHERE product_code = ? AND outlet_id = ?',
            array($pcode, $outlet_id)
        )->row();

        return $row ? (float) $row->t : 0.0;
    }

    // Restore stock into the oldest row (create one only when none exists).
    private function _inventory_restore($pcode, $outlet_id, $qty)
    {
        $qty = (float) $qty;
        if ($qty <= 0) {
            return;
        }

        $row = $this->db->query(
            'SELECT id, qty FROM inventory WHERE product_code = ? AND outlet_id = ? ORDER BY id ASC LIMIT 1',
            array($pcode, $outlet_id)
        )->row();

        if ($row) {
            $this->db->where('id', $row->id);
            $this->db->update('inventory', array('qty' => (float) $row->qty + $qty));
        } else {
            $this->db->insert('inventory', array(
                'product_code' => $pcode,
                'outlet_id'    => $outlet_id,
                'qty'          => $qty,
            ));
        }
    }

    // Deduct stock oldest-row-first, spilling into the next row when needed.
    // A shortfall stays on the oldest row as a negative quantity (POS still sells).
    private function _inventory_deduct($pcode, $outlet_id, $qty)
    {
        $remaining = (float) $qty;
        if ($remaining <= 0) {
            return;
        }

        $rows = $this->db->query(
            'SELECT id, qty FROM inventory WHERE product_code = ? AND outlet_id = ? ORDER BY id ASC',
            array($pcode, $outlet_id)
        )->result();

        if (!$rows) {
            return;
        }

        foreach ($rows as $row) {
            if ($remaining <= 0) {
                break;
            }
            $have = (float) $row->qty;
            if ($have <= 0) {
                continue;
            }
            $take = min($have, $remaining);
            $this->db->where('id', $row->id);
            $this->db->update('inventory', array('qty' => $have - $take));
            $remaining -= $take;
        }

        if ($remaining > 0) {
            $this->db->where('id', $rows[0]->id);
            $this->db->set('qty', 'qty - ' . $remaining, false);
            $this->db->update('inventory');
        }
    }
}
