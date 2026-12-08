<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| Hooks
| -------------------------------------------------------------------------
| This file lets you define "hooks" to extend CI without hacking the core
| files.  Please see the user guide for info:
|
|	https://codeigniter.com/user_guide/general/hooks.html
|
*/

$hook['post_controller_constructor'][] = array(
    'class' => 'LanguageLoader',
    'function' => 'initialize',
    'filename' => 'LanguageLoader.php',
    'filepath' => 'hooks',
);

/*
 * Tenant bootstrap (ONLINE edition, stage S2).
 *
 * pre_system runs BEFORE Config/Router/Database, so the constants it defines
 * (SP_TENANT_KEY, SP_TENANT_DB, ...) can drive application/config/database.php.
 * On the bare domain / CLI it marks the request as "demo" and nothing changes.
 */
// CI3 wants a LIST of hooks per point: a single associative array is one hook,
// so two pre_system hooks must be two numbered entries (mixing the two shapes
// makes Hooks::_run iterate the string values and skip them).
$hook['pre_system'] = array(
    array(
        'function' => 'salepoint_tenant_boot',
        'filename' => 'TenantBoot.php',
        'filepath' => 'hooks',
    ),
    /*
     * JSON body → $_POST (stage S10, CSRF pass).
     *
     * CI3's CSRF check reads $_POST only. Migrated screens post JSON, so the
     * body is mirrored into $_POST before the security layer runs; the
     * transport stays JSON and the token is still checked.
     */
    array(
        'function' => 'salepoint_json_body',
        'filename' => 'JsonBody.php',
        'filepath' => 'hooks',
    ),
);

/*
 * Route + subscription gate (ONLINE edition, stage S3).
 *
 * Registered after LanguageLoader so a session exists. It keeps the landlord
 * console and the business app on separate hosts, and makes a suspended
 * account read-only (HTTP 402 on writes) instead of hiding its data.
 */
$hook['post_controller_constructor'][] = array(
    'function' => 'salepoint_tenant_gate',
    'filename' => 'TenantGate.php',
    'filepath' => 'hooks',
);

/*
 * The ONLINE edition has no licence guard and no integrity seal. Those two hooks
 * (SealGate, GuardBoot) belong to the OFFLINE product and were removed with
 * stage S1 — see kyahi_dev/docs/ONLINE_MULTITENANT_MIGRATION.md §11.
 */
