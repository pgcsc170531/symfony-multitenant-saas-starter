<?php

declare(strict_types=1);

namespace App\Command;

use App\Branch\BranchDocumentPuller;
use App\Tenancy\Registry;
use App\Tenancy\TenantContext;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Ask each linked receiver what it has confirmed (BRANCH_NETWORK.md §6.2).
 *
 *   php bin/console branch:poll-status --tenant=demo
 *
 * Only dispatched transfers are polled; a receiver that has not pulled yet
 * answers 404 and the next tick asks again.
 */
#[AsCommand(name: 'branch:poll-status', description: 'Poll receivers for the status of dispatched transfers')]
final class BranchPollStatusCommand extends Command
{
    public function __construct(
        private readonly BranchDocumentPuller $puller,
        private readonly TenantContext $tenant,
        private readonly Registry $registry,
        #[Autowire('%env(SP_DEMO_DB)%')] private readonly string $fallbackDb,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('tenant', null, InputOption::VALUE_REQUIRED, 'Tenant key (e.g. demo)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $tenantKey = trim((string) ($input->getOption('tenant') ?? ''));

        if ($tenantKey === '') {
            $io->error('Pass --tenant=<business key>.');

            return Command::FAILURE;
        }

        $this->tenant->set($this->registry->demo($tenantKey, $this->fallbackDb));

        if (!$this->tenant->isResolved()) {
            $io->error('That business is not in the registry.');

            return Command::FAILURE;
        }

        $results = $this->puller->pollStatus();

        if ($results === []) {
            $io->writeln('No active links for ' . $tenantKey . '.');

            return Command::SUCCESS;
        }

        $rows = [];

        foreach ($results as $result) {
            $rows[] = [
                (string) $result['link_id'],
                $result['peer'],
                (string) $result['checked'],
                (string) $result['received'],
                $result['error'] ?? 'ok',
            ];
        }

        $io->table(['Link', 'Peer', 'Checked', 'Received', 'Result'], $rows);

        $failed = array_filter($results, static fn (array $r): bool => $r['error'] !== null);

        return $failed === [] ? Command::SUCCESS : Command::FAILURE;
    }
}
