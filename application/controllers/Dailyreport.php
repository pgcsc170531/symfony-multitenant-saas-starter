<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Dailyreport extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('session');
        $this->load->model('Dailyreport_model');
        $this->load->model('Constant_model');
        $this->load->model('Offline_model');
        $this->load->helper('url');

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();
        date_default_timezone_set($settingData->timezone);
    }

    /**
     * "Can this day's figures be trusted?"
     *
     * IMPORTANT — what this can and cannot say (see docs/OFFLINE_POS_PROPOSAL.md §4A.1):
     *   ✅ "Till 2 has not reported since 12:40 — figures may be incomplete."
     *   ❌ "3 sales are missing."  A truly offline device cannot phone home, so
     *                              nobody can know that number.
     *   ✅ "12 offline sales were imported after this day closed."
     */
    private function _offline_status($date, $outlet_id)
    {
        if (!$this->Offline_model->is_enabled()) {
            return array('available' => false, 'verified' => true, 'messages' => array(), 'offline_count' => 0, 'late_count' => 0, 'pending_total' => 0, 'stale' => array(), 'pending' => array());
        }

        return $this->Offline_model->report_status($date, $outlet_id);
    }

    // Landing page: list of compiled reports + compile button.
    public function index()
    {
        if (empty($this->session->userdata('user_id'))) {
            redirect(base_url());
        }

        $data['reports'] = $this->Dailyreport_model->list_reports(30);

        $settingData = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $data['currency'] = $this->Constant_model->currency_symbol(isset($settingData->currency) ? $settingData->currency : '');

        $this->load->view('daily_report', $data);
    }

    // Compile (and save) a report for a given date (default today).
    public function compile()
    {
        if (empty($this->session->userdata('user_id'))) {
            redirect(base_url());
        }

        $date = $this->input->get('date');
        if (empty($date)) {
            $date = date('Y-m-d');
        }
        $outlet_id = (int) $this->input->get('outlet_id');

        $this->Dailyreport_model->compile($date, $outlet_id);

        $this->session->set_flashdata('alert_msg', array('success', 'Daily Report', 'Daily report compiled for ' . $date . '.'));
        redirect(base_url() . 'dailyreport/view?date=' . $date . '&outlet_id=' . $outlet_id);
    }

    // View a compiled report (compiles on the fly if missing).
    public function view()
    {
        if (empty($this->session->userdata('user_id'))) {
            redirect(base_url());
        }

        $date = $this->input->get('date');
        if (empty($date)) {
            $date = date('Y-m-d');
        }
        $outlet_id = (int) $this->input->get('outlet_id');

        $report = $this->Dailyreport_model->get_report($date, $outlet_id);
        if (!$report) {
            $this->Dailyreport_model->compile($date, $outlet_id);
            $report = $this->Dailyreport_model->get_report($date, $outlet_id);
        }

        $report->cashiers = $report->cashier_data ? json_decode($report->cashier_data, true) : array();
        $report->sales_items = $report->sales_items ? json_decode($report->sales_items, true) : array();
        $report->stock_in_items = $report->stock_in_items ? json_decode($report->stock_in_items, true) : array();
        $report->expense_items = $report->expense_items ? json_decode($report->expense_items, true) : array();
        $report->repayment_items = $report->repayment_items ? json_decode($report->repayment_items, true) : array();
        $report->payment_methods = $report->payment_methods ? json_decode($report->payment_methods, true) : array();
        $report->return_items = $report->return_items ? json_decode($report->return_items, true) : array();
        $report->po_created_items = $report->po_created_items ? json_decode($report->po_created_items, true) : array();
        $report->top_customers = $report->top_customers ? json_decode($report->top_customers, true) : array();

        $settingData = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $data['currency'] = $this->Constant_model->currency_symbol(isset($settingData->currency) ? $settingData->currency : '');
        $data['report'] = $report;
        $data['date'] = $date;
        // The single most valuable line on the page (§4A.4).
        $data['offline_status'] = $this->_offline_status($date, $outlet_id);

        $this->load->view('daily_report_view', $data);
    }

    // Print/PDF export of the report.
    public function pdf()
    {
        if (empty($this->session->userdata('user_id'))) {
            redirect(base_url());
        }

        $date = $this->input->get('date');
        if (empty($date)) {
            $date = date('Y-m-d');
        }
        $outlet_id = (int) $this->input->get('outlet_id');

        $report = $this->Dailyreport_model->get_report($date, $outlet_id);
        if (!$report) {
            $this->Dailyreport_model->compile($date, $outlet_id);
            $report = $this->Dailyreport_model->get_report($date, $outlet_id);
        }
        $report->cashiers = $report->cashier_data ? json_decode($report->cashier_data, true) : array();
        $report->sales_items = $report->sales_items ? json_decode($report->sales_items, true) : array();
        $report->stock_in_items = $report->stock_in_items ? json_decode($report->stock_in_items, true) : array();
        $report->expense_items = $report->expense_items ? json_decode($report->expense_items, true) : array();
        $report->repayment_items = $report->repayment_items ? json_decode($report->repayment_items, true) : array();
        $report->payment_methods = $report->payment_methods ? json_decode($report->payment_methods, true) : array();
        $report->return_items = $report->return_items ? json_decode($report->return_items, true) : array();
        $report->po_created_items = $report->po_created_items ? json_decode($report->po_created_items, true) : array();
        $report->top_customers = $report->top_customers ? json_decode($report->top_customers, true) : array();

        $settingData = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $data['currency'] = $this->Constant_model->currency_symbol(isset($settingData->currency) ? $settingData->currency : '');
        $data['site_name'] = isset($settingData->site_name) ? $settingData->site_name : '';
        $data['site_logo'] = isset($settingData->site_logo) ? $settingData->site_logo : '';
        $data['business_address'] = isset($settingData->business_address) ? $settingData->business_address : '';
        $data['business_phone'] = isset($settingData->business_phone) ? $settingData->business_phone : '';
        $data['report'] = $report;
        $data['date'] = $date;
        // The printed copy MUST carry the flag too, or a printed report becomes
        // a false record (§10 #3).
        $data['offline_status'] = $this->_offline_status($date, $outlet_id);

        $this->load->view('daily_report_print', $data);
    }

    // Owner-facing "sales report" slip — the paper the cashier/manager hands the
    // owner. detail=0 prints the receipt-style summary, detail=1 adds the
    // per-product stock ledger (opening / add / sold / closing / days left / value).
    // Same figures as the daily report; the outlet defaults to the signed-in user's.
    public function sales_slip()
    {
        if (empty($this->session->userdata('user_id'))) {
            redirect(base_url());
        }

        $date = $this->input->get('date');
        if (empty($date)) {
            $date = date('Y-m-d');
        }

        $outlet_id = $this->input->get('outlet_id');
        if ($outlet_id === null || $outlet_id === '') {
            $outlet_id = (int) $this->session->userdata('user_outlet');
        }
        $outlet_id = (int) $outlet_id;

        $detail = ((int) $this->input->get('detail')) === 1 ? 1 : 0;

        $report = $this->Dailyreport_model->get_report($date, $outlet_id);
        if (!$report) {
            $this->Dailyreport_model->compile($date, $outlet_id);
            $report = $this->Dailyreport_model->get_report($date, $outlet_id);
        }

        $report->cashiers = $report->cashier_data ? json_decode($report->cashier_data, true) : array();
        $report->sales_items = $report->sales_items ? json_decode($report->sales_items, true) : array();
        $report->item_ledger = (isset($report->item_ledger) && $report->item_ledger) ? json_decode($report->item_ledger, true) : array();

        $order_count = 0;
        foreach ($report->cashiers as $c) {
            $order_count += (int) $c['orders'];
        }
        $units_sold = 0;
        foreach ($report->sales_items as $si) {
            $units_sold += (float) $si['qty'];
        }

        $settingData = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $data['currency'] = $this->Constant_model->currency_symbol(isset($settingData->currency) ? $settingData->currency : '');
        $data['site_name'] = isset($settingData->site_name) ? $settingData->site_name : '';
        $data['site_logo'] = isset($settingData->site_logo) ? $settingData->site_logo : '';
        $data['business_address'] = isset($settingData->business_address) ? $settingData->business_address : '';
        $data['business_phone'] = isset($settingData->business_phone) ? $settingData->business_phone : '';

        $prepared_by = '';
        $u = $this->db->get_where('users', array('id' => (int) $this->session->userdata('user_id')))->row();
        if ($u) {
            $prepared_by = isset($u->fullname) ? $u->fullname : '';
        }

        $outlet_label = '';
        if ($outlet_id > 0) {
            $o = $this->db->get_where('outlets', array('id' => $outlet_id))->row();
            if ($o) {
                $outlet_label = isset($o->name) ? $o->name : ('Outlet #' . $outlet_id);
            }
        }
        if ($outlet_label === '') {
            $outlet_label = $this->lang->line('all_outlets');
        }

        $data['report'] = $report;
        $data['date'] = $date;
        $data['detail'] = $detail;
        $data['prepared_by'] = $prepared_by;
        $data['outlet_label'] = $outlet_label;
        $data['order_count'] = $order_count;
        $data['units_sold'] = $units_sold;

        $this->load->view('daily_report_sales_slip', $data);
    }
}
