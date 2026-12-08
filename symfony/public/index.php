<?php

/**
 * Salepoint — front controller (Symfony 7.4).
 *
 * Serves :8091 during the migration; the CI3 app keeps :8090. See
 * `docs/migration/00-PLAN.md` §4 (strangler) and §11 (first day).
 */

use App\Kernel;

require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return function (array $context) {
    return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
};
