<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Repository\LandlordAuditRepository;
use App\Repository\LandlordPlanRepository;
use App\Repository\LandlordTenantRepository;
use App\Repository\TenantGroupRepository;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * M1 — adopt an existing CI3 business as a tenant (09 §2).
 *
 * The Symfony port reads the same tables the legacy product wrote, so adoption
 * is not a data transformation: it **copies** the customer's database into
 * `sp_<key>`, registers the tenant, runs the additive migration history, copies
 * the customer's files, grants the runtime account, PROVES the copy with an
 * old-vs-new report, and only then makes it live.
 *
 * The source database is never written to. The old install keeps working until
 * the customer's DNS moves (09 §4).
 *
 * Steps, each logged in `provisioning_log` like a provisioning run:
 *   preflight → copy → register → migrate → grant → files → verify → activate
 *
 * `grant` comes before `files` because copying the customer's logo writes to
 * the tenant's own database as the runtime account.
 */
final class TenantAdopter
{
    /** Keys a hosted business may not take (same list as the signup form). */
    private const RESERVED = [
        'www', 'app', 'admin', 'api', 'signup', 'demo', 'help', 'mail', 'ftp',
        'cdn', 'static', 'assets', 'landlord', 'console', 'salepoint', 'worker',
    ];

    /** Tables a source database must have before it can be called Salepoint. */
    private const SOURCE_TABLES = ['site_setting', 'users', 'products', 'orders', 'customers'];

    public function __construct(
        private readonly Registry $registry,
        private readonly TenantSchema $schema,
        private readonly LandlordTenantRepository $tenants,
        private readonly LandlordPlanRepository $plans,
        private readonly LandlordAuditRepository $audit,
        private readonly TenantGroupRepository $groups,
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
        #[Autowire('%env(SP_DB_USER)%')] private readonly string $runtimeUser,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
    ) {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /**
     * Adopt one legacy database.
     *
     * @param array<string,mixed> $options source_db, key, name, email, phone, plan, parent, domain, files_dir, dry_run
     *
     * @return array{ok:bool,message:string,steps:list<array>,report:array,tenant_id:?int,host:?string}
     */
    public function adopt(array $options, string $actor = 'cli'): array
    {
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $steps = [];
        $report = [];

        $source = strtolower(trim((string) ($options['source_db'] ?? '')));
        $key = strtolower(trim((string) ($options['key'] ?? '')));
        $dbName = 'sp_' . str_replace('-', '_', $key);

        /* ---------------------------------------------------------- preflight */
        try {
            $pre = $this->preflight($options, $source, $key, $dbName, $dryRun);
            $steps[] = $this->note('preflight', 'succeeded', $pre['detail'], $actor);
            $report['source'] = $pre['counts'];
        } catch (\Throwable $e) {
            $steps[] = $this->note('preflight', 'failed', $e->getMessage(), $actor);

            return $this->result(false, $e->getMessage(), $steps, [], null, null);
        }

        if ($dryRun) {
            // A dry run reads both sides and changes nothing at all.
            $report['compare'] = $this->compare($source, $this->schema->databaseExists($dbName) ? $dbName : $source);
            $report['dry_run'] = true;

            return $this->result(true, 'Dry run: nothing was copied or registered.', $steps, $report, null, null);
        }

        $tenantId = $pre['tenant_id'];

        try {
            /* ------------------------------------------------------------ copy */
            if ($this->schema->databaseExists($dbName)) {
                $steps[] = $this->note('copy', 'succeeded', 'database ' . $dbName . ' already exists — copied earlier', $actor);
            } else {
                $copied = $this->copyDatabase($source, $dbName);
                $steps[] = $this->note(
                    'copy',
                    'succeeded',
                    $copied['tables'] . ' table(s), ' . $copied['rows'] . ' row(s) copied from ' . $source . ' to ' . $dbName,
                    $actor
                );
            }

            /* -------------------------------------------------------- register */
            if ($tenantId === null) {
                $tenantId = $this->register($options, $dbName, $source);
                $steps[] = $this->note('register', 'succeeded', 'tenant #' . $tenantId . ' registered as ' . $key, $actor);
            } else {
                $steps[] = $this->note('register', 'succeeded', 'tenant #' . $tenantId . ' already registered — resumed', $actor);
            }

            /* --------------------------------------------------------- migrate */
            $migrations = $this->schema->applyMigrations($dbName, $this->schema->migrationsDir());
            $steps[] = $this->note(
                'migrate',
                'succeeded',
                \count($migrations['applied']) . ' migration(s) applied, ' . $migrations['already'] . ' already recorded',
                $actor
            );

            /* ----------------------------------------------------------- grant */
            // Before `files`: copying the logo writes to the tenant's own
            // database as the runtime account, which therefore has to be
            // allowed in first.
            if ($this->runtimeUser === '') {
                $steps[] = $this->note('grant', 'succeeded', 'no runtime account configured; skipped', $actor);
            } else {
                $this->schema->grantTo($dbName, $this->runtimeUser);
                $steps[] = $this->note('grant', 'succeeded', 'runtime account ' . $this->runtimeUser . ' granted on ' . $dbName, $actor);
            }

            /* ----------------------------------------------------------- files */
            $filesDir = trim((string) ($options['files_dir'] ?? ''));
            $files = $this->copyFiles($key, $dbName, $filesDir);
            $steps[] = $this->note('files', 'succeeded', $files, $actor);

            /* ---------------------------------------------------------- verify */
            $report['compare'] = $this->compare($source, $dbName);
            $mismatch = $this->mismatch($report['compare']);

            if ($mismatch !== []) {
                throw new TenantSchemaException('The copy does not match its source: ' . implode('; ', $mismatch));
            }

            $steps[] = $this->note('verify', 'succeeded', $this->reportLine($report['compare']), $actor);

            /* -------------------------------------------------------- activate */
            $host = $this->activate($tenantId, $key, $options);
            $steps[] = $this->note('activate', 'succeeded', 'live at ' . $host, $actor);

            $hash = substr(hash('sha256', json_encode($report['compare'], JSON_THROW_ON_ERROR)), 0, 16);
            $report['hash'] = $hash;

            $this->flush($tenantId, $steps, $actor);

            $this->audit->log(
                'tenant.adopted',
                'tenant',
                $tenantId,
                'Adopted ' . $key . ' from ' . $source . '; report ' . $hash . ' — ' . $this->reportLine($report['compare']),
                0,
                $actor,
                (string) ($_SERVER['REMOTE_ADDR'] ?? '')
            );

            return $this->result(true, 'Adopted. The business is live at ' . $host . '.', $steps, $report, $tenantId, $host);
        } catch (\Throwable $e) {
            if ($tenantId !== null) {
                $this->db()->update('tenants', [
                    'status' => 'failed',
                    'status_reason' => mb_substr('adoption: ' . $e->getMessage(), 0, 255),
                    'updated_datetime' => date('Y-m-d H:i:s'),
                ], ['id' => $tenantId]);

                $this->audit->log(
                    'tenant.adopt_failed',
                    'tenant',
                    $tenantId,
                    'Adoption of ' . $key . ' failed: ' . $e->getMessage(),
                    0,
                    $actor,
                    (string) ($_SERVER['REMOTE_ADDR'] ?? '')
                );
            }

            $steps[] = $this->note('failed', 'failed', $e->getMessage(), $actor);

            if ($tenantId !== null) {
                $this->flush($tenantId, $steps, $actor);
            }

            return $this->result(false, $e->getMessage(), $steps, $report, $tenantId, null);
        }
    }

    /**
     * M3 — the T-0 re-copy of 09 §4: the customer kept selling on CI3 between
     * the rehearsal and the switch, so the tenant's tables are replaced with
     * the source's one last time, and proved the same way an adoption is.
     *
     * What it will and will not touch is `ResyncPlan`'s decision: the tenant
     * keeps its own migration history and its own logo, a column a migration
     * added keeps its default, and a table the source never had is left alone.
     *
     * `--dry-run` reads both sides and writes nothing.
     *
     * @return array{ok:bool,message:string,steps:list<array>,report:array,tenant_id:?int,host:?string}
     */
    public function resync(string $key, string $sourceDatabase = '', bool $dryRun = false, string $actor = 'cli'): array
    {
        $key = strtolower(trim($key));
        $tenant = $key !== '' ? $this->tenants->byKey($key) : null;

        if ($tenant === null) {
            return $this->result(false, 'No such tenant: ' . $key, [], [], null, null);
        }

        $tenantId = (int) $tenant['id'];
        $dbName = (string) $tenant['db_name'];

        // Where this customer came from is written on the tenant when it was
        // adopted, and nowhere else: re-copying from another database would
        // pour one shop's rows into another shop's tables.
        $recorded = preg_match('/Adopted from the CI3 database ([a-z0-9_]+)/', (string) ($tenant['notes'] ?? ''), $hit) === 1
            ? $hit[1]
            : '';

        if ($recorded === '') {
            return $this->result(
                false,
                $key . ' was not adopted from a CI3 database — there is nothing to re-copy.',
                [],
                [],
                $tenantId,
                null
            );
        }

        $source = strtolower(trim($sourceDatabase));

        if ($source === '') {
            $source = $recorded;
        }

        if ($source !== $recorded) {
            return $this->result(
                false,
                $key . ' was adopted from ' . $recorded . ', not ' . $source . '. Give the database it came from.',
                [],
                [],
                $tenantId,
                null
            );
        }

        if (!$this->schema->databaseExists($source) || !$this->schema->databaseExists($dbName)) {
            return $this->result(
                false,
                'Both databases must exist to re-copy: ' . $source . ' and ' . $dbName . '.',
                [],
                [],
                $tenantId,
                null
            );
        }

        $built = ResyncPlan::build($this->columns($source), $this->columns($dbName));

        if ($built['plan'] === []) {
            return $this->result(false, 'No table in ' . $source . ' can be copied into ' . $dbName . '.', [], [], $tenantId, null);
        }

        $steps = [];
        $report = ['source_db' => $source, 'target_db' => $dbName, 'tables' => \count($built['plan'])];

        if ($dryRun) {
            $report['compare'] = $this->compare($source, $dbName);
            $report['dry_run'] = true;
            $report['skipped'] = $built['skipped'];

            return $this->result(
                true,
                'Dry run: ' . \count($built['plan']) . ' table(s) would be re-copied from ' . $source . '; nothing was written.',
                $steps,
                $report,
                $tenantId,
                null
            );
        }

        try {
            $rows = $this->recopy($source, $dbName, $built['plan']);

            $steps[] = $this->note(
                'copy',
                'succeeded',
                \count($built['plan']) . ' table(s), ' . $rows . ' row(s) re-copied from ' . $source,
                $actor,
                'resync'
            );

            $report['compare'] = $this->compare($source, $dbName);
            $mismatch = $this->mismatch($report['compare']);

            if ($mismatch !== []) {
                $steps[] = $this->note('verify', 'failed', implode('; ', $mismatch), $actor, 'resync');
                $this->flush($tenantId, $steps, $actor);
                $this->audit->log(
                    'tenant.resync_failed',
                    'tenant',
                    $tenantId,
                    'Re-copy of ' . $key . ' from ' . $source . ' did not verify: ' . implode('; ', $mismatch),
                    0,
                    $actor,
                    (string) ($_SERVER['REMOTE_ADDR'] ?? '')
                );

                return $this->result(
                    false,
                    'Re-copied, but the counts do not match the source: ' . implode('; ', $mismatch) . '. Do not switch the DNS yet.',
                    $steps,
                    $report,
                    $tenantId,
                    null
                );
            }

            $steps[] = $this->note('verify', 'succeeded', $this->reportLine($report['compare']), $actor, 'resync');

            $hash = substr(hash('sha256', json_encode($report['compare'], JSON_THROW_ON_ERROR)), 0, 16);
            $report['hash'] = $hash;

            $this->flush($tenantId, $steps, $actor);

            $this->audit->log(
                'tenant.resynced',
                'tenant',
                $tenantId,
                'Re-copied ' . $key . ' from ' . $source . ' before the switch; report ' . $hash . ' — ' . $this->reportLine($report['compare']),
                0,
                $actor,
                (string) ($_SERVER['REMOTE_ADDR'] ?? '')
            );

            return $this->result(
                true,
                'Re-copied ' . \count($built['plan']) . ' table(s) from ' . $source . ' and verified: ' . $this->reportLine($report['compare']) . '.',
                $steps,
                $report,
                $tenantId,
                null
            );
        } catch (\Throwable $e) {
            $steps[] = $this->note('failed', 'failed', $e->getMessage(), $actor, 'resync');
            $this->flush($tenantId, $steps, $actor);

            return $this->result(false, $e->getMessage(), $steps, $report, $tenantId, null);
        }
    }

    /**
     * Replace the planned tables with the source's rows, foreign keys off (the
     * copy is a snapshot, not a merge), and put back the columns the tenant
     * owns. One transaction per table: a failure leaves the table it was on
     * untouched rather than half full.
     *
     * @param list<array{table:string,columns:list<string>,preserve:list<string>}> $plan
     *
     * @return int rows written
     */
    private function recopy(string $source, string $target, array $plan): int
    {
        $pdo = $this->schema->pdoFor();
        $rows = 0;

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        try {
            foreach ($plan as $step) {
                $table = $step['table'];
                $columns = $step['columns'];

                $kept = [];

                foreach ($step['preserve'] as $column) {
                    $value = $pdo->query('SELECT `' . $column . '` FROM `' . $target . '`.`' . $table . '` LIMIT 1')->fetchColumn();

                    if ($value !== false && $value !== null && $value !== '') {
                        $kept[$column] = (string) $value;
                    }
                }

                $list = '`' . implode('`, `', $columns) . '`';

                $pdo->beginTransaction();

                try {
                    $pdo->exec('DELETE FROM `' . $target . '`.`' . $table . '`');
                    $pdo->exec(
                        'INSERT INTO `' . $target . '`.`' . $table . '` (' . $list . ') SELECT ' . $list
                        . ' FROM `' . $source . '`.`' . $table . '`'
                    );

                    foreach ($kept as $column => $value) {
                        $update = $pdo->prepare('UPDATE `' . $target . '`.`' . $table . '` SET `' . $column . '` = ?');
                        $update->execute([$value]);
                    }

                    $pdo->commit();
                } catch (\Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    throw $e;
                }

                $rows += (int) $pdo->query('SELECT COUNT(*) FROM `' . $target . '`.`' . $table . '`')->fetchColumn();
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }

        return $rows;
    }

    /**
     * Every table's columns, in the order the database has them.
     *
     * @return array<string,list<string>>
     */
    private function columns(string $database): array
    {
        $pdo = $this->schema->pdoFor();

        $rows = $pdo->query(
            'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ' . $pdo->quote($database)
            . ' ORDER BY TABLE_NAME, ORDINAL_POSITION'
        )->fetchAll(\PDO::FETCH_NUM);

        $out = [];

        foreach ($rows as $row) {
            if (preg_match('/^[A-Za-z0-9_]+$/', (string) $row[0]) !== 1) {
                continue;
            }

            $out[(string) $row[0]][] = (string) $row[1];
        }

        return $out;
    }

    /**
     * Everything that must be true before a single row is copied.
     *
     * @param array<string,mixed> $options
     *
     * @return array{detail:string,counts:array,tenant_id:?int}
     */
    private function preflight(array $options, string $source, string $key, string $dbName, bool $dryRun): array
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]{1,29}$/', $key) !== 1) {
            throw new TenantSchemaException('The business address must be 2–30 characters: lower-case letters, digits or dashes.');
        }

        if (\in_array($key, self::RESERVED, true)) {
            throw new TenantSchemaException('That address is reserved. Choose another one.');
        }

        if ($source === '' || preg_match('/^[a-z0-9_]+$/', $source) !== 1) {
            throw new TenantSchemaException('Give the source database name (--source-db=kyahi).');
        }

        if (!$this->schema->databaseExists($source)) {
            throw new TenantSchemaException('The source database ' . $source . ' does not exist on this server.');
        }

        $missing = [];

        foreach (self::SOURCE_TABLES as $table) {
            if (!$this->schema->tableExists($source, $table)) {
                $missing[] = $table;
            }
        }

        if ($missing !== []) {
            throw new TenantSchemaException($source . ' does not look like a Salepoint database — missing: ' . implode(', ', $missing));
        }

        if ($source === $dbName) {
            throw new TenantSchemaException('The source database is already the target database.');
        }

        // The same legacy database must not be adopted twice, and the target
        // name must not belong to somebody else.
        $claimed = $this->db()->fetchAssociative(
            'SELECT id, tenant_key, db_name FROM tenants WHERE db_name = ? OR db_name = ? LIMIT 1',
            [$source, $dbName]
        );

        $tenantId = null;

        if ($claimed !== false) {
            if ((string) $claimed['db_name'] === $source) {
                throw new TenantSchemaException('That database is already adopted by tenant #' . (int) $claimed['id'] . ' (' . $claimed['tenant_key'] . ').');
            }

            if ((string) $claimed['tenant_key'] !== $key) {
                throw new TenantSchemaException('The database ' . $dbName . ' already belongs to ' . $claimed['tenant_key'] . '.');
            }

            $tenantId = (int) $claimed['id']; // a re-run: resume this tenant
        }

        $plan = null;
        $planRef = trim((string) ($options['plan'] ?? ''));

        if ($planRef !== '') {
            $plan = ctype_digit($planRef) ? $this->plans->get((int) $planRef) : $this->plans->byCode($planRef);

            if ($plan === null) {
                throw new TenantSchemaException('No such plan: ' . $planRef);
            }
        }

        $parentRef = trim((string) ($options['parent'] ?? ''));

        if ($parentRef !== '') {
            $parent = $this->tenants->byKey($parentRef);

            if ($parent === null) {
                throw new TenantSchemaException('No such head office: ' . $parentRef);
            }

            $self = $tenantId !== null ? $this->tenants->get($tenantId) : null;

            // A re-run naming the same head office is a resume, not a second
            // parent: the rule only has to refuse a DIFFERENT one.
            if ($self !== null && (int) ($self['parent_tenant_id'] ?? 0) !== (int) $parent['id']) {
                $refusal = CompanyGroup::refusal($self, $parent, $this->groups->childCount((int) $self['id']) > 0);

                if ($refusal !== null) {
                    throw new TenantSchemaException('Cannot attach to ' . $parentRef . ': ' . $refusal);
                }
            }
        }

        $counts = $this->counts($source);

        return [
            'detail' => sprintf(
                '%s → %s: %d tables, %d users, %d products, %d customers, %d orders%s',
                $source,
                $dbName,
                \count($counts['tables']),
                $counts['users'],
                $counts['products'],
                $counts['customers'],
                $counts['orders'],
                $plan !== null ? ', plan ' . $plan['name'] : ''
            ),
            'counts' => $counts,
            'tenant_id' => $tenantId,
        ];
    }

    /**
     * Copy schema + data, table by table: `CREATE TABLE … LIKE` then
     * `INSERT … SELECT`. No dump file, no shell — the copy stays on this server
     * and the source is only ever read.
     *
     * @return array{tables:int,rows:int}
     */
    private function copyDatabase(string $source, string $target): array
    {
        $pdo = $this->schema->pdoFor();
        $this->schema->createDatabase($target);

        $tables = $pdo->query(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ' . $pdo->quote($source)
            . " AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME"
        )->fetchAll(\PDO::FETCH_COLUMN);

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $rows = 0;
        $count = 0;

        try {
            foreach ($tables as $table) {
                $name = (string) $table;

                if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
                    continue;
                }

                $pdo->exec('CREATE TABLE `' . $target . '`.`' . $name . '` LIKE `' . $source . '`.`' . $name . '`');
                $pdo->exec('INSERT INTO `' . $target . '`.`' . $name . '` SELECT * FROM `' . $source . '`.`' . $name . '`');

                $rows += (int) $pdo->query('SELECT COUNT(*) FROM `' . $target . '`.`' . $name . '`')->fetchColumn();
                $count++;
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }

        return ['tables' => $count, 'rows' => $rows];
    }

    /** Register the tenant row: `provisioning` until the copy is proven. */
    private function register(array $options, string $dbName, string $source): int
    {
        $planRef = trim((string) ($options['plan'] ?? ''));
        $planId = 0;

        if ($planRef !== '') {
            $plan = ctype_digit($planRef) ? $this->plans->get((int) $planRef) : $this->plans->byCode($planRef);
            $planId = $plan !== null ? (int) $plan['id'] : 0;
        }

        $name = trim((string) ($options['name'] ?? ''));

        if ($name === '') {
            $name = (string) ($this->schema->pdoFor($source)
                ->query('SELECT site_name FROM site_setting LIMIT 1')
                ->fetchColumn() ?: '');
        }

        $email = strtolower(trim((string) ($options['email'] ?? '')));

        if ($email === '') {
            $email = (string) ($this->schema->pdoFor($source)
                ->query('SELECT email FROM users ORDER BY id ASC LIMIT 1')
                ->fetchColumn() ?: '');
        }

        $parentRef = trim((string) ($options['parent'] ?? ''));
        $parent = $parentRef !== '' ? $this->tenants->byKey($parentRef) : null;

        $now = date('Y-m-d H:i:s');

        $this->db()->insert('tenants', [
            'tenant_key' => (string) $options['key'],
            'name' => $name !== '' ? $name : (string) $options['key'],
            'db_name' => $dbName,
            'status' => 'provisioning',
            'kind' => 'business',
            'parent_tenant_id' => $parent !== null ? (int) $parent['id'] : null,
            'billing_mode' => $parent !== null ? 'group' : 'self',
            'plan_id' => $planId > 0 ? $planId : null,
            // An adopted customer is a paying customer: no trial, the first
            // invoice is the go-live fact (09 §2 step 8).
            'trial_days' => 0,
            'contact_name' => trim((string) ($options['contact'] ?? '')),
            'contact_email' => $email,
            'contact_phone' => trim((string) ($options['phone'] ?? '')),
            'notes' => 'Adopted from the CI3 database ' . $source,
            'status_reason' => null,
            'created_datetime' => $now,
            'updated_datetime' => $now,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /** Copy the customer's files, when the operator pointed at the old install. */
    private function copyFiles(string $key, string $dbName, string $filesDir): string
    {
        if ($filesDir === '' || !is_dir($filesDir)) {
            return 'no --files-dir given; the customer re-uploads their logo and photos (or re-run with --files-dir=/path/to/assets)';
        }

        $assets = rtrim($this->projectDir, '/') . '/public/assets';
        $db = $this->registry->connectionFor($dbName);
        $copied = 0;

        // --- logo
        $stored = (string) ($db->fetchOne('SELECT site_logo FROM site_setting LIMIT 1') ?: '');
        $logoSource = rtrim($filesDir, '/') . '/img/logo/' . basename($stored !== '' ? $stored : 'logo.jpg');

        if (is_file($logoSource)) {
            $logoDir = $assets . '/img/logo';
            @mkdir($logoDir, 0o775, true);
            $own = 'logo_' . $key . '.jpg';

            if (@copy($logoSource, $logoDir . '/' . $own)) {
                $db->executeStatement('UPDATE site_setting SET site_logo = ?', [$own]);
                $copied++;
            }
        }

        // --- products (+ thumbnails)
        $rows = $db->fetchAllAssociative(
            "SELECT code, thumbnail FROM products WHERE thumbnail IS NOT NULL AND thumbnail <> '' AND thumbnail <> 'no_image.jpg'"
        );

        foreach ($rows as $row) {
            $thumbnail = basename((string) $row['thumbnail']);
            $code = (string) preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $row['code']) ?: 'product';

            $pairs = [
                rtrim($filesDir, '/') . '/upload/products/' . $thumbnail => $assets . '/upload/products/' . $key . '/' . $thumbnail,
            ];

            foreach (['xsmall', 'small'] as $size) {
                $pairs[rtrim($filesDir, '/') . '/upload/products/' . $size . '/' . $code . '/' . $thumbnail]
                    = $assets . '/upload/products/' . $key . '/' . $size . '/' . $code . '/' . $thumbnail;
            }

            foreach ($pairs as $from => $to) {
                if (is_file($from) && !is_file($to)) {
                    @mkdir(\dirname($to), 0o775, true);

                    if (@copy($from, $to)) {
                        $copied++;
                    }
                }
            }
        }

        return $copied . ' file(s) copied from ' . $filesDir;
    }

    /**
     * The old-vs-new report: row counts, the three numbers a shop recognises,
     * and the sales total of the last 30 days. Any mismatch refuses activation.
     *
     * @return array{counts:array<int,array{source:int,target:int}>,figures:array<string,array{source:mixed,target:mixed}>}
     */
    private function compare(string $source, string $target): array
    {
        $left = $this->counts($source);
        $right = $this->counts($target);

        $counts = [];
        $mismatch = [];

        foreach ($left['tables'] as $table => $rows) {
            $other = $right['tables'][$table] ?? -1;
            $counts[] = ['table' => $table, 'source' => $rows, 'target' => $other];

            // `schema_migrations` is the one table the migration step adds to,
            // so it is expected to differ.
            if ($table !== 'schema_migrations' && $rows !== $other) {
                $mismatch[] = $table;
            }
        }

        return [
            'source_db' => $source,
            'target_db' => $target,
            'counts' => $counts,
            'figures' => [
                'users' => ['source' => $left['users'], 'target' => $right['users']],
                'products' => ['source' => $left['products'], 'target' => $right['products']],
                'customers' => ['source' => $left['customers'], 'target' => $right['customers']],
                'orders' => ['source' => $left['orders'], 'target' => $right['orders']],
                'last_30_days' => ['source' => $left['last_30_days'], 'target' => $right['last_30_days']],
                'last_order' => ['source' => $left['last_order'], 'target' => $right['last_order']],
            ],
            'mismatch' => $mismatch,
        ];
    }

    /** @param array<string,mixed> $compare */
    private function mismatch(array $compare): array
    {
        $out = [];

        foreach ($compare['counts'] as $row) {
            if ($row['table'] !== 'schema_migrations' && $row['source'] !== $row['target']) {
                $out[] = $row['table'] . ' ' . $row['source'] . ' ≠ ' . $row['target'];
            }
        }

        foreach ($compare['figures'] as $name => $pair) {
            if ((string) $pair['source'] !== (string) $pair['target']) {
                $out[] = $name . ' ' . $pair['source'] . ' ≠ ' . $pair['target'];
            }
        }

        return $out;
    }

    /**
     * @return array{tables:array<string,int>,users:int,products:int,customers:int,orders:int,last_30_days:string,last_order:string}
     */
    private function counts(string $database): array
    {
        $pdo = $this->schema->pdoFor($database);

        $tables = [];

        $rows = $pdo->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ' . $pdo->quote($database)
            . " AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME")->fetchAll(\PDO::FETCH_COLUMN);

        foreach ($rows as $name) {
            $name = (string) $name;

            if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
                continue;
            }

            $tables[$name] = (int) $pdo->query('SELECT COUNT(*) FROM `' . $name . '`')->fetchColumn();
        }

        $sum = $pdo->query(
            'SELECT COALESCE(SUM(grandtotal), 0) FROM orders WHERE created_datetime >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)'
        )->fetchColumn();

        $last = $pdo->query('SELECT COALESCE(MAX(created_datetime), \'\') FROM orders')->fetchColumn();

        return [
            'tables' => $tables,
            'users' => $tables['users'] ?? 0,
            'products' => $tables['products'] ?? 0,
            'customers' => $tables['customers'] ?? 0,
            'orders' => $tables['orders'] ?? 0,
            'last_30_days' => number_format((float) $sum, 2, '.', ''),
            'last_order' => (string) $last,
        ];
    }

    /** One line an operator can read: the proof the copy is the same shop. */
    private function reportLine(array $compare): string
    {
        $f = $compare['figures'];

        return sprintf(
            '%d users, %d products, %d customers, %d orders, %s in the last 30 days, last order %s — %d tables compared, %d differing',
            $f['users']['target'],
            $f['products']['target'],
            $f['customers']['target'],
            $f['orders']['target'],
            $f['last_30_days']['target'],
            $f['last_order']['target'] !== '' ? $f['last_order']['target'] : 'never',
            \count($compare['counts']),
            \count($compare['mismatch'])
        );
    }

    /** Make the adopted tenant live: active, its hostname, its optional domain and parent. */
    private function activate(int $tenantId, string $key, array $options): string
    {
        $now = date('Y-m-d H:i:s');
        $host = $key . '.' . strtolower(trim($this->baseDomain, '.'));

        $this->db()->update('tenants', [
            'status' => 'active',
            'trial_ends' => null,
            'status_reason' => null,
            'provisioned_at' => $now,
            'updated_datetime' => $now,
        ], ['id' => $tenantId]);

        if ((int) $this->db()->fetchOne('SELECT COUNT(*) FROM tenant_domains WHERE host = ?', [$host]) < 1) {
            $this->db()->insert('tenant_domains', [
                'tenant_id' => $tenantId,
                'host' => $host,
                'is_primary' => 1,
                'created_datetime' => $now,
            ]);
        }

        $domain = strtolower(trim((string) ($options['domain'] ?? '')));

        if ($domain !== '' && str_contains($domain, '.')) {
            if ((int) $this->db()->fetchOne('SELECT COUNT(*) FROM tenant_domains WHERE host = ?', [$domain]) < 1) {
                $this->db()->insert('tenant_domains', [
                    'tenant_id' => $tenantId,
                    'host' => $domain,
                    'is_primary' => 0,
                    'created_datetime' => $now,
                ]);
            }
        }

        // The parent pointer was written at register time; the group LINK (and
        // its token) is created once the copy is proven, by the one repository
        // that owns group links.
        $parentRef = trim((string) ($options['parent'] ?? ''));

        if ($parentRef !== '') {
            $parent = $this->tenants->byKey($parentRef);

            if ($parent !== null) {
                // The parent pointer was written when the tenant was registered;
                // this is the link (and its token) that makes the group usable.
                $this->groups->ensureLink($tenantId, (int) $parent['id'], 0);
            }
        }

        return $host;
    }

    /** @return array{step:string,status:string,detail:string,duration_ms:int,at:string} */
    private function note(string $step, string $status, string $detail, string $actor, string $prefix = 'adopt'): array
    {
        unset($actor);

        return [
            'step' => $prefix . '.' . $step,
            'status' => $status,
            'detail' => $detail,
            'duration_ms' => 0,
            'at' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Write the run's story where the console reads it (`provisioning_log`), now
     * that the tenant row exists. The pre-register steps are kept in the same
     * list, so the panel shows the whole adoption, not just its second half.
     *
     * @param list<array{step:string,status:string,detail:string,duration_ms:int,at:string}> $steps
     */
    private function flush(int $tenantId, array $steps, string $actor): void
    {
        foreach ($steps as $step) {
            $this->db()->insert('provisioning_log', [
                'tenant_id' => $tenantId,
                'step' => substr($step['step'], 0, 80),
                'status' => $step['status'],
                'message' => mb_substr($step['detail'], 0, 255),
                'actor' => mb_substr($actor, 0, 100),
                'duration_ms' => $step['duration_ms'],
                'created_datetime' => $step['at'],
            ]);
        }
    }

    /**
     * @param list<array> $steps
     * @param array       $report
     *
     * @return array{ok:bool,message:string,steps:list<array>,report:array,tenant_id:?int,host:?string}
     */
    private function result(bool $ok, string $message, array $steps, array $report, ?int $tenantId, ?string $host): array
    {
        return [
            'ok' => $ok,
            'message' => $message,
            'steps' => $steps,
            'report' => $report,
            'tenant_id' => $tenantId,
            'host' => $host,
        ];
    }
}
