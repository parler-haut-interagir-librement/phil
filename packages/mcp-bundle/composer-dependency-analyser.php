<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    // symfony/mcp-bundle builds the servers the loader joins, by its tag: no class of it is named.
    ->ignoreErrorsOnPackages(['symfony/mcp-bundle'], [ErrorType::UNUSED_DEPENDENCY])
    // The commands are registered only when the console is installed, which the bundle class checks.
    ->ignoreErrorsOnPackages(['symfony/console'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // The page of the approvals needs Twig, CSRF and routing, and the journal phil/audit-bundle: each registered only
    // when installed, which the bundle checks.
    ->ignoreErrorsOnPackages(['twig/twig', 'symfony/security-csrf', 'symfony/routing', 'phil/audit-bundle'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
