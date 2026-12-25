<?php

declare(strict_types=1);

namespace App\Command\Platform;

use App\Tenancy\TenantAdopter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * M3 — the T-0 re-copy of 09 §4.
 *
 * An adopted customer keeps trading on CI3 during the rehearsal, so the tenant's
 * tables are replaced with the source's one last time, on the day of the
 * switch, right after the old install is frozen:
 *
 *   php bin/console app:tenant:resync --key=hilltop --dry-run
 *   php bin/console app:tenant:resync --key=hilltop
 *
 * `--source-db` defaults to the database the tenant was adopted from, and the
 * command refuses any other one: re-copying from the wrong source would pour one
 * shop's rows into another shop's tables. A group is re-synced one key at a time
 * (the head office and each branch).
 *
 * After the re-copy the same old-vs-new report an adoption prints is run again:
 * a mismatch means do NOT switch the DNS.
 */
#[AsCommand(
    name: 'app:tenant:resync',
    description: 'Re-copy an adopted customer from CI3 just before the switch (the T-0 step of 09 §4).'
)]
final class ResyncTenantCommand extends Command
{
    public function __construct(private readonly TenantAdopter $adopter)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('key', null, InputOption::VALUE_REQUIRED, 'The adopted tenant to re-copy.')
            ->addOption('source-db', null, InputOption::VALUE_REQUIRED, 'The CI3 database it was adopted from (default: the one recorded at adoption).')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Read both sides and report; write nothing.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $key = strtolower(trim((string) $input->getOption('key')));

        if ($key === '') {
            $io->error('Name the tenant to re-copy: --key=<tenant key>.');

            return Command::FAILURE;
        }

        $dryRun = (bool) $input->getOption('dry-run');

        $result = $this->adopter->resync(
            $key,
            (string) $input->getOption('source-db'),
            $dryRun,
            'cli:resync'
        );

        $io->title('Re-copy ' . $key . ($dryRun ? ' (dry run)' : ''));

        if (($result['report']['compare']['counts'] ?? []) !== []) {
            $rows = [];

            foreach ($result['report']['compare']['counts'] as $row) {
                $rows[] = [$row['table'], $row['source'], $row['target']];
            }

            $io->table(['table', 'source', 'tenant'], $rows);
            $io->writeln(sprintf(
                '  users %d   products %d   customers %d   orders %d',
                (int) $result['report']['compare']['figures']['users']['target'],
                (int) $result['report']['compare']['figures']['products']['target'],
                (int) $result['report']['compare']['figures']['customers']['target'],
                (int) $result['report']['compare']['figures']['orders']['target']
            ));
        }

        if (!$result['ok']) {
            $io->error($result['message']);

            return Command::FAILURE;
        }

        $io->success($result['message']);

        return Command::SUCCESS;
    }
}
