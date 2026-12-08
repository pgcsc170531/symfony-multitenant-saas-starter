<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * pre_system hook — tenant bootstrap (ONLINE edition, stages S2 + S3).
 *
 * Runs before Router and Database are loaded. Two jobs:
 *
 *  1. Decide which business this host belongs to (TenantContext) and publish
 *     SP_TENANT_KEY / SP_TENANT_DB / SP_TENANT_STATUS as constants.
 *  2. Apply the per-tenant values that config.php cannot know yet.
 *
 * Why (2) is needed: CodeIgniter's Hooks class loads Config *before* it calls
 * pre_system, so application/config/config.php is evaluated before these
 * constants exist. Setting the items here — on the already-loaded Config
 * instance — is what actually gives each business its own session cookie name
 * and its own cache/log directories.
 *
 * Database group names do NOT need this: system/database/DB.php re-includes
 * application/config/database.php on every connection, which happens later.
 *
 * See kyahi_dev/docs/ONLINE_MULTITENANT_MIGRATION.md §5 and §18.
 */
function salepoint_tenant_boot()
{
    require_once APPPATH . 'libraries/Tenancy/LandlordDb.php';
    require_once APPPATH . 'libraries/Tenancy/TenantResolver.php';
    require_once APPPATH . 'libraries/Tenancy/TenantContext.php';

    TenantContext::boot($_SERVER);

    salepoint_tenant_apply_config();
}

/**
 * Per-tenant runtime settings, applied to the Config instance that CI_Hooks
 * has already created.
 */
function salepoint_tenant_apply_config()
{
    if (defined('SP_IS_LANDLORD') && SP_IS_LANDLORD) {
        $key = 'landlord';
    } elseif (defined('SP_TENANT_KEY') && SP_TENANT_KEY !== '') {
        $key = SP_TENANT_KEY;
    } else {
        return;   // demo: keep the defaults from config.php
    }

    $CFG = &load_class('Config', 'core');

    $CFG->set_item('sess_cookie_name', 'sp_sess_' . $key);
    $CFG->set_item('cache_path', APPPATH . 'cache' . DIRECTORY_SEPARATOR . 't_' . $key . DIRECTORY_SEPARATOR);
    $CFG->set_item('log_path', APPPATH . 'logs' . DIRECTORY_SEPARATOR . 't_' . $key . DIRECTORY_SEPARATOR);

    if ($key === 'landlord') {
        // The console has its own operator table and must never write session
        // rows into a business database, so it uses the file driver with a
        // directory of its own (MULTITENANT.md §7: separate session cookie).
        $save_path = APPPATH . 'cache' . DIRECTORY_SEPARATOR . 't_landlord'
                   . DIRECTORY_SEPARATOR . 'sessions' . DIRECTORY_SEPARATOR;

        if (!is_dir($save_path)) {
            @mkdir($save_path, 0775, true);
        }

        $CFG->set_item('sess_driver', 'files');
        $CFG->set_item('sess_save_path', $save_path);
    }
}
