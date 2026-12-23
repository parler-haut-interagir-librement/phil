<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * The optional integrations are used by the production code but only required in development and suggested: the
 * bundle registers each only when it is installed — the ORM for the schema listener, the console for the rotation
 * command, Twig, Routing, CSRF and the Twig components for the pages, Symfony Security for the current participant,
 * Mercure for the real time, phil/notifications-bundle for the notifications, phil/privacy-bundle for the export and
 * the erasure, and phil/user-blocks for the blocks when the configuration names its service.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages([
        'doctrine/orm',
        'phil/notifications-bundle',
        'phil/privacy-bundle',
        'phil/user-blocks',
        'symfony/console',
        'symfony/mercure',
        'symfony/routing',
        'symfony/security-core',
        'symfony/security-csrf',
        'twig/twig',
    ], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
