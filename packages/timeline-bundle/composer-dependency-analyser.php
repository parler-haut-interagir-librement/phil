<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 *
 * The optional integrations — the DBAL of the store "doctrine", the ORM whose schema it joins, and Twig — are used by
 * the production code but only required in development and suggested: the bundle registers each one only when it is
 * asked for or installed.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['doctrine/dbal', 'doctrine/orm', 'twig/twig'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
