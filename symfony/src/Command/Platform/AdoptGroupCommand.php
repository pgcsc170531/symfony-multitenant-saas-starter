<?php

declare(strict_types=1);

namespace App\Command\Platform;

use App\Repository\LandlordTenantRepository;
use App\Tenancy\LegacyGroupDatabases;
use App\Tenancy\TenantAdopter;
use App\Tenancy\TenantSchema;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * M2 — adopt a CI3 customer who runs several databases as ONE group (09 §3).
 *
 *   bin/console app:tenant:adopt-group --source-db=kyahi --key=salefoen \
 *       --plan=standard --email=owner@salefoen.ng \
 *       --config=/legacy/application/config/database.php \
 *       [--branches=db_kofarguga,db_duara] [--dry-run]
 *
 * Reads the customer's CI3 `database.php` for its connection groups
 * (`db_kofarguga`, `db_duara`, …), and adopts the head office **and** every
 * branch in one run:
 *
 *   the main database (kyahi)            → the HQ tenant, the payer
 *   kyahi_kofarguga, kyahi_duara, …      → branch tenants under it
 *
 * Each database goes through the same `TenantAdopter` an M1 adoption uses — same
 * copy, same verify report, same activation — with `--parent` set for the
 * branches, so the group link, `billing_mode='group'` and the one-invoice rule
 * come from the code the console's attach uses. Nothing here is a second way to
 * make a tenant.
 *
 * A branch the operator does not want is left out with `--branches`, and a
 * database the server does not have is skipped (a customer who never created
 * that branch simply has no such database). `--dry-run` reads both sides for
 * every database and changes nothing.
 */
#[AsCommand(
    name: 'app:tenant:adopt-group',
    description: 'Adopt an existing multi-database CI3 customer as a group (HQ + branches).'
)]
final class AdoptGroupCommand extends Command
{
    public function __construct(
        private readonly TenantAdopter $adopter,
        private readonly TenantSchema $schema,
        private readonly LandlordTenantRepository $tenants,
        #[Autowire('%env(default::SP_LEGACY_ROOT)%')] private readonly string $legacyRoot,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('source-db', null, InputOption::VALUE_REQUIRED, 'The customer\'s main (head office) database, for example kyahi.')
            ->addOption('key', null, InputOption::VALUE_REQUIRED, 'The head office\'s tenant key (the branches become <key>-<suffix>).')
            ->addOption('config', null, InputOption::VALUE_REQUIRED, 'The customer\'s CI3 application/config/database.php (default: the legacy root\'s).')
            ->addOption('branches', null, InputOption::VALUE_REQUIRED, 'Comma-separated groups to adopt (default: every group whose database exists).')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Head office name (default: the source site_setting.site_name).')
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'Head office owner email.')
            ->addOption('phone', null, InputOption::VALUE_REQUIRED, 'Head office contact phone.')
            ->addOption('contact', null, InputOption::VALUE_REQUIRED, 'Head office contact name.')
            ->addOption('plan', null, InputOption::VALUE_REQUIRED, 'Plan code or id for the head office (branches inherit it).')
            ->addOption('domain', null, InputOption::VALUE_REQUIRED, 'The head office\'s own domain to attach (pending verification).')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Read every database and report; change nothing.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $source = strtolower(trim((string) $input->getOption('source-db')));
        $key = strtolower(trim((string) $input->getOption('key')));
        $dryRun = (bool) $input->getOption('dry-run');

        if ($source === '' || $key === '') {
            $io->error('Two options are required: --source-db (the customer\'s main database) and --key (the head office\'s address).');

            return Command::FAILURE;
        }

        $config = trim((string) $input->getOption('config'));

        if ($config === '') {
            $config = rtrim($this->legacyRoot, '/') . '/application/config/database.php';
        }

        if (!is_file($config)) {
            $io->error('No CI3 database.php at ' . $config . ' — pass --config=/path/to/application/config/database.php.');

            return Command::FAILURE;
        }

        $groups = LegacyGroupDatabases::groups((string) file_get_contents($config));
        $only = array_values(array_filter(array_map('trim', explode(',', (string) $input->getOption('branches')))));

        $branches = LegacyGroupDatabases::branches(
            $source,
            $groups,
            fn (string $database): bool => $this->schema->databaseExists($database),
            $only
        );

        $io->title('Group adoption ' . ($dryRun ? '(dry run)' : ''));

        $io->writeln(sprintf('  head office  %s  →  %s', $source, $key));

        foreach ($branches as $suffix => $database) {
            $io->writeln(sprintf('  branch       %-28s →  %s', $database, LegacyGroupDatabases::keyFor($key, $suffix)));
        }

        if ($branches === []) {
            $io->writeln('  no branch database exists — this is a single-database customer: adopt it with app:tenant:adopt instead.');
        }

        $io->newLine();

        $rows = [];
        $failed = 0;

        // The head office first: a branch cannot be adopted under a group that
        // does not exist yet.
        $hq = $this->adopter->adopt([
            'source_db' => $source,
            'key' => $key,
            'name' => (string) $input->getOption('name'),
            'email' => (string) $input->getOption('email'),
            'phone' => (string) $input->getOption('phone'),
            'contact' => (string) $input->getOption('contact'),
            'plan' => (string) $input->getOption('plan'),
            'parent' => '',
            'domain' => (string) $input->getOption('domain'),
            'files_dir' => '',
            'dry_run' => $dryRun,
        ], 'cli:adopt-group');

        $rows[] = ['head office', $source, $key, $hq['ok'] ? 'ok' : 'FAILED', $hq['message']];

        if (!$hq['ok']) {
            $io->table(['', 'database', 'key', 'result', 'message'], $rows);
            $io->error('The head office could not be adopted, so no branch was attempted: ' . $hq['message']);

            return Command::FAILURE;
        }

        // In a dry run the head office has not been created, so there is no
        // parent to point at yet: the branch is read as a plain adoption and
        // the plan line says what it *would* be attached to. A dry run must
        // never fail because the thing it is proposing does not exist.
        $parentForBranches = $dryRun && $this->tenants->byKey($key) === null ? '' : $key;

        foreach ($branches as $suffix => $database) {
            $branchKey = LegacyGroupDatabases::keyFor($key, $suffix);

            $result = $this->adopter->adopt([
                'source_db' => $database,
                'key' => $branchKey,
                'name' => '',
                'email' => (string) $input->getOption('email'),
                'phone' => '',
                'contact' => '',
                'plan' => (string) $input->getOption('plan'),
                'parent' => $parentForBranches,
                'domain' => '',
                'files_dir' => '',
                'dry_run' => $dryRun,
            ], 'cli:adopt-group');

            if ($dryRun && $parentForBranches === '') {
                $result['message'] .= ' (would be attached under ' . $key . ')';
            }

            if (!$result['ok']) {
                $failed++;
            }

            $rows[] = ['branch', $database, $branchKey, $result['ok'] ? 'ok' : 'FAILED', $result['message']];
        }

        $io->table(['', 'database', 'key', 'result', 'message'], $rows);

        if ($failed > 0) {
            $io->error(sprintf('%d of %d branch database(s) could not be adopted. The head office and the others are in place.', $failed, \count($branches)));

            return Command::FAILURE;
        }

        $io->success(sprintf(
            '%s: 1 head office and %d branch(es) adopted%s. One invoice covers the group.',
            $dryRun ? 'Dry run' : 'Done',
            \count($branches),
            $dryRun ? ' (nothing was written)' : ''
        ));

        return Command::SUCCESS;
    }
}
