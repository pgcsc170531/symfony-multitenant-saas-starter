<?php

declare(strict_types=1);

namespace App\Command\Platform;

use App\Repository\LandlordAuditRepository;
use App\Tenancy\RetirementFacts;
use App\Tenancy\RetirementGate;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * M3 — the CI3 retirement gate (09 §5): may the old application be deleted?
 *
 *   php bin/console app:retire:check                       # read the tree, the registry and the gate
 *   php bin/console app:retire:check --legacy-customers=0 --archive=/var/backups/salepoint/ci3
 *
 * Seven rows, each either true or false (`RetirementGate` explains them). This
 * command only gathers the facts; the decision is the gate's, so it is
 * unit-tested without a database.
 *
 * Nothing here deletes anything. It answers the question the deletion commit
 * (F8.2) must be able to answer in writing.
 */
#[AsCommand(
    name: 'app:retire:check',
    description: 'The CI3 retirement gate (09 §5): can the old application be deleted yet?'
)]
final class RetireCheckCommand extends Command
{
    /** The CI3 tree and entry points, relative to the repository root (09 §5 row 5). */
    private const LEGACY_PATHS = [
        'application',
        'system',
        'index.php',
        'print_invoice.php',
        'sw.js',
        'manifest.json',
        'manifest-app.json',
    ];

    /** The F8.1 gate suites of 09 §5 row 1, relative to `symfony/`. */
    private const GATE_SUITES = [
        'tests/Golden/FiguresTest.php',
        'tests/Printing/PrintedDocumentsTest.php',
        'tests/Isolation/TenantIsolationTest.php',
        'tests/e2e/parity-suites.spec.ts',
    ];

    /** What still counts as a reference to the old application (09 §5 row 6). */
    private const LEGACY_WIRING = ['SP_LEGACY_ROOT', 'SP_LEGACY_URL', 'SP_LEGACY_DB_', ':8090'];

    public function __construct(
        private readonly LandlordAuditRepository $audit,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
        #[Autowire('%env(default::SP_PLATFORM_ROOT)%')] private readonly ?string $platformRoot = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('legacy-customers', null, InputOption::VALUE_REQUIRED, 'How many customers are still on a CI3 install (0 = none).')
            ->addOption('archive', null, InputOption::VALUE_REQUIRED, 'Directory holding the CI3 database dumps (09 §5 row 4).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $repo = $this->repoRoot();

        $archive = trim((string) $input->getOption('archive'));
        $archive = $archive !== '' ? $archive : null;

        $declared = $input->getOption('legacy-customers');
        $adoptions = $this->audit->adoptions();

        $facts = new RetirementFacts(
            missingSuites: $this->missingSuites(),
            legacyTree: $this->legacyTree($repo),
            legacyWiring: $this->legacyWiring($repo),
            ci3Routes: $this->ci3Routes(),
            adopted: $adoptions['adopted'],
            lastCutoverAt: $adoptions['last_at'],
            archive: $archive,
            archiveFiles: $archive !== null ? $this->files($archive) : 0,
            legacyCustomers: $declared !== null ? (int) $declared : null,
            now: new \DateTimeImmutable(),
        );

        $rows = RetirementGate::rows($facts);

        $io->title('CI3 retirement gate (09 §5)');

        $table = [];

        foreach ($rows as $row) {
            $table[] = [$row['gate'], $row['ok'] ? 'ok' : 'OPEN', $row['detail']];
        }

        $io->table(['gate', 'state', 'what is measured'], $table);

        $open = 0;

        foreach ($rows as $row) {
            if (!$row['ok']) {
                $open++;
            }
        }

        if (RetirementGate::ready($rows)) {
            $io->success('Every gate is green: the CI3 retirement is complete and recorded.');

            return Command::SUCCESS;
        }

        $treeGone = $this->legacyTree($repo) === [];

        $io->error($treeGone
            ? sprintf('%d of %d gate(s) still open — the CI3 tree is already deleted (F8.2); what remains is the record: which customers came over, the soak after the last cutover, and where their old databases are archived.', $open, \count($rows))
            : sprintf('%d of %d gate(s) still open — the CI3 application must not be deleted yet.', $open, \count($rows)));

        return Command::FAILURE;
    }

    /**
     * The repository root, where the CI3 tree lived beside `symfony/`.
     *
     * The Symfony container sees the Symfony application as its project dir and
     * the repository as the read-only platform mount, so the mount is the honest
     * answer when it exists; a checkout without the mount falls back to the
     * parent directory.
     */
    private function repoRoot(): string
    {
        $platform = rtrim(trim((string) $this->platformRoot), '/');

        if ($platform !== '' && is_dir($platform)) {
            return $platform;
        }

        return \dirname(rtrim($this->projectDir, '/'));
    }

    /** @return list<string> */
    private function missingSuites(): array    {
        $missing = [];

        foreach (self::GATE_SUITES as $suite) {
            if (!is_file(rtrim($this->projectDir, '/') . '/' . $suite)) {
                $missing[] = $suite;
            }
        }

        return $missing;
    }

    /** @return list<string> */
    private function legacyTree(string $repo): array
    {
        $present = [];

        foreach (self::LEGACY_PATHS as $path) {
            if (file_exists($repo . '/' . $path)) {
                $present[] = $path;
            }
        }

        return $present;
    }

    /** @return list<string> "file — marker" for every leftover reference to the old app */
    private function legacyWiring(string $repo): array
    {
        $hits = [];

        $files = [
            $repo . '/docker-compose.yml',
            $repo . '/.env.example',
            rtrim($this->projectDir, '/') . '/config/services.yaml',
            rtrim($this->projectDir, '/') . '/.env',
        ];

        foreach ($files as $file) {
            if (!is_file($file)) {
                continue;
            }

            $text = (string) file_get_contents($file);

            foreach (self::LEGACY_WIRING as $marker) {
                if (str_contains($text, $marker)) {
                    $hits[] = basename($file) . ' (' . $marker . ')';
                }
            }
        }

        return $hits;
    }

    /** How many routes `config/parity.yml` still gives to CI3. */
    private function ci3Routes(): int
    {
        $file = rtrim($this->projectDir, '/') . '/config/parity.yml';

        if (!is_file($file)) {
            return 0;
        }

        try {
            $data = Yaml::parseFile($file);
        } catch (\Throwable) {
            return 0;
        }

        return \is_array($data['ci3'] ?? null) ? \count($data['ci3']) : 0;
    }

    /** How many files a directory holds, recursively. */
    private function files(string $dir): int
    {
        if (!is_dir($dir)) {
            return 0;
        }

        $count = 0;

        try {
            $walk = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($walk as $file) {
                if ($file->isFile()) {
                    $count++;
                }
            }
        } catch (\Throwable) {
            return 0;
        }

        return $count;
    }
}
