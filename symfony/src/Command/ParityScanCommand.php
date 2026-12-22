<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Writes `config/parity.yml` — who serves which route, right now, measured.
 *
 * During the migration both applications are live. Two owners for one URL is
 * how a shop gets a half-migrated screen and a wrong price, so ownership has to
 * be a written fact, not a memory:
 *
 *   • every public method of every CI3 controller  -> owner: ci3
 *   • every route Symfony has registered now       -> owner: symfony
 *
 * The file is regenerated, never hand-maintained. A move from ci3 to symfony is
 * a reviewable one-line diff in that file plus the code that justifies it.
 *
 *   php bin/console app:parity:scan           # write config/parity.yml
 *   php bin/console app:parity:scan --check   # fail if the file is stale
 */
#[AsCommand(name: 'app:parity:scan', description: 'Scan CI3 controllers and Symfony routes into config/parity.yml')]
final class ParityScanCommand extends Command
{
    /** Controllers that are not part of the 25 screen tasks (AGENTS.md §9, §10). */
    private const NOT_SCREENS = [
        'console', 'home', 'signup', 'subscription', 'billing', 'worker',
        'langswitch', 'help', 'shop', 'shopadmin',
    ];

    public function __construct(
        private readonly RouterInterface $router,
        private readonly string $projectDir,
        private readonly string $legacyRoot,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('check', null, InputOption::VALUE_NONE, 'Exit non-zero when the file differs from the scan');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $ci3 = $this->scanCi3();
        $symfony = $this->scanSymfony();
        $moves = $this->moves();

        // A route listed in parity.moves.yml has exactly one live owner: Symfony.
        // The CI3 method still exists (rollback), it just no longer serves the URL.
        $retired = [];
        foreach ($moves as $ci3Route => $symfonyPath) {
            if (isset($ci3[$ci3Route])) {
                $ci3[$ci3Route] = 'retired';
                $retired[$ci3Route] = $symfonyPath;
            }
        }

        $all = array_values(array_diff(array_intersect(array_keys($ci3), $symfony), array_keys($retired)));
        $declared = $this->knownOverlaps();
        $overlap = array_values(array_diff($all, $declared));

        $yaml = Yaml::dump([
            'generated_by' => 'bin/console app:parity:scan',
            'note' => 'One owner per route during the migration. Regenerate, never hand-edit.',
            'ci3' => $ci3,
            'symfony' => $symfony,
            'moved' => $retired,
        ], 3, 2);

        $target = $this->projectDir . '/config/parity.yml';

        $io->writeln(sprintf('  ci3 methods       %4d', \count($ci3)));
        $io->writeln(sprintf('  symfony routes    %4d', \count($symfony)));

        if ($overlap !== []) {
            $io->warning('Routes served by BOTH applications: ' . implode(', ', $overlap));
        }

        if ($all !== [] && $overlap === []) {
            $io->writeln('  (documented overlaps, on purpose: ' . implode(', ', $all) . ')');
        }

        if ($input->getOption('check')) {
            $current = is_file($target) ? (string) file_get_contents($target) : '';

            if ($current !== $yaml) {
                $io->error('config/parity.yml is stale — run `bin/console app:parity:scan`.');

                return Command::FAILURE;
            }

            $io->success('config/parity.yml is up to date.');

            return Command::SUCCESS;
        }

        file_put_contents($target, $yaml);
        $io->success('Wrote config/parity.yml');

        return Command::SUCCESS;
    }

    /**
     * The hand-maintained list of routes that have moved (config/parity.moves.yml).
     *
     * @return array<string,string> ci3 route => symfony path
     */
    private function moves(): array
    {
        $file = $this->projectDir . '/config/parity.moves.yml';

        if (!is_file($file)) {
            return [];
        }

        $data = Yaml::parseFile($file);

        return \is_array($data['moves'] ?? null) ? $data['moves'] : [];
    }

    /**
     * Overlaps that are deliberate during the migration window (documented in the same
     * file). They are reported, never silently dropped.
     *
     * @return array<int,string>
     */
    private function knownOverlaps(): array
    {
        $file = $this->projectDir . '/config/parity.moves.yml';

        if (!is_file($file)) {
            return [];
        }

        $data = Yaml::parseFile($file);
        $out = [];

        foreach ((array) ($data['overlaps'] ?? []) as $row) {
            if (\is_array($row) && isset($row['route'])) {
                $out[] = (string) $row['route'];
            }
        }

        return $out;
    }

    /** @return array<int,string> `controller/method` for every public CI3 method */
    private function scanCi3(): array
    {
        $dir = $this->legacyRoot . '/application/controllers';
        $out = [];

        // Root controllers (`/customers/view`) and one folder deep
        // (`/landlord/tenants` → `landlord/tenants/index`). The console lives in
        // `controllers/landlord/`, so a scan of the root alone would leave the
        // whole platform tier out of the ownership register.
        $files = array_merge(glob($dir . '/*.php') ?: [], glob($dir . '/*/*.php') ?: []);
        sort($files);

        foreach ($files as $file) {
            $name = basename($file, '.php');

            if (str_contains($name, 'to_delete') || str_contains($name, ' Copy')) {
                continue;   // legacy junk, never migrating (AGENTS.md §9)
            }

            $source = (string) file_get_contents($file);

            // Anchored at the start of a line: a docblock that says "this class
            // is called Console" must not be read as the class name.
            if (!preg_match('/^\s*(?:final\s+|abstract\s+)?class\s+(\w+)/mi', $source, $m)) {
                continue;
            }

            $class = $m[1];

            if (!preg_match_all('/public\s+function\s+(\w+)\s*\(/i', $source, $methods, PREG_SET_ORDER)) {
                continue;
            }

            $relative = substr($file, \strlen($dir) + 1);
            $folder = str_contains($relative, '/') ? strtolower(dirname($relative)) : '';

            // The console is the vendor tier, never one of the 25 business
            // screens (AGENTS.md §9), wherever it sits on disk.
            $isScreen = $folder === '' && !\in_array(strtolower($class), self::NOT_SCREENS, true);

            foreach ($methods as $method) {
                $methodName = $method[1];

                if (\in_array(strtolower($methodName), ['__construct', 'get_instance'], true)) {
                    continue;
                }

                $route = ($folder !== '' ? $folder . '/' : '') . strtolower($class) . '/' . strtolower($methodName);
                $out[$route] = $isScreen ? 'screen' : 'platform';
            }
        }

        ksort($out);

        return $out;
    }

    /** @return array<int,string> */
    private function scanSymfony(): array
    {
        $out = [];

        foreach ($this->router->getRouteCollection() as $name => $route) {
            if ($name === '_wdt' || $name === '_profiler' || str_starts_with($name, '_')) {
                continue;
            }

            $out[] = $route->getPath();
        }

        sort($out);

        return $out;
    }
}
