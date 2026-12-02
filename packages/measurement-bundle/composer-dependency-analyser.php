<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own. Two exceptions:
 *
 * - the `service()` function of the container configurator, which the analyser does not see as declared by
 *   `symfony/dependency-injection` although that package defines it;
 * - the optional integrations — `doctrine/dbal` and `twig/twig` —, which the production code uses but only requires in
 *   development and suggests: the bundle registers each one only when its package is installed.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    // `symfony/translation` gives the `LocaleSwitcher` the container hands over by its service id: the production code
    // never names its classes, only the tests build one.
    ->ignoreErrorsOnPackage('symfony/translation', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnPackages(['doctrine/dbal', 'twig/twig'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreUnknownFunctions([
        'Symfony\Component\DependencyInjection\Loader\Configurator\service',
    ])
    // `doctrine/orm` is optional too: only the typed field mapper of `TypedColumnsPass` names it, by class name, after
    // checking that the ORM is installed.
    ->ignoreErrorsOnPackageAndPath(
        'doctrine/orm',
        __DIR__.'/src/Infrastructure/Doctrine/TypedColumnsPass.php',
        [ErrorType::DEV_DEPENDENCY_IN_PROD],
    );
