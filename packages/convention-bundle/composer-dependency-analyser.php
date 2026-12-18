<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 *
 * The ORM and phil/commerce-bundle are used by the production code but only required in development and suggested:
 * the bundle registers the schema listener only when the ORM is there, and the seats are sold only when the commerce
 * bundle is registered — phil/money comes with it. The tests of changes made at once by separate processes need
 * ext-pcntl and are skipped without it.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['doctrine/orm', 'phil/commerce-bundle', 'phil/money'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnExtension('ext-pcntl', [ErrorType::SHADOW_DEPENDENCY]);
