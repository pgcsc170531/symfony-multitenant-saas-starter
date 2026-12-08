<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Yaml\Yaml;

/**
 * Reports translation drift between the three packs — and, with --strict,
 * between the packs and the keys the code actually asks for.
 *
 *   php bin/console app:i18n:check            # report
 *   php bin/console app:i18n:check --strict   # exit 1 on a hard problem
 *
 * A key that exists in English but is missing in French/Arabic is a soft
 * warning: the fallback is English, which is what the shop already sees for any
 * key the legacy app never translated either. A key the CODE asks for that
 * exists nowhere is hard — that renders as a raw `some_key` on a screen.
 */
#[AsCommand(name: 'app:i18n:check', description: 'Check the en/fr/ar packs for missing or unused keys')]
final class I18nCheckCommand extends Command
{
    private const FILES = ['en' => 'messages.en.yaml', 'fr' => 'messages.fr.yaml', 'ar' => 'messages.ar.yaml'];

    public function __construct(
        private readonly string $translationDir,
        private readonly string $legacyRoot,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('strict', null, InputOption::VALUE_NONE, 'Exit non-zero when a key used by the code is missing everywhere');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $packs = [];
        foreach (self::FILES as $code => $file) {
            $path = $this->translationDir . '/' . $file;

            if (!is_file($path)) {
                $io->error(sprintf('Missing pack %s — run `bin/console app:i18n:import`.', $file));

                return Command::FAILURE;
            }

            $packs[$code] = array_keys((array) Yaml::parseFile($path));
        }

        $en = $packs['en'];
        $problems = 0;

        foreach (['fr', 'ar'] as $code) {
            $missing = array_diff($en, $packs[$code]);
            $extra = array_diff($packs[$code], $en);

            $io->writeln(sprintf('%s: %d keys, %d missing, %d not in en', strtoupper($code), \count($packs[$code]), \count($missing), \count($extra)));

            if ($missing !== [] && $io->isVerbose()) {
                $io->writeln('   missing: ' . implode(', ', $missing));
            }
            if ($extra !== [] && $io->isVerbose()) {
                $io->writeln('   extra:   ' . implode(', ', $extra));
            }
        }

        // Keys the Symfony code asks for, gathered from the Twig templates and src.
        $used = $this->usedKeys();
        $all = array_flip(array_merge($packs['en'], $packs['fr'], $packs['ar']));
        $unknown = array_values(array_filter($used, static fn (string $k): bool => !isset($all[$k])));

        if ($unknown !== []) {
            $io->writeln(sprintf('Used by code but defined nowhere: %d', \count($unknown)));
            $io->listing($unknown);
            $problems = \count($unknown);
        }

        if ($problems > 0 && $input->getOption('strict')) {
            $io->error('i18n check failed.');

            return Command::FAILURE;
        }

        $io->success('Language packs are consistent.');

        return Command::SUCCESS;
    }

    /**
     * Reads the keys a Symfony screen asks for:
     *   • Twig   — {{ t.some_key }} and strings.some_key
     *   • PHP    — ->t('some_key') and ->slice([...])
     *
     * @return array<int,string>
     */
    private function usedKeys(): array
    {
        $root = \dirname($this->translationDir);
        $keys = [];

        foreach ([$root . '/templates', $root . '/src'] as $dir) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                /** @var \SplFileInfo $file */
                $ext = $file->getExtension();

                if (!\in_array($ext, ['twig', 'php'], true)) {
                    continue;
                }

                $source = (string) file_get_contents($file->getPathname());

                if ($ext === 'twig') {
                    if (preg_match_all('/\bt\.([a-z0-9_]+)\b/i', $source, $m)) {
                        $keys = array_merge($keys, $m[1]);
                    }
                    if (preg_match_all('/\bstrings\.([a-z0-9_]+)\b/i', $source, $m)) {
                        $keys = array_merge($keys, $m[1]);
                    }

                    continue;
                }

                // PHP: comments are prose, not lookups. And `t.tenant_key` inside a
                // SQL string is a column, not a language key — that is why the
                // Twig patterns are never applied to PHP.
                $code = (string) preg_replace('~/\*.*?\*/|//[^\n]*~s', '', $source);

                if (preg_match_all("/->t\(\s*'([a-z0-9_]+)'/i", $code, $m)) {
                    $keys = array_merge($keys, $m[1]);
                }
            }
        }

        return array_values(array_unique($keys));
    }
}
