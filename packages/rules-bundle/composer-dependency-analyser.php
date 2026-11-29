<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    // The Console and Symfony Security are suggested: the commands and the voter are registered only when they are
    // installed, and installed in development for the tests.
    ->ignoreErrorsOnPath(__DIR__.'/src/Infrastructure/Console', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPath(__DIR__.'/src/Infrastructure/Security', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPath(__DIR__.'/src/Infrastructure/DependencyInjection', [ErrorType::DEV_DEPENDENCY_IN_PROD]);
