<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own. The optional integrations —
 * DBAL and Flysystem for their checks, Scheduler for the heartbeats of scheduled messages, Routing, Security, CSRF and
 * Twig for the maintenance page and the page of the queues, the translation component for the label of its menu
 * link, EasyAdmin to graft that page on its dashboards — are required in development only and suggested.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages([
        'doctrine/dbal',
        'easycorp/easyadmin-bundle',
        'league/flysystem',
        'symfony/routing',
        'symfony/scheduler',
        'symfony/security-core',
        'symfony/security-csrf',
        'symfony/translation',
        'twig/twig',
    ], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // Symfony AI Mate loads the tool of src/Integration/Mate itself, with its own Process component.
    ->ignoreErrorsOnPath(__DIR__.'/src/Integration/Mate', [ErrorType::DEV_DEPENDENCY_IN_PROD]);
