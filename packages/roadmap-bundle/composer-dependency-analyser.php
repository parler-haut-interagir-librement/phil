<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. The notifications, the
 * routing and the erasure of a person are suggested: only the parts that read them and the bundle class, which registers
 * those parts when their package is there, use them.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPath(__DIR__.'/src/Integration/Notifications', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPath(__DIR__.'/src/Integration/Privacy', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackages(['phil/notifications-bundle', 'phil/privacy-bundle', 'symfony/routing'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
