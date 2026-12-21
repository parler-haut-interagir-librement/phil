<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * The optional integrations — `doctrine/orm` for the schema listener, `phil/identity-provider-bundle` for the adapter
 * of its `Delegations` port, `symfony/console` for the purge command — are used by the production code but only
 * required in development and suggested: the bundle registers each only when it is installed.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['doctrine/orm', 'phil/identity-provider-bundle', 'symfony/console'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
