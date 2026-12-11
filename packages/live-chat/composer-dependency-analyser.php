<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 *
 * phil/helpdesk-bundle is used by `HelpdeskHandoff` only, which the application wires when it installs the help desk:
 * it is required in development and suggested.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackage('phil/helpdesk-bundle', [ErrorType::DEV_DEPENDENCY_IN_PROD]);
