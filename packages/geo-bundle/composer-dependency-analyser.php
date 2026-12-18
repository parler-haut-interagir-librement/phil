<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * The optional integrations — `doctrine/orm` with `doctrine/dbal`, `doctrine/persistence` and the compiler pass of
 * `doctrine/doctrine-bundle`, `twig/twig`, and `symfony/console` with `symfony/http-client-contracts` and
 * `symfony/lock` for `phil:geo:maxmind:update`, `symfony/http-foundation` for the visitor's country — are used by the
 * production code but only required in development and suggested: the bundle registers each one only when its package
 * is installed, or a MaxMind account or an IP locator is set.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    // `symfony/translation` gives the `LocaleSwitcher` the container hands over by its service id: the production code
    // never names its classes, only the tests build one.
    ->ignoreErrorsOnPackage('symfony/translation', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnPackages(['doctrine/dbal', 'doctrine/doctrine-bundle', 'doctrine/orm', 'doctrine/persistence', 'twig/twig', 'symfony/console', 'symfony/http-client-contracts', 'symfony/http-foundation', 'symfony/lock'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
