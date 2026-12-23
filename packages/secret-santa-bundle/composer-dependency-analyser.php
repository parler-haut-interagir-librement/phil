<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * `doctrine/orm`, for the schema the ORM generates, and `phil/privacy-bundle`, for the export and the erasure, are
 * required in development only and suggested: their services are wired only when the application installs them.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['doctrine/orm', 'phil/privacy-bundle'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
