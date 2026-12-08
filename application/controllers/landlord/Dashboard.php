<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/Landlord_Controller.php';

/**
 * Console home (landlord tier, stage S4).
 *
 * Four facts an operator opens the console for — how many businesses, what the
 * run rate is, what is owed, what is about to expire — and the last few audit
 * entries so "who changed that" has an answer before someone asks.
 */
class Dashboard extends Landlord_Controller
{
    public function index()
    {
        $this->load->model('landlord/Tenant_model', 'tenants');
        $this->load->model('landlord/Subscription_model', 'subscriptions');
        $this->load->model('landlord/Invoice_model', 'invoices');
        $this->load->model('landlord/Audit_model', 'audit_log');

        $data = array(
            'page'        => 'dashboard',
            'operator'    => $this->ll_user,
            'counts'      => $this->tenants->counts_by_status(),
            'mrr'         => $this->subscriptions->monthly_run_rate(),
            'mrr_currencies' => $this->subscriptions->run_rate_by_currency(),
            'totals'      => $this->invoices->totals(),
            'expiring'    => $this->tenants->expiring_within(14),
            'recent'      => $this->audit_log->recent(8),
        );

        $this->load->view('landlord/layout/header', $data);
        $this->load->view('landlord/dashboard', $data);
        $this->load->view('landlord/layout/footer', $data);
    }
}
