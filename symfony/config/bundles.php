<?php

/*
 * Bundles of the Symfony application.
 *
 * Kept deliberately short: the framework and Twig (the shell templates).
 * DebugBundle/WebProfilerBundle are NOT installed — the vendored set is the
 * minimal one, so nothing is registered that a `composer update` would then
 * have to download. Doctrine is not a bundle either: data access is DBAL only
 * (docs/symfony/00-PLAN.md D4), because the legacy schemas have drifted from
 * any entity mapping.
 */

return [
    Symfony\Bundle\FrameworkBundle\FrameworkBundle::class => ['all' => true],
    Symfony\Bundle\TwigBundle\TwigBundle::class => ['all' => true],
];
