<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * `phil/commerce-pos-bundle` is used by the production code but only required in development and suggested: the
 * terminal adapter is registered only when the configuration turns it on, and the bundle then checks it is installed.
 *
 * `phil/ddd-bundle` is the shared vocabulary every bundle with a Domain layer requires; its errors come through
 * `phil/ddd`.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['phil/commerce-pos-bundle'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackages(['phil/ddd-bundle'], [ErrorType::UNUSED_DEPENDENCY]);
