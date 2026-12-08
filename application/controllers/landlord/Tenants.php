<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/Landlord_Controller.php';
require_once APPPATH . 'libraries/Tenancy/TenantHealth.php';

/**
 * Tenant registry screens (landlord tier, stage S4).
 *
 *   GET  landlord/tenants           list + search
 *   GET  landlord/tenant/{id}       one business: plan, period, domains, health,
 *                                   invoices, audit trail
 *   POST landlord/tenants/create    register a business (status: requested)
 *   POST landlord/tenants/update    name, contact details, notes
 *   POST landlord/tenants/suspend   read-only for the business (S3 gate)
 *   POST landlord/tenants/resume    back to active
 *   POST landlord/tenants/close     end the relationship (data is kept)
 *   POST landlord/tenants/add_domain
 *
 * Every POST answers with the §3.3 JSON shape and writes an audit row. Status
 * changes are the real switch the tenant gate reads on the next request — the
 * console does not touch the business database.
 */
class Tenants extends Landlord_Controller
{
    public function __construct()
    {
        parent::__construct();

        $this->load->model('landlord/Tenant_model', 'tenants');
        $this->load->model('landlord/Plan_model', 'plans');
        $this->load->model('landlord/Subscription_model', 'subscriptions');
        $this->load->model('landlord/Invoice_model', 'invoices');
        $this->load->model('landlord/Audit_model', 'audit_log');
        $this->load->model('landlord/Provisioning_model', 'provisioning');
    }

    public function index()
    {
        $q      = trim((string) $this->input->get('q'));
        $status = trim((string) $this->input->get('status'));

        $data = array(
            'page'     => 'tenants',
            'operator' => $this->ll_user,
            'tenants'  => $this->tenants->search($q, $status),
            'plans'    => $this->plans->all(true),
            'q'        => $q,
            'status'   => $status,
            'statuses' => array('requested', 'provisioning', 'active', 'suspended', 'closed', 'failed'),
        );

        $this->load->view('landlord/layout/header', $data);
        $this->load->view('landlord/tenants/index', $data);
        $this->load->view('landlord/layout/footer', $data);
    }

    /**
     * @param int $id
     */
    public function show($id = 0)
    {
        $tenant = $this->tenants->get((int) $id);

        if (empty($tenant)) {
            show_404();
        }

        $current = $this->subscriptions->current($tenant->id);

        $data = array(
            'page'           => 'tenants',
            'operator'       => $this->ll_user,
            'tenant'         => $tenant,
            'domains'        => $this->tenants->domains($tenant->id),
            'subscriptions'  => $this->subscriptions->history($tenant->id),
            'current'        => $current,
            'can_bill'       => !empty($current) && !$this->invoices->is_billed($current->id),
            'invoices'       => $this->invoices->for_tenant($tenant->id),
            'open_invoice'   => $this->invoices->open_for_tenant($tenant->id),
            'audit'          => $this->audit_log->for_tenant($tenant->id, 15),
            'plans'          => $this->plans->all(true),
            'queue'          => $this->provisioning->queue_for($tenant->id),
            'provisioning'   => $this->provisioning->log_for($tenant->id),
            'health'         => TenantHealth::probe($tenant->db_name),
        );

        $this->load->view('landlord/layout/header', $data);
        $this->load->view('landlord/tenants/show', $data);
        $this->load->view('landlord/layout/footer', $data);
    }

    /* ------------------------------------------------------------------ */
    /* Mutations — JSON only (§3.3)                                        */
    /* ------------------------------------------------------------------ */

    public function create()
    {
        $this->post_only();

        $key       = strtolower(trim((string) api_input('tenant_key')));
        $name      = trim((string) api_input('name'));
        $plan_id   = (int) api_input('plan_id');
        $contact   = trim((string) api_input('contact_name'));
        $email     = strtolower(trim((string) api_input('contact_email')));
        $phone     = trim((string) api_input('contact_phone'));
        $notes     = trim((string) api_input('notes'));

        if (!preg_match('/^[a-z0-9][a-z0-9-]{1,29}$/', $key)) {
            $this->respond(false, 'The address must be 2 to 30 characters: lower-case letters, digits or dashes, starting with a letter or digit.');
        }

        if ($name === '') {
            $this->respond(false, 'Enter the business name.');
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->respond(false, 'That contact email does not look valid.');
        }

        $db_name = 'sp_' . str_replace('-', '_', $key);

        if ($this->tenants->key_exists($key) || $this->tenants->db_exists($db_name)) {
            $this->respond(false, 'That address is already used by another business.');
        }

        if ($plan_id > 0 && empty($this->plans->get($plan_id))) {
            $plan_id = 0;
        }

        $id = $this->tenants->create(array(
            'tenant_key'    => $key,
            'name'          => $name,
            'db_name'       => $db_name,
            'plan_id'       => $plan_id,
            'contact_name'  => $contact,
            'contact_email' => $email,
            'contact_phone' => $phone,
            'notes'         => $notes,
        ));

        // The console sentence says "queued", so the job is actually queued
        // here; the S5 worker claims this row. Registering without a queue row
        // would be a promise the product could not keep.
        $queue_id = $this->provisioning->enqueue($id);

        $this->audit('tenant.created', 'tenant', $id,
            'Registered ' . $name . ' (' . $key . ', ' . $db_name . '); provisioning job #' . $queue_id . ' queued');

        $this->respond(true, 'Business registered and queued for provisioning. It has no database until the worker runs.',
            array('id' => $id, 'status' => 'requested', 'queue_id' => $queue_id),
            base_url('landlord/tenant/' . $id));
    }

    /**
     * @param int $id
     */
    public function update($id = 0)
    {
        $this->post_only();

        $tenant = $this->tenants->get((int) $id);

        if (empty($tenant)) {
            $this->respond(false, 'That business does not exist.');
        }

        $name  = trim((string) api_input('name'));
        $email = strtolower(trim((string) api_input('contact_email')));

        if ($name === '') {
            $this->respond(false, 'Enter the business name.');
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->respond(false, 'That contact email does not look valid.');
        }

        $this->tenants->update_contact($tenant->id, array(
            'name'          => $name,
            'contact_name'  => trim((string) api_input('contact_name')),
            'contact_email' => $email,
            'contact_phone' => trim((string) api_input('contact_phone')),
            'notes'         => trim((string) api_input('notes')),
        ));

        $this->audit('tenant.updated', 'tenant', $tenant->id, 'Contact details updated for ' . $name);

        $this->respond(true, 'Saved.');
    }

    /**
     * @param int $id
     */
    public function suspend($id = 0)
    {
        $this->post_only();

        $tenant = $this->tenants->get((int) $id);

        if (empty($tenant)) {
            $this->respond(false, 'That business does not exist.');
        }

        if ($tenant->status === 'closed') {
            $this->respond(false, 'A closed business cannot be suspended.');
        }

        $this->tenants->set_status($tenant->id, 'suspended');
        $this->audit('tenant.suspended', 'tenant', $tenant->id,
            'Suspended ' . $tenant->name . ' (was ' . $tenant->status . ')');

        $this->respond(true, 'Suspended. The business can still sign in, read and print; every write is refused from the next request.',
            array('status' => 'suspended'));
    }

    /**
     * @param int $id
     */
    public function resume($id = 0)
    {
        $this->post_only();

        $tenant = $this->tenants->get((int) $id);

        if (empty($tenant)) {
            $this->respond(false, 'That business does not exist.');
        }

        if ($tenant->status !== 'suspended' && $tenant->status !== 'failed') {
            $this->respond(false, 'Only a suspended or failed business can be resumed.');
        }

        $this->tenants->set_status($tenant->id, 'active');
        $this->audit('tenant.resumed', 'tenant', $tenant->id,
            'Resumed ' . $tenant->name . ' (was ' . $tenant->status . ')');

        $this->respond(true, 'Active again.', array('status' => 'active'));
    }

    /**
     * @param int $id
     */
    public function close($id = 0)
    {
        $this->post_only();

        $tenant = $this->tenants->get((int) $id);

        if (empty($tenant)) {
            $this->respond(false, 'That business does not exist.');
        }

        if ($tenant->status === 'closed') {
            $this->respond(false, 'That business is already closed.');
        }

        // Closing keeps the data and the invoices. A mis-click must not be able
        // to do it, so the operator repeats the tenant key.
        if (trim((string) api_input('confirm')) !== $tenant->tenant_key) {
            $this->respond(false, 'Type the business address (' . $tenant->tenant_key . ') to confirm.');
        }

        $this->tenants->set_status($tenant->id, 'closed');
        $this->audit('tenant.closed', 'tenant', $tenant->id, 'Closed ' . $tenant->name . '; data and invoices kept.');

        $this->respond(true, 'Closed. Data, invoices and audit history were kept.', array('status' => 'closed'));
    }

    /**
     * @param int $id
     */
    public function add_domain($id = 0)
    {
        $this->post_only();

        $tenant = $this->tenants->get((int) $id);

        if (empty($tenant)) {
            $this->respond(false, 'That business does not exist.');
        }

        $host = strtolower(trim((string) api_input('host')));

        if (!preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $host) || strpos($host, '.') === false) {
            $this->respond(false, 'Enter a hostname such as shop.example.com.');
        }

        if (!$this->tenants->add_domain($tenant->id, $host, true)) {
            $this->respond(false, 'That hostname is already attached to a business.');
        }

        $this->audit('tenant.domain_added', 'tenant', $tenant->id, 'Domain ' . $host . ' attached to ' . $tenant->name);

        $this->respond(true, 'Hostname attached. DNS and TLS still have to point at the server.');
    }

    /* ------------------------------------------------------------------ */

    private function post_only()
    {
        if ($this->input->method() !== 'post') {
            show_error('Method not allowed.', 405);
        }
    }
}
