<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. One exception:
 * `doctrine/dbal` and `doctrine/orm`, which the production code uses but only requires in development and suggests:
 * the table of the consents is wired only when the application names a connection.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['doctrine/dbal', 'doctrine/orm'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
