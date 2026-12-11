<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. The follows and the privacy
 * bundle are suggested: only the listener, the privacy part and the bundle class, which registers them when they are
 * installed, use them.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPath(__DIR__.'/src/Infrastructure/Follow', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPath(__DIR__.'/src/Infrastructure/Privacy', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackages(['phil/follow-bundle', 'phil/notifications-bundle', 'phil/privacy-bundle'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
