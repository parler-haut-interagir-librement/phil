<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * `doctrine/dbal` is required for the library's store the bundle registers, which only suggests it. The optional
 * integrations — `doctrine/orm` for the schema, `phil/privacy-bundle` for the export and the erasure,
 * `phil/trust-levels` for the contribution policy, the HTTP, routing, security, translation and Twig components for the
 * pages — are required in development only and suggested: their classes are wired only when the application installs
 * them.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    // The test's own stand-in for class_exists(), loaded by the test that needs it.
    ->ignoreUnknownFunctions(['Phil\\CuratedListsBundle\\hidden_classes'])
    ->ignoreErrorsOnPackages(['doctrine/orm', 'phil/privacy-bundle', 'phil/trust-levels', 'symfony/http-foundation', 'symfony/http-kernel', 'symfony/routing', 'symfony/security-core', 'symfony/security-csrf', 'symfony/translation', 'twig/twig'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
