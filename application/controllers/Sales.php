<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Sales extends CI_Controller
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
        $this->load->model('Sales_model');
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

    // View List Sales;
    public function list_sales()
    {
        if (!$this->Constant_model->require_perm('sales.view')) {
            return;
        }
        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $pagination_limit = $paginationData[0]->pagination;
        $setting_dateformat = $paginationData[0]->datetime_format;

        $data['setting_dateformat'] = $setting_dateformat;

        // Gross margin is gated per role (Setting > Roles & Permissions). The flag is
        // passed to the view so the margin lines are never rendered for other roles.
        $data['margin_visible'] = $this->Constant_model->can('sales.gross_margin');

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

        $data['lang_items'] = $this->lang->line('items');

        $this->load->view('list_sales', $data);
    }

    // AJAX JSON for List Sales (outlet cards + searchable table);
    public function list_sales_json()
    {
        $this->load->helper('api');

        $user_role = $this->session->userdata('user_role');
        $user_id = $this->session->userdata('user_id');

        $outlet_id = $this->input->get('outlet_id');
        $search = trim($this->input->get('search'));

        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $setting_dateformat = $paginationData[0]->datetime_format;

        $today_start = date('Y-m-d 00:00:00', time());
        $today_end = date('Y-m-d 23:59:59', time());

        // Gross margin is gated per role: when the role has no 'sales.gross_margin'
        // the cost lookups are skipped and the margin fields go out as null.
        $margin_visible = $this->Constant_model->can('sales.gross_margin');

        // Base where for today's orders (respect role).
        $where = "ordered_datetime >= '$today_start' AND ordered_datetime <= '$today_end'";
        if ($user_role >= 3) {
            $where .= " AND created_user_id = '$user_id'";
        }
        if (!empty($outlet_id)) {
            $safe_outlet = $this->db->escape_str($outlet_id);
            $where .= " AND outlet_id = '$safe_outlet'";
        }

        if ($search != '') {
            $safe_search = $this->db->escape_str($search);
            $where .= " AND (id LIKE '%$safe_search%' OR customer_name LIKE '%$safe_search%')";
        }

        $orderResult = $this->db->query("SELECT o.*, " . ($margin_visible
            ? "COALESCE((SELECT SUM(oi.cost * oi.qty) FROM order_items oi WHERE oi.order_id = o.id AND oi.status = '1'), 0)"
            : "0") . " AS item_cost FROM orders o WHERE $where ORDER BY o.id DESC");
        $orderData = $orderResult->result();

        $rows = array();
        foreach ($orderData as $data) {
            $order_type = $data->status;
            $type_label = ($order_type == '1') ? 'Sale' : (($order_type == '2') ? 'Return' : '');

            // Margin keeps the Profit & Loss definition: grandtotal - tax - cost.
            // A return order has no order_items, so it carries no margin.
            // Roles without 'sales.gross_margin' never receive the figure.
            $row_margin = null;
            $row_margin_pct = null;
            if ($margin_visible && $order_type == '1') {
                $row_margin = round((float) $data->grandtotal - (float) $data->tax - (float) $data->item_cost, 2);
                $row_margin_pct = ((float) $data->grandtotal > 0) ? round(($row_margin / (float) $data->grandtotal) * 100, 1) : 0;
            }

            $rows[] = array(
                'id' => $data->id,
                'datetime' => date("$setting_dateformat H:i A", strtotime($data->ordered_datetime)),
                'type_code' => $order_type,
                'type' => $type_label,
                'outlet_name' => $data->outlet_name,
                'customer_name' => $data->customer_name,
                'total_items' => $data->total_items,
                'subtotal' => $data->subtotal,
                'tax' => $data->tax,
                'grandtotal' => $data->grandtotal,
                'margin' => $row_margin,
                'margin_percent' => $row_margin_pct,
                'vt_status' => isset($data->vt_status) ? (string) $data->vt_status : '',
            );
        }

        // Outlet cards: only outlets with today's sales > 0.
        $cardWhere = "o.ordered_datetime >= '$today_start' AND o.ordered_datetime <= '$today_end'";
        if ($user_role >= 3) {
            $cardWhere .= " AND o.created_user_id = '$user_id'";
        }
        $cardResult = $this->db->query("SELECT o.outlet_id, o.outlet_name, COUNT(*) AS cnt, SUM(o.grandtotal) AS total FROM orders o WHERE $cardWhere GROUP BY o.outlet_id ORDER BY total DESC");
        $cardData = $cardResult->result();

        // Sales-only figures per outlet (same rule as the Profit & Loss report) — the
        // margin line under each outlet total. Only queried when the role may see it.
        $cardSales = array();
        $cardCost = array();

        if ($margin_visible) {
            $salesResult = $this->db->query("SELECT o.outlet_id, COALESCE(SUM(o.grandtotal), 0) AS sales, COALESCE(SUM(o.tax), 0) AS tax FROM orders o WHERE o.status = '1' AND $cardWhere GROUP BY o.outlet_id");
            foreach ($salesResult->result() as $s) {
                $cardSales[(int) $s->outlet_id] = array('sales' => (float) $s->sales, 'tax' => (float) $s->tax);
            }

            $costResult = $this->db->query("SELECT o.outlet_id, COALESCE(SUM(oi.cost * oi.qty), 0) AS cost FROM orders o JOIN order_items oi ON oi.order_id = o.id AND oi.status = '1' WHERE o.status = '1' AND $cardWhere GROUP BY o.outlet_id");
            foreach ($costResult->result() as $s) {
                $cardCost[(int) $s->outlet_id] = (float) $s->cost;
            }
        }

        $outlets = array();
        $grand_total_all = 0;
        $grand_margin = 0;
        $grand_margin_sales = 0;
        foreach ($cardData as $c) {
            $total = (float) $c->total;
            $grand_total_all += $total;

            $oid = (int) $c->outlet_id;
            $o_sales = isset($cardSales[$oid]) ? $cardSales[$oid]['sales'] : 0;
            $o_tax = isset($cardSales[$oid]) ? $cardSales[$oid]['tax'] : 0;
            $o_cost = isset($cardCost[$oid]) ? $cardCost[$oid] : 0;
            $o_margin = round($o_sales - $o_tax - $o_cost, 2);
            $o_margin_pct = ($o_sales > 0) ? round(($o_margin / $o_sales) * 100, 1) : 0;

            $grand_margin += $o_margin;
            $grand_margin_sales += $o_sales;

            if ($total > 0) {
                $outlets[] = array(
                    'id' => $oid,
                    'name' => $c->outlet_name,
                    'count' => (int) $c->cnt,
                    'total' => $total,
                    'margin' => $o_margin,
                    'margin_percent' => $o_margin_pct,
                );
            }
        }
        $grand_margin_pct = ($grand_margin_sales > 0) ? round(($grand_margin / $grand_margin_sales) * 100, 1) : 0;

        $totals = $this->_list_sales_totals($outlet_id, $user_role, $user_id, $today_start, $today_end);

        api_response(true, 'ok', array(
            'outlets' => $outlets,
            'grand_total_all' => $grand_total_all,
            'grand_margin' => round($grand_margin, 2),
            'grand_margin_percent' => $grand_margin_pct,
            'margin_visible' => $margin_visible ? 1 : 0,
            'rows' => $rows,
            'totals' => $totals,
        ));
    }

    private function _sumq($sql)
    {
        $q = $this->db->query($sql);
        $row = $q->row();
        if ($row && isset($row->v) && $row->v !== null) {
            return (float) $row->v;
        }
        return 0.0;
    }

    private function _list_sales_totals($outlet_id, $user_role, $user_id, $today_start, $today_end)
    {
        $o_where = '';
        $o_where_o = '';
        if ($user_role >= 3) {
            $o_where .= " AND created_user_id = '$user_id'";
            $o_where_o .= " AND o.created_user_id = '$user_id'";
        }
        if (!empty($outlet_id)) {
            $safe = $this->db->escape_str($outlet_id);
            $o_where .= " AND outlet_id = '$safe'";
            $o_where_o .= " AND o.outlet_id = '$safe'";
        }

        // order_payments scope (join orders when an outlet is selected).
        $p_from = 'order_payments op';
        $p_where = '';
        if (!empty($outlet_id)) {
            $safe = $this->db->escape_str($outlet_id);
            $p_from = 'order_payments op JOIN orders o ON o.id = op.order_id';
            $p_where = " AND o.outlet_id = '$safe'";
        }

        $t = array();
        // Sales and returns are counted separately. Mixing them (a return row also
        // lives in `orders` with a negative total) made the Total drop when goods
        // came back while "paid" did not — which then moved the credit figure.
        $t['discount'] = $this->_sumq("SELECT SUM(discount_total) AS v FROM orders WHERE status = '1' AND ordered_datetime >= '$today_start' AND ordered_datetime <= '$today_end' $o_where");
        $t['total_amount'] = $this->_sumq("SELECT SUM(grandtotal) AS v FROM orders WHERE status = '1' AND ordered_datetime >= '$today_start' AND ordered_datetime <= '$today_end' $o_where");
        // Positive value, like the Sales Report shows it.
        $t['returns'] = abs($this->_sumq("SELECT SUM(grandtotal) AS v FROM orders WHERE ordered_datetime >= '$today_start' AND ordered_datetime <= '$today_end' AND status = '2' $o_where"));

        // Gross margin — the SAME definition as the Profit & Loss report:
        // margin = grandtotal - tax - cost of the items sold (sales only, no returns).
        // Gated per role: without 'sales.gross_margin' the cost lookups are skipped and
        // the margin stays 0 (the Sales page hides the line anyway).
        $t['margin'] = 0;
        $t['margin_percent'] = 0;

        if ($this->Constant_model->can('sales.gross_margin')) {
            $m_sales = $this->_sumq("SELECT SUM(grandtotal) AS v FROM orders WHERE ordered_datetime >= '$today_start' AND ordered_datetime <= '$today_end' AND status = '1' $o_where");
            $m_tax = $this->_sumq("SELECT SUM(tax) AS v FROM orders WHERE ordered_datetime >= '$today_start' AND ordered_datetime <= '$today_end' AND status = '1' $o_where");
            $m_cost = $this->_sumq("SELECT SUM(oi.cost * oi.qty) AS v FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.status = '1' AND oi.status = '1' AND o.ordered_datetime >= '$today_start' AND o.ordered_datetime <= '$today_end' $o_where_o");

            $t['margin'] = round($m_sales - $m_tax - $m_cost, 2);
            $t['margin_percent'] = ($m_sales > 0) ? round(($t['margin'] / $m_sales) * 100, 1) : 0;
        }

        // ------------------------------------------------------------------
        // TWO DIFFERENT QUESTIONS, TWO DIFFERENT SETS OF FIGURES.
        //
        //   "Sales of today"      -> Total, Discount, Debit, Returns, Margin
        //                            (rows of `orders` dated today)
        //
        //   "Money received today" -> Cash, Transfer, POS, Collected
        //                            (rows of `order_payments` RECORDED today)
        //
        // They are not supposed to be equal. A 2,600 balance settled today on an
        // invoice from last month is money in today (Cash) and no sale today
        // (Total). Mixing the two is what made this screen look wrong.
        //
        // Debit is the residual of TODAY'S sales: total - what was paid against
        // those same sales. Method 6 rows are credit, never money received.
        // Deposit used (99) is a balance being consumed, also not new money.
        // ------------------------------------------------------------------
        $paid_on_todays_sales = $this->_sumq(
            "SELECT SUM(op.payment_amount) AS v
               FROM order_payments op
               JOIN orders o ON o.id = op.order_id
              WHERE o.ordered_datetime >= '$today_start' AND o.ordered_datetime <= '$today_end'
                AND o.status = '1'
                AND op.payment_method_id <> '6'
                $o_where_o"
        );

        $t['paid_on_todays_sales'] = $paid_on_todays_sales;
        $t['debit'] = max(0, round($t['total_amount'] - $paid_on_todays_sales, 2));

        // Money received today, by method (any sale, including old balances).
        $today_pay = "op.created_datetime >= '$today_start' AND op.created_datetime <= '$today_end' AND op.status = '1'";
        if ($user_role >= 3) {
            $today_pay .= " AND op.created_user_id = '$user_id'";
        }

        $t['cash'] = $this->_sumq("SELECT SUM(op.payment_amount) AS v FROM $p_from WHERE op.payment_method_id = '1' AND $today_pay $p_where");
        $t['transfer'] = $this->_sumq("SELECT SUM(op.payment_amount) AS v FROM $p_from WHERE op.payment_method_id = '8' AND $today_pay $p_where");
        $t['pos_amount'] = $this->_sumq("SELECT SUM(op.payment_amount) AS v FROM $p_from WHERE op.payment_method_id = '10' AND $today_pay $p_where");
        $t['pos'] = $this->_sumq("SELECT SUM(op.payment_amount) AS v FROM $p_from WHERE op.payment_method_id = '11' AND $today_pay $p_where");

        // Repayments taken through Receive Payment live in customer_ledger, NOT in
        // order_payments. That money is in the drawer (or the bank) exactly like a
        // sale payment, so without this the till looks short by the amount the
        // customer just handed over.
        $ledger_where = "entry_type = 'credit' AND created_datetime >= '$today_start' AND created_datetime <= '$today_end'";
        if ($this->db->field_exists('deleted_at', 'customer_ledger')) {
            $ledger_where .= ' AND deleted_at IS NULL';
        }
        if ($user_role >= 3) {
            $ledger_where .= " AND created_user_id = '$user_id'";
        }

        $ledger_other = 0.0;
        $ledgerRows = $this->db->query("SELECT payment_method_id, COALESCE(SUM(amount), 0) AS total FROM customer_ledger WHERE $ledger_where GROUP BY payment_method_id")->result();
        foreach ($ledgerRows as $lr) {
            $method = (string) $lr->payment_method_id;
            $amount = (float) $lr->total;
            if ($method === '1') {
                $t['cash'] += $amount;
            } elseif ($method === '8') {
                $t['transfer'] += $amount;
            } elseif ($method === '10' || $method === '11') {
                $t['pos_amount'] += $amount;
            } else {
                // A method we do not bucket by name: still money received today, so
                // it must reach "collected" — never silently disappear from the till.
                $ledger_other += $amount;
            }
        }
        $this->db->save_queries = false;

        // Deposit used today: the customer's own balance paying for a sale.
        $t['deposit'] = $this->_sumq("SELECT SUM(op.payment_amount) AS v FROM $p_from WHERE op.payment_method_id = '99' AND $today_pay $p_where");

        // Repayments received today: money paid against a balance that was NOT
        // created today. Two sources, because both exist in the data:
        //   • customer_ledger credits  (the supported Receive Payment path)
        //   • order_payments recorded today against an OLDER sale (the legacy
        //     per-invoice repayment path, still used by old bookmarks)
        // This figure is already inside Cash/Transfer/POS above — it is shown to
        // answer "how much of today's money was old debt?", not to be added again.
        $ledger_repayment = $this->Constant_model->repayments_received($today_start, $today_end, $user_role >= 3 ? $user_id : null);

        $legacy_repayment = $this->_sumq(
            "SELECT SUM(op.payment_amount) AS v
               FROM order_payments op
               JOIN orders o ON o.id = op.order_id
              WHERE $today_pay
                AND op.payment_method_id <> '6'
                AND (o.ordered_datetime < '$today_start' OR o.ordered_datetime > '$today_end')
                $o_where_o"
        );

        $t['repayment'] = round($ledger_repayment + $legacy_repayment, 2);

        // Money in, minus money paid back out. The return screen has no refund-method
        // picker: a return is refunded across the counter, so it leaves the drawer.
        // Without this the till reconciles 150 too high on a day with a refund.
        $t['collected'] = round($t['cash'] + $t['transfer'] + $t['pos_amount'] + $t['pos'] + $ledger_other - $t['returns'], 2);

        return $t;
    }

    // Opened Bill;
    public function opened_bill()
    {
        if (!$this->Constant_model->require_perm('sales.opened_bill')) {
            return;
        }
        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $pagination_limit = $paginationData[0]->pagination;
        $setting_dateformat = $paginationData[0]->datetime_format;

        $data['setting_dateformat'] = $setting_dateformat;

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

        $data['lang_items'] = $this->lang->line('items');
        $data['lang_opened_bill'] = $this->lang->line('opened_bill');
        $data['lang_ref_number'] = $this->lang->line('ref_number');
        $data['lang_confirm_to_delete_bill'] = $this->lang->line('confirm_to_delete_bill');

        $this->load->view('list_bills', $data);
    }

    // ****************************** View Page -- END ****************************** //

    // ****************************** Action To Database -- START ****************************** //

    // Delete Sales;
    public function deleteSale()
    {
        if (!$this->Constant_model->require_perm('sales.edit')) {
            return;
        }
        $this->load->helper('api');

        // Deleting a sale reverses its stock and wipes its payment records — super admin only.
        if ($this->session->userdata('user_role') != '1') {
            if (api_requested()) {
                api_response(false, 'Unauthorized');
                return;
            }
            redirect(base_url().'dashboard');
        }

        $order_id = $this->input->get('id');

        $ordDtaData = $this->Constant_model->getDataOneColumn('orders', 'id', $order_id);
        if (count($ordDtaData) == 0) {
            if (api_requested()) {
                api_response(false, 'Sale not found.');
                return;
            }
            $this->session->set_flashdata('alert_msg', array('failure', 'Delete Sale', 'Sale not found.'));
            redirect(base_url().'sales/list_sales');
        }

        $order_type = $ordDtaData[0]->status;
        $order_outlet_id = $ordDtaData[0]->outlet_id;

        // Delete Order;
        $this->Constant_model->deleteData('orders', $order_id);

        if ($order_type == '1') {
            $ordItemResult = $this->db->query("SELECT * FROM order_items WHERE order_id = '$order_id' ");
            $ordItemData = $ordItemResult->result();
            for ($i = 0; $i < count($ordItemData); ++$i) {
                $oitem_id = $ordItemData[$i]->id;
                $pcode = $ordItemData[$i]->product_code;
                $new_qty = $ordItemData[$i]->qty;

                // Check Id;
                // >= 1, not == 1: `inventory` may already hold several rows for
                // this product/outlet. The old test fell through to the INSERT and
                // added yet another row; the stock goes back to the oldest row.
                $getInvDtaResult = $this->db->query("SELECT * FROM inventory WHERE product_code = '$pcode' AND outlet_id = '$order_outlet_id' ORDER BY id ASC ");
                $getInvDtaRows = $getInvDtaResult->num_rows();
                if ($getInvDtaRows >= 1) {
                    $getInvDtaData = $getInvDtaResult->result();

                    $getInv_id = $getInvDtaData[0]->id;
                    $getInv_qty = $getInvDtaData[0]->qty;

                    unset($getInvDtaData);

                    $upd_inv_qty = 0;
                    $upd_inv_qty = $getInv_qty + $new_qty;

                    $upd_data = array(
                                'qty' => $upd_inv_qty,
                    );
                    $this->Constant_model->updateData('inventory', $upd_data, $getInv_id);

                    unset($upd_inv_qty);
                    unset($upd_inv_qty);
                } else {
                    $ins_data = array(
                            'product_code' => $pcode,
                            'outlet_id' => $order_outlet_id,
                            'qty' => $new_qty,
                    );
                    $last_inv_id = $this->Constant_model->insertDataReturnLastId('inventory', $ins_data);
                }
                unset($getInvDtaResult);
                unset($getInvDtaRows);

                // Delete Order Item;
                $this->Constant_model->deleteData('order_items', $oitem_id);

                unset($oitem_id);
                unset($pcode);
                unset($new_qty);
            }
            unset($ordItemResult);
            unset($ordItemData);
            
            // Order Payment -- START;
            $ordPayResult 	= $this->db->query("SELECT * FROM order_payments WHERE order_id = '$order_id' ");
            $ordPayData 	= $ordPayResult->result();
            for($pd = 0; $pd < count($ordPayData); $pd++) {
	            $ordPay_id 	= $ordPayData[$pd]->id;
	            
	            $this->Constant_model->deleteData("order_payments", $ordPay_id);
	            
	            unset($ordPay_id);
            }
            unset($ordPayData);
            unset($ordPayResult);
            // Order Payment -- END;
        }

        if ($order_type == '2') {
            $retItemResult = $this->db->query("SELECT * FROM return_items WHERE order_id = '$order_id' ");
            $retItemData = $retItemResult->result();
            for ($r = 0; $r < count($retItemData); ++$r) {
                $ret_id = $retItemData[$r]->id;
                $ret_pcode = $retItemData[$r]->product_code;
                $ret_qty = $retItemData[$r]->qty;
                $ret_cond = $retItemData[$r]->item_condition;

                if ($ret_cond == '1') {

                     // Check Id;
                     // >= 1: subtract from the oldest row of a possibly duplicated set.
                    $getInvDtaResult = $this->db->query("SELECT * FROM inventory WHERE product_code = '$ret_pcode' AND outlet_id = '$order_outlet_id' ORDER BY id ASC ");
                    $getInvDtaRows = $getInvDtaResult->num_rows();
                    if ($getInvDtaRows >= 1) {
                        $getInvDtaData = $getInvDtaResult->result();

                        $getInv_id = $getInvDtaData[0]->id;
                        $getInv_qty = $getInvDtaData[0]->qty;

                        unset($getInvDtaData);

                        $upd_inv_qty = 0;
                        $upd_inv_qty = $getInv_qty - $ret_qty;

                        $upd_data = array(
                                    'qty' => $upd_inv_qty,
                        );
                        $this->Constant_model->updateData('inventory', $upd_data, $getInv_id);

                        unset($upd_inv_qty);
                        unset($upd_inv_qty);
                    }
                    unset($getInvDtaResult);
                    unset($getInvDtaRows);
                }

                 // Delete Order Item;
                $this->Constant_model->deleteData('return_items', $ret_id);

                unset($ret_id);
                unset($ret_pcode);
                unset($ret_qty);
                unset($ret_cond);
            }
            unset($retItemResult);
            unset($retItemData);
        }

        // AJAX callers (the reports screens) get the standard JSON shape instead of a redirect.
        if (api_requested()) {
            $msg = ($order_type == '2') ? $this->lang->line('return_deleted') : $this->lang->line('sale_deleted');
            api_response(true, $msg, array('id' => $order_id, 'type' => $order_type));
            return;
        }

        if ($order_type == '1') {
            $this->session->set_flashdata('alert_msg', array('success', 'Delete Sales', 'Successfully Deleted Sales.'));
        } elseif ($order_type == '2') {
            $this->session->set_flashdata('alert_msg', array('success', 'Delete Return', 'Successfully Deleted Return Order.'));
        }
        redirect(base_url().'sales/list_sales');
    }

    // Delete Suspend;
    public function deleteSuspended()
    {
        if (!$this->Constant_model->require_perm('sales.opened_bill')) {
            return;
        }
        $id = $this->input->get('id');

        $ckSusData = $this->Constant_model->getDataOneColumn('suspend', 'id', $id);

        if (count($ckSusData) == 1) {
            if ($this->Constant_model->deleteData('suspend', $id)) {
                $this->Constant_model->deleteByColumn('suspend_items', 'suspend_id', $id);

                $this->session->set_flashdata('alert_msg', array('success', 'Delete Opened bill', 'Successfully Deleted Opened Bill.'));
                redirect(base_url().'sales/opened_bill');
            }
        } else {
            $this->session->set_flashdata('alert_msg', array('failure', 'Delete Opened bill', 'Error on Deleting Opened Bill! Please try again!'));
            redirect(base_url().'sales/opened_bill');
        }
    }

    // ****************************** Action To Database -- END ****************************** //

    // ****************************** Action To Database -- START ****************************** //
    // Export Sales -- START;
    public function exportSales()
    {
        $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $setting_dateformat = $paginationData[0]->datetime_format;

        $user_role = $this->session->userdata('user_role');
        $user_outlet = $this->session->userdata('user_outlet');

        // START Export Excel;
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

        $display_date = date("$setting_dateformat", time());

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

        $objPHPExcel->setActiveSheetIndex(0)->mergeCells('A1:I1');
        $objPHPExcel->getActiveSheet()->setCellValue('A1', "$lang_sales_report : $display_date ");

        $objPHPExcel->getActiveSheet()->getStyle('A1')->applyFromArray($text_align_style);
        $objPHPExcel->getActiveSheet()->getStyle('B1')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('C1')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('D1')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('E1')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('F1')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('G1')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('H1')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('I1')->applyFromArray($style_header);

        $objPHPExcel->getActiveSheet()->getRowDimension('1')->setRowHeight(30);

        $objPHPExcel->getActiveSheet()->setCellValue('A2', "$lang_date");
        $objPHPExcel->getActiveSheet()->setCellValue('B2', "$lang_sale_id");
        $objPHPExcel->getActiveSheet()->setCellValue('C2', "$lang_type");
        $objPHPExcel->getActiveSheet()->setCellValue('D2', "$lang_outlet_name");
        $objPHPExcel->getActiveSheet()->setCellValue('E2', "$lang_cust_name");
        $objPHPExcel->getActiveSheet()->setCellValue('F2', "$lang_total_items");
        $objPHPExcel->getActiveSheet()->setCellValue('G2', "$lang_sub_total");
        $objPHPExcel->getActiveSheet()->setCellValue('H2', "$lang_tax");
        $objPHPExcel->getActiveSheet()->setCellValue('I2', "$lang_grand_total");

        $objPHPExcel->getActiveSheet()->getStyle('A2')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('B2')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('C2')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('D2')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('E2')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('F2')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('G2')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('H2')->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle('I2')->applyFromArray($style_header);

        $objPHPExcel->getActiveSheet()->getColumnDimension('A')->setWidth(25);
        $objPHPExcel->getActiveSheet()->getColumnDimension('B')->setWidth(20);
        $objPHPExcel->getActiveSheet()->getColumnDimension('C')->setWidth(20);
        $objPHPExcel->getActiveSheet()->getColumnDimension('D')->setWidth(20);
        $objPHPExcel->getActiveSheet()->getColumnDimension('E')->setWidth(20);
        $objPHPExcel->getActiveSheet()->getColumnDimension('F')->setWidth(20);
        $objPHPExcel->getActiveSheet()->getColumnDimension('G')->setWidth(20);
        $objPHPExcel->getActiveSheet()->getColumnDimension('H')->setWidth(20);
        $objPHPExcel->getActiveSheet()->getColumnDimension('I')->setWidth(20);

        $objPHPExcel->getActiveSheet()->getRowDimension('1')->setRowHeight(30);

        $jj = 3;
        $today_start = date('Y-m-d 00:00:00', time());
        $today_end = date('Y-m-d 23:59:59', time());

        $total_sub_amt = 0;
        $total_tax_amt = 0;
        $total_grand_amt = 0;

        if ($user_role == '1') {
            $salesResult = $this->db->query("SELECT * FROM orders WHERE ordered_datetime >= '$today_start' AND ordered_datetime <= '$today_end' ORDER BY id DESC ");
        } else {
            $salesResult = $this->db->query("SELECT * FROM orders WHERE ordered_datetime >= '$today_start' AND ordered_datetime <= '$today_end' AND outlet_id = '$user_outlet' ORDER BY id DESC ");
        }

        $salesData = $salesResult->result();

        for ($i = 0; $i < count($salesData); ++$i) {
            $order_id = $salesData[$i]->id;
            $cust_fn = $salesData[$i]->customer_name;
            $ordered_dtm = date("$setting_dateformat H:i A", strtotime($salesData[$i]->ordered_datetime));
            $outlet_id = $salesData[$i]->outlet_id;
            $subTotal = $salesData[$i]->subtotal;
            $discountTotal = $salesData[$i]->discount_total;
            $taxTotal = $salesData[$i]->tax;
            $grandTotal = $salesData[$i]->grandtotal;
            $total_items = $salesData[$i]->total_items;
            $payment_method = $salesData[$i]->payment_method;
            $order_type = $salesData[$i]->status;

            $outlet_name = $salesData[$i]->outlet_name;

            $total_sub_amt += $subTotal;
            $total_tax_amt += $taxTotal;
            $total_grand_amt += $grandTotal;

            $type_name = '';
            if ($order_type == '1') {
                $type_name = 'Sale';
            } elseif ($order_type == '2') {
                $type_name = 'Return';
            }

            $objPHPExcel->getActiveSheet()->setCellValue("A$jj", "$ordered_dtm");
            $objPHPExcel->getActiveSheet()->setCellValue("B$jj", "$order_id");
            $objPHPExcel->getActiveSheet()->setCellValue("C$jj", "$type_name");
            $objPHPExcel->getActiveSheet()->setCellValue("D$jj", "$outlet_name");
            $objPHPExcel->getActiveSheet()->setCellValue("E$jj", "$cust_fn");
            $objPHPExcel->getActiveSheet()->setCellValue("F$jj", "$total_items");
            $objPHPExcel->getActiveSheet()->setCellValue("G$jj", "$subTotal");
            $objPHPExcel->getActiveSheet()->setCellValue("H$jj", "$taxTotal");
            $objPHPExcel->getActiveSheet()->setCellValue("I$jj", "$grandTotal");

            $objPHPExcel->getActiveSheet()->getStyle("A$jj")->applyFromArray($account_value_style_header);
            $objPHPExcel->getActiveSheet()->getStyle("B$jj")->applyFromArray($account_value_style_header);
            $objPHPExcel->getActiveSheet()->getStyle("C$jj")->applyFromArray($account_value_style_header);
            $objPHPExcel->getActiveSheet()->getStyle("D$jj")->applyFromArray($account_value_style_header);
            $objPHPExcel->getActiveSheet()->getStyle("E$jj")->applyFromArray($account_value_style_header);
            $objPHPExcel->getActiveSheet()->getStyle("F$jj")->applyFromArray($account_value_style_header);
            $objPHPExcel->getActiveSheet()->getStyle("G$jj")->applyFromArray($account_value_style_header);
            $objPHPExcel->getActiveSheet()->getStyle("H$jj")->applyFromArray($account_value_style_header);
            $objPHPExcel->getActiveSheet()->getStyle("I$jj")->applyFromArray($account_value_style_header);

            ++$jj;
        }    // End of Loop;

        $objPHPExcel->setActiveSheetIndex(0)->mergeCells("A$jj:F$jj");
        $objPHPExcel->getActiveSheet()->setCellValue("A$jj", "$lang_total");
        $objPHPExcel->getActiveSheet()->setCellValue("G$jj", "$total_sub_amt");
        $objPHPExcel->getActiveSheet()->setCellValue("H$jj", "$total_tax_amt");
        $objPHPExcel->getActiveSheet()->setCellValue("I$jj", "$total_grand_amt");

        $objPHPExcel->getActiveSheet()->getStyle("A$jj")->applyFromArray($text_align_style);
        $objPHPExcel->getActiveSheet()->getStyle("B$jj")->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle("C$jj")->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle("D$jj")->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle("E$jj")->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle("F$jj")->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle("G$jj")->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle("H$jj")->applyFromArray($style_header);
        $objPHPExcel->getActiveSheet()->getStyle("I$jj")->applyFromArray($style_header);

        $objPHPExcel->getActiveSheet()->getRowDimension("$jj")->setRowHeight(30);

        // Redirect output to a client’s web browser (Excel5)
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Today_Sales.xls"');
        header('Cache-Control: max-age=0');
        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
        $objWriter->save('php://output');
    }
    // Export Sales -- END;
    // ****************************** Action To Database -- END ****************************** //
}
