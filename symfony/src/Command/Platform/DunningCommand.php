<?php

declare(strict_types=1);

namespace App\Command\Platform;

use App\Billing\Dunning;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * F7.3 — the reminders, run daily.
 *
 * Port of `Worker::dunning()` (CI3). A DRY RUN unless `--live` is given, the
 * same rule as `app:tenant:enforce`: the first time an operator runs it they
 * read what it would do before it does it.
 *
 *   bin/console app:tenant:dunning            — report only
 *   bin/console app:tenant:dunning --live     — send the notices
 *
 * Cron: 30 7 * * * cd /app && php bin/console app:tenant:dunning --live
 *
 * It never suspends anything; that is `app:tenant:enforce`. A notice that was
 * already sent inside the window is skipped, so running this twice in a day
 * sends nothing extra.
 */
#[AsCommand(
    name: 'app:tenant:dunning',
    description: 'Send the renewal, trial and unpaid-invoice reminders (once a day each).'
)]
final class DunningCommand extends Command
{
    public function __construct(private readonly Dunning $dunning)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('live', null, InputOption::VALUE_NONE, 'Send the notices. Without it nothing is sent.');
        $this->addOption('today', null, InputOption::VALUE_REQUIRED, 'Use this date (YYYY-MM-DD) instead of today.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $live = (bool) $input->getOption('live');
        $today = (string) ($input->getOption('today') ?? '');

        $result = $this->dunning->run(!$live, $today);

        if (!$result['enabled']) {
            $io->writeln('Reminders are switched off in the billing settings.');

            return Command::SUCCESS;
        }

        $io->writeln(sprintf(
            'Salepoint billing reminders — %s (%s)',
            $live ? 'LIVE' : 'dry run',
            $today !== '' ? $today : date('Y-m-d')
        ));

        if ($result['actions'] === []) {
            $io->writeln('Nothing to remind anybody about.');

            return Command::SUCCESS;
        }

        foreach ($result['actions'] as $action) {
            $io->writeln(sprintf(
                '  %-18s %-20s %-10s %s',
                $action['notice'],
                $action['tenant'],
                $action['result'],
                $action['detail']
            ));
        }

        $io->writeln('');
        $io->writeln(sprintf(
            '%d renewal(s), %d chase(s), %d skipped%s',
            $result['counts']['renewal'],
            $result['counts']['chase'],
            $result['counts']['skipped'],
            $live ? '' : ' — nothing was sent'
        ));

        if (!$live) {
            $io->writeln('Re-run with --live to send them.');
        }

        return Command::SUCCESS;
    }
}
