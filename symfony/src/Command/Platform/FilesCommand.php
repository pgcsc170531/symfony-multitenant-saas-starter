<?php

declare(strict_types=1);

namespace App\Command\Platform;

use App\Media\TenantFileBackfill;
use App\Repository\LandlordTenantRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * M0 — give every business its own copy of the files it uses.
 *
 * A dry run by default, like the other tenant commands: read what would be
 * copied, then run it with `--live`.
 *
 *   bin/console app:tenant:files            — report only, every business
 *   bin/console app:tenant:files acme       — one business
 *   bin/console app:tenant:files --live     — copy the files
 *
 * Nothing is moved: the shared legacy folders stay, so an install that is still
 * served by the old application keeps working while both are live.
 */
#[AsCommand(
    name: 'app:tenant:files',
    description: 'Copy each business\'s logo and product photos into its own folder (M0).'
)]
final class FilesCommand extends Command
{
    public function __construct(
        private readonly TenantFileBackfill $backfill,
        private readonly LandlordTenantRepository $tenants,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('key', InputArgument::OPTIONAL, 'One business by tenant key; all of them when omitted.')
            ->addOption('live', null, InputOption::VALUE_NONE, 'Copy the files. Without it nothing is written.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $key = trim((string) $input->getArgument('key'));
        $dryRun = !$input->getOption('live');

        $tenants = $key !== '' ? array_filter([$this->tenants->byKey($key)]) : $this->tenants->search();

        if ($tenants === []) {
            $io->writeln('No matching business.');

            return Command::FAILURE;
        }

        $io->writeln(sprintf('Salepoint tenant files — %s', $dryRun ? 'dry run' : 'LIVE'));

        foreach ($tenants as $tenant) {
            if ((string) $tenant['status'] === 'requested') {
                continue; // no database yet — nothing to read
            }

            $result = $this->backfill->backfill((string) $tenant['tenant_key'], (string) $tenant['db_name'], $dryRun);
            $logo = $result['logo'];
            $p = $result['products'];

            $io->writeln(sprintf(
                '  %-22s logo: %-11s photos: %d copied, %d already there, %d missing',
                (string) $tenant['tenant_key'],
                $logo,
                $p['copied'],
                $p['present'],
                $p['missing']
            ));

            foreach ($result['notes'] as $note) {
                $io->writeln('      ! ' . $note);
            }
        }

        if ($dryRun) {
            $io->writeln('Nothing was written. Re-run with --live to copy.');
        }

        return Command::SUCCESS;
    }
}
