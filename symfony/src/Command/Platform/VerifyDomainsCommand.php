<?php

declare(strict_types=1);

namespace App\Command\Platform;

use App\Domains\DomainVerifier;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * 08 — the domain verifier, run by cron.
 *
 *   * * * * * cd /app && php bin/console app:domains:verify
 *
 * A pending domain is looked at on every run (the owner is sitting at the
 * screen); an active one once a day. A host that stops answering three checks in
 * a row becomes `failed` — the shop falls back to its platform subdomain, and a
 * single good answer brings it back.
 */
#[AsCommand(
    name: 'app:domains:verify',
    description: 'Check that each custom domain really points at this platform.'
)]
final class VerifyDomainsCommand extends Command
{
    public function __construct(private readonly DomainVerifier $verifier)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('domain', null, InputOption::VALUE_REQUIRED, 'Check one hostname only.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Report what would be set; change nothing.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        $result = $this->verifier->run($dryRun, (string) $input->getOption('domain'));

        $io->writeln(sprintf(
            'Salepoint domains — %s: %d checked, %d active, %d still waiting, %d failed, %d certificates issued',
            $dryRun ? 'dry run' : 'live',
            $result['checked'],
            $result['active'],
            $result['pending'],
            $result['failed'],
            $result['issued']
        ));

        foreach ($result['lines'] as $line) {
            $io->writeln('  ' . $line);
        }

        return Command::SUCCESS;
    }
}
