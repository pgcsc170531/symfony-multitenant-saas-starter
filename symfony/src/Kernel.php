<?php

/**
 * Salepoint — Symfony kernel (migration target).
 *
 * Micro-kernel on purpose: config lives in `config/`, routes are attribute
 * routes on `src/Controller/`, and nothing is discovered by magic. See
 * `docs/migration/00-PLAN.md` §3.
 */

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;
}
