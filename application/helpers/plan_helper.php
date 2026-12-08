<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Plan-limit helper (stage S9).
 *
 * One call at the three places a business can grow — a staff account, an outlet,
 * a product — so a plan's `max_*` value is a limit and not a decoration. The
 * work lives in `libraries/Tenancy/PlanLimits.php`; this exists so a controller
 * can ask the question in one line and answer in its own style (JSON or
 * redirect), because those endpoints already have two response styles.
 *
 * Returns null when the write may proceed.
 */

if (!function_exists('plan_limit_message')) {
    /**
     * @param string $resource users|outlets|products
     * @param int    $adding
     * @return string|null
     */
    function plan_limit_message($resource, $adding = 1)
    {
        require_once APPPATH . 'libraries/Tenancy/PlanLimits.php';

        $limits = new PlanLimits();
        $check  = $limits->check_current($resource, $adding);

        if (!empty($check['allowed'])) {
            return null;
        }

        return $limits->message($check);
    }
}
