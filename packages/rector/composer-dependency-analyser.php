<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 *
 * The rules and the sets only ever run inside Rector, on the parser it ships. Rector is required in development only: an
 * application may install it apart, in a `vendor-bin`, and a second copy would mix with that one.
 *
 * The sets name the classes of the packages they upgrade, which the application has and this package never loads.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/config', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPaths([__DIR__.'/src', __DIR__.'/config'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPath(__DIR__.'/src', [ErrorType::SHADOW_DEPENDENCY])
    ->ignoreErrorsOnPath(__DIR__.'/config', [ErrorType::UNKNOWN_CLASS]);
