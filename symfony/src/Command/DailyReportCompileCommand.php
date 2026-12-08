<?php

namespace App\Command;

use App\Repository\DailyReportRepository;
use App\Tenancy\Registry;
use App\Tenancy\TenantContext;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Compile a day's report (and print what it stored).
 *
 * The screen compiles on demand, exactly like `Dailyreport::sales_slip()`, but a
 * shop also wants yesterday compiled without anybody opening a page — that is what
 * this is for, and it is how the Symfony figures are compared with the legacy
 * model's on the same data.
 *
 *   php bin/console app:daily-report:compile --tenant=demo --date=2026-12-08 --outlet=1
 */
#[AsCommand(name: 'app:daily-report:compile', description: 'Compile (or recompile) a day\'s report snapshot')]
final class DailyReportCompileCommand extends Command
{
    public function __construct(
        private readonly DailyReportRepository $reports,
        private readonly TenantContext $tenant,
        private readonly Registry $registry,
        #[Autowire('%env(SP_DEMO_DB)%')] private readonly string $fallbackDb,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('tenant', null, InputOption::VALUE_REQUIRED, 'Tenant key (e.g. demo)')
            ->addArgument('date', InputArgument::REQUIRED, 'Date to compile, Y-m-d')
            ->addOption('outlet', null, InputOption::VALUE_REQUIRED, 'Outlet id, 0 = all outlets', '0');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // On the command line there is no Host header to resolve, so the tenant is
        // named explicitly — the same tenant the web request would get for that shop.
        $tenantKey = (string) ($input->getOption('tenant') ?? '');

        if ($tenantKey !== '') {
            $this->tenant->set($this->registry->demo($tenantKey, $this->fallbackDb));
        }

        $date = (string) $input->getArgument('date');
        $outlet = (int) $input->getOption('outlet');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $io->error('The date must be Y-m-d.');

            return Command::INVALID;
        }

        $id = $this->reports->compile($date, $outlet);
        $report = $this->reports->report($date, $outlet);

        if ($report === null) {
            $io->error('Nothing was stored.');

            return Command::FAILURE;
        }

        $io->definitionList(
            ['row' => (string) $id],
            ['tenant' => $this->tenant->key()],
            ['date' => $date],
            ['outlet' => (string) $outlet],
            ['total_sales' => (string) $report['total_sales']],
            ['cash_total' => (string) $report['cash_total']],
            ['transfer_total' => (string) $report['transfer_total']],
            ['other_payment_total' => (string) $report['other_payment_total']],
            ['pos_total' => (string) ($report['pos_total'] ?? '—')],
            ['total_expenses' => (string) $report['total_expenses']],
            ['total_repayments' => (string) $report['total_repayments']],
            ['total_debits' => (string) $report['total_debits']],
            ['total_returns' => (string) $report['total_returns']],
            ['total_tax' => (string) $report['total_tax']],
            ['outstanding_balance' => (string) $report['outstanding_balance']],
            ['cashiers' => (string) \count($report['cashier_data'])],
            ['sales_items' => (string) \count($report['sales_items'])],
        );

        return Command::SUCCESS;
    }
}
