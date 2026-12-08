<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * TenantSchema — the only code allowed to touch a BUSINESS database with
 * privileged credentials.
 *
 * Two jobs, both stage S5/S7:
 *
 *  1. CREATE a brand-new business database and load it from the same base dump
 *     the Docker stack uses (docker/initdb/02-demo.sql). One base schema, one
 *     source: provisioning and development can never drift apart.
 *
 *  2. MIGRATE a database with sql/migrations/db_upgrade_*.sql, recording what
 *     has already run inside that database's own `schema_migrations` table.
 *
 * WHY A SEPARATE CONNECTION
 * The runtime account (`SP_DB_USER`) is deliberately limited to the databases
 * it serves (docker/initdb/05-grants.sh keeps it out of the registry). Creating
 * a database, importing a dump and granting privileges needs the provisioning
 * account: `SP_PROVISION_DB_USER` / `SP_PROVISION_DB_PASS` (root in
 * development). The same split PaySync uses in `tenant:create`.
 *
 * WHY RAW mysqli
 * A dump must run as a script, and some migrations (044) use
 * SET @var / PREPARE / EXECUTE, which only work when the statements share ONE
 * session. CI's query builder cannot express either.
 *
 * ERRORS
 * Nothing here decides policy. Methods return values or throw
 * RuntimeException; the provisioner logs the step and decides what a failure
 * means for the business.
 */
class TenantSchema
{
    /**
     * MySQL error numbers that mean "this part of the migration was already
     * applied". A base dump is exported from a live install, so the first run
     * of the runner against it will always meet some of these; they are counted
     * as skipped, never as failures.
     */
    const ALREADY_APPLIED = array(
        1050, // table already exists
        1060, // duplicate column name
        1061, // duplicate key name
        1062, // duplicate entry
        1068, // multiple primary key defined
        1091, // can't drop; check that column/key exists
        1826, // duplicate foreign key constraint name
    );

    /**
     * Tables a migration may never drop or truncate.
     *
     * Found the hard way: db_upgrade_010 carried a pasted `DROP TABLE
     * site_setting` + an INSERT of one developer's business, so running the
     * migration history against a live shop replaced that shop's name, logo,
     * phone and bank details with someone else's. Migrations are additive by
     * rule (AGENTS.md §2.3); this list makes the rule enforceable rather than
     * optimistic. Temporary tables a migration creates for its own work are not
     * on the list, so 029 and 041 still work.
     */
    const PROTECTED_TABLES = array(
        'site_setting', 'users', 'outlets', 'roles', 'role_permissions',
        'category', 'products', 'inventory', 'customers', 'customer_ledger',
        'orders', 'order_payments', 'payment_method', 'suppliers', 'expenses',
        'currency', 'timezones',
    );

    /** @var string */ private $host;
    /** @var string */ private $user;
    /** @var string */ private $pass;
    /** @var int    */ private $port;
    /** @var mysqli|null */ private $link = null;

    public function __construct()
    {
        $this->host = $this->env('SP_PROVISION_DB_HOST', $this->env('SP_DB_HOST', 'localhost'));
        $this->user = $this->env('SP_PROVISION_DB_USER', $this->env('SP_DB_USER', 'root'));
        $this->pass = $this->env('SP_PROVISION_DB_PASS', $this->env('SP_DB_PASS', ''));
        $this->port = (int) $this->env('SP_DB_PORT', '3306');

        if (!function_exists('mysqli_connect')) {
            throw new RuntimeException('The mysqli extension is not available.');
        }

        mysqli_report(MYSQLI_REPORT_OFF);
    }

    /* ===================================================================== */
    /* Connection                                                            */
    /* ===================================================================== */

    /**
     * @param string|null $database
     * @return mysqli
     */
    public function connect($database = null)
    {
        $link = mysqli_init();
        $ok = @$link->real_connect(
            $this->host,
            $this->user,
            $this->pass,
            $database === null ? null : (string) $database,
            $this->port
        );

        if (!$ok) {
            throw new RuntimeException(
                'Could not connect to the database server as the provisioning user: '
                . $link->connect_error
            );
        }

        $link->set_charset('utf8mb4');

        if ($this->link === null) {
            $this->link = $link;
        }

        return $link;
    }

    /**
     * The provisioning user as the console should display it (never the
     * password).
     *
     * @return string
     */
    public function user()
    {
        return $this->user;
    }

    /* ===================================================================== */
    /* Create + load                                                         */
    /* ===================================================================== */

    /**
     * @param string $database
     * @return bool
     */
    public function databaseExists($database)
    {
        $link = $this->connect();
        $sql  = 'SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = \''
              . $link->real_escape_string($database) . '\'';

        $res = $link->query($sql);
        if ($res === false) {
            throw new RuntimeException('Could not read the database list: ' . $link->error);
        }

        $exists = $res->num_rows > 0;
        $res->free();

        return $exists;
    }

    /**
     * @param string $database
     */
    public function createDatabase($database)
    {
        $this->assertIdentifier($database);

        $link = $this->connect();
        $sql  = 'CREATE DATABASE IF NOT EXISTS `' . $database . '`'
              . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';

        if (!$link->query($sql)) {
            throw new RuntimeException('Could not create `' . $database . '`: ' . $link->error);
        }
    }

    /**
     * Run a .sql file against a database, as one script.
     *
     * @param string $database
     * @param string $absolute_path
     * @return int statements sent
     */
    public function importFile($database, $absolute_path)
    {
        $this->assertIdentifier($database);

        if (!is_file($absolute_path)) {
            throw new RuntimeException('SQL file not found: ' . $absolute_path);
        }

        $sql = file_get_contents($absolute_path);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException('SQL file is empty: ' . basename($absolute_path));
        }

        $link = $this->connect($database);

        if (!$link->multi_query($sql)) {
            throw new RuntimeException(
                'Import failed in ' . basename($absolute_path) . ': ' . $link->error
            );
        }

        // Drain every result; multi_query buffers them.
        do {
            $res = $link->store_result();
            if ($res) {
                $res->free();
            }
        } while ($link->more_results() && $link->next_result());

        if ($link->errno) {
            throw new RuntimeException(
                'Import failed in ' . basename($absolute_path) . ': ' . $link->error
            );
        }

        return count($this->statementsFrom($sql));
    }

    /**
     * @param string $database
     * @param string $table
     * @return bool
     */
    public function tableExists($database, $table)
    {
        $link = $this->connect();

        $sql = 'SELECT TABLE_NAME FROM information_schema.TABLES'
             . ' WHERE TABLE_SCHEMA = \'' . $link->real_escape_string($database) . '\''
             . ' AND TABLE_NAME = \'' . $link->real_escape_string($table) . '\'';

        $res = $link->query($sql);
        if ($res === false) {
            throw new RuntimeException('Could not read the table list: ' . $link->error);
        }

        $exists = $res->num_rows > 0;
        $res->free();

        return $exists;
    }

    /**
     * @param string $database
     * @param string $table
     * @return int
     */
    public function count($database, $table)
    {
        $this->assertIdentifier($database);
        $this->assertIdentifier($table);

        $link = $this->connect($database);
        $res  = $link->query('SELECT COUNT(*) AS total FROM `' . $table . '`');

        if ($res === false) {
            throw new RuntimeException('Could not count `' . $table . '`: ' . $link->error);
        }

        $row = $res->fetch_assoc();
        $res->free();

        return (int) $row['total'];
    }

    /* ===================================================================== */
    /* Migrations                                                            */
    /* ===================================================================== */

    /**
     * Every migration file, oldest first (the names are zero-padded).
     *
     * @param string $dir
     * @return string[] absolute paths
     */
    public function migrationFiles($dir)
    {
        $files = glob(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'db_upgrade_*.sql');
        if ($files === false) {
            return array();
        }

        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * @param string $database
     * @return array<string,string> filename => applied datetime
     */
    public function appliedMigrations($database)
    {
        $this->assertIdentifier($database);

        $link = $this->connect($database);
        $this->ensureMigrationsTable($link);

        $out = array();
        $res = $link->query('SELECT filename, applied_datetime FROM schema_migrations');
        if ($res === false) {
            return $out;
        }

        while ($row = $res->fetch_assoc()) {
            $out[$row['filename']] = $row['applied_datetime'];
        }
        $res->free();

        return $out;
    }

    /**
     * Which files this database has not seen yet.
     *
     * @param string $database
     * @param string $dir
     * @return string[] basenames
     */
    public function pendingMigrations($database, $dir)
    {
        $applied = $this->appliedMigrations($database);
        $pending = array();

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
     * applied" looks like on a database that was loaded from a newer dump, so
     * it is counted and skipped. Anything else stops the run — a migration that
     * half-applied must never be recorded as done.
     *
     * @param string $database
     * @param string $dir
     * @return array{applied:string[],skipped_statements:int,already:int,detail:array}
     */
    public function applyMigrations($database, $dir)
    {
        $this->assertIdentifier($database);

        $link = $this->connect($database);
        $this->ensureMigrationsTable($link);

        $applied_files = $this->appliedMigrations($database);
        $report = array(
            'applied'            => array(),
            'already'            => 0,
            'skipped_statements' => 0,
            'detail'             => array(),
        );

        foreach ($this->migrationFiles($dir) as $file) {
            $name = basename($file);

            if (isset($applied_files[$name])) {
                continue;
            }

            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException('Could not read ' . $name);
            }

            $statements = $this->statementsFrom($sql);
            $skipped    = 0;
            $executed   = 0;

            foreach ($statements as $statement) {
                // A migration that drops a core table would destroy a business,
                // not upgrade it. Refuse, name the file, and stop the run.
                $protected = $this->protectedTableDroppedBy($statement);
                if ($protected !== null) {
                    throw new RuntimeException(
                        $name . ' tries to drop or truncate the protected table `'
                        . $protected . '`. Migrations must be additive; nothing was recorded.'
                    );
                }

                if (!$link->query($statement)) {
                    if (in_array((int) $link->errno, self::ALREADY_APPLIED, true)) {
                        $skipped++;
                        continue;
                    }

                    throw new RuntimeException(
                        $name . ' failed at statement ' . ($executed + $skipped + 1)
                        . ': ' . $link->error
                    );
                }

                $executed++;
            }

            $link->query(
                'INSERT INTO schema_migrations (filename, checksum, statements, skipped, applied_datetime)'
                . ' VALUES (\'' . $link->real_escape_string($name) . '\''
                . ', \'' . md5($sql) . '\''
                . ', ' . (int) $executed
                . ', ' . (int) $skipped
                . ', NOW())'
                . ' ON DUPLICATE KEY UPDATE applied_datetime = NOW()'
            );

            $report['applied'][]            = $name;
            $report['skipped_statements']  += $skipped;
            $report['detail'][$name]        = array('statements' => $executed, 'already' => $skipped);
        }

        $report['already'] = count($applied_files);

        return $report;
    }

    /**
     * @param mysqli $link
     */
    private function ensureMigrationsTable($link)
    {
        $sql = 'CREATE TABLE IF NOT EXISTS `schema_migrations` ('
             . ' `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,'
             . ' `filename` VARCHAR(190) NOT NULL,'
             . ' `checksum` CHAR(32) NOT NULL,'
             . ' `statements` INT UNSIGNED NOT NULL DEFAULT 0,'
             . ' `skipped` INT UNSIGNED NOT NULL DEFAULT 0,'
             . ' `applied_datetime` DATETIME NOT NULL,'
             . ' PRIMARY KEY (`id`),'
             . ' UNIQUE KEY `uq_filename` (`filename`)'
             . ') ENGINE=InnoDB DEFAULT CHARSET=utf8';

        if (!$link->query($sql)) {
            throw new RuntimeException(
                'Could not create `schema_migrations` in this database: ' . $link->error
            );
        }
    }

    /* ===================================================================== */
    /* Privileges                                                            */
    /* ===================================================================== */

    /**
     * Let the runtime account use the new database. Without this the business
     * is provisioned and unreachable — the failure mode PaySync's `access`
     * step exists to prevent.
     *
     * @param string $database
     * @param string $app_user
     */
    public function grantTo($database, $app_user)
    {
        $this->assertIdentifier($database);

        if (!preg_match('/^[A-Za-z0-9_.\-]+$/', $app_user)) {
            throw new RuntimeException('The application database user name is not valid.');
        }

        $link = $this->connect();
        $sql  = 'GRANT ALL PRIVILEGES ON `' . $database . '`.* TO \''
              . $link->real_escape_string($app_user) . '\'@\'%\'';
        $link->query($sql);

        if ($link->errno) {
            throw new RuntimeException(
                'Could not grant access to `' . $database . '` for ' . $app_user . ': ' . $link->error
            );
        }

        $link->query('FLUSH PRIVILEGES');
    }

    /* ===================================================================== */
    /* Helpers                                                               */
    /* ===================================================================== */

    /**
     * Execute one statement (used by the provisioner's seed step).
     *
     * @param string $database
     * @param string $sql
     * @return int affected rows
     */
    public function execute($database, $sql)
    {
        $link = $this->connect($database);

        if (!$link->query($sql)) {
            throw new RuntimeException('Query failed: ' . $link->error);
        }

        return (int) $link->affected_rows;
    }

    /**
     * Make a value safe for a hand-built statement. Every value the provisioner
     * writes comes from a form, so escaping happens here in one place.
     *
     * @param mixed $value
     * @return string
     */
    public function escape($value)
    {
        if ($value === null) {
            return 'NULL';
        }

        return '\'' . $this->connect()->real_escape_string((string) $value) . '\'';
    }

    /**
     * Execute one INSERT and return the new row id.
     *
     * @param string $database
     * @param string $sql
     * @return int
     */
    public function insert($database, $sql)
    {
        $link = $this->connect($database);

        if (!$link->query($sql)) {
            throw new RuntimeException('Insert failed: ' . $link->error);
        }

        return (int) $link->insert_id;
    }

    /**
     * Split a migration file into statements.
     *
     * Deliberately small but quote-aware: `;` inside a string, a line comment or
     * a block comment does not end a statement. The files in sql/migrations use
     * one statement per block, no DELIMITER sections and no stored procedures,
     * which is what makes a splitter honest here rather than clever.
     *
     * @param string $sql
     * @return string[]
     */
    public function statementsFrom($sql)
    {
        $out      = array();
        $buffer   = '';
        $length   = strlen($sql);
        $quote    = null;      // ' or " while inside a string
        $escaped  = false;
        $line_cmt = false;
        $blk_cmt  = false;

        for ($i = 0; $i < $length; $i++) {
            $ch   = $sql[$i];
            $next = ($i + 1 < $length) ? $sql[$i + 1] : '';

            if ($line_cmt) {
                if ($ch === "\n") {
                    $line_cmt = false;
                    $buffer  .= "\n";
                }
                continue;
            }

            if ($blk_cmt) {
                if ($ch === '*' && $next === '/') {
                    $blk_cmt = false;
                    $i++;
                }
                continue;
            }

            if ($quote === null && !$escaped) {
                if ($ch === '-' && $next === '-') {
                    $line_cmt = true;
                    $i++;
                    continue;
                }
                if ($ch === '#') {
                    $line_cmt = true;
                    continue;
                }
                if ($ch === '/' && $next === '*') {
                    $blk_cmt = true;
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
                $quote   = $ch;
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
     * Would this script destroy a business table? Public so the guard can be
     * asserted in the test suite without running a migration against a real
     * database.
     *
     * @param string $sql
     * @return string|null protected table name, or null when the script is safe
     */
    public function wouldDestroy($sql)
    {
        foreach ($this->statementsFrom((string) $sql) as $statement) {
            $table = $this->protectedTableDroppedBy($statement);

            if ($table !== null) {
                return $table;
            }
        }

        return null;
    }

    /**
     * Name of a protected table this statement would drop or truncate, if any.
     *
     * @param string $statement
     * @return string|null
     */
    private function protectedTableDroppedBy($statement)
    {
        if (!preg_match(
            '/^\s*(?:DROP\s+TABLE|TRUNCATE(?:\s+TABLE)?)\s+(?:IF\s+EXISTS\s+)?`?([a-z0-9_]+)`?/i',
            $statement,
            $match
        )) {
            return null;
        }

        $table = strtolower($match[1]);

        return in_array($table, self::PROTECTED_TABLES, true) ? $table : null;
    }

    /**
     * @param string $name
     */
    private function assertIdentifier($name)
    {
        if (!preg_match('/^[a-z0-9_]+$/', (string) $name)) {
            throw new RuntimeException('Unsafe database identifier: ' . $name);
        }
    }

    /**
     * @param string $name
     * @param string $default
     * @return string
     */
    private function env($name, $default)
    {
        $value = getenv($name);

        return ($value === false || $value === '') ? $default : $value;
    }
}
