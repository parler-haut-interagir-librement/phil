<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * The optional integrations — `doctrine/orm` for the schema, `symfony/messenger` and `symfony/scheduler` for the
 * rechecks by message and on a schedule, `symfony/console` for the command, `phil/privacy-bundle` for the export and the
 * erasure, `phil/organizations-bundle` for the names of the organizations, `phil/well-known-bundle` for the proof file —
 * are required in development only and suggested: their classes are wired only when the application
 * installs them.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->addPathToScan(__DIR__.'/config', isDev: false)
    ->ignoreErrorsOnPackages(['doctrine/orm', 'phil/organizations-bundle', 'phil/privacy-bundle', 'phil/well-known-bundle', 'symfony/console', 'symfony/messenger', 'symfony/scheduler'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
