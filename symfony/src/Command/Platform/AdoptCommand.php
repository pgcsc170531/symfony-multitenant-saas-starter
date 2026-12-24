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
 * M1 — adopt an existing CI3 business (09 §2).
 *
 *   bin/console app:tenant:adopt --source-db=kyahi --key=hilltop \
 *       --name="Hilltop Stores" --email=owner@hilltop.ng --plan=standard \
 *       [--parent=<hq-key>] [--domain=hilltop.ng] [--files-dir=/backup/kyahi/assets] \
 *       [--dry-run]
 *
 * Reads the source database, copies it into `sp_<key>`, registers the tenant,
 * applies the additive migration history, copies the customer's files when a
 * folder is given, grants the runtime account, PROVES the copy with an
 * old-vs-new report and only then makes the tenant live.
 *
 * The source is never written to and the old install keeps serving until the
 * customer's DNS moves. A dry run reads both sides and changes nothing.
 */
#[AsCommand(
    name: 'app:tenant:adopt',
    description: 'Adopt an existing CI3 database as a tenant (copy, migrate, verify, activate).'
)]
final class AdoptCommand extends Command
{
    public function __construct(private readonly TenantAdopter $adopter)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('source-db', null, InputOption::VALUE_REQUIRED, 'The legacy database to adopt (for example kyahi).')
            ->addOption('key', null, InputOption::VALUE_REQUIRED, 'The business address / tenant key (for example hilltop).')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Business name (default: the source site_setting.site_name).')
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'Owner email (default: the source administrator).')
            ->addOption('phone', null, InputOption::VALUE_REQUIRED, 'Contact phone.')
            ->addOption('contact', null, InputOption::VALUE_REQUIRED, 'Contact name.')
            ->addOption('plan', null, InputOption::VALUE_REQUIRED, 'Plan code or id to put the business on.')
            ->addOption('parent', null, InputOption::VALUE_REQUIRED, 'Head office tenant key, to adopt this database as a branch of a group.')
            ->addOption('domain', null, InputOption::VALUE_REQUIRED, 'The customer\'s own domain to attach (pending verification).')
            ->addOption('files-dir', null, InputOption::VALUE_REQUIRED, 'The old install\'s assets folder (…/assets), to copy the logo and product photos from.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Read both sides and report; change nothing.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $options = [
            'source_db' => (string) $input->getOption('source-db'),
            'key' => (string) $input->getOption('key'),
            'name' => (string) $input->getOption('name'),
            'email' => (string) $input->getOption('email'),
            'phone' => (string) $input->getOption('phone'),
            'contact' => (string) $input->getOption('contact'),
            'plan' => (string) $input->getOption('plan'),
            'parent' => (string) $input->getOption('parent'),
            'domain' => (string) $input->getOption('domain'),
            'files_dir' => (string) $input->getOption('files-dir'),
            'dry_run' => (bool) $input->getOption('dry-run'),
        ];

        $result = $this->adopter->adopt($options, 'cli:adopt');

        $io->title('Adoption ' . ($options['dry_run'] ? '(dry run)' : ''));

        foreach ($result['steps'] as $step) {
            $io->writeln(sprintf('  %-22s %-10s %s', $step['step'], $step['status'], $step['detail']));
        }

        $compare = $result['report']['compare'] ?? null;
        $dryRun = (bool) ($result['report']['dry_run'] ?? false);

        if (is_array($compare) && $compare !== []) {
            $io->section($dryRun ? 'What would be adopted' : 'Old vs new');

            $rows = [];

            foreach ($compare['figures'] as $name => $pair) {
                $rows[] = $dryRun
                    ? [$name, (string) $pair['source']]
                    : [$name, (string) $pair['source'], (string) $pair['target'], $pair['source'] === $pair['target'] ? 'same' : 'DIFFERS'];
            }

            $io->table($dryRun ? ['Figure', 'Source'] : ['Figure', 'Source', 'New', ''], $rows);
        }

        if ($result['ok']) {
            $io->success($result['message']);

            return Command::SUCCESS;
        }

        $io->error($result['message']);

        return Command::FAILURE;
    }
}
