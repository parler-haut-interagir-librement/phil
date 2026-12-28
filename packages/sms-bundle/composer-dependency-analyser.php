<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. The
 * production code uses three packages it only requires in development and suggests: `doctrine/dbal` and `doctrine/orm`,
 * wired only when the application names a connection for the table of the consents, and `phil/privacy-bundle`, wired only
 * when it is installed.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['doctrine/dbal', 'doctrine/orm', 'phil/privacy-bundle'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
