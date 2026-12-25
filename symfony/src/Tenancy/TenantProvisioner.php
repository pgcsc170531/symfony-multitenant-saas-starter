<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Repository\LandlordAuditRepository;
use App\Repository\LandlordProvisioningRepository;
use App\Repository\LandlordTenantRepository;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * F7.3 — turns a registry row into a working business.
 *
 * Port of `application/libraries/Tenancy/TenantProvisioner.php` (stage S5).
 * The console could already register a business and queue it; nothing consumed
 * the queue, so a "registered" shop was a row with no database. This class is
 * the consumer. It is called by the CLI worker (`app:tenant:work`), by the
 * console's "Provision now" action and, later, by the signup form.
 *
 * THE SHAPE IS PAYSYNC'S (`tenant:create`), deliberately:
 *   - each step logs `started`, then `succeeded`/`failed` WITH A DURATION, so a
 *     half-finished business is visible instead of silent;
 *   - a failure flips nothing else quietly: the tenant gets a status and a
 *     human-readable reason in the log, the queue row keeps `last_error` and
 *     retries with backoff before it is marked failed;
 *   - the last checks are a VERIFICATION that the things a shop needs actually
 *     exist (settings, an outlet, an administrator), not "no exception was
 *     thrown".
 *
 * Steps: create_database → load_schema → migrate → seed_identity → verify →
 *        grant → domain → activate
 */
final class TenantProvisioner
{
    /** How many attempts the queue makes before a job is marked failed. */
    public const MAX_ATTEMPTS = 3;

    /** Minutes to wait before a failed job becomes claimable again. */
    public const RETRY_MINUTES = 10;

    /** Days of free use a newly provisioned business receives. */
    public const TRIAL_DAYS = 14;

    /** Tables a usable shop must have. */
    public const REQUIRED_TABLES = [
        'site_setting', 'outlets', 'users', 'roles', 'role_permissions',
        'category', 'products', 'inventory', 'customers', 'orders',
        'order_payments', 'customer_ledger', 'payment_method', 'currency',
        'timezones', 'suppliers', 'expenses',
    ];

    public function __construct(
        private readonly Registry $registry,
        private readonly TenantSchema $schema,
        private readonly LandlordTenantRepository $tenants,
        private readonly LandlordProvisioningRepository $queue,
        private readonly LandlordAuditRepository $audit,
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
        #[Autowire('%env(SP_DB_USER)%')] private readonly string $runtimeUser,
    ) {
    }

    /* ===================================================================== */
    /* Public API                                                            */
    /* ===================================================================== */

    /**
     * Provision one business.
     *
     * @param string               $actor    'system' (cron), 'console:<id>', 'signup'
     * @param array<string,mixed>  $override password_hash, business_type, language
     *
     * @return array{ok:bool,message:string,steps:array,state:string,host:?string,temp_password:?string}
     */
    public function run(int $tenantId, string $actor = 'system', array $override = []): array
    {
        $tenant = $this->tenants->get($tenantId);

        if ($tenant === null) {
            return $this->result(false, 'No such business.', [], 'missing');
        }

        $dbName = (string) $tenant['db_name'];

        if (preg_match('/^[a-z0-9_]+$/', $dbName) !== 1) {
            $this->queueFailed($tenantId, 'The stored database name is not safe to use.');

            return $this->result(false, 'The stored database name is not safe to use.', [], 'invalid');
        }

        // Never re-seed a live business: provisioning wipes and recreates the
        // administrator and the outlet, which on a live shop would destroy
        // access. A queued job for a business that is already live is closed,
        // not retried forever.
        if ((string) $tenant['status'] === 'active' && $this->schema->databaseExists($dbName)) {
            $this->queueComplete($tenantId);

            return $this->result(
                false,
                'This business is already live. Provisioning was not run again.',
                [],
                'active',
                $this->hostFor($tenant)
            );
        }

        $identity = $override;
        $tempPassword = null;

        if (empty($identity['password_hash'])) {
            $tempPassword = $this->tempPassword();
            $identity['password_hash'] = md5($tempPassword);
        }

        $this->setTenant($tenantId, ['status' => 'provisioning']);

        $this->audit(
            'tenant.provisioning_started',
            $tenantId,
            'Provisioning started for ' . $tenant['tenant_key'] . ' (' . $dbName . ')',
            $actor
        );

        $steps = [];

        try {
            $steps[] = $this->step($tenantId, 'create_database', $actor, function () use ($dbName): string {
                $this->schema->createDatabase($dbName);

                return 'database ' . $dbName . ' ready';
            });

            $steps[] = $this->step($tenantId, 'load_schema', $actor, function () use ($dbName): string {
                if ($this->schema->tableExists($dbName, 'site_setting')) {
                    return 'base schema already present';
                }

                $statements = $this->schema->importFile($dbName, $this->schema->baseDump());
                $cleared = $this->schema->purgeBusinessRows($dbName);

                return 'base schema + reference data (' . $statements
                    . ' statements), ' . $cleared . ' sample row(s) cleared';
            });

            $steps[] = $this->step($tenantId, 'migrate', $actor, function () use ($dbName): string {
                $report = $this->schema->applyMigrations($dbName, $this->schema->migrationsDir());

                if ($report['applied'] === []) {
                    return 'schema already current (' . $report['already'] . ' migrations recorded)';
                }

                return \count($report['applied']) . ' migration(s) applied, '
                    . $report['skipped_statements'] . ' statement(s) already present';
            });

            $steps[] = $this->step($tenantId, 'seed_identity', $actor, function () use ($tenant, $dbName, $identity): string {
                return $this->seedIdentity($tenant, $dbName, $identity);
            });

            $steps[] = $this->step($tenantId, 'verify', $actor, function () use ($dbName): string {
                return $this->verify($dbName);
            });

            $steps[] = $this->step($tenantId, 'grant', $actor, function () use ($dbName): string {
                if ($this->runtimeUser === '') {
                    return 'no runtime account configured; skipped';
                }

                $this->schema->grantTo($dbName, $this->runtimeUser);

                return 'runtime account ' . $this->runtimeUser . ' granted';
            });

            $steps[] = $this->step($tenantId, 'domain', $actor, function () use ($tenant): string {
                return $this->attachDomain($tenant);
            });

            $steps[] = $this->step($tenantId, 'activate', $actor, function () use ($tenantId): string {
                return $this->activate($tenantId);
            });

            $this->queueComplete($tenantId);

            $host = $this->hostFor($tenant);
            $pending = $this->trialDays($tenantId) <= 0;

            $this->audit(
                'tenant.provisioned',
                $tenantId,
                'Business live at ' . $host
                    . ($pending
                        ? '; awaiting the first payment'
                        : '; trial until ' . $this->trialEnd($tenantId)),
                $actor
            );

            return $this->result(
                true,
                'Business provisioned and live at ' . $host . '.',
                $steps,
                $pending ? 'pending_activation' : 'active',
                $host,
                $tempPassword
            );
        } catch (\Throwable $e) {
            $exhausted = $this->queueFailed($tenantId, $e->getMessage());

            $this->setTenant($tenantId, ['status' => $exhausted ? 'failed' : 'provisioning']);

            $this->audit('tenant.provision_failed', $tenantId, 'Provisioning failed: ' . $e->getMessage(), $actor);

            return $this->result(
                false,
                $e->getMessage(),
                $steps,
                $exhausted ? 'failed' : 'retrying',
                null,
                $tempPassword
            );
        }
    }

    /**
     * Atomically take the oldest ready job. Shared by the CLI worker and the
     * console so both use ONE claim rule.
     *
     * @return array<string,mixed>|null
     */
    public function claimNext(): ?array
    {
        $db = $this->db();
        $now = date('Y-m-d H:i:s');

        $job = $db->fetchAssociative(
            "SELECT q.id AS queue_id, q.tenant_id, q.attempts, q.payload, t.tenant_key, t.name"
            . ' FROM provisioning_queue q'
            . ' JOIN tenants t ON t.id = q.tenant_id'
            . " WHERE q.status = 'queued'"
            . '   AND (q.available_at IS NULL OR q.available_at <= ?)'
            . "   AND t.status IN ('requested','provisioning','failed')"
            . ' ORDER BY q.id ASC LIMIT 1',
            [$now]
        );

        if ($job === false) {
            return null;
        }

        // Claim it. If another worker got there first the update touches no row
        // and we report nothing rather than running the same job twice.
        $claimed = $db->executeStatement(
            "UPDATE provisioning_queue SET status = 'processing', updated_datetime = ?"
            . " WHERE id = ? AND status = 'queued'",
            [$now, (int) $job['queue_id']]
        );

        return $claimed < 1 ? null : $job;
    }

    /**
     * Claim and provision up to `$limit` jobs.
     *
     * @return array<int,array<string,mixed>> one result per job
     */
    public function process(int $limit = 5, string $actor = 'worker'): array
    {
        $limit = max(1, min(50, $limit));
        $results = [];

        for ($i = 0; $i < $limit; $i++) {
            $job = $this->claimNext();

            if ($job === null) {
                break;
            }

            // A signup queued by /signup carries the owner's chosen password
            // and shop type (migration 009). Applying it here is what stops the
            // worker from inventing a temporary password for a shop its owner
            // is already waiting for.
            $override = [];

            if (!empty($job['payload'])) {
                $decoded = json_decode((string) $job['payload'], true);
                $override = \is_array($decoded) ? $decoded : [];
            }

            $result = $this->run((int) $job['tenant_id'], $actor, $override);
            $result['tenant_key'] = (string) $job['tenant_key'];
            $result['name'] = (string) $job['name'];
            $result['queue_id'] = (int) $job['queue_id'];

            $results[] = $result;
        }

        return $results;
    }

    /**
     * Apply migrations to one existing business.
     *
     * @return array{applied:string[],skipped_statements:int,already:int,detail:array}
     */
    public function migrate(int $tenantId): array
    {
        $tenant = $this->tenants->get($tenantId);

        if ($tenant === null) {
            throw new TenantSchemaException('No such business.');
        }

        $dbName = (string) $tenant['db_name'];

        if (!$this->schema->databaseExists($dbName)) {
            throw new TenantSchemaException('That business has no database yet.');
        }

        return $this->schema->applyMigrations($dbName, $this->schema->migrationsDir());
    }

    /** @return string[] migration basenames this business has not seen */
    public function pendingMigrations(int $tenantId): array
    {
        $tenant = $this->tenants->get($tenantId);

        if ($tenant === null || !$this->schema->databaseExists((string) $tenant['db_name'])) {
            return [];
        }

        return $this->schema->pendingMigrations((string) $tenant['db_name'], $this->schema->migrationsDir());
    }

    /**
     * Put a failed business back in the queue (console "Retry").
     */
    public function retry(int $tenantId): int
    {
        $this->db()->executeStatement(
            "UPDATE provisioning_queue SET status = 'completed', updated_datetime = ?"
            . " WHERE tenant_id = ? AND status IN ('queued','processing')",
            [date('Y-m-d H:i:s'), $tenantId]
        );

        $this->setTenant($tenantId, ['status' => 'provisioning']);

        return $this->queue->enqueue($tenantId);
    }

    /** The provisioning account in use, for the console footer note. */
    public function provisionUser(): string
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
     * @param array<string,mixed> $tenant
     * @param array<string,mixed> $identity password_hash, business_type, language
     */
    private function seedIdentity(array $tenant, string $dbName, array $identity): string
    {
        $now = date('Y-m-d H:i:s');

        $businessType = (string) ($identity['business_type'] ?? 'general_merchant');
        $language = \in_array((string) ($identity['language'] ?? ''), ['english', 'french', 'arabic'], true)
            ? (string) $identity['language']
            : 'english';

        $name = (string) $tenant['name'];
        $owner = trim((string) ($tenant['contact_name'] ?? '')) !== ''
            ? (string) $tenant['contact_name']
            : 'Owner';
        $email = trim((string) ($tenant['contact_email'] ?? '')) !== ''
            ? (string) $tenant['contact_email']
            : (string) $tenant['tenant_key'] . '@example.invalid';
        $phone = (string) ($tenant['contact_phone'] ?? '');
        $address = '';

        $primary = (string) ($identity['primary_color'] ?? '#0F766E');

        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $primary) !== 1) {
            $primary = '#0F766E';
        }

        /* 1. Settings — the row exists in the base dump. */
        $settings = [
            'site_name' => $name,
            'site_logo' => 'logo.jpg',
            'business_type' => $businessType,
            'default_language' => $language,
            'setup_completed' => 1,
            'owner_name' => $owner,
            'business_phone' => $phone,
            'business_address' => $address,
            'currency' => 'NGN',
            'tax' => 0,
            'multi_outlet' => 0,
            'ecommerce_enabled' => 0,
            'default_customer_id' => 0,
            'primary_color' => strtoupper($primary),
            'updated_user_id' => 1,
            'updated_datetime' => $now,
        ];

        // db_upgrade_044 added primary_color: a business migrated from an older
        // schema must still provision, so a column that is not there is skipped
        // rather than fatal.
        $settings = array_filter(
            $settings,
            fn (string $column): bool => $this->schema->hasColumn($dbName, 'site_setting', $column),
            ARRAY_FILTER_USE_KEY
        );

        $sets = [];
        $params = [];

        foreach ($settings as $column => $value) {
            $sets[] = '`' . $column . '` = ?';
            $params[] = $value;
        }

        $this->schema->execute(
            $dbName,
            'UPDATE `site_setting` SET ' . implode(', ', $sets) . ' WHERE `id` = 1',
            $params
        );

        /* 2. Exactly one outlet, named after the business. */
        $outletId = $this->schema->insert(
            $dbName,
            'INSERT INTO `outlets`'
            . ' (`name`,`address`,`contact_number`,`receipt_header`,`receipt_footer`,'
            . '  `created_user_id`,`created_datetime`,`updated_user_id`,`updated_datetime`,`status`)'
            . ' VALUES (?, ?, ?, ?, ?, 1, ?, 1, ?, 1)',
            [
                $name . ' Main Shop',
                $address,
                $phone,
                '',
                '<p>Thank you for your patronage</p>',
                $now,
                $now,
            ]
        );

        /* 3. The owner: role 1 (super admin) so nothing is locked away from the
              person paying for the shop. */
        $this->schema->insert(
            $dbName,
            'INSERT INTO `users`'
            . ' (`fullname`,`email`,`password`,`role_id`,`outlet_id`,'
            . '  `created_user_id`,`created_datetime`,`updated_user_id`,`updated_datetime`,`status`)'
            . ' VALUES (?, ?, ?, 1, ?, 1, ?, 1, ?, 1)',
            [
                $owner,
                $email,
                (string) $identity['password_hash'],
                $outletId,
                $now,
                $now,
            ]
        );

        /* 4. An empty but usable catalogue: one category, no products.

            A delivery agency (10) has no till, no stock and no catalogue: what it
            needs instead is the two tables its own portal reads — its riders and its
            jobs. */
        if ((string) ($tenant['kind'] ?? 'business') === 'agency') {
            return $this->seedAgency($dbName, $now);
        }

        $this->schema->insert(
            $dbName,
            'INSERT INTO `category`'
            . ' (`name`,`created_user_id`,`created_datetime`,`updated_user_id`,`updated_datetime`,'
            . '  `status`,`track_inventory`)'
            . ' VALUES (?, 1, ?, 1, ?, 1, 1)',
            ['General', $now, $now]
        );

        return 'settings, outlet #' . $outletId . ', administrator and one category';
    }

    /**
     * 10 — the two tables an agency's own portal reads. Everything else it uses
     * (settings, the owner login, the subscription desk) is the same base schema
     * a shop gets, so auth and billing need no second implementation.
     */
    private function seedAgency(string $dbName, string $now): string
    {
        $this->schema->execute(
            $dbName,
            'CREATE TABLE IF NOT EXISTS `riders` ('
            . ' `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,'
            . ' `fullname` VARCHAR(120) NOT NULL,'
            . ' `phone` VARCHAR(40) NULL,'
            . ' `active` TINYINT(1) NOT NULL DEFAULT 1,'
            . ' `created_datetime` DATETIME NOT NULL,'
            . ' PRIMARY KEY (`id`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $this->schema->execute(
            $dbName,
            'CREATE TABLE IF NOT EXISTS `jobs` ('
            . ' `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,'
            . ' `request_id` INT UNSIGNED NOT NULL,'
            . ' `order_number` VARCHAR(30) NOT NULL,'
            . ' `shop_tenant_id` INT UNSIGNED NOT NULL,'
            . ' `shop_key` VARCHAR(40) NOT NULL,'
            . ' `city` VARCHAR(120) NOT NULL,'
            . ' `area` VARCHAR(160) NOT NULL,'
            . ' `fee` DECIMAL(12,2) NOT NULL DEFAULT 0.00,'
            . ' `rider_id` INT UNSIGNED NULL,'
            . ' `status` ENUM(\'accepted\',\'picked\',\'delivered\',\'failed\') NOT NULL DEFAULT \'accepted\','
            . ' `note` VARCHAR(255) NULL,'
            . ' `accepted_at` DATETIME NULL,'
            . ' `picked_at` DATETIME NULL,'
            . ' `delivered_at` DATETIME NULL,'
            . ' `created_datetime` DATETIME NOT NULL,'
            . ' `updated_datetime` DATETIME NULL,'
            . ' PRIMARY KEY (`id`),'
            . ' UNIQUE KEY `uq_request` (`request_id`),'
            . ' KEY `ix_status` (`status`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        unset($now);

        return 'agency portal tables (riders, jobs) ready';
    }

    private function verify(string $dbName): string
    {
        $missing = [];

        foreach (self::REQUIRED_TABLES as $table) {
            if (!$this->schema->tableExists($dbName, $table)) {
                $missing[] = $table;
            }
        }

        if ($missing !== []) {
            throw new TenantSchemaException('Tables missing after provisioning: ' . implode(', ', $missing));
        }

        if ($this->schema->count($dbName, 'site_setting') !== 1) {
            throw new TenantSchemaException('The business must have exactly one settings row.');
        }

        if ($this->schema->count($dbName, 'users') < 1) {
            throw new TenantSchemaException('No administrator account was created.');
        }

        $outlets = $this->schema->count($dbName, 'outlets');

        if ($outlets < 1) {
            throw new TenantSchemaException('No outlet was created.');
        }

        return \count(self::REQUIRED_TABLES) . ' tables verified, 1 settings row, '
            . $outlets . ' outlet, administrator present';
    }

    /**
     * The business's own address, created once.
     *
     * @param array<string,mixed> $tenant
     */
    private function attachDomain(array $tenant): string
    {
        $host = $this->hostFor($tenant);

        if ($host === '') {
            return 'no base domain configured; add the hostname manually';
        }

        $exists = (int) $this->db()->fetchOne('SELECT COUNT(*) FROM tenant_domains WHERE host = ?', [$host]);

        if ($exists < 1) {
            $this->db()->insert('tenant_domains', [
                'tenant_id' => (int) $tenant['id'],
                'host' => $host,
                'is_primary' => 1,
                'created_datetime' => date('Y-m-d H:i:s'),
            ]);
        }

        return $host;
    }

    private function activate(int $tenantId): string
    {
        // No trial granted (the console's register form can say so): the shop
        // exists and its owner can sign in and read the Subscription desk, but
        // it may not trade until the first period is paid. The billing ladder
        // turns it on (billing.activate) the moment money arrives.
        if ($this->trialDays($tenantId) <= 0) {
            $this->setTenant($tenantId, [
                'status' => 'pending_activation',
                'trial_ends' => null,
            ]);

            return 'live; awaiting the first payment';
        }

        $trial = $this->trialEnd($tenantId);

        $this->setTenant($tenantId, [
            'status' => 'active',
            'trial_ends' => $trial,
        ]);

        return 'live; trial until ' . $trial;
    }

    /* ===================================================================== */
    /* Queue + registry plumbing                                             */
    /* ===================================================================== */

    /**
     * Run one logged step: started → succeeded/failed, with a duration.
     *
     * @param callable():string $work returns a human-readable detail string
     *
     * @return array{step:string,status:string,detail:string,duration_ms:int}
     */
    private function step(int $tenantId, string $name, string $actor, callable $work): array
    {
        $started = microtime(true);
        $logId = $this->log($tenantId, $name, 'started', null, $actor, null);

        try {
            $detail = (string) $work();
            $duration = (int) round((microtime(true) - $started) * 1000);

            $this->logUpdate($logId, 'succeeded', $detail, $duration);

            return ['step' => $name, 'status' => 'succeeded', 'detail' => $detail, 'duration_ms' => $duration];
        } catch (\Throwable $e) {
            $duration = (int) round((microtime(true) - $started) * 1000);
            $this->logUpdate($logId, 'failed', $e->getMessage(), $duration);

            throw $e;
        }
    }

    private function log(int $tenantId, string $step, string $status, ?string $message, string $actor, ?int $duration): int
    {
        $this->db()->insert('provisioning_log', [
            'tenant_id' => $tenantId,
            'step' => substr($step, 0, 80),
            'status' => $status,
            'message' => $message === null ? null : $this->trim($message, 255),
            'actor' => $this->trim($actor, 100),
            'duration_ms' => $duration,
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db()->lastInsertId();
    }

    private function logUpdate(int $logId, string $status, ?string $message, int $duration): void
    {
        $this->db()->update('provisioning_log', [
            'status' => $status,
            'message' => $message === null ? null : $this->trim($message, 255),
            'duration_ms' => $duration,
        ], ['id' => $logId]);
    }

    /** Mark the latest open job complete. */
    private function queueComplete(int $tenantId): void
    {
        $job = $this->openJob($tenantId);

        if ($job === null) {
            return;
        }

        // The password hash travelled only as far as the shop's own users
        // table; the queue row must not keep it once the job is done.
        $this->db()->update('provisioning_queue', [
            'status' => 'completed',
            'last_error' => null,
            'payload' => null,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => (int) $job['id']]);
    }

    /**
     * Record a failure and decide whether the job is retried or finished.
     *
     * @return bool true when the attempts are exhausted
     */
    private function queueFailed(int $tenantId, string $error): bool
    {
        $job = $this->openJob($tenantId);

        if ($job === null) {
            $this->queue->enqueue($tenantId);
            $job = $this->openJob($tenantId);
        }

        if ($job === null) {
            return true;
        }

        $attempts = (int) $job['attempts'] + 1;
        $exhausted = $attempts >= self::MAX_ATTEMPTS;

        $this->db()->update('provisioning_queue', [
            'status' => $exhausted ? 'failed' : 'queued',
            'attempts' => $attempts,
            'last_error' => $this->trim($error, 255),
            'available_at' => $exhausted ? null : date('Y-m-d H:i:s', time() + (self::RETRY_MINUTES * 60)),
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => (int) $job['id']]);

        return $exhausted;
    }

    /** @return array<string,mixed>|null */
    private function openJob(int $tenantId): ?array
    {
        $row = $this->db()->fetchAssociative(
            "SELECT * FROM provisioning_queue WHERE tenant_id = ? AND status IN ('queued','processing')"
            . ' ORDER BY id DESC LIMIT 1',
            [$tenantId]
        );

        return $row === false ? null : $row;
    }

    /** @param array<string,mixed> $fields */
    private function setTenant(int $tenantId, array $fields): void
    {
        $fields['updated_datetime'] = date('Y-m-d H:i:s');

        $this->db()->update('tenants', $fields, ['id' => $tenantId]);
    }

    private function audit(string $action, int $tenantId, string $detail, string $actor): void
    {
        $this->audit->log(
            $action,
            'tenant',
            $tenantId,
            $detail,
            0,
            $this->trim($actor, 190),
            (string) ($_SERVER['REMOTE_ADDR'] ?? '')
        );
    }

    /* ===================================================================== */
    /* Small helpers                                                         */
    /* ===================================================================== */

    /** @param array<string,mixed> $tenant */
    private function hostFor(array $tenant): string
    {
        $base = strtolower(trim($this->baseDomain, '.'));

        if ($base === '') {
            return '';
        }

        return (string) $tenant['tenant_key'] . '.' . $base;
    }

    /**
     * How many trial days this business was granted.
     *
     * NULL means "the platform default" (TRIAL_DAYS); 0 means no trial at all,
     * which is what lands a business in `pending_activation`.
     */
    private function trialDays(int $tenantId): int
    {
        $tenant = $this->tenants->get($tenantId);

        if ($tenant === null || $tenant['trial_days'] === null) {
            return self::TRIAL_DAYS;
        }

        return max(0, (int) $tenant['trial_days']);
    }

    private function trialEnd(int $tenantId): string
    {
        $tenant = $this->tenants->get($tenantId);

        if ($tenant !== null && !empty($tenant['trial_ends'])) {
            return (string) $tenant['trial_ends'];
        }

        return date('Y-m-d', strtotime('+' . $this->trialDays($tenantId) . ' days'));
    }

    /**
     * A one-time password for a console-registered business whose owner has not
     * chosen one. Returned once, never stored in plain text.
     */
    private function tempPassword(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $out = '';

        for ($i = 0; $i < 10; $i++) {
            $out .= $alphabet[random_int(0, \strlen($alphabet) - 1)];
        }

        return $out;
    }

    /**
     * @param array<int,array<string,mixed>> $steps
     *
     * @return array{ok:bool,message:string,steps:array,state:string,host:?string,temp_password:?string}
     */
    private function result(
        bool $ok,
        string $message,
        array $steps,
        string $state,
        ?string $host = null,
        ?string $tempPassword = null
    ): array {
        return [
            'ok' => $ok,
            'message' => $message,
            'steps' => $steps,
            'state' => $state,
            'host' => $host,
            'temp_password' => $tempPassword,
        ];
    }

    private function trim(string $value, int $limit): string
    {
        return \strlen($value) > $limit ? substr($value, 0, $limit) : $value;
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }
}
