<?php

declare(strict_types=1);

namespace App\Command\Platform;

use App\Billing\BillingEnforcer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * F7.3 — the billing ladder, run daily.
 *
 * Port of `Worker::enforce()` (CI3). It is a DRY RUN unless `--live` is given,
 * exactly as the legacy command was: the first time an operator runs it they
 * read what it would do before it does it.
 *
 *   bin/console app:tenant:enforce            — report only
 *   bin/console app:tenant:enforce --live     — move the businesses
 *
 * Cron: 0 6 * * * cd /app && php bin/console app:tenant:enforce --live
 *
 * The ladder: paid period covers today → active; period ended inside the grace
 * window → warned, still trading; grace over → suspended (read-only); a later
 * payment → active again. It never deletes anything.
 */
#[AsCommand(
    name: 'app:tenant:enforce',
    description: 'Run the subscription ladder: warn, then suspend when the grace window is over.'
)]
final class EnforceCommand extends Command
{
    public function __construct(private readonly BillingEnforcer $enforcer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('live', null, InputOption::VALUE_NONE, 'Apply the changes. Without it nothing is written.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $live = (bool) $input->getOption('live');

        $result = $this->enforcer->run('worker', !$live);

        $io->writeln(sprintf(
            'Salepoint billing ladder — %s (%d business(es) checked)',
            $live ? 'LIVE' : 'dry run',
            $result['checked']
        ));

        if ($result['actions'] === []) {
            $io->writeln('Nothing to change.');

            return Command::SUCCESS;
        }

        foreach ($result['actions'] as $action) {
            $io->writeln(sprintf(
                '  %-9s %-20s %s  %s',
                $action['action'],
                $action['tenant_key'],
                $action['tenant_state'] . ' → ' . $this->after((string) $action['action']),
                $action['reason']
            ));
        }

        $io->writeln('');
        $io->writeln(\count($result['actions']) . ' action(s) ' . ($live ? 'applied.' : 'would be applied.'));

        if (!$live) {
            $io->writeln('Nothing was written. Re-run with --live to apply.');
        }

        return Command::SUCCESS;
    }

    private function after(string $action): string
    {
        return match ($action) {
            'suspend' => 'suspended',
            'grace' => 'active (past_due)',
            default => 'active',
        };
    }
}
