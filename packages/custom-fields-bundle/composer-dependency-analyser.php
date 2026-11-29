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
    // Twig and the Console are suggested: the services that use them are registered only when they are installed, and
    // installed in development for the tests.
    ->ignoreErrorsOnPath(__DIR__.'/src/PhilCustomFieldsBundle.php', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPath(__DIR__.'/src/Infrastructure/Twig', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPath(__DIR__.'/src/Infrastructure/Console', [ErrorType::DEV_DEPENDENCY_IN_PROD]);
