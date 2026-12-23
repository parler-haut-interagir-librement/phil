<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * The optional integrations — `doctrine/orm` for the schema, `symfony/messenger` and `symfony/scheduler` for the purge
 * by message and on a schedule, `symfony/console` for the commands, `phil/privacy-bundle` for the export and the
 * erasure, the HTTP, routing, security and Twig components for the settings page and the checks of templates — are required in development only and suggested: their classes are wired only when the application
 * installs them.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['doctrine/orm', 'phil/privacy-bundle', 'symfony/console', 'symfony/http-foundation', 'symfony/http-kernel', 'symfony/messenger', 'symfony/routing', 'symfony/scheduler', 'symfony/security-core', 'symfony/security-csrf', 'symfony/service-contracts', 'twig/twig'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
