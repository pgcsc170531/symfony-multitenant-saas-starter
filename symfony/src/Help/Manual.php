<?php

declare(strict_types=1);

namespace App\Help;

use App\Security\Permissions;
use App\Security\SessionUser;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The manual index and its access rules.
 *
 * Port of `application/helpers/help_helper.php`. Content is plain Markdown in
 * `docs/manual/{en,fr,ar}/`; each file's front matter names the screen it
 * documents (`route:`), the permission it needs, and an optional role list.
 *
 * There is no database here on purpose: the Help icon must keep working on a
 * copy whose migrations are behind.
 */
final class Manual
{
    private const FOLDERS = ['english' => 'en', 'french' => 'fr', 'arabic' => 'ar'];

    /** Directory => kind. Order matters: home first, then the groups. */
    private const KINDS = ['' => 'home', 'screens' => 'screen', 'playbooks' => 'playbook'];

    /** @var array<string,array<string,array<string,mixed>>> folder => slug => page */
    private array $indexCache = [];

    public function __construct(
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
        #[Autowire('%env(default::SP_PLATFORM_ROOT)%')] private readonly ?string $platformRoot = null,
    ) {
    }

    /**
     * Where the manual lives.
     *
     * Three layouts, in order:
     *   • the release copies `docs/manual` inside the Symfony project;
     *   • the host repo has it one level up (`symfony/../docs/manual`);
     *   • the dev container mounts the repository root at `/platform`.
     */
    public function root(): string
    {
        $candidates = [
            $this->projectDir . '/docs/manual',
            $this->projectDir . '/../docs/manual',
        ];

        if (($this->platformRoot ?? '') !== '') {
            $candidates[] = rtrim((string) $this->platformRoot, '/') . '/docs/manual';
        }

        foreach ($candidates as $candidate) {
            if (is_dir($candidate)) {
                return rtrim($candidate, '/') . '/';
            }
        }

        return '';
    }

    /** Session language → folder, with English when a pack is missing. */
    public function folder(string $locale): string
    {
        $folder = self::FOLDERS[strtolower($locale)] ?? 'en';

        return is_dir($this->root() . $folder) ? $folder : 'en';
    }

    /**
     * Every manual page for a language, keyed by slug.
     *
     * @return array<string,array<string,mixed>>
     */
    public function index(string $locale): array
    {
        $folder = $this->folder($locale);

        if (isset($this->indexCache[$folder])) {
            return $this->indexCache[$folder];
        }

        $pages = $this->readFolder($this->root() . $folder . '/', $folder, false);

        // English fallback: a page that exists in English but not in this pack is
        // still better than an icon that does nothing.
        if ($folder !== 'en') {
            foreach ($this->readFolder($this->root() . 'en/', 'en', true) as $slug => $page) {
                if (!isset($pages[$slug])) {
                    $pages[$slug] = $page;
                }
            }
        }

        return $this->indexCache[$folder] = $pages;
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    private function readFolder(string $base, string $folder, bool $fallback): array
    {
        $pages = [];

        foreach (self::KINDS as $dir => $kind) {
            $path = $dir === '' ? $base : $base . $dir . '/';
            $files = is_dir($path) ? glob($path . '*.md') : false;

            if ($files === false || $files === []) {
                continue;
            }

            sort($files);

            foreach ($files as $file) {
                $name = basename($file, '.md');

                // `_template.md` (and anything starting with _) is scaffolding.
                if (str_starts_with($name, '_')) {
                    continue;
                }

                $meta = $this->metaOf($file);
                $slug = ($meta['slug'] ?? '') !== '' ? $meta['slug'] : $name;

                $pages[$slug] = array_merge([
                    'title' => ucwords(str_replace('-', ' ', $name)),
                    'route' => '',
                    'permission' => '',
                    'roles' => '',
                    'summary' => '',
                    'hidden' => '',
                ], $meta);

                $pages[$slug]['slug'] = $slug;
                $pages[$slug]['kind'] = $kind;
                $pages[$slug]['file'] = $file;

                if ($fallback) {
                    $pages[$slug]['fallback'] = 1;
                }
            }
        }

        return $pages;
    }

    /** @return array<string,string> */
    private function metaOf(string $path): array
    {
        $meta = [];
        $handle = @fopen($path, 'r');

        if ($handle === false) {
            return $meta;
        }

        $first = fgets($handle);

        if ($first === false || rtrim($first) !== '---') {
            fclose($handle);

            return $meta;
        }

        while (($line = fgets($handle)) !== false) {
            $line = rtrim($line);

            if ($line === '---') {
                break;
            }

            if (!str_contains($line, ':')) {
                continue;
            }

            [$key, $value] = explode(':', $line, 2);
            $meta[trim($key)] = trim($value);
        }

        fclose($handle);

        return $meta;
    }

    public function read(string $file): string
    {
        $raw = @file_get_contents($file);

        return $raw === false ? '' : $raw;
    }

    /**
     * May this operator read the page? Same rules as `help_can()`: roles first,
     * then the permission key that the screen itself uses.
     *
     * @param array<string,mixed> $page
     */
    public function can(array $page, SessionUser $user, Permissions $permissions): bool
    {
        $roles = trim((string) ($page['roles'] ?? ''));

        if ($roles !== '') {
            $allowed = array_map('trim', explode(',', $roles));

            if (!\in_array((string) $user->role, $allowed, true)) {
                return false;
            }
        }

        $permission = trim((string) ($page['permission'] ?? ''));

        return $permission === '' || $permissions->can($user, $permission);
    }

    /**
     * The pages this operator may open, grouped for the contents rail.
     *
     * @return array{screen: array<string,array<string,mixed>>, playbook: array<string,array<string,mixed>>}
     */
    public function nav(string $locale, SessionUser $user, Permissions $permissions): array
    {
        $out = ['screen' => [], 'playbook' => []];

        foreach ($this->index($locale) as $slug => $page) {
            if ($page['kind'] === 'home') {
                continue;
            }

            // `hidden: 1` pages exist so a legacy route still has a page for the
            // icon, without cluttering the contents list.
            if (!empty($page['hidden']) && (string) $page['hidden'] !== '0') {
                continue;
            }

            if (!$this->can($page, $user, $permissions)) {
                continue;
            }

            $out[$page['kind']][$slug] = $page;
        }

        uasort($out['screen'], static fn (array $a, array $b): int => strcasecmp((string) $a['title'], (string) $b['title']));
        uasort($out['playbook'], static fn (array $a, array $b): int => strcasecmp((string) $a['title'], (string) $b['title']));

        return $out;
    }

    /**
     * Which manual page documents this path?
     *
     * Order: the full route, then the controller's own page, then the manual
     * home. Never returns an empty slug, so the Help icon is never a dead link.
     */
    public function slugForRoute(string $path, string $locale): string
    {
        $path = strtolower(trim((string) parse_url($path, PHP_URL_PATH), '/'));

        if ($path === '' || str_starts_with($path, 'help')) {
            return 'index';
        }

        $pages = $this->index($locale);
        $wanted = [$path];
        $first = explode('/', $path)[0];

        if ($first !== '' && $first !== $path) {
            $wanted[] = $first;
        }

        foreach ($wanted as $route) {
            foreach ($pages as $slug => $page) {
                if ($route === 'index' && $page['kind'] === 'home') {
                    return $slug;
                }

                $routes = array_map('trim', explode(',', (string) $page['route']));

                if (\in_array($route, $routes, true)) {
                    return $slug;
                }
            }
        }

        return 'index';
    }

    /**
     * Substring search over titles and bodies — under 50 pages, no index needed.
     *
     * @return array<int,array{slug:string,title:string,kind:string,excerpt:string}>
     */
    public function search(string $q, string $locale, SessionUser $user, Permissions $permissions): array
    {
        $needle = mb_strtolower($q);
        $hits = [];

        if ($needle === '') {
            return $hits;
        }

        foreach ($this->nav($locale, $user, $permissions) as $kind => $pages) {
            foreach ($pages as $slug => $page) {
                $raw = $this->read((string) $page['file']);

                if ($raw === '') {
                    continue;
                }

                $haystack = mb_strtolower($raw);
                $pos = mb_strpos($haystack, $needle);

                if ($pos === false) {
                    continue;
                }

                // A short excerpt around the first hit, so the list is readable.
                $start = max(0, $pos - 60);
                $excerpt = trim((string) preg_replace('/\s+/', ' ', mb_substr($raw, $start, 160)));

                $hits[] = [
                    'slug' => $slug,
                    'title' => (string) $page['title'],
                    'kind' => $kind,
                    'excerpt' => ($start > 0 ? '… ' : '') . $excerpt . ' …',
                ];
            }
        }

        return $hits;
    }
}
