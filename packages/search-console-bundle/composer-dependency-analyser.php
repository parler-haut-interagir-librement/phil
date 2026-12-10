<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 *
 * The ORM, phil/reporting-bundle, Console, Messenger and Scheduler are used by the production code but only required in
 * development and suggested: the bundle registers the schema listener, the widgets, the command, the handler and the
 * schedule only when their packages are there.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages([
        'doctrine/orm',
        'phil/reporting-bundle',
        'symfony/console',
        'symfony/messenger',
        'symfony/scheduler',
    ], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
