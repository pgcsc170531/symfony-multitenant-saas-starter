<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/Landlord_Controller.php';

/**
 * Plan catalogue (landlord tier, stage S4).
 *
 * Editing a plan changes what NEW subscriptions sell at. Existing tenants keep
 * the price on their subscription snapshot — never this catalogue row.
 */
class Plans extends Landlord_Controller
{
    public function __construct()
    {
        parent::__construct();

        $this->load->model('landlord/Plan_model', 'plans');
        $this->load->model('landlord/Audit_model', 'audit_log');
    }

    public function index()
    {
        $plans = $this->plans->all(false);

        foreach ($plans as $plan) {
            $plan->tenants_on_plan = $this->plans->tenant_count($plan->id);
        }

        $data = array(
            'page'     => 'plans',
            'operator' => $this->ll_user,
            'plans'    => $plans,
        );

        $this->load->view('landlord/layout/header', $data);
        $this->load->view('landlord/plans/index', $data);
        $this->load->view('landlord/layout/footer', $data);
    }

    /**
     * Create (id = 0) or update a plan.
     */
    public function save()
    {
        if ($this->input->method() !== 'post') {
            show_error('Method not allowed.', 405);
        }

        $id   = (int) api_input('id');
        $code = strtolower(trim((string) api_input('code')));
        $name = trim((string) api_input('name'));

        if (!preg_match('/^[a-z0-9_]{2,40}$/', $code)) {
            $this->respond(false, 'The plan code must be 2-40 lower-case letters, digits or underscores.');
        }

        if ($name === '') {
            $this->respond(false, 'Enter the plan name.');
        }

        $monthly = $this->money(api_input('price_monthly'));
        $yearly  = $this->money(api_input('price_yearly'));

        if ($monthly === false || $yearly === false) {
            $this->respond(false, 'Prices must be numbers (for example 10000 or 10,000.00).');
        }

        $existing = $this->plans->by_code($code);

        if (!empty($existing) && (int) $existing->id !== $id) {
            $this->respond(false, 'That plan code is already used.');
        }

        if ($id > 0 && empty($this->plans->get($id))) {
            $this->respond(false, 'That plan does not exist.');
        }

        $data = array(
            'code'          => $code,
            'name'          => $name,
            'price_monthly' => $monthly,
            'price_yearly'  => $yearly,
            'max_users'     => max(0, (int) api_input('max_users')),
            'max_outlets'   => max(0, (int) api_input('max_outlets')),
            'max_products'  => max(0, (int) api_input('max_products')),
            'features'      => trim((string) api_input('features')),
            'status'        => ((int) api_input('status') === 1) ? 1 : 0,
        );

        $saved_id = $this->plans->save($data, $id > 0 ? $id : null);

        $this->audit($id > 0 ? 'plan.updated' : 'plan.created', 'plan', $saved_id,
            ($id > 0 ? 'Updated ' : 'Created ') . 'plan ' . $name . ' (' . $code . ')');

        $this->respond(true, $id > 0 ? 'Plan updated.' : 'Plan created.',
            array('id' => $saved_id), base_url('landlord/plans'));
    }

    /**
     * "10,000.00" -> "10000.00"; returns false when it is not a number.
     *
     * @param mixed $raw
     * @return string|false
     */
    private function money($raw)
    {
        $raw = str_replace(array(',', ' '), '', (string) $raw);

        if ($raw === '' || !is_numeric($raw) || (float) $raw < 0) {
            return false;
        }

        return number_format((float) $raw, 2, '.', '');
    }
}
