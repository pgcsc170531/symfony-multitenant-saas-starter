<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Help helper — finds the manual page that belongs to the screen the user is on.
 *
 * The manual is plain Markdown in `docs/manual/{en,fr,ar}/`. Each file starts with
 * front matter that names the screen it documents:
 *
 *   ---
 *   title: Receive Payment
 *   route: debit/receive_payment
 *   permission: debit.receive_payment
 *   roles: 1,2,3
 *   ---
 *
 * `route` is what makes the help icon work without a second list to maintain:
 * the file that says `route: pos` IS the page for the POS screen.
 *
 * Nothing here touches the database, so the manual keeps working even on a copy
 * where a migration is missing.
 */

/** Absolute path to the manual root, with a trailing separator. */
function help_root()
{
    return rtrim(FCPATH, '/\\') . DIRECTORY_SEPARATOR . 'docs' . DIRECTORY_SEPARATOR . 'manual' . DIRECTORY_SEPARATOR;
}

/** Session language → folder. Falls back to English when a pack is missing. */
function help_lang_folder($lang = null)
{
    if ($lang === null) {
        $CI =& get_instance();
        $lang = (string) $CI->session->userdata('site_lang');
    }

    $map = array('english' => 'en', 'french' => 'fr', 'arabic' => 'ar');
    $key = strtolower((string) $lang);
    $folder = isset($map[$key]) ? $map[$key] : 'en';

    if (!is_dir(help_root() . $folder)) {
        $folder = 'en';
    }

    return $folder;
}

/**
 * Read only the front matter of a manual file (cheap — the index reads ~40 files).
 *
 * @return array meta
 */
function help_read_meta($path)
{
    $meta = array();
    $handle = @fopen($path, 'r');
    if (!$handle) {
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
        if (strpos($line, ':') === false) {
            continue;
        }
        list($key, $value) = explode(':', $line, 2);
        $meta[trim($key)] = trim($value);
    }

    fclose($handle);

    return $meta;
}

/**
 * Every manual page for a language, keyed by slug.
 *
 * @return array slug => array(meta + 'file', 'kind', 'slug')
 */
function help_index($lang = null)
{
    static $cache = array();

    $folder = help_lang_folder($lang);
    if (isset($cache[$folder])) {
        return $cache[$folder];
    }

    $pages = array();
    $base = help_root() . $folder . DIRECTORY_SEPARATOR;

    foreach (array('' => 'home', 'screens' => 'screen', 'playbooks' => 'playbook') as $dir => $kind) {
        $path = $dir === '' ? $base : $base . $dir . DIRECTORY_SEPARATOR;
        if (!is_dir($path)) {
            continue;
        }

        $files = glob($path . '*.md');
        if (!$files) {
            continue;
        }
        sort($files);

        foreach ($files as $file) {
            $name = basename($file, '.md');

            // `_template.md` (and anything else starting with _) is scaffolding,
            // not a page.
            if (substr($name, 0, 1) === '_') {
                continue;
            }

            $meta = help_read_meta($file);
            $slug = !empty($meta['slug']) ? $meta['slug'] : $name;

            $pages[$slug] = array_merge(array(
                'title'      => ucwords(str_replace('-', ' ', $name)),
                'route'      => '',
                'permission' => '',
                'roles'      => '',
                'summary'    => '',
                'hidden'     => '',
            ), $meta);

            $pages[$slug]['slug'] = $slug;
            $pages[$slug]['kind'] = $kind;
            $pages[$slug]['file'] = $file;
        }
    }

    // English fallback: a page that exists in English but not in this pack is
    // still better than an icon that does nothing.
    if ($folder !== 'en') {
        $enBase = help_root() . 'en' . DIRECTORY_SEPARATOR;
        foreach (array('' => 'home', 'screens' => 'screen', 'playbooks' => 'playbook') as $dir => $kind) {
            $path = $dir === '' ? $enBase : $enBase . $dir . DIRECTORY_SEPARATOR;
            if (!is_dir($path)) {
                continue;
            }
            foreach ((array) glob($path . '*.md') as $file) {
                $name = basename($file, '.md');
                if (substr($name, 0, 1) === '_' || isset($pages[$name])) {
                    continue;
                }
                $meta = help_read_meta($file);
                $slug = !empty($meta['slug']) ? $meta['slug'] : $name;
                if (isset($pages[$slug])) {
                    continue;
                }
                $pages[$slug] = array_merge(array(
                    'title'      => ucwords(str_replace('-', ' ', $name)),
                    'route'      => '',
                    'permission' => '',
                    'roles'      => '',
                    'summary'    => '',
                    'hidden'     => '',
                ), $meta);
                $pages[$slug]['slug'] = $slug;
                $pages[$slug]['kind'] = $kind;
                $pages[$slug]['file'] = $file;
                $pages[$slug]['fallback'] = 1;
            }
        }
    }

    $cache[$folder] = $pages;

    return $pages;
}

/**
 * Which manual page documents this screen?
 *
 * Order: exact `controller/method`, then the controller's own page, then the
 * manual home. Never returns an empty string, so the icon is never a dead link.
 */
function help_slug_for($class, $method)
{
    $class = strtolower((string) $class);
    $method = strtolower((string) $method);
    $pages = help_index();

    if ($class === 'help') {
        return 'index';
    }

    $wanted = array();
    if ($method !== '' && $method !== 'index') {
        $wanted[] = $class . '/' . $method;
    }
    $wanted[] = $class;
    $wanted[] = 'index';

    foreach ($wanted as $route) {
        foreach ($pages as $slug => $page) {
            if ($route === 'index' && $page['kind'] === 'home') {
                return $slug;
            }
            $routes = array_map('trim', explode(',', (string) $page['route']));
            if (in_array($route, $routes, true)) {
                return $slug;
            }
        }
    }

    return 'index';
}

/** URL of a manual page. */
function help_url($slug = 'index', $params = array())
{
    $CI =& get_instance();
    $url = base_url() . 'help/' . rawurlencode($slug);

    if ($params) {
        $url .= '?' . http_build_query($params);
    }

    return $url;
}

/** May the current user read this page? */
function help_can($meta)
{
    $CI =& get_instance();

    $roles = trim((string) (isset($meta['roles']) ? $meta['roles'] : ''));
    if ($roles !== '') {
        $allowed = array_map('trim', explode(',', $roles));
        $mine = (string) $CI->session->userdata('user_role');
        if (!in_array($mine, $allowed, true)) {
            return false;
        }
    }

    $perm = trim((string) (isset($meta['permission']) ? $meta['permission'] : ''));
    if ($perm !== '' && !$CI->Constant_model->can($perm)) {
        return false;
    }

    return true;
}

/**
 * The pages the current user may open, grouped for the manual sidebar.
 *
 * @return array array('screen' => [...], 'playbook' => [...])
 */
function help_nav()
{
    $out = array('screen' => array(), 'playbook' => array());

    foreach (help_index() as $slug => $page) {
        if ($page['kind'] === 'home') {
            continue;
        }
        // `hidden: 1` pages exist so a legacy or internal route still has a page
        // for the help icon, without cluttering the contents list.
        if (!empty($page['hidden']) && (string) $page['hidden'] !== '0') {
            continue;
        }
        if (!help_can($page)) {
            continue;
        }
        $out[$page['kind']][$slug] = $page;
    }

    uasort($out['screen'], 'help_sort_by_title');
    uasort($out['playbook'], 'help_sort_by_title');

    return $out;
}

function help_sort_by_title($a, $b)
{
    return strcasecmp((string) $a['title'], (string) $b['title']);
}
