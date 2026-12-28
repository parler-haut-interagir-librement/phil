<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * The optional integrations — `phil/accessibility-check` for its rules, `symfony/security-core` to ask the voters — are
 * used by the production code but only required in development and suggested: the bundle uses them only when they are
 * installed.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['phil/accessibility-check', 'symfony/security-core'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // The kit and the components are named in the template, which `symfony/twig-bundle` loads.
    ->ignoreErrorsOnPackages(['phil/ux-kit-bundle', 'symfony/twig-bundle', 'symfony/ux-twig-component'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV]);
