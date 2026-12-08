<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * KYA-HI POS — RESTAURANT ▸ RUNNING COST
 * =========================================================================
 * "Cost the day, not the plate."
 *
 * A kitchen cannot tell you what one plate of rice cost — but it can tell you
 * what it spent today to cook at all. So this module asks for ONE thing per day:
 * the money that went out to put that day's food on the table, broken into the
 * handful of things it was spent on (chicken, rice, gas, pepper …).
 *
 * The CATEGORY IS THE ITEM — "Chicken 20,000" means the day's chicken spend was
 * 20,000. There is no deeper level and no per-plate recipe.
 *
 * Every figure shown here comes from Constant_model, which is the only place in
 * the app that defines sales, running cost and margin. This controller only
 * reads the request, guards it, and hands the numbers over.
 *
 * Nothing in this controller touches POS, sales, receipts, stock, customers or
 * deposits. With restaurant mode off, none of it is reachable and the rest of
 * the application behaves exactly as before.
 * =========================================================================
 */
class Restaurant extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('session');
        $this->load->model('Constant_model');
        $this->load->library('form_validation');
        $this->load->helper('form');
        $this->load->helper('url');
        $this->load->helper('api');

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();

        date_default_timezone_set($settingData->timezone);
    }

    // ---------------------------------------------------------------------
    // Guards
    // ---------------------------------------------------------------------

    // Restaurant mode must be on AND the user must hold the permission.
    // $manage = may change which categories are "running" vs "overhead".
    private function _allowed($manage = false)
    {
        if (empty($this->session->userdata('user_id'))) {
            return false;
        }
        if (!$this->Constant_model->get_restaurant_mode()) {
            return false;
        }
        if (!$this->Constant_model->can('running_cost')) {
            return false;
        }
        if ($manage && !$this->Constant_model->can('running_cost_manage')) {
            return false;
        }

        return true;
    }

    /**
     * Which outlet this screen is about. The user's own outlet, unless an admin
     * asked for a specific one — a branch cashier must never book a cost against
     * somebody else's kitchen.
     */
    private function _outlet($requested = 0)
    {
        $requested = (int) $requested;
        $role      = (string) $this->session->userdata('user_role');
        $own       = (int) $this->session->userdata('user_outlet');

        if ($requested > 0 && ($role === '1' || $role === '2')) {
            return $requested;
        }
        if ($own > 0) {
            return $own;
        }

        $first = $this->db->query(
            "SELECT id FROM outlets WHERE status = '1' ORDER BY name ASC LIMIT 1"
        )->row();

        return $first ? (int) $first->id : 0;
    }

    // Anything that is not a real date falls back to today. Booking money to the
    // wrong day because of a typo would quietly corrupt the margin.
    private function _date($value)
    {
        $value = trim((string) $value);

        if ($value === '') {
            return date('Y-m-d');
        }

        $ts = strtotime($value);

        return ($ts === false) ? date('Y-m-d') : date('Y-m-d', $ts);
    }

    public function index()
    {
        redirect(base_url() . 'restaurant/running_cost');
    }

    // ---------------------------------------------------------------------
    // Screens
    // ---------------------------------------------------------------------

    /**
     * The sheet. One row per thing the money went on, amount is the only field
     * that matters. Phone-first: it is filled in at the kitchen door, not at a desk.
     */
    public function running_cost()
    {
        if (!$this->_allowed()) {
            $this->session->set_flashdata('alert_msg', array('failure', $this->lang->line('restaurant'), $this->lang->line('restaurant_disabled')));
            redirect(base_url() . 'dashboard');
        }

        $outlet = $this->_outlet($this->input->get('outlet'));
        $date   = $this->_date($this->input->get('date'));

        $data = $this->_page_data($outlet, $date);

        $data['outlets']    = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');
        $data['can_manage'] = $this->Constant_model->can('running_cost_manage');

        $this->load->view('restaurant_running_cost', $data);
    }

    // The report: how the days and the categories actually added up.
    public function report()
    {
        if (!$this->_allowed()) {
            $this->session->set_flashdata('alert_msg', array('failure', $this->lang->line('restaurant'), $this->lang->line('restaurant_disabled')));
            redirect(base_url() . 'dashboard');
        }

        $outlet = $this->_outlet($this->input->get('outlet'));

        $from = $this->_date($this->input->get('from'));
        $to   = $this->_date($this->input->get('to'));

        if (strtotime($from) > strtotime($to)) {
            $swap = $from;
            $from = $to;
            $to   = $swap;
        }

        $data = $this->_report_data($outlet, $from, $to);

        $data['outlets'] = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');

        $this->load->view('restaurant_running_report', $data);
    }

    // ---------------------------------------------------------------------
    // JSON endpoints (standard {success, message, data, redirect} shape)
    // ---------------------------------------------------------------------

    /**
     * One day's sheet, so changing the date does not reload the page. The cashier
     * can flick back to yesterday without losing her place.
     */
    public function sheet_json()
    {
        if (!api_requested()) {
            redirect(base_url());
        }
        if (!$this->_allowed()) {
            api_response(false, $this->lang->line('restaurant_disabled'));
            return;
        }

        $outlet = $this->_outlet(api_input('outlet_id'));
        $date   = $this->_date(api_input('date'));

        if ($outlet <= 0) {
            api_response(false, $this->lang->line('restaurant_no_outlet'));
            return;
        }

        $sheet = $this->Constant_model->running_cost_sheet($outlet, $date);
        $day   = $this->Constant_model->day_margin($outlet, $date);

        $lines = array();
        if ($sheet) {
            foreach ($sheet['items'] as $it) {
                $lines[] = array(
                    'category_id' => $it['category_id'],
                    'amount'      => $it['amount'],
                    'note'        => $it['note'],
                );
            }
        }

        api_response(true, '', array(
            'outlet_id'       => $outlet,
            'date'            => $date,
            'entered'         => ($sheet !== null),
            'note'            => $sheet ? $sheet['note'] : '',
            'lines'           => $lines,
            'total'           => $sheet ? $sheet['total'] : 0,
            'day_sales'       => $day['net_sales'],
            'month_total'     => $this->Constant_model->running_cost_total($outlet, date('Y-m-01', strtotime($date)), date('Y-m-t', strtotime($date))),
            'month_entered'   => $this->_days_entered($outlet, date('Y-m-01', strtotime($date)), $date),
            'categories'      => $this->Constant_model->running_cost_categories('running', $outlet),
        ));
    }

    /**
     * Save one day. The whole sheet is sent every time and REPLACED — there is
     * only ever one figure per outlet+day. Sending nothing clears the day, which
     * is how a mistake is undone.
     */
    public function save()
    {
        if (!api_requested()) {
            redirect(base_url());
        }
        if (!$this->_allowed()) {
            api_response(false, $this->lang->line('restaurant_disabled'));
            return;
        }

        $outlet = $this->_outlet(api_input('outlet_id'));
        $date   = $this->_date(api_input('date'));
        $note   = trim((string) api_input('note'));

        if ($outlet <= 0) {
            api_response(false, $this->lang->line('restaurant_no_outlet'));
            return;
        }

        // The lines arrive as a JSON array; keep only what we understand.
        $raw   = api_input('lines', false);
        $lines = array();

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : array();
        }

        foreach ((array) $raw as $l) {
            if (!is_array($l)) {
                continue;
            }

            $cat = (isset($l['category_id']) && $l['category_id'] !== '' && $l['category_id'] !== null)
                ? (int) $l['category_id']
                : null;

            $lines[] = array(
                'category_id' => ($cat > 0) ? $cat : null,
                'amount'      => isset($l['amount']) ? (float) $l['amount'] : 0,
                'note'        => isset($l['note']) ? substr(strip_tags((string) $l['note']), 0, 255) : '',
            );
        }

        $id = $this->Constant_model->running_cost_save($outlet, $date, $lines, substr($note, 0, 255));

        $sheet = $this->Constant_model->running_cost_sheet($outlet, $date);

        api_response(true, ($id === null) ? $this->lang->line('running_cost_cleared') : $this->lang->line('running_cost_saved'), array(
            'sheet_id'      => $id,
            'entered'       => ($sheet !== null),
            'total'         => $sheet ? $sheet['total'] : 0,
            'month_total'   => $this->Constant_model->running_cost_total($outlet, date('Y-m-01', strtotime($date)), date('Y-m-t', strtotime($date))),
            'month_entered' => $this->_days_entered($outlet, date('Y-m-01', strtotime($date)), $date),
        ));
    }

    // ---------------------------------------------------------------------
    // Data assembly (figures only — all maths lives in Constant_model)
    // ---------------------------------------------------------------------

    private function _page_data($outlet, $date)
    {
        $setting = $this->db->get_where('site_setting', array('id' => '1'))->row();

        $sheet = $this->Constant_model->running_cost_sheet($outlet, $date);

        $month_from = date('Y-m-01', strtotime($date));
        $month_to   = date('Y-m-t', strtotime($date));

        $day = $this->Constant_model->day_margin($outlet, $date);

        $data = array();

        $data['lang_restaurant']            = $this->lang->line('restaurant');
        $data['lang_running_cost']          = $this->lang->line('running_cost');
        $data['lang_running_cost_hint']     = $this->lang->line('running_cost_hint');
        $data['lang_running_cost_item']     = $this->lang->line('running_cost_item');
        $data['lang_running_cost_unitemised'] = $this->lang->line('running_cost_unitemised');
        $data['lang_running_cost_today']    = $this->lang->line('running_cost_today');
        $data['lang_running_cost_month']    = $this->lang->line('running_cost_month');
        $data['lang_running_cost_report']   = $this->lang->line('running_cost_report');
        $data['lang_amount']                = $this->lang->line('amount');
        $data['lang_date']                  = $this->lang->line('date');
        $data['lang_save']                  = $this->lang->line('save');
        $data['lang_clear']                 = $this->lang->line('clear');
        $data['lang_total']                 = $this->lang->line('total');
        $data['lang_sales']                 = $this->lang->line('sales');
        $data['lang_margin']                = $this->lang->line('margin');
        $data['lang_margin_percent']        = $this->lang->line('margin_percent');
        $data['lang_not_entered']           = $this->lang->line('running_cost_not_entered');
        $data['lang_entered']               = $this->lang->line('running_cost_entered');
        $data['lang_outlet']                = $this->lang->line('outlet');
        $data['lang_category']              = $this->lang->line('category');
        $data['lang_days_entered']          = $this->lang->line('running_cost_days_entered');
        $data['lang_view_report']           = $this->lang->line('view_report');
        $data['lang_confirm_clear']         = $this->lang->line('running_cost_confirm_clear');
        $data['lang_cancel']                = $this->lang->line('cancel');
        $data['lang_delete']                = $this->lang->line('delete');
        $data['lang_no_categories']         = $this->lang->line('running_cost_no_categories');
        $data['lang_expense_warning']       = $this->lang->line('running_cost_expense_warning');
        $data['lang_expenses']              = $this->lang->line('expenses');
        $data['lang_today_sales']           = $this->lang->line('today_sales');
        $data['lang_no_match_found']        = $this->lang->line('no_match_found');
        $data['lang_running_cost_find']     = $this->lang->line('running_cost_find');
        $data['lang_running_cost_search_placeholder'] = $this->lang->line('running_cost_search_placeholder');
        $data['lang_running_cost_empty_hint'] = $this->lang->line('running_cost_empty_hint');

        $data['outlet_id']    = $outlet;
        $data['view_date']    = $date;
        $data['today']        = date('Y-m-d');
        $data['currency']     = $this->Constant_model->currency_symbol(isset($setting->currency) ? $setting->currency : '');
        $data['entered']      = ($sheet !== null);
        $data['sheet_note']   = $sheet ? $sheet['note'] : '';
        $data['day_total']    = $sheet ? $sheet['total'] : 0;
        $data['month_total']  = $this->Constant_model->running_cost_total($outlet, $month_from, $month_to);
        $data['month_entered'] = $this->_days_entered($outlet, $month_from, $date);
        $data['month_from']   = $month_from;
        $data['day']          = $day;

        $lines = array();
        if ($sheet) {
            foreach ($sheet['items'] as $it) {
                $lines[] = array(
                    'category_id' => $it['category_id'],
                    'amount'      => $it['amount'],
                    'note'        => $it['note'],
                );
            }
        }
        $data['lines']       = $lines;
        $data['categories']  = $this->Constant_model->running_cost_categories('running', $outlet);

        // Guardrail: money already sitting in Expenses under a running category would
        // be counted twice. Say so instead of quietly double-counting it.
        $dupes = $this->Constant_model->running_categories_in_expenses($outlet, $month_from, $date);
        $data['dupe_count'] = $dupes['count'];
        $data['dupe_total'] = $dupes['total'];

        $data['boot'] = array(
            'outlet_id' => $outlet,
            'date'      => $date,
            'today'     => date('Y-m-d'),
            'entered'   => ($sheet !== null),
            'note'      => $data['sheet_note'],
            'lines'     => $lines,
            'total'     => $data['day_total'],
            'month_total' => $data['month_total'],
            'month_entered' => $data['month_entered'],
            'categories' => $data['categories'],
            'urls'      => array(
                'sheet' => base_url() . 'restaurant/sheet_json',
                'save'  => base_url() . 'restaurant/save',
            ),
            't' => array(
                'saved'        => $this->lang->line('running_cost_saved'),
                'cleared'      => $this->lang->line('running_cost_cleared'),
                'failed'       => $this->lang->line('running_cost_failed'),
                'confirm'      => $this->lang->line('running_cost_confirm_clear'),
                'generic_error' => $this->lang->line('running_cost_failed'),
                'unitemised'   => $this->lang->line('running_cost_unitemised'),
            ),
        );

        return $data;
    }

    private function _report_data($outlet, $from, $to)
    {
        $setting = $this->db->get_where('site_setting', array('id' => '1'))->row();

        $sales   = $this->Constant_model->sales_summary($outlet, $from, $to);
        $cost    = $this->Constant_model->running_cost_total($outlet, $from, $to);
        $overhead = $this->Constant_model->overhead_total($outlet, $from, $to);

        $margin     = round($sales['net_sales'] - $cost, 2);
        $margin_pct = ($sales['net_sales'] > 0) ? round(($margin / $sales['net_sales']) * 100, 1) : 0.0;
        $net        = round($margin - $overhead, 2);

        $by_cat = $this->Constant_model->running_cost_by_category($outlet, $from, $to);

        $dupes = $this->Constant_model->running_categories_in_expenses($outlet, $from, $to);

        $data = array();

        $data['lang_restaurant']          = $this->lang->line('restaurant');
        $data['lang_running_cost']        = $this->lang->line('running_cost');
        $data['lang_running_cost_report'] = $this->lang->line('running_cost_report');
        $data['lang_sales']               = $this->lang->line('sales');
        $data['lang_returns']             = $this->lang->line('return_order');
        $data['lang_net_sales']           = $this->lang->line('net_sales');
        $data['lang_margin']              = $this->lang->line('margin');
        $data['lang_margin_percent']      = $this->lang->line('margin_percent');
        $data['lang_overheads']           = $this->lang->line('overheads');
        $data['lang_net']                 = $this->lang->line('net_profit');
        $data['lang_from']                = $this->lang->line('from');
        $data['lang_to']                  = $this->lang->line('to');
        $data['lang_category']            = $this->lang->line('category');
        $data['lang_amount']              = $this->lang->line('amount');
        $data['lang_share']               = $this->lang->line('share');
        $data['lang_outlet']              = $this->lang->line('outlet');
        $data['lang_apply']               = $this->lang->line('apply');
        $data['lang_date']                = $this->lang->line('date');
        $data['lang_total']               = $this->lang->line('total');
        $data['lang_unitemised']          = $this->lang->line('running_cost_unitemised');
        $data['lang_no_data']             = $this->lang->line('running_cost_no_data');
        $data['lang_open_sheet']          = $this->lang->line('open_sheet');
        $data['lang_running_cost_today']  = $this->lang->line('running_cost_today');
        $data['lang_expense_warning']     = $this->lang->line('running_cost_expense_warning');
        $data['lang_expenses']            = $this->lang->line('expenses');
        $data['lang_days_entered']        = $this->lang->line('running_cost_days_entered');
        $data['lang_days_missing']        = $this->lang->line('running_cost_days_missing');
        $data['lang_by_category']         = $this->lang->line('running_cost_by_category');
        $data['lang_by_day']              = $this->lang->line('running_cost_by_day');

        // Sales and cost, day by day, in one table — the whole point of the module.
        // A day that sold but has no cost recorded shows the margin for exactly what
        // it is: a figure with a hole in it, and the row says so.
        $cost_by_day  = $this->Constant_model->running_cost_by_day($outlet, $from, $to);
        $sales_by_day = $this->Constant_model->sales_by_day($outlet, $from, $to);

        $cost_map = array();
        foreach ($cost_by_day as $d) {
            $cost_map[$d['cost_date']] = $d['amount'];
        }

        $days = array();
        foreach ($sales_by_day as $dt => $s) {
            $c = isset($cost_map[$dt]) ? $cost_map[$dt] : 0;
            $m = round($s['net_sales'] - $c, 2);

            $days[] = array(
                'date'        => $dt,
                'sales'       => $s['net_sales'],
                'cost'        => $c,
                'entered'     => array_key_exists($dt, $cost_map),
                'margin'      => $m,
                'margin_pct'  => ($s['net_sales'] > 0) ? round(($m / $s['net_sales']) * 100, 1) : 0.0,
            );
        }

        // Days with a cost but no sale at all still belong in the table.
        foreach ($cost_map as $dt => $c) {
            if (isset($sales_by_day[$dt])) {
                continue;
            }

            $days[] = array(
                'date'       => $dt,
                'sales'      => 0,
                'cost'       => $c,
                'entered'    => true,
                'margin'     => round(0 - $c, 2),
                'margin_pct' => 0.0,
            );
        }

        usort($days, function ($a, $b) {
            return strcmp($b['date'], $a['date']);
        });

        $data['days'] = $days;

        $data['outlet_id']     = $outlet;
        $data['from']          = $from;
        $data['to']            = $to;
        $data['currency']      = $this->Constant_model->currency_symbol(isset($setting->currency) ? $setting->currency : '');
        $data['sales']         = $sales;
        $data['running_cost']  = $cost;
        $data['overheads']     = $overhead;
        $data['margin']        = $margin;
        $data['margin_pct']    = $margin_pct;
        $data['net']           = $net;
        $data['by_category']   = $by_cat;
        $data['by_day']        = $this->Constant_model->running_cost_by_day($outlet, $from, $to);
        $data['days_entered']  = $this->_days_entered($outlet, $from, $to);
        $data['dupe_count']    = $dupes['count'];
        $data['dupe_total']    = $dupes['total'];

        // Days in the period with no running cost recorded — the honest caveat on
        // the margin. A margin computed over 12 entered days out of 30 is not a
        // month's margin, and the screen says so.
        $data['period_days']  = (int) ((strtotime($to) - strtotime($from)) / 86400) + 1;
        $data['missing_days'] = max(0, $data['period_days'] - $data['days_entered']);

        return $data;
    }

    // How many days in the range have a sheet (any number of lines, including one).
    private function _days_entered($outlet, $from, $to)
    {
        if (!$this->db->table_exists('restaurant_running_costs')) {
            return 0;
        }

        $row = $this->db->query(
            "SELECT COUNT(*) AS n FROM restaurant_running_costs
              WHERE outlet_id = ? AND cost_date >= ? AND cost_date <= ?",
            array((int) $outlet, $from, $to)
        )->row();

        $this->db->save_queries = false;

        return $row ? (int) $row->n : 0;
    }
}
