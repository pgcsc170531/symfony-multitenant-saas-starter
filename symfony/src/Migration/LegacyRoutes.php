<?php

namespace App\Migration;

use Symfony\Component\Yaml\Yaml;

/**
 * The routes the CodeIgniter app still owns.
 *
 * Read from `config/parity.yml` — the same file the parity gate keeps honest — so
 * this list can never be hand-maintained or drift from reality. During the
 * migration the rail is CI3's rail: it links to screens Symfony does not own yet,
 * and this is how those links keep working instead of dead-ending in a 404.
 */
final class LegacyRoutes
{
    /** @var array<string,string>|null path => owner */
    private ?array $paths = null;

    public function __construct(private readonly string $projectDir)
    {
    }

    /** Is this path (no leading slash, no query) a route the legacy app serves? */
    public function owns(string $path): bool
    {
        $path = trim($path, '/');

        if ($path === '') {
            return false;
        }

        return isset($this->all()[$path]);
    }

    /** @return array<string,string> */
    public function all(): array
    {
        if ($this->paths !== null) {
            return $this->paths;
        }

        $file = $this->projectDir . '/config/parity.yml';

        if (!is_file($file)) {
            return $this->paths = [];
        }

        try {
            $parsed = Yaml::parseFile($file);
        } catch (\Throwable) {
            return $this->paths = [];
        }

        $ci3 = \is_array($parsed) && \is_array($parsed['ci3'] ?? null) ? $parsed['ci3'] : [];

        return $this->paths = array_map('strval', $ci3);
    }
}
