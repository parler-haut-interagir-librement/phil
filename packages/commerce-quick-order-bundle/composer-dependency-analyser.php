<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 *
 * `phil/rate-limit-bundle`, with the `symfony/http-foundation` its requests come from, is used by the production code
 * but only required in development and suggested: pastes and scans are counted only when the application registers it.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['phil/rate-limit-bundle', 'symfony/http-foundation'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
