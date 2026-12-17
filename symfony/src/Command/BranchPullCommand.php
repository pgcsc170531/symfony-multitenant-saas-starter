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
 * Pull outbound transfer documents from every active link (BRANCH_NETWORK.md §6.3).
 *
 *   php bin/console branch:pull --tenant=demo
 *
 * The receiver pulls, so a branch behind NAT still works. A repeated run is
 * harmless (`supply_ref` is unique).
 */
#[AsCommand(name: 'branch:pull', description: 'Pull transfer documents from every active linked business')]
final class BranchPullCommand extends Command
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

        $results = $this->puller->pull();

        if ($results === []) {
            $io->writeln('No active links for ' . $tenantKey . '.');

            return Command::SUCCESS;
        }

        $rows = [];

        foreach ($results as $result) {
            $rows[] = [
                (string) $result['link_id'],
                $result['peer'],
                (string) $result['created'],
                (string) $result['updated'],
                (string) $result['cancelled'],
                $result['error'] ?? 'ok',
            ];
        }

        $io->table(['Link', 'Peer', 'New', 'Existing', 'Cancelled', 'Result'], $rows);

        $failed = array_filter($results, static fn (array $r): bool => $r['error'] !== null);

        return $failed === [] ? Command::SUCCESS : Command::FAILURE;
    }
}
