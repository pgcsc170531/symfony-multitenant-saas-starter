<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/Landlord_Controller.php';
require_once APPPATH . 'libraries/Tenancy/TenantProvisioner.php';
require_once APPPATH . 'libraries/Tenancy/BillingEnforcer.php';

/**
 * Provisioning + billing operations (landlord tier, stages S5 + S8).
 *
 * The console's answer to "why is this business not live?" and "why is that one
 * read-only?". Everything here is the same code the CLI worker runs — one
 * implementation, two doors, so an operator is never testing a different path
 * from the cron job.
 *
 *   GET  landlord/jobs                 queue, recent steps, billing watch
 *   POST landlord/jobs/run             provision up to 5 queued businesses now
 *   POST landlord/jobs/provision/{id}  provision one business (optional password)
 *   POST landlord/jobs/retry/{id}      put a failed job back in the queue
 *   POST landlord/jobs/migrate         apply sql/migrations to every business
 *   POST landlord/jobs/enforce         billing ladder (dry or live)
 *   POST landlord/jobs/schema          pending migrations per business
 *
 * Every mutation answers with the §3.3 JSON shape and is audited.
 */
class Jobs extends Landlord_Controller
{
    /** @var TenantProvisioner */
    private $provisioner;

    public function __construct()
    {
        parent::__construct();

        $this->load->model('landlord/Tenant_model', 'tenants');
        $this->load->model('landlord/Provisioning_model', 'provisioning');

        $this->provisioner = new TenantProvisioner();
    }

    public function index()
    {
        $queue = $this->ll->query(
            'SELECT q.*, t.tenant_key, t.name AS business, t.status AS tenant_status,'
            . '       t.status_reason, t.trial_ends'
            . ' FROM provisioning_queue q'
            . ' JOIN tenants t ON t.id = q.tenant_id'
            . ' ORDER BY q.id DESC LIMIT 40'
        )->result();

        $logs = $this->ll->query(
            'SELECT l.*, t.tenant_key, t.name AS business'
            . ' FROM provisioning_log l'
            . ' JOIN tenants t ON t.id = l.tenant_id'
            . ' ORDER BY l.id DESC LIMIT 60'
        )->result();

        $watch = $this->ll->query(
            'SELECT t.id, t.tenant_key, t.name, t.status, t.status_reason, t.trial_ends,'
            . '  (SELECT MAX(s.period_end) FROM subscriptions s'
            . '    WHERE s.tenant_id = t.id'
            . '      AND s.status IN (\'trialing\',\'active\',\'past_due\')) AS period_end'
            . ' FROM tenants t'
            . ' WHERE t.status = \'suspended\' OR t.status_reason IS NOT NULL'
            . '    OR (t.status = \'active\' AND t.trial_ends IS NOT NULL'
            . '        AND t.trial_ends <= DATE_ADD(CURDATE(), INTERVAL 14 DAY))'
            . ' ORDER BY t.status_reason IS NOT NULL DESC, t.trial_ends ASC'
        )->result();

        $queued = 0;
        $failed = 0;
        foreach ($queue as $row) {
            if ($row->status === 'queued' || $row->status === 'processing') {
                $queued++;
            }
            if ($row->status === 'failed') {
                $failed++;
            }
        }

        $data = array(
            'page'            => 'jobs',
            'operator'        => $this->ll_user,
            'queue'           => $queue,
            'logs'            => $logs,
            'watch'           => $watch,
            'counts'          => $this->tenants->counts_by_status(),
            'queued'          => $queued,
            'failed'          => $failed,
            'provision_user'  => $this->provisioner->provision_user(),
        );

        $this->load->view('landlord/layout/header', $data);
        $this->load->view('landlord/jobs/index', $data);
        $this->load->view('landlord/layout/footer', $data);
    }

    /* ------------------------------------------------------------------ */
    /* Mutations — JSON only (§3.3)                                        */
    /* ------------------------------------------------------------------ */

    /**
     * Provision whatever is ready, right now.
     */
    public function run()
    {
        $this->post_only();

        $results = $this->provisioner->process(5, 'console:' . (int) $this->ll_user->id);

        $done = array();
        foreach ($results as $result) {
            $done[] = array(
                'tenant'  => $result['tenant_key'],
                'ok'      => $result['ok'],
                'state'   => $result['state'],
                'host'    => $result['host'],
                'message' => $result['message'],
                'steps'   => count($result['steps']),
            );
        }

        if (empty($done)) {
            $this->respond(true, 'No job is ready to run. Queued jobs wait for their retry window.',
                array('jobs' => array()));
        }

        $live = 0;
        foreach ($done as $job) {
            if ($job['ok']) {
                $live++;
            }
        }

        $this->respond(true,
            $live . ' of ' . count($done) . ' job(s) went live.',
            array('jobs' => $done));
    }

    /**
     * Provision one business immediately (the detail page's button).
     *
     * @param int $id
     */
    public function provision($id = 0)
    {
        $this->post_only();

        $tenant = $this->tenants->get((int) $id);
        if (empty($tenant)) {
            $this->respond(false, 'No such business.');
        }

        $override = array();

        $password = (string) api_input('owner_password');
        if ($password !== '') {
            if (strlen($password) < 6) {
                $this->respond(false, 'The owner password must be at least 6 characters.');
            }
            $override['password_hash'] = md5($password);
        }

        $result = $this->provisioner->run((int) $tenant->id,
            'console:' . (int) $this->ll_user->id, $override);

        $this->audit($result['ok'] ? 'tenant.provisioned' : 'tenant.provision_failed',
            'tenant', (int) $tenant->id,
            $result['ok'] ? 'Provisioned from the console; live at ' . $result['host']
                          : 'Console provisioning failed: ' . $result['message']);

        $this->respond($result['ok'], $result['message'], array(
            'steps'         => $result['steps'],
            'state'         => $result['state'],
            'host'          => $result['host'],
            'temp_password' => $result['temp_password'],
        ));
    }

    /**
     * Re-queue a failed business.
     *
     * @param int $id
     */
    public function retry($id = 0)
    {
        $this->post_only();

        $tenant = $this->tenants->get((int) $id);
        if (empty($tenant)) {
            $this->respond(false, 'No such business.');
        }

        $queue_id = $this->provisioner->retry((int) $tenant->id);

        $this->audit('tenant.requeued', 'tenant', (int) $tenant->id,
            'Provisioning job #' . $queue_id . ' queued again by the operator');

        $this->respond(true, 'Queued again. Run the worker, or use Run now.', array(
            'queue_id' => $queue_id,
            'redirect' => base_url('landlord/tenant/' . (int) $tenant->id),
        ));
    }

    /**
     * Apply pending migrations to every business that has a database.
     */
    public function migrate()
    {
        $this->post_only();

        $tenants = $this->ll->select('id, tenant_key, db_name, status')
                              ->order_by('id', 'ASC')
                              ->get('tenants')->result();

        $report = array();

        foreach ($tenants as $tenant) {
            try {
                $result = $this->provisioner->migrate((int) $tenant->id);
                $report[] = array(
                    'tenant'  => $tenant->tenant_key,
                    'applied' => count($result['applied']),
                    'skipped' => (int) $result['skipped_statements'],
                    'ok'      => true,
                );
            } catch (Throwable $e) {
                $report[] = array(
                    'tenant'  => $tenant->tenant_key,
                    'applied' => 0,
                    'skipped' => 0,
                    'ok'      => false,
                    'message' => $e->getMessage(),
                );
            }
        }

        $this->audit('schema.migrated', 'tenant', 0,
            'Migrations run across ' . count($report) . ' business(es)');

        $changed = 0;
        foreach ($report as $row) {
            $changed += $row['applied'];
        }

        $this->respond(true,
            $changed . ' migration(s) applied across ' . count($report) . ' business(es).',
            array('report' => $report));
    }

    /**
     * Billing ladder — dry run unless mode=live.
     */
    public function enforce()
    {
        $this->post_only();

        $mode = strtolower(trim((string) api_input('mode')));
        $dry  = ($mode !== 'live');

        $enforcer = new BillingEnforcer();
        $report   = $enforcer->run('console:' . (int) $this->ll_user->id, $dry);

        if (!$dry && !empty($report['actions'])) {
            $this->audit('billing.enforced', 'tenant', 0,
                count($report['actions']) . ' billing action(s) applied');
        }

        $this->respond(true,
            $dry
                ? 'Dry run: ' . count($report['actions']) . ' business(es) would change.'
                : count($report['actions']) . ' billing action(s) applied.',
            $report);
    }

    /**
     * Pending migrations per business (a schema report, on demand — it opens one
     * connection per business, so it is not part of the page load).
     */
    public function schema()
    {
        $this->post_only();

        $tenants = $this->ll->select('id, tenant_key, db_name, status')
                              ->where_in('status', array('active', 'suspended'))
                              ->order_by('id', 'ASC')
                              ->get('tenants')->result();

        $report = array();

        foreach ($tenants as $tenant) {
            try {
                $pending = $this->provisioner->pending_migrations($tenant->db_name);
                $report[] = array(
                    'tenant'  => $tenant->tenant_key,
                    'status'  => $tenant->status,
                    'pending' => count($pending),
                    'files'   => array_slice($pending, 0, 5),
                );
            } catch (Throwable $e) {
                $report[] = array(
                    'tenant'  => $tenant->tenant_key,
                    'status'  => $tenant->status,
                    'pending' => null,
                    'message' => $e->getMessage(),
                );
            }
        }

        $this->respond(true, 'Schema checked for ' . count($report) . ' business(es).',
            array('report' => $report));
    }

    /* ------------------------------------------------------------------ */

    private function post_only()
    {
        if (strtoupper((string) $this->input->method()) !== 'POST') {
            $this->respond(false, 'This action must be sent as a POST request.');
        }
    }
}
