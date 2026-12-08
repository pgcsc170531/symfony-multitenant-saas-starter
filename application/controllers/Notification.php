<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Notification extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('session');
        $this->load->model('Notification_model');
        $this->load->model('Constant_model');
        $this->load->helper('url');
        $this->load->helper('api');

        $settingResult = $this->db->get_where('site_setting');
        $settingData = $settingResult->row();
        date_default_timezone_set($settingData->timezone);
    }

    private function uid()
    {
        return $this->session->userdata('user_id');
    }

    // Full notifications list page.
    public function index()
    {
        if (empty($this->uid())) {
            redirect(base_url());
        }

        $this->ensure_eod();

        $data['notifications'] = $this->Notification_model->feed($this->uid(), 100);

        $this->load->view('notifications_list', $data);
    }

    // AJAX: chronological feed for the bell dropdown.
    public function feed()
    {
        if (!api_requested()) {
            redirect(base_url());
        }

        $this->ensure_eod();

        $rows = $this->Notification_model->feed($this->uid(), 20);
        $out = array();
        foreach ($rows as $r) {
            $out[] = array(
                'id'               => $r->id,
                'type'             => $r->type,
                'title'            => $r->title,
                'message'          => $r->message,
                'link'             => $r->link,
                'is_read'          => (int) $r->is_read,
                'created_datetime' => $r->created_datetime,
            );
        }

        api_response(true, 'ok', array('notifications' => $out, 'unread' => $this->Notification_model->unread_count($this->uid())));
    }

    // AJAX: unread counter for the bell badge.
    public function unread_count()
    {
        if (!api_requested()) {
            redirect(base_url());
        }

        $compiled = $this->ensure_eod();

        api_response(true, 'ok', array('unread' => $this->Notification_model->unread_count($this->uid()), 'compiled' => $compiled));
    }

    // AJAX: mark one notification as read.
    public function mark_read($id = 0)
    {
        if (!api_requested()) {
            redirect(base_url());
        }
        $this->Notification_model->mark_read((int) $id, $this->uid());
        api_response(true, 'ok');
    }

    // AJAX: mark all as read.
    public function mark_all_read()
    {
        $this->Notification_model->mark_all_read($this->uid());

        if (!api_requested()) {
            redirect(base_url() . 'notification');
        }
        api_response(true, 'ok');
    }

    // Lazy end-of-day: compile yesterday's report once and queue the EOD
    // notification + threshold alerts. Called from the bell poll / bell open so
    // the wrap-up runs on the first activity of a new day (no cron required).
    private function ensure_eod()
    {
        $yesterday = date('Y-m-d', strtotime('-1 day'));

        // Fast path: already wrapped up for this cycle.
        $eodExists = $this->db->query("SELECT id FROM notifications WHERE type = 'eod' AND title = 'End of day: " . $yesterday . "'")->num_rows();
        if ($eodExists) {
            return false;
        }

        $this->load->model('Dailyreport_model');

        $exists = $this->db->get_where('daily_reports', array('report_date' => $yesterday, 'outlet_id' => 0))->row();
        if (!$exists) {
            $this->Dailyreport_model->compile($yesterday, 0);
        }

        $this->Notification_model->generate_low_stock_alerts();
        $this->Notification_model->generate_high_expense_alerts();

        $report = $this->Dailyreport_model->get_report($yesterday, 0);
        if ($report) {
            $msg = 'Sales ' . number_format($report->total_sales, 2) . ', Stock-in ' . number_format($report->total_stock_in, 2) . ', Expenses ' . number_format($report->total_expenses, 2) . '.';
            $this->Notification_model->add(null, 'eod', 'End of day: ' . $yesterday, $msg, base_url() . 'dailyreport/view?date=' . $yesterday . '&outlet_id=0');
        }

        return true;
    }

    // System endpoint: run the alert generators + end-of-day wrap-up.
    // Callable by a scheduled task (cron) with X-Requested-With, or manually.
    public function generate()
    {
        $this->load->model('Dailyreport_model');

        $date = date('Y-m-d');

        $this->Dailyreport_model->compile($date, 0);
        $this->Notification_model->generate_low_stock_alerts();
        $this->Notification_model->generate_high_expense_alerts();

        $report = $this->Dailyreport_model->get_report($date, 0);
        if ($report) {
            $exists = $this->db->query("SELECT id FROM notifications WHERE type = 'eod' AND DATE(created_datetime) = CURDATE()")->num_rows();
            if (!$exists) {
                $msg = 'Sales ' . number_format($report->total_sales, 2) . ', Stock-in ' . number_format($report->total_stock_in, 2) . ', Expenses ' . number_format($report->total_expenses, 2) . '.';
                $this->Notification_model->add(null, 'eod', 'End of day: ' . $date, $msg, base_url() . 'dailyreport/view?date=' . $date . '&outlet_id=0');
            }
        }

        api_response(true, 'ok');
    }
}
