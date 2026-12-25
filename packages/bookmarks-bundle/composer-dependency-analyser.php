<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. The console is suggested:
 * only the command and the bundle class, which registers it when the console is installed, use it. phil/privacy-bundle
 * is suggested too: the export and the erasure are registered when it is installed.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPath(__DIR__.'/src/Infrastructure/Console', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackages(['phil/privacy-bundle', 'symfony/console'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
