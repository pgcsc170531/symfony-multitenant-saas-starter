<?php

declare(strict_types=1);

namespace App\Tenancy;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * F7.3 — the only class allowed to touch a BUSINESS database with privileged
 * credentials.
 *
 * Faithful port of `application/libraries/Tenancy/TenantSchema.php`, same rules:
 *
 *   1. CREATE a brand-new business database and load it from the one base dump
 *      the Docker stack uses (`docker/initdb/02-demo.sql`): provisioning and
 *      development can never drift apart.
 *   2. MIGRATE a database with `sql/migrations/db_upgrade_*.sql`, recording what
 *      it has already seen in that database's own `schema_migrations` table.
 *
 * WHY A SEPARATE CONNECTION. The runtime account (`SP_DB_USER`) is deliberately
 * limited to the databases it serves. Creating a database, importing a dump and
 * granting privileges needs the provisioning account: `SP_PROVISION_DB_USER` /
 * `SP_PROVISION_DB_PASS` (root in development) — the same split PaySync uses in
 * `tenant:create`.
 *
 * WHY ITS OWN PDO. A dump must run as a script, and a migration may use
 * `SET @var` / `PREPARE` / `EXECUTE`, which only works when the statements
 * share ONE session. The app's DBAL connection is not the place for either.
 *
 * NOTHING HERE DECIDES POLICY. Methods throw `TenantSchemaException` or return
 * values; the provisioner logs the step and decides what a failure means.
 */
final class TenantSchema
{
    /**
     * MySQL error numbers that mean "this part of the migration was already
     * applied". A base dump is exported from a live install, so the first run of
     * the runner against it will always meet some of these; they are counted as
     * skipped, never as failures.
     */
    public const ALREADY_APPLIED = [1050, 1060, 1061, 1062, 1068, 1091, 1826];

    /**
     * Tables a migration may never drop or truncate.
     *
     * Found the hard way in the legacy app: `db_upgrade_010` carried a pasted
     * `DROP TABLE site_setting` + an INSERT of one developer's business, so the
     * history replaced a live shop's name, logo, phone and bank details with
     * someone else's. Migrations are additive by rule (AGENTS.md §2.3); this
     * list makes the rule enforceable rather than optimistic. A temporary table
     * a migration creates for its own work is not on the list.
     */
    public const PROTECTED_TABLES = [
        'site_setting', 'users', 'outlets', 'roles', 'role_permissions',
        'category', 'products', 'inventory', 'customers', 'customer_ledger',
        'orders', 'order_payments', 'payment_method', 'suppliers', 'expenses',
        'currency', 'timezones',
    ];

    /**
     * Rows a brand-new business keeps from the dump.
     *
     * The dump is a snapshot of a real shop (it carries orders, a supplier
     * ledger, till devices…). A new business must start EMPTY: what it needs is
     * the reference data — role definitions, payment methods, currencies — plus
     * the one settings row its own identity is written into.
     */
    public const REFERENCE_TABLES = [
        'roles', 'role_permissions', 'payment_method', 'currency', 'timezones',
        'purchase_order_status', 'site_setting',
    ];



    /** @var array<string,\PDO> one connection per database name */
    private array $links = [];

    public function __construct(
        #[Autowire('%env(SP_DB_HOST)%')] private readonly string $host,
        #[Autowire('%env(SP_DB_PORT)%')] private readonly string $port,
        #[Autowire('%env(SP_PROVISION_DB_USER)%')] private readonly string $user,
        #[Autowire('%env(SP_PROVISION_DB_PASS)%')] private readonly string $pass,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
        #[Autowire('%env(SP_PLATFORM_ROOT)%')] private readonly string $platformRoot,
    ) {
    }

    /** The provisioning account in use (the console footer names it). */
    public function user(): string
    {
        return $this->user;
    }

    /** `sql/migrations` — the one migration history this product has. */
    public function migrationsDir(): string
    {
        foreach ([$this->platformRoot . '/sql/migrations', $this->projectDir . '/../sql/migrations', $this->projectDir . '/sql/migrations'] as $dir) {
            if (is_dir($dir)) {
                return $dir;
            }
        }

        return $this->platformRoot . '/sql/migrations';
    }

    /** One base schema, one source: the dump the Docker stack loads. */
    public function baseDump(): string
    {
        foreach ([
            $this->platformRoot . '/docker/initdb/02-demo.sql',
            $this->projectDir . '/../docker/initdb/02-demo.sql',
            $this->projectDir . '/docker/initdb/02-demo.sql',
        ] as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return $this->platformRoot . '/docker/initdb/02-demo.sql';
    }

    /* ===================================================================== */
    /* Create + load                                                         */
    /* ===================================================================== */

    public function databaseExists(string $database): bool
    {
        $this->assertIdentifier($database);

        $statement = $this->pdo()->prepare(
            'SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?'
        );
        $statement->execute([$database]);

        return $statement->fetchColumn() !== false;
    }

    public function createDatabase(string $database): void
    {
        $this->assertIdentifier($database);

        $this->pdo()->exec(
            'CREATE DATABASE IF NOT EXISTS `' . $database . '`'
            . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );
    }

    /**
     * Run a .sql file against a database, statement by statement.
     *
     * @return int statements sent
     */
    public function importFile(string $database, string $absolutePath): int
    {
        $this->assertIdentifier($database);

        if (!is_file($absolutePath)) {
            throw new TenantSchemaException('SQL file not found: ' . $absolutePath);
        }

        $sql = file_get_contents($absolutePath);

        if ($sql === false || trim($sql) === '') {
            throw new TenantSchemaException('SQL file is empty: ' . basename($absolutePath));
        }

        $pdo = $this->pdo($database);
        $sent = 0;

        foreach ($this->statementsFrom($sql) as $statement) {
            // A dump locks tables for the length of the import. The provisioning
            // account may be refused LOCK TABLES, and nobody else is reading a
            // database that does not exist yet: skip the bookkeeping.
            if (preg_match('/^(LOCK|UNLOCK)\s+TABLES\b/i', $statement) === 1) {
                continue;
            }

            try {
                $this->run($pdo, $statement);
            } catch (\PDOException $e) {
                $code = (int) ($e->errorInfo[1] ?? 0);

                if (\in_array($code, self::ALREADY_APPLIED, true)) {
                    continue;
                }

                throw new TenantSchemaException(
                    'Import failed in ' . basename($absolutePath) . ': ' . $e->getMessage()
                );
            }

            $sent++;
        }

        return $sent;
    }

    /**
     * Empty every table that is not reference data, so a new business does not
     * inherit the sample shop the dump was exported from.
     *
     * @param string[] $keep tables to leave alone (defaults to REFERENCE_TABLES)
     * @return int rows deleted
     */
    public function purgeBusinessRows(string $database, array $keep = self::REFERENCE_TABLES): int
    {
        $this->assertIdentifier($database);

        $pdo = $this->pdo($database);
        $deleted = 0;

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        try {
            foreach ($this->baseTables($database) as $table) {
                if (\in_array($table, $keep, true)) {
                    continue;
                }

                $deleted += (int) $pdo->exec('DELETE FROM `' . $table . '`');
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }

        return $deleted;
    }

    /** @return string[] every base table (views excluded) in a database */
    public function baseTables(string $database): array
    {
        $statement = $this->pdo()->prepare(
            "SELECT TABLE_NAME FROM information_schema.TABLES"
            . " WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME"
        );
        $statement->execute([$database]);

        return array_map('strval', $statement->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function tableExists(string $database, string $table): bool
    {
        $statement = $this->pdo()->prepare(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?'
        );
        $statement->execute([$database, $table]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Does this database have that column yet?
     *
     * The seed writes the columns a current business has; a database whose
     * migrations stopped earlier must still provision, so the seed asks first
     * instead of failing on a column a later db_upgrade_ added.
     */
    public function hasColumn(string $database, string $table, string $column): bool
    {
        $statement = $this->pdo()->prepare(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $statement->execute([$database, $table, $column]);

        return $statement->fetchColumn() !== false;
    }

    public function count(string $database, string $table): int
    {
        $this->assertIdentifier($database);
        $this->assertIdentifier($table);

        return (int) $this->pdo($database)
            ->query('SELECT COUNT(*) FROM `' . $table . '`')
            ->fetchColumn();
    }

    /* ===================================================================== */
    /* Migrations                                                            */
    /* ===================================================================== */

    /**
     * Every migration file, oldest first (the names are zero-padded).
     *
     * @return string[] absolute paths
     */
    public function migrationFiles(string $dir): array
    {
        $files = glob(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'db_upgrade_*.sql') ?: [];
        sort($files, SORT_STRING);

        return $files;
    }

    /** @return array<string,string> filename => applied datetime */
    public function appliedMigrations(string $database): array
    {
        $this->assertIdentifier($database);

        $pdo = $this->pdo($database);
        $this->ensureMigrationsTable($pdo);

        $out = [];

        foreach ($pdo->query('SELECT filename, applied_datetime FROM schema_migrations') as $row) {
            $out[(string) $row['filename']] = (string) $row['applied_datetime'];
        }

        return $out;
    }

    /**
     * Which files this database has not seen yet.
     *
     * @return string[] basenames
     */
    public function pendingMigrations(string $database, string $dir): array
    {
        $applied = $this->appliedMigrations($database);
        $pending = [];

        foreach ($this->migrationFiles($dir) as $file) {
            if (!isset($applied[basename($file)])) {
                $pending[] = basename($file);
            }
        }

        return $pending;
    }

    /**
     * Apply every migration this database has not recorded, in order.
     *
     * Tolerant by design: a duplicate column/key/table is what "already
     * applied" looks like on a database loaded from a newer dump, so it is
     * counted and skipped. Anything else stops the run — a migration that
     * half-applied must never be recorded as done.
     *
     * @return array{applied:string[],skipped_statements:int,already:int,detail:array}
     */
    public function applyMigrations(string $database, string $dir): array
    {
        $this->assertIdentifier($database);

        $pdo = $this->pdo($database);
        $this->ensureMigrationsTable($pdo);

        $appliedFiles = $this->appliedMigrations($database);
        $report = ['applied' => [], 'already' => 0, 'skipped_statements' => 0, 'detail' => []];

        foreach ($this->migrationFiles($dir) as $file) {
            $name = basename($file);

            if (isset($appliedFiles[$name])) {
                continue;
            }

            $sql = file_get_contents($file);

            if ($sql === false) {
                throw new TenantSchemaException('Could not read ' . $name);
            }

            $skipped = 0;
            $executed = 0;

            foreach ($this->statementsFrom($sql) as $statement) {
                // A migration that drops a core table would destroy a business,
                // not upgrade it. Refuse, name the file, and stop the run.
                $protected = $this->protectedTableDroppedBy($statement);

                if ($protected !== null) {
                    throw new TenantSchemaException(
                        $name . ' tries to drop or truncate the protected table `' . $protected
                        . '`. Migrations must be additive; nothing was recorded.'
                    );
                }

                try {
                    $this->run($pdo, $statement);
                } catch (\PDOException $e) {
                    $code = (int) ($e->errorInfo[1] ?? 0);

                    if (\in_array($code, self::ALREADY_APPLIED, true)) {
                        $skipped++;
                        continue;
                    }

                    throw new TenantSchemaException(
                        $name . ' failed at statement ' . ($executed + $skipped + 1)
                        . ': ' . $e->getMessage()
                    );
                }

                $executed++;
            }

            $record = $pdo->prepare(
                'INSERT INTO schema_migrations (filename, checksum, statements, skipped, applied_datetime)'
                . ' VALUES (?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE applied_datetime = NOW()'
            );
            $record->execute([$name, md5($sql), $executed, $skipped]);

            $report['applied'][] = $name;
            $report['skipped_statements'] += $skipped;
            $report['detail'][$name] = ['statements' => $executed, 'already' => $skipped];
        }

        $report['already'] = \count($appliedFiles);

        return $report;
    }

    private function ensureMigrationsTable(\PDO $pdo): void
    {
        $this->run($pdo, 'CREATE TABLE IF NOT EXISTS `schema_migrations` ('
            . ' `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,'
            . ' `filename` VARCHAR(190) NOT NULL,'
            . ' `checksum` CHAR(32) NOT NULL,'
            . ' `statements` INT UNSIGNED NOT NULL DEFAULT 0,'
            . ' `skipped` INT UNSIGNED NOT NULL DEFAULT 0,'
            . ' `applied_datetime` DATETIME NOT NULL,'
            . ' PRIMARY KEY (`id`),'
            . ' UNIQUE KEY `uq_filename` (`filename`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8');
    }

    /**
     * Run one statement and DRAIN its result.
     *
     * `PDO::exec()` does not consume a result set, so a migration that SELECTs
     * between two statements (db_upgrade_026 does, through PREPARE/EXECUTE)
     * left one open and the next statement died with "other unbuffered queries
     * are active". Going through `query()` and closing the cursor is the one
     * form that works for DDL, DML and a stray SELECT alike.
     */
    private function run(\PDO $pdo, string $sql): void
    {
        $statement = $pdo->query($sql);

        if ($statement !== false) {
            $statement->closeCursor();
        }
    }

    /* ===================================================================== */
    /* Privileges                                                            */
    /* ===================================================================== */

    /**
     * Let the runtime account use the new database. Without this the business
     * is provisioned and unreachable — the failure PaySync's `access` step
     * exists to prevent.
     */
    public function grantTo(string $database, string $appUser): void
    {
        $this->assertIdentifier($database);

        if (preg_match('/^[A-Za-z0-9_.\-]+$/', $appUser) !== 1) {
            throw new TenantSchemaException('The application database user name is not valid.');
        }

        $pdo = $this->pdo();
        $pdo->exec(
            'GRANT ALL PRIVILEGES ON `' . $database . '`.* TO ' . $pdo->quote($appUser) . "@'%'"
        );

        // No FLUSH PRIVILEGES: GRANT updates the in-memory grant tables itself —
        // FLUSH is only needed after editing mysql.* by hand, and it requires
        // the RELOAD privilege this account must not have (production answered
        // 1227 "you need (at least one of) the RELOAD privilege(s)").
    }

    /* ===================================================================== */
    /* Helpers                                                               */
    /* ===================================================================== */

    public function execute(string $database, string $sql, array $params = []): int
    {
        $statement = $this->pdo($database)->prepare($sql);
        $statement->execute($params);

        return $statement->rowCount();
    }

    public function insert(string $database, string $sql, array $params = []): int
    {
        $this->execute($database, $sql, $params);

        return (int) $this->pdo($database)->lastInsertId();
    }

    /**
     * Split a migration file into statements.
     *
     * Deliberately small but quote-aware: `;` inside a string, a line comment or
     * a block comment does not end a statement. The files in sql/migrations use
     * one statement per block, no DELIMITER sections and no stored procedures,
     * which is what makes a splitter honest here rather than clever.
     *
     * @return string[]
     */
    public function statementsFrom(string $sql): array
    {
        $out = [];
        $buffer = '';
        $length = \strlen($sql);
        $quote = null;      // ' or " while inside a string
        $escaped = false;
        $lineComment = false;
        $blockComment = false;

        for ($i = 0; $i < $length; $i++) {
            $ch = $sql[$i];
            $next = ($i + 1 < $length) ? $sql[$i + 1] : '';

            if ($lineComment) {
                if ($ch === "\n") {
                    $lineComment = false;
                    $buffer .= "\n";
                }
                continue;
            }

            if ($blockComment) {
                if ($ch === '*' && $next === '/') {
                    $blockComment = false;
                    $i++;
                }
                continue;
            }

            if ($quote === null && !$escaped) {
                if ($ch === '-' && $next === '-') {
                    $lineComment = true;
                    $i++;
                    continue;
                }

                if ($ch === '#') {
                    $lineComment = true;
                    continue;
                }

                if ($ch === '/' && $next === '*') {
                    $blockComment = true;
                    $i++;
                    continue;
                }
            }

            if ($quote !== null) {
                if ($escaped) {
                    $escaped = false;
                    $buffer .= $ch;
                    continue;
                }

                if ($ch === '\\') {
                    $escaped = true;
                    $buffer .= $ch;
                    continue;
                }

                if ($ch === $quote) {
                    // '' inside a single-quoted string is an escaped quote.
                    if ($next === $quote) {
                        $buffer .= $ch . $next;
                        $i++;
                        continue;
                    }

                    $quote = null;
                }

                $buffer .= $ch;
                continue;
            }

            if ($ch === '\'' || $ch === '"') {
                $quote = $ch;
                $buffer .= $ch;
                continue;
            }

            if ($ch === ';') {
                $statement = trim($buffer);

                if ($statement !== '') {
                    $out[] = $statement;
                }

                $buffer = '';
                continue;
            }

            $buffer .= $ch;
        }

        $statement = trim($buffer);

        if ($statement !== '') {
            $out[] = $statement;
        }

        return $out;
    }

    /**
     * Would this script destroy a business table? Public so the guard is asserted
     * in the unit suite without running a migration against a real database.
     */
    public function wouldDestroy(string $sql): ?string
    {
        foreach ($this->statementsFrom($sql) as $statement) {
            $table = $this->protectedTableDroppedBy($statement);

            if ($table !== null) {
                return $table;
            }
        }

        return null;
    }

    /** Name of a protected table this statement would drop or truncate, if any. */
    private function protectedTableDroppedBy(string $statement): ?string
    {
        if (preg_match(
            '/^\s*(?:DROP\s+TABLE|TRUNCATE(?:\s+TABLE)?)\s+(?:IF\s+EXISTS\s+)?`?([a-z0-9_]+)`?/i',
            $statement,
            $match
        ) !== 1) {
            return null;
        }

        $table = strtolower($match[1]);

        return \in_array($table, self::PROTECTED_TABLES, true) ? $table : null;
    }

    private function assertIdentifier(string $name): void
    {
        if (preg_match('/^[a-z0-9_]+$/', $name) !== 1) {
            throw new TenantSchemaException('Unsafe database identifier: ' . $name);
        }
    }

    /**
     * The provisioning connection, for the one caller that has to look or copy
     * ACROSS databases: `app:tenant:adopt` (09 §2). Everything else goes through
     * the methods above, which name the database in every statement.
     */
    public function pdoFor(string $database = ''): \PDO
    {
        if ($database !== '') {
            $this->assertIdentifier($database);
        }

        return $this->pdo($database);
    }

    /** One connection per database name; the provisioning account, never the app's. */
    private function pdo(string $database = ''): \PDO
    {
        if (isset($this->links[$database])) {
            return $this->links[$database];
        }

        $dsn = 'mysql:host=' . $this->host . ';port=' . $this->port . ';charset=utf8mb4';

        if ($database !== '') {
            $dsn .= ';dbname=' . $database;
        }

        $link = new \PDO($dsn, $this->user, $this->pass, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            // A migration may SELECT between two statements; unbuffered results
            // make the server refuse the second one ("other unbuffered queries
            // are active"). Buffering costs nothing on a database being built.
            \PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
        ]);

        return $this->links[$database] = $link;
    }
}
