<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Tenancy/TenantProvisioner.php';
require_once APPPATH . 'libraries/Tenancy/BillingEnforcer.php';
require_once APPPATH . 'libraries/Tenancy/Dunning.php';

/**
 * Worker — the cron side of the platform (stages S5 + S8).
 *
 * CLI ONLY. It answers on the command line and nowhere else: a browser must
 * never be able to start creating databases, and TenantGate already refuses
 * non-console routes on a console host.
 *
 *   php index.php worker run [limit]     claim queued jobs and provision them
 *   php index.php worker migrate [key]   apply sql/migrations (one business or all)
 *   php index.php worker enforce [dry]   billing ladder (dry unless "live")
 *   php index.php worker dunning [dry]   renewal + unpaid-invoice reminders
 *   php index.php worker status          one-screen fleet summary
 *
 * Suggested cron (inside the container):
 *   * * * * * cd /var/www/html && php index.php worker run 5  >> application/logs/worker.log 2>&1
 *   0 6 * * * cd /var/www/html && php index.php worker enforce live >> application/logs/worker.log 2>&1
 *
 * The console performs the same operations through landlord/Jobs, so this file
 * is a convenience for a server, not the only way in.
 */
class Worker extends CI_Controller
{
    /** @var CI_DB_driver registry */
    private $ll;

    public function __construct()
    {
        parent::__construct();

        if (!is_cli()) {
            show_404();
        }

        $this->load->helper('url');
        $this->ll = $this->load->database('landlord', TRUE);
    }

    public function index()
    {
        $this->run(5);
    }

    /* ===================================================================== */
    /* Provision queued jobs                                                 */
    /* ===================================================================== */

    /**
     * @param int $limit
     */
    public function run($limit = 5)
    {
        $limit       = max(1, min(50, (int) $limit));
        $provisioner = new TenantProvisioner();

        $this->out('Salepoint worker — provisioning queue');
        $this->out('');

        $results = $provisioner->process($limit, 'worker');

        foreach ($results as $result) {
            $this->out('[' . date('Y-m-d H:i:s') . '] job #' . $result['queue_id']
                . ' · ' . $result['tenant_key'] . ' (' . $result['name'] . ')');

            foreach ($result['steps'] as $step) {
                $this->out(sprintf(
                    '  %-16s %-9s %5sms  %s',
                    $step['step'],
                    $step['status'],
                    isset($step['duration_ms']) ? $step['duration_ms'] : '-',
                    isset($step['detail']) ? $step['detail'] : ''
                ));
            }

            if ($result['ok']) {
                $this->out('  => LIVE at ' . $result['host']);
            } else {
                $this->out('  => ' . strtoupper($result['state']) . ': ' . $result['message']);
            }

            $this->out('');
        }

        if (empty($results)) {
            $this->out('No queued provisioning jobs are ready.');
        } else {
            $this->out(count($results) . ' job(s) processed.');
        }
    }

    /* ===================================================================== */
    /* Migrations                                                            */
    /* ===================================================================== */

    /**
     * @param string $key optional tenant key
     */
    public function migrate($key = '')
    {
        $provisioner = new TenantProvisioner();

        $query = $this->ll->select('id, tenant_key, db_name, status')->order_by('id', 'ASC');

        if ($key !== '') {
            $query->where('tenant_key', $key);
        }

        $tenants = $query->get('tenants')->result();

        if (empty($tenants)) {
            $this->out('No matching business.');

            return;
        }

        $this->out('Salepoint worker — schema migrations');
        $this->out('');

        foreach ($tenants as $tenant) {
            $this->out($tenant->tenant_key . ' (' . $tenant->db_name . ', ' . $tenant->status . ')');

            try {
                $report = $provisioner->migrate((int) $tenant->id);
            } catch (Throwable $e) {
                $this->out('  FAILED: ' . $e->getMessage());
                continue;
            }

            if (empty($report['applied'])) {
                $this->out('  up to date (' . $report['already'] . ' migrations recorded)');
            } else {
                $this->out('  applied ' . count($report['applied']) . ': '
                    . implode(', ', $report['applied']));

                if ($report['skipped_statements'] > 0) {
                    $this->out('  ' . $report['skipped_statements']
                        . ' statement(s) were already present and were skipped');
                }
            }
        }
    }

    /* ===================================================================== */
    /* Billing                                                               */
    /* ===================================================================== */

    /**
     * @param string $mode "dry" (default) or "live"
     */
    public function enforce($mode = 'dry')
    {
        $dry = (strtolower((string) $mode) !== 'live');

        $enforcer = new BillingEnforcer();
        $report   = $enforcer->run('worker', $dry);

        $this->out('Salepoint worker — billing '
            . ($dry ? '(DRY RUN — nothing written)' : '(LIVE)'));
        $this->out('Checked ' . $report['checked'] . ' business(es).');

        if (empty($report['actions'])) {
            $this->out('Nothing to do.');
            return;
        }

        foreach ($report['actions'] as $action) {
            $this->out(sprintf(
                '  %-10s %-14s %s',
                strtoupper($action['action']),
                $action['tenant_key'],
                $action['reason']
            ));
        }
    }

    /* ===================================================================== */
    /* Reminders                                                             */
    /* ===================================================================== */

    /**
     * @param string $mode "dry" (default) or "live"
     */
    public function dunning($mode = 'dry')
    {
        $dry = (strtolower((string) $mode) !== 'live');

        $dunning = new Dunning();
        $report  = $dunning->run($dry);

        $this->out('Salepoint worker — reminders ' . ($dry ? '(DRY RUN)' : '(LIVE)'));

        if (!$report['enabled']) {
            $this->out('Reminders are switched off in Billing settings.');
            return;
        }

        $this->out('SMTP: ' . ($report['transport'] ? 'configured' : 'NOT configured (notices will be logged as skipped)'));
        $this->out('');

        if (empty($report['actions'])) {
            $this->out('Nothing to remind.');
            return;
        }

        foreach ($report['actions'] as $action) {
            $this->out(sprintf(
                '  %-14s %-22s %-11s %s',
                $action['tenant'],
                $action['notice'],
                isset($action['result']) ? $action['result'] : 'would_send',
                $action['detail']
            ));
        }

        $this->out('');
        $this->out($report['counts']['renewal'] . ' renewal, '
            . $report['counts']['chase'] . ' chase, '
            . $report['counts']['skipped'] . ' skipped.');
    }

    /* ===================================================================== */
    /* Status                                                                */
    /* ===================================================================== */

    public function status()
    {
        $this->out('Salepoint worker — fleet status');
        $this->out('');

        $tenants = $this->ll->select('status, COUNT(*) AS total', false)
                             ->group_by('status')->get('tenants')->result();

        $this->out('Businesses by status:');
        foreach ($tenants as $row) {
            $this->out('  ' . str_pad($row->status, 14) . $row->total);
        }

        $queue = $this->ll->select('status, COUNT(*) AS total', false)
                          ->group_by('status')->get('provisioning_queue')->result();

        $this->out('');
        $this->out('Provisioning queue:');
        if (empty($queue)) {
            $this->out('  empty');
        }
        foreach ($queue as $row) {
            $this->out('  ' . str_pad($row->status, 14) . $row->total);
        }

        $trials = $this->ll->query(
            'SELECT COUNT(*) AS total FROM tenants'
            . ' WHERE status = \'active\' AND trial_ends IS NOT NULL'
            . ' AND trial_ends BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 14 DAY)'
        )->row();

        $this->out('');
        $this->out('Trials ending in the next 14 days: ' . (int) $trials->total);
    }

    /**
     * @param string $text
     */
    private function out($text = '')
    {
        echo $text . PHP_EOL;
    }
}
