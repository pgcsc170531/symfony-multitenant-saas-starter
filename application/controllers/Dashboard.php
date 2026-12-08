<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Dashboard extends CI_Controller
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
        $this->load->model('Dashboard_model');
        $this->load->model('Constant_model');
        $this->load->model('Offline_model');
        $this->load->library('form_validation');
        $this->load->helper('form');
        $this->load->helper('url');

        //$this->lang->load("message", "english");

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();

        $setting_timezone = $settingData->timezone;

        date_default_timezone_set("$setting_timezone");
    }

    public function index()
    {
        $dashSiteSettingData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
        $dash_currency = $this->Constant_model->currency_symbol($dashSiteSettingData[0]->currency);
        $data['currency'] = $dash_currency;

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
        $data['lang_create_return_order'] = $this->lang->line('create_return_order');

        // What the tills are still holding. The daily report has carried this flag
        // for a while; the DASHBOARD did not — so a manager looking at "Today's Sales"
        // had no way to know that four devices were still holding sales that are not
        // in that figure. The same partial is used in both places, so the wording
        // cannot drift.
        $user_role = (string) $this->session->userdata('user_role');
        $data['offline_status'] = (($user_role === '1' || $user_role === '2') && $this->Offline_model->is_enabled())
            ? $this->Offline_model->report_status(date('Y-m-d'), 0)
            : null;

        $data['setup_completed'] = isset($dashSiteSettingData[0]->setup_completed) ? $dashSiteSettingData[0]->setup_completed : '0';

        // 1 = money cards start masked, 0 = they open with figures showing
        // (Settings -> Business Profile, db_upgrade_045).
        $data['values_hidden'] = isset($dashSiteSettingData[0]->dashboard_values_hidden)
            ? (string) $dashSiteSettingData[0]->dashboard_values_hidden
            : '1';

        $this->load->view('dashboard', $data);
    }

    /**
     * AJAX endpoint: business notifications for admins (role 1 or 2).
     * Returns the §3.3 JSON shape consumed by the dashboard modal.
     */
    public function notifications()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url() . 'dashboard');
        }

        $user_role = $this->session->userdata('user_role');
        if ($user_role != '1' && $user_role != '2') {
            api_response(false, 'Unauthorized');
            return;
        }

        $siteSetting = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $currency = $this->Constant_model->currency_symbol(isset($siteSetting->currency) ? $siteSetting->currency : '');

        $today = date('Y-m-d');

        // 1) Today's sales total.
        $this->db->select('COALESCE(SUM(grandtotal), 0) AS total', false);
        $this->db->where('DATE(ordered_datetime)', $today);
        $todaySales = $this->db->get('orders')->row();
        $todaySalesTotal = isset($todaySales->total) ? $todaySales->total : 0;

        // 2) Low stock products (level is configurable in the business profile).
        $lowStockLevel = $this->Constant_model->get_low_stock_threshold();
        $this->db->select('id, name, code, item_qty');
        $this->db->where('CAST(item_qty AS UNSIGNED) <=', $lowStockLevel);
        $this->db->order_by('item_qty', 'ASC');
        $this->db->limit(10);
        $lowStock = $this->db->get('products')->result_array();

        // 3) Pending purchase orders (1 = created, 2 = checked/sent).
        $this->db->select('id, po_number, supplier_name, grandTotal');
        $this->db->where_in('status', array('1', '2'));
        $this->db->order_by('id', 'DESC');
        $this->db->limit(10);
        $pendingPO = $this->db->get('purchase_order')->result_array();

        // 4) Outstanding customer balances — the SAME ledger rule as everywhere else
        //    (Constant_model::customer_balances), so opening balances carried over
        //    from the previous software and deposits received are both reflected.
        $names = array();
        foreach ($this->db->select('id, fullname')->get('customers')->result() as $c) {
            $names[$c->id] = $c->fullname;
        }

        $outstanding = array();
        foreach ($this->Constant_model->customer_balances() as $cid => $parts) {
            if ($parts['balance'] <= 0) {
                continue;
            }
            $outstanding[] = array(
                'customer_id'   => $cid,
                'customer_name' => isset($names[$cid]) ? $names[$cid] : '',
                'balance'       => $parts['balance'],
            );
        }
        usort($outstanding, function ($a, $b) {
            if ($a['balance'] == $b['balance']) {
                return 0;
            }
            return ($a['balance'] < $b['balance']) ? 1 : -1;
        });
        $outstanding = array_slice($outstanding, 0, 10);

        // 5) Recent activity.
        $this->db->select('id, customer_name, grandtotal, ordered_datetime');
        $this->db->order_by('id', 'DESC');
        $this->db->limit(10);
        $recent = $this->db->get('orders')->result_array();

        api_response(true, 'ok', array(
            'currency'        => $currency,
            'today_sales'     => $todaySalesTotal,
            'low_stock'       => $lowStock,
            'pending_po'      => $pendingPO,
            'outstanding'     => $outstanding,
            'recent_activity' => $recent,
        ));
    }

    // AJAX: metrics + widgets for the new dashboard layout.
    public function dashboard_data()
    {
        $this->load->helper('api');

        if (!api_requested()) {
            redirect(base_url() . 'dashboard');
        }

        $siteSetting = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $currency = $this->Constant_model->currency_symbol(isset($siteSetting->currency) ? $siteSetting->currency : '');
        $today = date('Y-m-d');
        $start = $today . ' 00:00:00';
        $end = $today . ' 23:59:59';

        // Today's sales follow the cashier-accountability rule of the daily report:
        // an admin (role 1-2) sees the whole business, staff (role 3+) sees only the
        // orders they themselves wrote. Purchases/expenses/cash flow stay business-wide.
        $user_role = $this->session->userdata('user_role');
        $user_id   = (int) $this->session->userdata('user_id');
        $scoped    = ($user_role >= 3);

        $sales_scope   = $scoped ? " AND created_user_id = '$user_id'" : '';
        $sales_scope_o = $scoped ? " AND o.created_user_id = '$user_id'" : '';

        $today_sales = $this->db->query("SELECT COALESCE(SUM(grandtotal), 0) AS t FROM orders WHERE status = 1 AND ordered_datetime >= '$start' AND ordered_datetime <= '$end'" . $sales_scope)->row()->t;

        // Returns are the SAME rows the Sales page and the daily report count: status 2
        // orders holding a NEGATIVE grandtotal. The day's takings are what was sold
        // minus what was refunded, so both figures are shown — the net one is the
        // headline and the refund is named next to it, never hidden.
        $today_returns = $this->db->query("SELECT COALESCE(SUM(-1 * grandtotal), 0) AS t FROM orders WHERE status = 2 AND ordered_datetime >= '$start' AND ordered_datetime <= '$end'" . $sales_scope)->row()->t;
        $today_net_sales = round((float) $today_sales - (float) $today_returns, 2);

        $today_returns_count = (int) $this->db->query("SELECT COUNT(*) AS n FROM orders WHERE status = 2 AND ordered_datetime >= '$start' AND ordered_datetime <= '$end'" . $sales_scope)->row()->n;

        // Gross margin of those same sales — the SAME definition as the Profit & Loss
        // report: margin = grandtotal - tax - cost of the items sold.
        //
        // Margin is what the shop actually earns, so it is gated by its own permission
        // ('dashboard.gross_margin', granted per role on Setting > Roles & Permissions).
        // A role without it does not get the figure computed neither — nothing leaks in
        // the JSON, and the dashboard view does not even render the line.
        $margin_visible = $this->Constant_model->can('dashboard.gross_margin');

        $today_margin     = 0;
        $today_margin_pct = 0;

        if ($margin_visible) {
            $sales_tax  = $this->db->query("SELECT COALESCE(SUM(tax), 0) AS t FROM orders WHERE status = 1 AND ordered_datetime >= '$start' AND ordered_datetime <= '$end'" . $sales_scope)->row()->t;
            $sales_cost = $this->db->query("SELECT COALESCE(SUM(oi.cost * oi.qty), 0) AS t FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.status = 1 AND oi.status = '1' AND o.ordered_datetime >= '$start' AND o.ordered_datetime <= '$end'" . $sales_scope_o)->row()->t;

            $today_margin     = round((float) $today_sales - (float) $sales_tax - (float) $sales_cost, 2);
            $today_margin_pct = ((float) $today_sales > 0) ? round(($today_margin / (float) $today_sales) * 100, 1) : 0;
        }

        $today_purchases = $this->db->query("SELECT COALESCE(SUM(poi.received_qty * poi.cost), 0) AS t FROM purchase_order_items poi JOIN purchase_order po ON po.id = poi.po_id WHERE po.received_datetime >= '$start' AND po.received_datetime <= '$end'")->row()->t;
        $today_expenses = $this->db->query("SELECT COALESCE(SUM(amount), 0) AS t FROM expenses WHERE status = 1 AND created_datetime >= '$start' AND created_datetime <= '$end'")->row()->t;
        $cash_flow = $this->db->query("SELECT COALESCE(SUM(amount), 0) AS t FROM customer_ledger WHERE entry_type = 'credit' AND deleted_at IS NULL AND created_datetime >= '$start' AND created_datetime <= '$end'")->row()->t;

        $stockRows = $this->db->query("
            SELECT p.code, p.name, COALESCE(SUM(i.qty), 0) AS qty, p.exp_date
            FROM products p
            LEFT JOIN inventory i ON i.product_code = p.code
            GROUP BY p.code, p.name, p.exp_date
        ")->result();

        $out_of_stock = array();
        $low_stock = array();
        $expiring = array();
        $lowStockLevel = $this->Constant_model->get_low_stock_threshold();
        $in30 = date('Y-m-d', strtotime('+30 days'));
        foreach ($stockRows as $s) {
            $qty = (float) $s->qty;
            if ($qty <= 0) {
                $out_of_stock[] = array('code' => $s->code, 'name' => $s->name, 'qty' => $qty);
            } elseif ($qty <= $lowStockLevel) {
                $low_stock[] = array('code' => $s->code, 'name' => $s->name, 'qty' => $qty);
            }
            if (!empty($s->exp_date) && $s->exp_date >= $today && $s->exp_date <= $in30) {
                $expiring[] = array('code' => $s->code, 'name' => $s->name, 'exp_date' => $s->exp_date);
            }
        }

        $top_items = $this->db->query("
            SELECT oi.product_code, COALESCE(oi.product_name, '') AS name, SUM(oi.qty) AS qty
            FROM order_items oi
            JOIN orders o ON o.id = oi.order_id
            WHERE o.ordered_datetime >= '" . date('Y-m-d', strtotime('-30 days')) . " 00:00:00'
            GROUP BY oi.product_code, oi.product_name
            ORDER BY qty DESC
            LIMIT 5
        ")->result_array();

        // Logged-in users today (login_logs, no history — today only).
        $logged_in = array();
        if ($this->db->table_exists('login_logs')) {
            $logged_in = $this->db->query("
                SELECT user_id, fullname, MIN(login_datetime) AS first_login, MAX(login_datetime) AS last_login
                FROM login_logs
                WHERE DATE(login_datetime) = CURDATE()
                GROUP BY user_id, fullname
                ORDER BY first_login ASC
            ")->result_array();
        }

        // What the shop still owes its suppliers (db_upgrade_035). Only the people who
        // can act on it see the band, but the figures are always sent.
        $overview = $this->Constant_model->supplier_overview();
        $last_payment = $overview['last_payment'];
        $supplier = array(
            'visible'  => $this->Constant_model->can('settings.suppliers') ? 1 : 0,
            'total'    => number_format((float) $overview['total'], 2, '.', ''),
            'count'    => (int) $overview['suppliers'],
            'advances' => number_format((float) $overview['advances'], 2, '.', ''),
            'advanced_count' => (int) $overview['advanced_suppliers'],
            'last_amount' => $last_payment ? number_format((float) $last_payment->amount, 2, '.', '') : '',
            'last_supplier' => $last_payment ? (string) $last_payment->supplier_name : '',
            'last_date' => $last_payment ? date($siteSetting->datetime_format, strtotime($this->Constant_model->ledger_row_date($last_payment))) : '',
        );

        // Offline exposure, for the same reason: a figure on this screen must never
        // look complete while devices are still holding sales.
        $offline_status = (($user_role === '1' || $user_role === '2') && $this->Offline_model->is_enabled())
            ? $this->Offline_model->report_status($today, 0)
            : array('available' => false, 'verified' => true, 'pending_total' => 0);

        api_response(true, 'ok', array(
            'offline'           => array(
                'verified'      => !empty($offline_status['verified']),
                'pending_total' => (int) ($offline_status['pending_total'] ?? 0),
                'devices'       => count($offline_status['pending'] ?? array()),
                'late_count'    => (int) ($offline_status['late_count'] ?? 0),
            ),
            'currency'          => $currency,
            'today_sales'       => number_format($today_sales, 2),
            'today_returns'     => number_format($today_returns, 2),
            'today_returns_count' => $today_returns_count,
            'today_net_sales'   => number_format($today_net_sales, 2),
            'today_margin'      => number_format($today_margin, 2),
            'today_margin_pct'  => $today_margin_pct,
            'margin_visible'    => $margin_visible ? 1 : 0,
            'sales_scoped'      => $scoped ? 1 : 0,
            'today_purchases'   => number_format($today_purchases, 2),
            'today_expenses'    => number_format($today_expenses, 2),
            'cash_flow'         => number_format($cash_flow, 2),
            'out_of_stock'      => array_slice($out_of_stock, 0, 5),
            'low_stock'         => array_slice($low_stock, 0, 5),
            'expiring'          => array_slice($expiring, 0, 5),
            'top_items'         => $top_items,
            'logged_in'         => $logged_in,
            'out_of_stock_count'=> count($out_of_stock),
            'low_stock_count'   => count($low_stock),
            'expiring_count'    => count($expiring),
            'low_stock_level'   => $lowStockLevel,
            'supplier'          => $supplier,
        ));
    }

    // Landing pages (View All links).
    // Rows carry the product code so the view can open the edit modal in place.
    private function _list_data($title, $headers, $rows)
    {
        $data['title'] = $title;
        $data['headers'] = $headers;
        $data['rows'] = array();
        $data['row_codes'] = array();
        foreach ($rows as $r) {
            $data['rows'][] = $r['cells'];
            $data['row_codes'][] = isset($r['code']) ? $r['code'] : '';
        }
        $data['can_edit'] = ($this->session->userdata('user_role') < 3);
        $data['lang_edit'] = $this->lang->line('edit');
        $data['lang_click_to_edit'] = $this->lang->line('click_row_to_edit');

        $this->load->view('dashboard_list', $data);
    }

    public function out_of_stock()
    {
        $rows = $this->db->query("
            SELECT p.code, p.name, COALESCE(SUM(i.qty), 0) AS qty
            FROM products p LEFT JOIN inventory i ON i.product_code = p.code
            GROUP BY p.code, p.name
            HAVING qty <= 0
            ORDER BY qty ASC
        ")->result_array();

        $list = array();
        foreach ($rows as $r) {
            $list[] = array('code' => $r['code'], 'cells' => array($r['name'], number_format($r['qty'], 2)));
        }

        $this->_list_data(
            $this->lang->line('out_of_stock'),
            array($this->lang->line('product_name'), $this->lang->line('qty')),
            $list
        );
    }

    public function low_stock()
    {
        $lowStockLevel = $this->Constant_model->get_low_stock_threshold();

        $rows = $this->db->query("
            SELECT p.code, p.name, COALESCE(SUM(i.qty), 0) AS qty
            FROM products p LEFT JOIN inventory i ON i.product_code = p.code
            GROUP BY p.code, p.name
            HAVING qty > 0 AND qty <= " . (int) $lowStockLevel . "
            ORDER BY qty ASC
        ")->result_array();

        $list = array();
        foreach ($rows as $r) {
            $list[] = array('code' => $r['code'], 'cells' => array($r['name'], number_format($r['qty'], 2)));
        }

        $this->_list_data(
            $this->lang->line('low_stock_warning'),
            array($this->lang->line('product_name'), $this->lang->line('qty')),
            $list
        );
    }

    public function expiring_soon()
    {
        $today = date('Y-m-d');
        $in30 = date('Y-m-d', strtotime('+30 days'));
        $rows = $this->db->query("
            SELECT code, name, exp_date
            FROM products
            WHERE exp_date IS NOT NULL AND exp_date >= '$today' AND exp_date <= '$in30'
            ORDER BY exp_date ASC
        ")->result_array();

        $list = array();
        foreach ($rows as $r) {
            $list[] = array('code' => $r['code'], 'cells' => array($r['name'], $r['exp_date']));
        }

        $this->_list_data(
            $this->lang->line('expiring_soon'),
            array($this->lang->line('product_name'), $this->lang->line('exp_date')),
            $list
        );
    }

    public function top_performing()
    {
        $rows = $this->db->query("
            SELECT oi.product_code, COALESCE(oi.product_name, '') AS name, SUM(oi.qty) AS qty
            FROM order_items oi
            JOIN orders o ON o.id = oi.order_id
            WHERE o.ordered_datetime >= '" . date('Y-m-d', strtotime('-30 days')) . " 00:00:00'
            GROUP BY oi.product_code, oi.product_name
            ORDER BY qty DESC
            LIMIT 50
        ")->result_array();

        $list = array();
        foreach ($rows as $r) {
            $list[] = array('code' => $r['product_code'], 'cells' => array($r['name'], number_format($r['qty'], 2)));
        }

        $this->_list_data(
            $this->lang->line('top_performing_items'),
            array($this->lang->line('product_name'), $this->lang->line('qty')),
            $list
        );
    }
}
