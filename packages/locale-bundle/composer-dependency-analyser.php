<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. The table, the account, the
 * privacy requests and the switcher are for an application that has what they lean on.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/config', isDev: false)
    ->ignoreErrorsOnPackages(['doctrine/dbal', 'doctrine/orm', 'phil/privacy-bundle', 'symfony/security-core', 'twig/twig'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
