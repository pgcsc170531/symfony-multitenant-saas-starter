<?php

declare(strict_types=1);

namespace App\Tenancy;

/**
 * 09 §3 (M2) — reading a CI3 installation's branches out of its `database.php`.
 *
 * A customer who ran several branches on CodeIgniter kept them as **connection
 * groups**: `db_kofarguga`, `db_duara`, `db_jibia`… each pointing at
 * `<their main database>_<suffix>` (`kyahi_kofarguga`). After adoption every one
 * of those is its own tenant with its own database and its own app — the branch
 * is not a suffix any more, it is a business.
 *
 * So this class answers three questions about that file, and nothing else:
 * which groups exist, what database each one pointed at, and what key the
 * branch should get in the registry.
 *
 * It reads the file as **text**, not by including it: a `database.php` builds
 * its values from `getenv()` and from whoever is requesting, and the answers we
 * want (the group names and the suffix rule) are the file's shape, not its
 * output. Pure, so the parsing is unit-tested.
 */
final class LegacyGroupDatabases
{
    /**
     * The connection groups a CI3 `database.php` defines, without `default`.
     *
     * @return array<string,string> group name => suffix, e.g. `db_kofarguga` => `kofarguga`
     */
    public static function groups(string $php): array
    {
        $groups = [];

        // $db['db_kofarguga']['database'] = …
        if (preg_match_all('/\$db\[\s*[\'"]([a-zA-Z0-9_]+)[\'"]\s*\]\s*\[\s*[\'"]database[\'"]\s*\]\s*=/', $php, $hits) > 0) {
            foreach ($hits[1] as $name) {
                $groups[$name] = true;
            }
        }

        // foreach (array('db_uba', 'db_dandume') as $sp_group) { $db[$sp_group] … }
        if (preg_match_all('/foreach\s*\(\s*array\s*\(([^)]*)\)\s*as\s+\$[a-z_]+/i', $php, $loops) > 0) {
            foreach ($loops[1] as $list) {
                if (preg_match_all('/[\'"]([a-zA-Z0-9_]+)[\'"]/', $list, $names) > 0) {
                    foreach ($names[1] as $name) {
                        $groups[$name] = true;
                    }
                }
            }
        }

        unset($groups['default']);

        $out = [];

        foreach (array_keys($groups) as $name) {
            $suffix = (string) preg_replace('/^db_/', '', (string) $name);

            // A group with no suffix is the main database under another name:
            // nothing to branch from.
            if ($suffix !== '' && $suffix !== (string) $name) {
                $out[(string) $name] = $suffix;
            }
        }

        ksort($out);

        return $out;
    }

    /** What CI3 pointed that group at: `<hq database>_<suffix>`. */
    public static function databaseFor(string $hqDatabase, string $suffix): string
    {
        return strtolower(trim($hqDatabase)) . '_' . strtolower(trim($suffix));
    }

    /**
     * The registry key for the branch: the head office's key and the suffix.
     *
     * `kofarguga` alone would collide with the next customer who also has a
     * Kofar Guga branch, so the head office's key is part of it. Trimmed to the
     * 30 characters a tenant key may have (10 §1).
     */
    public static function keyFor(string $hqKey, string $suffix): string
    {
        $key = strtolower(trim($hqKey)) . '-' . strtolower(trim($suffix));
        $key = (string) preg_replace('/[^a-z0-9-]+/', '-', $key);
        $key = trim((string) preg_replace('/-+/', '-', $key), '-');

        return substr($key, 0, 30);
    }

    /**
     * The branches to adopt: every group whose database exists, unless the
     * operator named a subset.
     *
     * @param array<string,string>  $groups    group => suffix, as `groups()` returns
     * @param callable(string):bool $exists    whether a database exists on the server
     * @param list<string>          $only      group names to keep (empty = all)
     *
     * @return array<string,string> suffix => database name
     */
    public static function branches(string $hqDatabase, array $groups, callable $exists, array $only = []): array
    {
        $out = [];

        foreach ($groups as $group => $suffix) {
            if ($only !== [] && !\in_array((string) $group, $only, true) && !\in_array($suffix, $only, true)) {
                continue;
            }

            $database = self::databaseFor($hqDatabase, $suffix);

            if ($database === strtolower(trim($hqDatabase))) {
                continue;
            }

            if ($exists($database)) {
                $out[$suffix] = $database;
            }
        }

        return $out;
    }
}
