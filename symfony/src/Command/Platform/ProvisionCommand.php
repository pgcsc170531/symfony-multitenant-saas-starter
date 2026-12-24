<?php

declare(strict_types=1);

namespace App\Command\Platform;

use App\Tenancy\TenantProvisioner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * F7.3 — the platform worker: drain the provisioning queue.
 *
 * Port of `Worker::run()` (CI3). Registering a business writes one
 * `provisioning_queue` row; this is the only thing that consumes it, so a
 * "registered" shop becomes a database and a working sign-in instead of a row.
 *
 *   bin/console app:tenant:work            — claim up to five ready jobs
 *   bin/console app:tenant:work --limit=1 — one at a time, for cron
 *   bin/console app:tenant:work --tenant=7 — provision one business by id now
 *
 * A cron entry keeps it moving:
 *   * * * * * cd /app && php bin/console app:tenant:work --limit=5 >> var/log/worker.log 2>&1
 *
 * The console's "Provision now" action calls the same provisioner, so this is a
 * convenience for a server, not the only way in.
 */
#[AsCommand(
    name: 'app:tenant:work',
    description: 'Claim queued provisioning jobs and turn them into working businesses.'
)]
final class ProvisionCommand extends Command
{
    public function __construct(private readonly TenantProvisioner $provisioner)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'How many queued jobs to process (1–50).', '5')
            ->addOption('tenant', null, InputOption::VALUE_REQUIRED, 'Provision this tenant id directly, ignoring the queue.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $tenant = $input->getOption('tenant');

        if ($tenant !== null) {
            $result = $this->provisioner->run((int) $tenant, 'worker');

            $this->report($output, $result, null);

            return $result['ok'] ? Command::SUCCESS : Command::FAILURE;
        }

        $limit = max(1, min(50, (int) $input->getOption('limit')));
        $results = $this->provisioner->process($limit, 'worker');

        if ($results === []) {
            $io->writeln('No queued provisioning jobs are ready.');

            return Command::SUCCESS;
        }

        foreach ($results as $result) {
            $this->report($output, $result, (int) $result['queue_id']);
        }

        $io->writeln(\count($results) . ' job(s) processed.');

        $failed = array_filter($results, static fn (array $r): bool => !$r['ok']);

        return $failed === [] ? Command::SUCCESS : Command::FAILURE;
    }

    /** @param array<string,mixed> $result */
    private function report(OutputInterface $output, array $result, ?int $queueId): void
    {
        $output->writeln('[' . date('Y-m-d H:i:s') . '] '
            . ($queueId !== null ? 'job #' . $queueId . ' · ' : '')
            . ($result['tenant_key'] ?? '') . ' (' . ($result['name'] ?? '') . ')');

        foreach (($result['steps'] ?? []) as $step) {
            $output->writeln(sprintf(
                '  %-16s %-9s %6sms  %s',
                $step['step'],
                $step['status'],
                $step['duration_ms'] ?? '-',
                $step['detail'] ?? ''
            ));
        }

        if ($result['ok']) {
            $output->writeln('  => LIVE at ' . $result['host']);

            if (!empty($result['temp_password'])) {
                // Shown once: the owner changes it at first sign-in. It is never
                // stored in plain text anywhere.
                $output->writeln('  => one-time password: ' . $result['temp_password']);
            }
        } else {
            $output->writeln('  => ' . strtoupper((string) $result['state']) . ': ' . $result['message']);
        }

        $output->writeln('');
    }
}