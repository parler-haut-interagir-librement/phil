<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * The optional integrations are used by the production code but only required in development and suggested: the
 * bundle registers each only when its package is installed or its option chosen — Doctrine for the "doctrine" store,
 * Symfony KeyManagement for the sealed access needs, Symfony Security for the organiser page. The routes the
 * application imports are read from config/.
 *
 * phil/privacy-bundle is only suggested: the export and the erasure are registered when it is installed.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/config', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages([
        'doctrine/dbal',
        'doctrine/orm',
        'phil/privacy-bundle',
        'symfony/key-management',
        'symfony/security-core',
    ], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
