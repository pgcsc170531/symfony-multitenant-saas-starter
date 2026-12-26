<?php
/**
 * Dev-only: keep the in-app manual honest.
 *
 *   php tools/check_help.php
 *
 * Reports
 *   1. manual pages whose `route:` no longer matches a Symfony route
 *   2. screens that have NO manual page yet (so the help icon falls back)
 *   3. pages that name a permission the permission catalogue does not know
 *   4. pages older than the controller that renders the screen
 *   5. pages that exist in English but not in the fr / ar packs
 *
 * Exit code is 0 unless a page points at a route that no longer exists — that is
 * the one case that means "the manual is now lying about the software".
 *
 * The routes come from the Symfony controllers' `#[Route('/…')]` attributes and
 * the permissions from `App\Security\PermissionCatalogue` — the same list the
 * running app enforces. Until F8.2 this tool also read the CodeIgniter
 * controllers; that tree is gone.
 */
$root = dirname(__DIR__);
$app = $root . '/symfony/';

require $app . 'vendor/autoload.php';

// ---- routes, from the controller attributes ---------------------------------
// `controller/method` is the first two segments of a Symfony URL, which is also
// how the manual names a screen.
$controllers = array();
$controllerFiles = array();

foreach (new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($app . 'src/Controller', FilesystemIterator::SKIP_DOTS)
) as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }

    $src = (string) file_get_contents($file->getPathname());

    preg_match_all("/#\\[Route\\(\\s*'([^']+)'/", $src, $m);

    foreach ($m[1] as $path) {
        $clean = trim($path, '/');

        if ($clean === '' || strpos($clean, 'api/') === 0) {
            continue;   // JSON endpoints are not manual screens
        }

        $parts = explode('/', $clean);
        $class = strtolower($parts[0]);
        $method = strtolower(isset($parts[1]) ? $parts[1] : 'index');

        if (!isset($controllers[$class])) {
            $controllers[$class] = array();
        }

        if (!in_array($method, $controllers[$class], true)) {
            $controllers[$class][] = $method;
        }

        if (!isset($controllerFiles[$class])) {
            $controllerFiles[$class] = $file->getPathname();
        }
    }
}

$allRoutes = $controllers;

// ---- manual pages ------------------------------------------------------------
$manualRoot = $root . '/docs/manual/en/';
$pages = array();
foreach (array('' => 'home', 'screens' => 'screen', 'playbooks' => 'playbook') as $dir => $kind) {
    $path = $dir === '' ? $manualRoot : $manualRoot . $dir . '/';
    foreach ((array) glob($path . '*.md') as $file) {
        $base = basename($file, '.md');
        if (substr($base, 0, 1) === '_') {
            continue;
        }
        $raw = str_replace(array("\r\n", "\r"), "\n", file_get_contents($file));
        $meta = array();
        if (substr($raw, 0, 4) === "---\n") {
            $end = strpos($raw, "\n---", 4);
            if ($end !== false) {
                foreach (explode("\n", substr($raw, 4, $end - 4)) as $line) {
                    if (strpos($line, ':') === false) {
                        continue;
                    }
                    list($k, $v) = explode(':', $line, 2);
                    $meta[trim($k)] = trim($v);
                }
            }
        }
        $pages[$base] = array('kind' => $kind, 'file' => $file, 'meta' => $meta);
    }
}

// ---- permission catalogue ----------------------------------------------------
// The running app's own catalogue: `App\Security\PermissionCatalogue`.
$catalogue = App\Security\PermissionCatalogue::keys();
foreach (array_keys(App\Security\PermissionCatalogue::aliases()) as $alias) {
    $catalogue[] = $alias;
}

// ---- 1. pages pointing at routes that do not exist --------------------------
$brokenRoutes = array();
$documented  = array();

foreach ($pages as $slug => $page) {
    $route = isset($page['meta']['route']) ? $page['meta']['route'] : '';
    if ($route === '') {
        continue;
    }
    foreach (array_map('trim', explode(',', $route)) as $one) {
        if ($one === '') {
            continue;
        }
        $parts = explode('/', $one);
        $class = strtolower($parts[0]);
        $method = isset($parts[1]) ? strtolower($parts[1]) : '';

        if (!isset($allRoutes[$class])) {
            $brokenRoutes[] = "$slug → $one (no such controller)";
            continue;
        }
        if ($method !== '' && !in_array($method, $allRoutes[$class], true)) {
            $brokenRoutes[] = "$slug → $one (no such method)";
            continue;
        }
        $documented[$class . ($method !== '' ? '/' . $method : '')] = $slug;
    }
}

// ---- 2. screens with no page ------------------------------------------------
// Only PAGE-rendering routes matter for a manual. Endpoints (AJAX, JSON,
// insert/update/delete, exports, print windows) are not something a user "opens
// and reads about", so listing them would bury the real gaps.
$skipPatterns = '/(ajax|json|^insert|^update|^delete|^save|^submit|^get|^load|^search|^export'
    . '|^fetch|^mark|^toggle|^sync|^print|^send|^receive|^settle|^addnew|^_)/';

// Infrastructure and the customer-facing storefront (no signed-in help icon).
$infrastructure = array('help', 'langswitch', 'shop', 'api', 'health', 'billing');

$undocumented = array();

foreach ($controllers as $class => $methods) {
    if (in_array($class, $infrastructure, true)) {
        continue;
    }

    $hasModulePage = isset($documented[$class]);

    foreach ($methods as $method) {
        if ($method === 'index' || $method === 'logout' || preg_match($skipPatterns, $method)) {
            continue;
        }
        if (isset($documented[$class . '/' . $method]) || $hasModulePage) {
            continue;
        }
        $undocumented[] = $class . '/' . $method;
    }
}

// ---- 3. unknown permissions -------------------------------------------------
$badPerms = array();

foreach ($pages as $slug => $page) {
    $perm = isset($page['meta']['permission']) ? trim($page['meta']['permission']) : '';

    if ($perm !== '' && $catalogue && !in_array($perm, $catalogue, true)) {
        $badPerms[] = "$slug → $perm";
    }
}

// ---- 4. pages older than the screen they describe ---------------------------
// A change to a screen is supposed to carry its manual page (AGENTS.md §12.3).
// Nothing can read the prose, but the file times can: if the controller that
// renders the screen was touched after the page that documents it, the page is
// probably describing the old behaviour. Review, then save the page (even with a
// one-line edit) to clear it.
$stale = array();
$grace = 60; // seconds, so a page edited in the same minute as its controller is fine

foreach ($pages as $slug => $page) {
    $route = isset($page['meta']['route']) ? $page['meta']['route'] : '';
    if ($route === '') {
        continue;
    }

    $pageTime = filemtime($page['file']);

    // `reviewed: 2026-11-29 15:10` records "checked against the screen, no edit needed".
    if (!empty($page['meta']['reviewed'])) {
        $declared = strtotime($page['meta']['reviewed']);
        if ($declared && $declared > $pageTime) {
            $pageTime = $declared;
        }
    }

    $newer = '';

    foreach (array_map('trim', explode(',', $route)) as $one) {
        $class = strtolower(explode('/', $one)[0]);
        $file = isset($controllerFiles[$class]) ? $controllerFiles[$class] : '';

        if ($file !== '' && is_file($file) && filemtime($file) > $pageTime + $grace) {
            $newer = basename($file) . ' (' . date('d/m H:i', filemtime($file)) . ')';
            break;
        }
    }

    if ($newer !== '') {
        $stale[$slug] = $newer;
    }
}

// ---- 5. language packs ------------------------------------------------------
$translated = array('fr' => 0, 'ar' => 0);

foreach (pagesForPacks($pages, $manualRoot) as $rel) {
    foreach (array('fr', 'ar') as $lang) {
        if (is_file($root . '/docs/manual/' . $lang . '/' . $rel)) {
            $translated[$lang]++;
        }
    }
}

/** @param array<string,array<string,mixed>> $pages */
function pagesForPacks(array $pages, string $manualRoot): array
{
    $out = array();

    foreach ($pages as $page) {
        $out[] = substr($page['file'], strlen($manualRoot));
    }

    return $out;
}

// ---- report -----------------------------------------------------------------
echo 'manual pages: ' . count($pages) . '   controller route groups: ' . count($controllers) . PHP_EOL;

echo PHP_EOL . '1. Pages pointing at a route that no longer exists (' . count($brokenRoutes) . '):' . PHP_EOL;
foreach ($brokenRoutes as $line) {
    echo '   BROKEN  ' . $line . PHP_EOL;
}

echo PHP_EOL . '2. Screens with no manual page (' . count($undocumented) . '):' . PHP_EOL;
foreach ($undocumented as $line) {
    echo '   TODO    ' . $line . PHP_EOL;
}

echo PHP_EOL . '3. Pages naming an unknown permission (' . count($badPerms) . '):' . PHP_EOL;
foreach ($badPerms as $line) {
    echo '   PERM    ' . $line . PHP_EOL;
}

echo PHP_EOL . '4. Pages older than the controller they describe (' . count($stale) . '):' . PHP_EOL;
foreach ($stale as $slug => $what) {
    echo '   STALE   ' . $slug . ' — newer: ' . $what . PHP_EOL;
}

echo PHP_EOL . '5. Language packs (English is the source):' . PHP_EOL;
foreach (array('fr', 'ar') as $lang) {
    echo sprintf(
        '   %s: %d of %d pages (%d fall back to English)%s',
        $lang,
        $translated[$lang],
        count($pages),
        count($pages) - $translated[$lang],
        PHP_EOL
    );
}

exit(count($brokenRoutes) === 0 ? 0 : 1);
