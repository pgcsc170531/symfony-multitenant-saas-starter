<?php

declare(strict_types=1);

namespace App\Command\Platform;

use App\Repository\LandlordTenantRepository;
use App\Tenancy\TenantProvisioner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * F7.3 — apply the tenant migration history.
 *
 * Port of `Worker::migrate()` (CI3). Every business database records what it has
 * seen in its own `schema_migrations`, so this only ever runs the files a
 * business is missing — and never rewrites the ones it has.
 *
 *   bin/console app:tenant:migrate            — every live business
 *   bin/console app:tenant:migrate acme        — one business by key
 *   bin/console app:tenant:migrate --dry-run   — only say what would run
 *
 * A destructive migration is refused before it is recorded (TenantSchema keeps
 * the list of tables a migration may never drop); the run stops and names the
 * file.
 */
#[AsCommand(
    name: 'app:tenant:migrate',
    description: 'Apply pending sql/migrations/db_upgrade_*.sql to business databases.'
)]
final class MigrateCommand extends Command
{
    public function __construct(
        private readonly TenantProvisioner $provisioner,
        private readonly LandlordTenantRepository $tenants,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('key', InputArgument::OPTIONAL, 'One business by tenant key; all of them when omitted.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would run, change nothing.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $key = trim((string) $input->getArgument('key'));
        $dryRun = (bool) $input->getOption('dry-run');

        $tenants = $key !== '' ? array_filter([$this->tenants->byKey($key)]) : $this->tenants->search();

        if ($tenants === []) {
            $io->writeln('No matching business.');

            return Command::FAILURE;
        }

        $failed = 0;

        foreach ($tenants as $tenant) {
            $id = (int) $tenant['id'];
            $label = $tenant['tenant_key'] . ' (' . $tenant['db_name'] . ')';

            if ($dryRun) {
                $pending = $this->provisioner->pendingMigrations($id);
                $io->writeln($label . ': ' . ($pending === [] ? 'up to date' : \count($pending) . ' pending'));

                foreach ($pending as $file) {
                    $io->writeln('    ' . $file);
                }

                continue;
            }

            try {
                $report = $this->provisioner->migrate($id);

                if ($report['applied'] === []) {
                    $io->writeln($label . ': up to date (' . $report['already'] . ' recorded)');
                    continue;
                }

                $io->writeln($label . ': ' . \count($report['applied']) . ' applied, '
                    . $report['skipped_statements'] . ' statement(s) already present');
            } catch (\Throwable $e) {
                $failed++;
                $io->writeln($label . ': REFUSED — ' . $e->getMessage());
            }
        }

        return $failed === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}
