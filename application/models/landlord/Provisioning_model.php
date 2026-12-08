<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Provisioning queue and log (landlord tier).
 *
 * Provisioning is the one platform operation that can half-succeed: a database
 * created but not seeded is a business that must be VISIBLE AS BROKEN, not
 * absent. The queue row (claimable, retryable, with `last_error`) and the step
 * log (started → succeeded/failed, with duration) are copied from the PaySync
 * reference, which learned both from a real fleet.
 *
 * S4 only writes the queue row and reads it back; the S5 worker claims and runs
 * it. Having the row already there is what makes the console sentence "queued
 * for provisioning" true.
 */
class Provisioning_model extends CI_Model
{
    /** @var CI_DB_driver */
    protected $ll;

    public function __construct()
    {
        parent::__construct();
        $this->ll = $this->load->database('landlord', TRUE);
    }

    /**
     * Queue one business for provisioning.
     *
     * @param int $tenant_id
     * @return int queue row id
     */
    public function enqueue($tenant_id)
    {
        $now = date('Y-m-d H:i:s');

        $this->ll->insert('provisioning_queue', array(
            'tenant_id'        => (int) $tenant_id,
            'status'           => 'queued',
            'attempts'         => 0,
            'available_at'     => $now,
            'created_datetime' => $now,
            'updated_datetime' => $now,
        ));

        return (int) $this->ll->insert_id();
    }

    /**
     * Latest queue row for a business (the detail page shows its state).
     *
     * @param int $tenant_id
     * @return object|null
     */
    public function queue_for($tenant_id)
    {
        return $this->ll
            ->where('tenant_id', (int) $tenant_id)
            ->order_by('id', 'DESC')
            ->limit(1)
            ->get('provisioning_queue')
            ->row();
    }

    /**
     * The tenant's provisioning story, oldest first (what the timeline renders).
     *
     * @param int $tenant_id
     * @param int $limit
     * @return object[]
     */
    public function log_for($tenant_id, $limit = 30)
    {
        return $this->ll
            ->where('tenant_id', (int) $tenant_id)
            ->order_by('id', 'ASC')
            ->limit((int) $limit)
            ->get('provisioning_log')
            ->result();
    }

    /**
     * True when a business already has an unfinished job (guards double clicks).
     *
     * @param int $tenant_id
     * @return bool
     */
    public function has_open_job($tenant_id)
    {
        return (int) $this->ll
            ->where('tenant_id', (int) $tenant_id)
            ->where_in('status', array('queued', 'processing'))
            ->count_all_results('provisioning_queue') > 0;
    }
}
