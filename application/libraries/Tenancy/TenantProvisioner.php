<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Tenancy/TenantSchema.php';

/**
 * TenantProvisioner — turns a registry row into a working business (stage S5).
 *
 * The console could already register a business and queue it; nothing consumed
 * the queue, so a "registered" shop was a row with no database. This class is
 * the consumer. It is called by the CLI worker (cron), by the console's
 * "Provision now" action, and once inline by the signup form so a new customer
 * does not wait for a cron tick.
 *
 * THE SHAPE IS PAYSYNC'S (`tenant:create`), deliberately:
 *   - each step logs `started`, then `succeeded`/`failed` WITH A DURATION, so a
 *     half-finished business is visible instead of silent;
 *   - a failure flips nothing else quietly: the tenant gets a status and a
 *     human-readable reason, the queue row keeps `last_error` and retries with
 *     backoff before it is marked failed;
 *   - the last step is a VERIFICATION that the things a shop needs actually
 *     exist (settings, an outlet, an administrator), not just "no exception was
 *     thrown".
 *
 * Steps: create_database → load_schema → migrate → seed_identity → verify →
 *        grant → domain → activate
 */
class TenantProvisioner
{
    /** How many attempts the queue makes before a job is marked failed. */
    const MAX_ATTEMPTS = 3;

    /** Minutes to wait before a failed job becomes claimable again. */
    const RETRY_MINUTES = 10;

    /** Days of free use a newly provisioned business receives. */
    const TRIAL_DAYS = 14;

    /** Tables a usable shop must have. */
    const REQUIRED_TABLES = array(
        'site_setting', 'outlets', 'users', 'roles', 'role_permissions',
        'category', 'products', 'inventory', 'customers', 'orders',
        'order_payments', 'customer_ledger', 'payment_method', 'currency',
        'timezones', 'suppliers', 'expenses',
    );

    /** @var CI_Controller */
    private $ci;

    /** @var CI_DB_driver registry */
    private $ll;

    /** @var TenantSchema */
    private $schema;

    public function __construct()
    {
        $this->ci     = &get_instance();
        $this->ll     = $this->ci->load->database('landlord', TRUE);
        $this->schema = new TenantSchema();
    }

    /* ===================================================================== */
    /* Public API                                                            */
    /* ===================================================================== */

    /**
     * Provision one business.
     *
     * @param int    $tenant_id
     * @param string $actor      'system' (cron), 'console:<id>', 'signup'
     * @param array  $override   values the console/signup already collected:
     *                           password_hash, business_type, language
     * @return array{ok:bool,message:string,steps:array,temp_password:string|null,host:string|null,state:string}
     */
    public function run($tenant_id, $actor = 'system', array $override = array())
    {
        $tenant = $this->ll->get_where('tenants', array('id' => (int) $tenant_id))->row();

        if (empty($tenant)) {
            return $this->result(false, 'No such business.', array(), null, null, 'missing');
        }

        if (!preg_match('/^sp_[a-z0-9_]+$/', (string) $tenant->db_name)) {
            $this->queue_failed($tenant->id, 'The stored database name is not safe to use.');

            return $this->result(false, 'The stored database name is not safe to use.',
                array(), null, null, 'invalid');
        }

        // Never re-seed a live business: provisioning wipes and recreates the
        // administrator and outlet, which on a live shop would destroy access.
        // A queued job for a business that is already live is closed, not
        // retried forever.
        if ($tenant->status === 'active' && $this->schema->databaseExists($tenant->db_name)) {
            $this->queue_complete($tenant->id);

            return $this->result(false, 'This business is already live. Provisioning was not run again.',
                array(), null, $this->host_for($tenant), 'active');
        }

        $payload = $this->payload($tenant->id, $override);
        $temp_password = null;

        if (empty($payload['password_hash'])) {
            $temp_password        = $this->temp_password();
            $payload['password_hash'] = md5($temp_password);
        }

        $this->set_tenant($tenant->id, array(
            'status'        => 'provisioning',
            'status_reason' => null,
        ));

        $this->audit('tenant.provisioning_started', $tenant->id,
            'Provisioning started for ' . $tenant->tenant_key . ' (' . $tenant->db_name . ')', $actor);

        $steps = array();

        try {
            $steps[] = $this->step($tenant->id, 'create_database', $actor, function () use ($tenant) {
                $this->schema->createDatabase($tenant->db_name);

                return 'database ' . $tenant->db_name . ' ready';
            });

            $steps[] = $this->step($tenant->id, 'load_schema', $actor, function () use ($tenant) {
                if ($this->schema->tableExists($tenant->db_name, 'site_setting')) {
                    return 'base schema already present';
                }

                $dump = FCPATH . 'docker/initdb/02-demo.sql';
                $n    = $this->schema->importFile($tenant->db_name, $dump);

                return 'base schema + reference data (' . $n . ' statements)';
            });

            $steps[] = $this->step($tenant->id, 'migrate', $actor, function () use ($tenant) {
                $report = $this->schema->applyMigrations($tenant->db_name, FCPATH . 'sql/migrations');

                if (empty($report['applied'])) {
                    return 'schema already current (' . $report['already'] . ' migrations recorded)';
                }

                return count($report['applied']) . ' migration(s) applied, '
                     . $report['skipped_statements'] . ' statement(s) already present';
            });

            $steps[] = $this->step($tenant->id, 'seed_identity', $actor, function () use ($tenant, $payload) {
                return $this->seed_identity($tenant, $payload);
            });

            $steps[] = $this->step($tenant->id, 'verify', $actor, function () use ($tenant) {
                return $this->verify($tenant);
            });

            $steps[] = $this->step($tenant->id, 'grant', $actor, function () use ($tenant) {
                $app_user = getenv('SP_DB_USER');
                if ($app_user === false || $app_user === '') {
                    return 'no runtime account configured; skipped';
                }

                $this->schema->grantTo($tenant->db_name, $app_user);

                return 'runtime account ' . $app_user . ' granted';
            });

            $steps[] = $this->step($tenant->id, 'domain', $actor, function () use ($tenant) {
                return $this->attach_domain($tenant);
            });

            $steps[] = $this->step($tenant->id, 'activate', $actor, function () use ($tenant) {
                return $this->activate($tenant);
            });

            $this->queue_complete($tenant->id);

            $host = $this->host_for($tenant);

            $this->audit('tenant.provisioned', $tenant->id,
                'Business live at ' . $host . '; trial until '
                . $this->trial_end($tenant->id), $actor);

            // The password hash has done its job; the queue must not keep it.
            $this->clear_password($tenant->id);

            return $this->result(true,
                'Business provisioned and live at ' . $host . '.',
                $steps, $temp_password, $host, 'active');

        } catch (Throwable $e) {
            $exhausted = $this->queue_failed($tenant->id, $e->getMessage());

            $this->set_tenant($tenant->id, array(
                'status'        => $exhausted ? 'failed' : 'provisioning',
                'status_reason' => $this->trim($e->getMessage(), 190),
            ));

            $this->audit('tenant.provision_failed', $tenant->id,
                'Provisioning failed: ' . $e->getMessage(), $actor);

            return $this->result(false, $e->getMessage(), $steps, $temp_password, null,
                $exhausted ? 'failed' : 'retrying');
        }
    }

    /**
     * Apply migrations to one existing business (used by the console and the
     * worker's `migrate` command).
     *
     * @param int $tenant_id
     * @return array
     */
    public function migrate($tenant_id)
    {
        $tenant = $this->ll->get_where('tenants', array('id' => (int) $tenant_id))->row();

        if (empty($tenant)) {
            throw new RuntimeException('No such business.');
        }

        if (!$this->schema->databaseExists($tenant->db_name)) {
            throw new RuntimeException('That business has no database yet.');
        }

        return $this->schema->applyMigrations($tenant->db_name, FCPATH . 'sql/migrations');
    }

    /**
     * @param string $db_name
     * @return string[] basenames
     */
    public function pending_migrations($db_name)
    {
        if (!$this->schema->databaseExists($db_name)) {
            return array();
        }

        return $this->schema->pendingMigrations($db_name, FCPATH . 'sql/migrations');
    }

    /**
     * Atomically take the oldest ready job. Shared by the CLI worker and the
     * console so both use ONE claim rule.
     *
     * @return object|null
     */
    public function claim_next()
    {
        $now = date('Y-m-d H:i:s');

        $job = $this->ll->query(
            'SELECT q.id AS queue_id, q.tenant_id, q.attempts, t.tenant_key, t.name'
            . ' FROM provisioning_queue q'
            . ' JOIN tenants t ON t.id = q.tenant_id'
            . ' WHERE q.status = \'queued\''
            . '   AND (q.available_at IS NULL OR q.available_at <= ?)'
            . '   AND t.status IN (\'requested\',\'provisioning\',\'failed\',\'active\')'
            . ' ORDER BY q.id ASC LIMIT 1',
            array($now)
        )->row();

        if (empty($job)) {
            return null;
        }

        // Claim it. If another worker got there first, affected_rows is 0 and we
        // look again rather than running the same job twice.
        $this->ll->where('id', (int) $job->queue_id)
                 ->where('status', 'queued')
                 ->update('provisioning_queue', array(
                     'status'           => 'processing',
                     'updated_datetime' => $now,
                 ));

        if ($this->ll->affected_rows() < 1) {
            return null;
        }

        return $job;
    }

    /**
     * Claim and provision up to $limit jobs.
     *
     * @param int    $limit
     * @param string $actor
     * @return array[] one result per job, with tenant_key/name/queue_id added
     */
    public function process($limit = 5, $actor = 'worker')
    {
        $limit   = max(1, min(50, (int) $limit));
        $results = array();

        for ($i = 0; $i < $limit; $i++) {
            $job = $this->claim_next();

            if ($job === null) {
                break;
            }

            $result = $this->run((int) $job->tenant_id, $actor);

            $result['tenant_key'] = $job->tenant_key;
            $result['name']       = $job->name;
            $result['queue_id']   = (int) $job->queue_id;

            $results[] = $result;
        }

        return $results;
    }

    /**
     * Put a failed job back in the queue (console "Retry").
     *
     * @param int $tenant_id
     * @return int queue row id
     */
    public function retry($tenant_id)
    {
        $this->ll->where('tenant_id', (int) $tenant_id)
                 ->where_in('status', array('queued', 'processing'))
                 ->update('provisioning_queue', array('status' => 'completed'));

        $this->ll->where('id', (int) $tenant_id)->update('tenants', array(
            'status'           => 'provisioning',
            'status_reason'    => null,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ));

        return $this->enqueue($tenant_id, array());
    }

    /**
     * The provisioning account in use, for the console footer note.
     *
     * @return string
     */
    public function provision_user()
    {
        return $this->schema->user();
    }

    /* ===================================================================== */
    /* Steps                                                                 */
    /* ===================================================================== */

    /**
     * The business's own identity: settings, one outlet, one administrator.
     * Everything else (products, customers, sales) starts empty on purpose.
     *
     * @param object $tenant
     * @param array  $payload
     * @return string
     */
    private function seed_identity($tenant, array $payload)
    {
        $db  = $tenant->db_name;
        $now = date('Y-m-d H:i:s');

        $business_type = isset($payload['business_type']) && $payload['business_type'] !== ''
            ? $payload['business_type'] : 'general_merchant';
        $language = isset($payload['language']) && in_array($payload['language'],
            array('english', 'french', 'arabic'), true) ? $payload['language'] : 'english';

        $name    = $tenant->name;
        $owner   = $tenant->contact_name !== null && $tenant->contact_name !== ''
            ? $tenant->contact_name : 'Owner';
        $email   = $tenant->contact_email !== null && $tenant->contact_email !== ''
            ? $tenant->contact_email : '';
        $phone   = $tenant->contact_phone !== null ? $tenant->contact_phone : '';
        $address = '';

        $primary = isset($payload['primary_color']) && preg_match('/^#[0-9A-Fa-f]{6}$/', $payload['primary_color'])
            ? strtoupper($payload['primary_color']) : '#0F766E';

        /* 1. Settings — the row exists in the base dump. */
        $this->schema->execute($db,
            'UPDATE `site_setting` SET'
            . ' `site_name` = ' . $this->schema->escape($name) . ','
            . ' `site_logo` = ' . $this->schema->escape('logo.jpg') . ','
            . ' `business_type` = ' . $this->schema->escape($business_type) . ','
            . ' `default_language` = ' . $this->schema->escape($language) . ','
            . ' `setup_completed` = 1,'
            . ' `owner_name` = ' . $this->schema->escape($owner) . ','
            . ' `business_phone` = ' . $this->schema->escape($phone) . ','
            . ' `business_address` = ' . $this->schema->escape($address) . ','
            . ' `currency` = ' . $this->schema->escape('NGN') . ','
            . ' `tax` = 0,'
            . ' `multi_outlet` = 0,'
            . ' `ecommerce_enabled` = 0,'
            . ' `default_customer_id` = 0,'
            . ' `primary_color` = ' . $this->schema->escape($primary) . ','
            . ' `updated_user_id` = 1,'
            . ' `updated_datetime` = ' . $this->schema->escape($now)
            . ' WHERE `id` = 1'
        );

        /* 2. Exactly one outlet, named after the business. */
        $this->schema->execute($db, 'DELETE FROM `users`');
        $this->schema->execute($db, 'DELETE FROM `outlets`');

        $outlet_id = $this->schema->insert($db,
            'INSERT INTO `outlets`'
            . ' (`name`,`address`,`contact_number`,`receipt_header`,`receipt_footer`,'
            . '  `created_user_id`,`created_datetime`,`updated_user_id`,`updated_datetime`,`status`)'
            . ' VALUES ('
            . $this->schema->escape($name . ' Main Shop') . ','
            . $this->schema->escape($address) . ','
            . $this->schema->escape($phone) . ','
            . '\'\', ' . $this->schema->escape('<p>Thank you for your patronage</p>') . ','
            . '1, ' . $this->schema->escape($now) . ', 1, ' . $this->schema->escape($now) . ', 1)'
        );

        /* 3. The owner: role 1 (super admin) so nothing is locked away from the
              person paying for the shop. */
        $this->schema->insert($db,
            'INSERT INTO `users`'
            . ' (`fullname`,`email`,`password`,`role_id`,`outlet_id`,'
            . '  `created_user_id`,`created_datetime`,`updated_user_id`,`updated_datetime`,`status`)'
            . ' VALUES ('
            . $this->schema->escape($owner) . ','
            . $this->schema->escape($email !== '' ? $email : $tenant->tenant_key . '@example.invalid') . ','
            . $this->schema->escape($payload['password_hash']) . ','
            . '1, ' . (int) $outlet_id . ','
            . '1, ' . $this->schema->escape($now) . ', 1, ' . $this->schema->escape($now) . ', 1)'
        );

        /* 4. An empty but usable catalogue: one category, no products. */
        $this->schema->execute($db, 'DELETE FROM `products`');
        $this->schema->execute($db, 'DELETE FROM `inventory`');
        $this->schema->execute($db, 'DELETE FROM `category`');

        $this->schema->insert($db,
            'INSERT INTO `category`'
            . ' (`name`,`created_user_id`,`created_datetime`,`updated_user_id`,`updated_datetime`,'
            . '  `status`,`track_inventory`)'
            . ' VALUES (' . $this->schema->escape('General') . ', 1, '
            . $this->schema->escape($now) . ', 1, ' . $this->schema->escape($now) . ', 1, 1)'
        );

        return 'settings, outlet #' . $outlet_id . ', administrator and one category';
    }

    /**
     * @param object $tenant
     * @return string
     */
    private function verify($tenant)
    {
        $missing = array();

        foreach (self::REQUIRED_TABLES as $table) {
            if (!$this->schema->tableExists($tenant->db_name, $table)) {
                $missing[] = $table;
            }
        }

        if ($missing) {
            throw new RuntimeException('Tables missing after provisioning: ' . implode(', ', $missing));
        }

        if ($this->schema->count($tenant->db_name, 'site_setting') !== 1) {
            throw new RuntimeException('The business must have exactly one settings row.');
        }

        if ($this->schema->count($tenant->db_name, 'users') < 1) {
            throw new RuntimeException('No administrator account was created.');
        }

        $outlets = $this->schema->count($tenant->db_name, 'outlets');
        if ($outlets < 1) {
            throw new RuntimeException('No outlet was created.');
        }

        return count(self::REQUIRED_TABLES) . ' tables verified, 1 settings row, '
             . $outlets . ' outlet, administrator present';
    }

    /**
     * The business's own address, created once.
     *
     * @param object $tenant
     * @return string
     */
    private function attach_domain($tenant)
    {
        $host = $this->host_for($tenant);
        if ($host === '') {
            return 'no base domain configured; add the hostname manually';
        }

        $exists = $this->ll->where('host', $host)->count_all_results('tenant_domains');
        if ($exists < 1) {
            $this->ll->insert('tenant_domains', array(
                'tenant_id'        => (int) $tenant->id,
                'host'             => $host,
                'is_primary'       => 1,
                'created_datetime' => date('Y-m-d H:i:s'),
            ));
        }

        return $host;
    }

    /**
     * @param object $tenant
     * @return string
     */
    private function activate($tenant)
    {
        $trial = $this->trial_end($tenant->id);
        $now   = date('Y-m-d H:i:s');

        $this->ll->where('id', (int) $tenant->id)->update('tenants', array(
            'status'           => 'active',
            'status_reason'    => null,
            'provisioned_at'   => $now,
            'trial_ends'       => $trial,
            'updated_datetime' => $now,
        ));

        return 'live; trial until ' . $trial;
    }

    /* ===================================================================== */
    /* Queue + registry plumbing                                             */
    /* ===================================================================== */

    /**
     * Run one logged step. Started → succeeded/failed, with a duration.
     *
     * @param int      $tenant_id
     * @param string   $name
     * @param string   $actor
     * @param callable $work returns a human-readable detail string
     * @return array
     */
    private function step($tenant_id, $name, $actor, $work)
    {
        $started = microtime(true);

        $log_id = $this->log($tenant_id, $name, 'started', null, $actor, null);

        try {
            $detail   = $work();
            $duration = (int) round((microtime(true) - $started) * 1000);

            $this->log_update($log_id, 'succeeded', $detail, $duration);

            return array('step' => $name, 'status' => 'succeeded',
                         'detail' => $detail, 'duration_ms' => $duration);

        } catch (Throwable $e) {
            $duration = (int) round((microtime(true) - $started) * 1000);
            $this->log_update($log_id, 'failed', $e->getMessage(), $duration);

            throw $e;
        }
    }

    private function log($tenant_id, $step, $status, $message, $actor, $duration)
    {
        $this->ll->insert('provisioning_log', array(
            'tenant_id'        => (int) $tenant_id,
            'step'             => (string) $step,
            'status'           => $status,
            'message'          => $message === null ? null : $this->trim($message, 255),
            'actor'            => $this->trim((string) $actor, 100),
            'duration_ms'      => $duration,
            'created_datetime' => date('Y-m-d H:i:s'),
        ));

        return (int) $this->ll->insert_id();
    }

    private function log_update($log_id, $status, $message, $duration)
    {
        $this->ll->where('id', (int) $log_id)->update('provisioning_log', array(
            'status'      => $status,
            'message'     => $message === null ? null : $this->trim($message, 255),
            'duration_ms' => $duration,
        ));
    }

    /**
     * Mark the latest open job complete.
     *
     * @param int $tenant_id
     */
    private function queue_complete($tenant_id)
    {
        $row = $this->open_job($tenant_id);
        if (empty($row)) {
            return;
        }

        $this->ll->where('id', (int) $row->id)->update('provisioning_queue', array(
            'status'           => 'completed',
            'last_error'       => null,
            'payload'          => null,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ));
    }

    /**
     * Record a failure and decide whether the job is retried or finished.
     *
     * @param int    $tenant_id
     * @param string $error
     * @return bool true when attempts are exhausted
     */
    private function queue_failed($tenant_id, $error)
    {
        $row = $this->open_job($tenant_id);
        if (empty($row)) {
            $this->enqueue($tenant_id, array());
            $row = $this->open_job($tenant_id);
        }

        $attempts  = (int) $row->attempts + 1;
        $exhausted = $attempts >= self::MAX_ATTEMPTS;

        $this->ll->where('id', (int) $row->id)->update('provisioning_queue', array(
            'status'           => $exhausted ? 'failed' : 'queued',
            'attempts'         => $attempts,
            'last_error'       => $this->trim($error, 255),
            'available_at'     => $exhausted ? null : date('Y-m-d H:i:s', time() + (self::RETRY_MINUTES * 60)),
            'updated_datetime' => date('Y-m-d H:i:s'),
        ));

        return $exhausted;
    }

    /**
     * @param int $tenant_id
     * @return object|null
     */
    private function open_job($tenant_id)
    {
        return $this->ll
            ->where('tenant_id', (int) $tenant_id)
            ->where_in('status', array('queued', 'processing'))
            ->order_by('id', 'DESC')
            ->limit(1)
            ->get('provisioning_queue')
            ->row();
    }

    /**
     * Queue a business that has none (used when a job row was lost).
     *
     * @param int   $tenant_id
     * @param array $payload
     * @return int
     */
    public function enqueue($tenant_id, array $payload = array())
    {
        $now = date('Y-m-d H:i:s');

        $this->ll->insert('provisioning_queue', array(
            'tenant_id'        => (int) $tenant_id,
            'status'           => 'queued',
            'attempts'         => 0,
            'available_at'     => $now,
            'last_error'       => null,
            'payload'          => $payload ? json_encode($payload) : null,
            'created_datetime' => $now,
            'updated_datetime' => $now,
        ));

        return (int) $this->ll->insert_id();
    }

    /**
     * Values the signup form / console collected, newest job first.
     *
     * @param int   $tenant_id
     * @param array $override
     * @return array
     */
    private function payload($tenant_id, array $override = array())
    {
        $json    = null;
        $pending = $this->open_job($tenant_id);

        if ($pending && isset($pending->payload) && $pending->payload !== null) {
            $json = json_decode($pending->payload, true);
        }

        if (!is_array($json)) {
            // A completed job's payload is cleared, so look one row back.
            $last = $this->ll->where('tenant_id', (int) $tenant_id)
                              ->order_by('id', 'DESC')->limit(1)
                              ->get('provisioning_queue')->row();
            if ($last && isset($last->payload) && $last->payload !== null) {
                $decoded = json_decode($last->payload, true);
                $json    = is_array($decoded) ? $decoded : null;
            }
        }

        return array_merge(is_array($json) ? $json : array(), $override);
    }

    /**
     * @param int $tenant_id
     */
    private function clear_password($tenant_id)
    {
        $row = $this->ll->where('tenant_id', (int) $tenant_id)
                        ->order_by('id', 'DESC')->limit(1)
                        ->get('provisioning_queue')->row();

        if (empty($row) || empty($row->payload)) {
            return;
        }

        $payload = json_decode($row->payload, true);
        if (!is_array($payload)) {
            return;
        }

        unset($payload['password_hash']);

        $this->ll->where('id', (int) $row->id)->update('provisioning_queue', array(
            'payload' => $payload ? json_encode($payload) : null,
        ));
    }

    /**
     * @param int   $tenant_id
     * @param array $fields
     */
    private function set_tenant($tenant_id, array $fields)
    {
        $fields['updated_datetime'] = date('Y-m-d H:i:s');

        $this->ll->where('id', (int) $tenant_id)->update('tenants', $fields);
    }

    /**
     * @param string $action
     * @param int    $tenant_id
     * @param string $detail
     * @param string $actor
     */
    private function audit($action, $tenant_id, $detail, $actor)
    {
        $this->ll->insert('landlord_audit', array(
            'actor_id'         => 0,
            'actor_email'      => $this->trim((string) $actor, 190),
            'action'           => $action,
            'target_type'      => 'tenant',
            'target_id'        => (int) $tenant_id,
            'detail'           => $detail,
            'ip'               => isset($_SERVER['REMOTE_ADDR']) ? $this->trim((string) $_SERVER['REMOTE_ADDR'], 45) : '',
            'user_agent'       => '',
            'created_datetime' => date('Y-m-d H:i:s'),
        ));
    }

    /* ===================================================================== */
    /* Small helpers                                                         */
    /* ===================================================================== */

    /**
     * @param object $tenant
     * @return string hostname without scheme
     */
    private function host_for($tenant)
    {
        $base = getenv('SP_BASE_DOMAIN');
        if ($base === false || $base === '') {
            return '';
        }

        return $tenant->tenant_key . '.' . strtolower(trim($base, '.'));
    }

    /**
     * @param int $tenant_id
     * @return string Y-m-d
     */
    private function trial_end($tenant_id)
    {
        $row = $this->ll->select('trial_ends')->where('id', (int) $tenant_id)->get('tenants')->row();

        if (!empty($row) && !empty($row->trial_ends)) {
            return $row->trial_ends;
        }

        return date('Y-m-d', strtotime('+' . self::TRIAL_DAYS . ' days'));
    }

    /**
     * A one-time password for a console-registered business whose owner has not
     * chosen one. Returned to the operator once, never stored in plain text.
     *
     * @return string
     */
    private function temp_password()
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $out      = '';

        for ($i = 0; $i < 10; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $out;
    }

    /**
     * @param bool        $ok
     * @param string      $message
     * @param array       $steps
     * @param string|null $temp_password
     * @param string|null $host
     * @param string      $state
     * @return array
     */
    private function result($ok, $message, array $steps, $temp_password, $host, $state)
    {
        return array(
            'ok'            => (bool) $ok,
            'message'       => (string) $message,
            'steps'         => $steps,
            'temp_password' => $temp_password,
            'host'          => $host,
            'state'         => $state,
        );
    }

    /**
     * @param string $value
     * @param int    $limit
     * @return string
     */
    private function trim($value, $limit)
    {
        $value = (string) $value;

        return strlen($value) > $limit ? substr($value, 0, $limit) : $value;
    }
}
