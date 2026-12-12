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
    // MercureWhiteboardUpdates is an optional adapter: symfony/mercure is suggested, not required.
    ->ignoreErrorsOnPackages(['symfony/mercure'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
