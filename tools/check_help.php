<?php
/**
 * Dev-only: keep the in-app manual honest.
 *
 *   C:\xampp\php\php.exe tools\check_help.php
 *
 * Reports
 *   1. manual pages whose `route:` no longer matches a controller/method
 *   2. screens that have NO manual page yet (so the help icon falls back)
 *   3. pages that name a permission the permission catalogue does not know
 *
 * Exit code is 0 unless a page points at a route that no longer exists — that is
 * the one case that means "the manual is now lying about the software".
 */
$app = __DIR__ . '/../application/';

// ---- controllers + their public methods -------------------------------------
$controllers = array();
foreach (glob($app . 'controllers/*.php') as $file) {
    $name = strtolower(basename($file, '.php'));
    if (strpos($name, 'to_delete') !== false || substr($name, 0, 1) === '.') {
        continue;
    }
    $src = file_get_contents($file);
    preg_match_all('/public\s+function\s+([A-Za-z0-9_]+)\s*\(/', $src, $m);
    $methods = array();
    foreach ($m[1] as $fn) {
        if ($fn === '__construct' || $fn === '_remap' || $fn === 'get_instance') {
            continue;
        }
        $methods[] = strtolower($fn);
    }
    $controllers[$name] = $methods;
}

// ---- Symfony routes (screens that have already moved) -----------------------------
// The manual is written against `controller/method`, which is also the first two
// segments of a Symfony URL. Register them for the "broken route" check only:
// the "screens with no page yet" report stays on the CI3 controllers, because
// the Symfony port is still in progress and is tracked in its own backlog.
$symfonyRoutes = array();
foreach (glob(__DIR__ . '/../symfony/src/Controller/*.php') as $file) {
    $src = file_get_contents($file);
    preg_match_all('/#\[Route\(\s*\'([^\']+)\'/', $src, $m);
    foreach ($m[1] as $path) {
        $clean = trim($path, '/');
        if ($clean === '' || strpos($clean, 'api/') === 0) {
            continue;   // JSON endpoints are not manual screens
        }
        $parts = explode('/', $clean);
        $class = strtolower($parts[0]);
        $method = strtolower(isset($parts[1]) ? $parts[1] : 'index');
        if (!isset($symfonyRoutes[$class])) {
            $symfonyRoutes[$class] = array();
        }
        if (!in_array($method, $symfonyRoutes[$class], true)) {
            $symfonyRoutes[$class][] = $method;
        }
    }
}
$allRoutes = array();
foreach (array($controllers, $symfonyRoutes) as $set) {
    foreach ($set as $class => $methods) {
        $allRoutes[$class] = isset($allRoutes[$class])
            ? array_values(array_unique(array_merge($allRoutes[$class], $methods)))
            : $methods;
    }
}

// ---- manual pages ------------------------------------------------------------
$manualRoot = __DIR__ . '/../docs/manual/en/';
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

// ---- permission catalogue ---------------------------------------------------
$catalogue = array();
$constant = file_get_contents($app . 'models/Constant_model.php');
if (preg_match_all("/'([a-z_]+\\.[a-z_]+)'\s*=>/", $constant, $pm)) {
    $catalogue = $pm[1];
}// Flat keys used inside the catalogue (for example `shop_orders`).
if (preg_match_all("/'([a-z_]+)'\s*=>\s*array\(\s*'label'/s", $constant, $fm)) {
    $catalogue = array_merge($catalogue, $fm[1]);
}// Legacy flat keys are still valid (permission_aliases()).
if (preg_match('/function permission_aliases.*?\n    }/s', $constant, $aliasBlock)) {
    if (preg_match_all("/'([a-z_]+)'\s*=>\s*'[a-z_.]+'/", $aliasBlock[0], $am)) {
        $catalogue = array_merge($catalogue, $am[1]);
    }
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
// Only PAGE-rendering methods matter for a manual. Endpoints (AJAX, JSON,
// insert/update/delete, exports, print windows) are not something a user "opens
// and reads about", so listing them would bury the real gaps.
$skipPatterns = '/(ajax|json|^insert|^update|^delete|^save|^submit|^get|^load|^search|^export'
    . '|^fetch|^mark|^toggle|^sync|^print|^send|^receive|^settle|^addnew|^_)/';

// Reached at a URL but not a screen a user reads about: connection utilities and
// internal endpoints. Listed separately so the TODO list stays meaningful.
$notScreens = array(
    'debit/soft_delete_ledger_payment' => 'AJAX endpoint (documented in the statement page)',
    'setting/encryptpassword'          => 'internal utility',
    'setting/editor'                   => 'editor connector',
    'signup'                           => 'public marketing page (no signed-in help icon)',
    'signup/received'                  => 'public post-signup page (no signed-in help icon)',
    'signup/status'                    => 'AJAX polling endpoint',
    'worker/run'                       => 'CLI only (php index.php worker run)',
    'worker/migrate'                   => 'CLI only (php index.php worker migrate)',
    'worker/enforce'                   => 'CLI only (php index.php worker enforce)',
    'worker/dunning'                   => 'CLI only (php index.php worker dunning)',
    'worker/status'                    => 'CLI only (php index.php worker status)',
    'billing/webhook'                  => 'gateway webhook (no screen)',
    // CI3's own test harness (application/controllers/Tests.php). It is not a
    // screen, it never shipped to a shop, and it is deleted with CI3 (F8.2).
    'tests/all'                        => 'CI3 test harness (deleted with CI3)',
    'tests/billing'                    => 'CI3 test harness (deleted with CI3)',
    'tests/schema'                     => 'CI3 test harness (deleted with CI3)',
);

$undocumented = array();
$ignored      = array();
foreach ($controllers as $class => $methods) {
    // help/langswitch are infrastructure; `shop` is the public storefront, which
    // has no help icon (the customer is not signed in).
    if (in_array($class, array('help', 'langswitch', 'debit_to_delete', 'shop'), true)) {
        continue;
    }
    $hasModulePage = isset($documented[$class]);
    foreach ($methods as $method) {
        if ($method === 'index' || $method === 'logout' || preg_match($skipPatterns, $method)) {
            continue;
        }
        if (isset($documented[$class . '/' . $method])) {
            continue;
        }
        if ($hasModulePage) {
            continue;
        }
        if (isset($notScreens[$class . '/' . $method])) {
            $ignored[$class . '/' . $method] = $notScreens[$class . '/' . $method];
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
        $file = $app . 'controllers/' . $class . '.php';
        if (!is_file($file)) {
            // Case differences (products.php) are the only ones that get here.
            foreach ((array) glob($app . 'controllers/*.php') as $candidate) {
                if (strtolower(basename($candidate, '.php')) === $class) {
                    $file = $candidate;
                    break;
                }
            }
        }
        if (is_file($file) && filemtime($file) > $pageTime + $grace) {
            $newer = basename($file) . ' (' . date('d/m H:i', filemtime($file)) . ')';
            break;
        }
    }

    if ($newer !== '') {
        $stale[$slug] = $newer;
    }
}

// ---- report -----------------------------------------------------------------
echo 'manual pages: ' . count($pages) . '   controllers: ' . count($controllers) . PHP_EOL;

echo PHP_EOL . '1. Pages pointing at a route that no longer exists (' . count($brokenRoutes) . '):' . PHP_EOL;
foreach ($brokenRoutes as $line) {
    echo '   BROKEN  ' . $line . PHP_EOL;
}

echo PHP_EOL . '2. Screens with no manual page (' . count($undocumented) . '):' . PHP_EOL;
foreach ($undocumented as $line) {
    echo '   TODO    ' . $line . PHP_EOL;
}

echo PHP_EOL . '2b. Endpoints and utilities with no page (expected — not user screens, ' . count($ignored) . '):' . PHP_EOL;
foreach ($ignored as $route => $why) {
    echo '   SKIP    ' . $route . ' (' . $why . ')' . PHP_EOL;
}

echo PHP_EOL . '3. Pages naming an unknown permission (' . count($badPerms) . '):' . PHP_EOL;
foreach ($badPerms as $line) {
    echo '   CHECK   ' . $line . PHP_EOL;
}

echo PHP_EOL . '4. Pages older than the screen they document (' . count($stale) . ') — review, then save the page:' . PHP_EOL;
foreach ($stale as $slug => $file) {
    echo '   REVIEW  ' . $slug . ' (controller changed ' . $file . ')' . PHP_EOL;
}

// ---- language packs ---------------------------------------------------------
// English is the source. A page that exists only in English is shown to a French
// or Arabic reader in English, with a note (App\Help\Manual falls back per
// page), so this is a gap and not a fault: it is reported, never failed.
echo PHP_EOL . '5. Language packs (English is the source):' . PHP_EOL;

foreach (array('fr', 'ar') as $lang) {
    $have = 0;

    foreach ($pages as $slug => $page) {
        // $page['file'] is the English file's full path; the pack holds the same
        // relative path (screens/login.md) under its own folder.
        $relative = substr($page['file'], strlen($manualRoot));

        if (is_file(__DIR__ . '/../docs/manual/' . $lang . '/' . $relative)) {
            $have++;
        }
    }

    // A page of the pack that English does not have is worth seeing too: it
    // is a translation of a page that was renamed or removed.
    $extra = array();
    foreach ((array) glob(__DIR__ . '/../docs/manual/' . $lang . '/*/*.md') as $file) {
        $slug = basename($file, '.md');
        if ($slug !== '_template' && !isset($pages[$slug])) {
            $extra[] = $slug;
        }
    }

    echo '   ' . $lang . ': ' . $have . ' of ' . count($pages) . ' pages ('
        . (count($pages) - $have) . ' fall back to English)'
        . ($extra === array() ? '' : '; not in English: ' . implode(', ', $extra))
        . PHP_EOL;
}

echo PHP_EOL;

exit(count($brokenRoutes) ? 1 : 0);
