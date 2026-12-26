<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * `doctrine/dbal` is required for the library's store the bundle registers, which only suggests it. The optional
 * integrations — `doctrine/orm` for the schema, `phil/privacy-bundle` for the export and the erasure,
 * `phil/user-blocks` for the membership rule, the HTTP, routing, security, translation and Twig components for the pages and
 * `phil/data-table-export` for the CSV of a list — are required in development only and suggested: their classes are
 * wired only when the application installs them.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    // The test's own stand-in for class_exists(), loaded by the test that needs it.
    ->ignoreUnknownFunctions(['Phil\\UserListsBundle\\hidden_classes'])
    ->ignoreErrorsOnPackages(['doctrine/orm', 'phil/data-table-export', 'phil/privacy-bundle', 'phil/user-blocks', 'symfony/http-foundation', 'symfony/http-kernel', 'symfony/routing', 'symfony/security-core', 'symfony/security-csrf', 'symfony/translation', 'twig/twig'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
