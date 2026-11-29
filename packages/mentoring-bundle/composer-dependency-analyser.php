<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. The entities store their
 * moments in Doctrine DBAL's datetime_utc_immutable type, named by string in their mapping: the code names DBAL's
 * classes in the tests only, yet the type is needed at run time.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackage('doctrine/dbal', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV]);
