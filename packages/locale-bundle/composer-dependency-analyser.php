<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. The table, the account and the
 * privacy requests are for an application that has what they lean on.
 *
 * The functions of the container configurator are not seen as declared by `symfony/dependency-injection`, which defines
 * them.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/config', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['doctrine/dbal', 'doctrine/orm', 'phil/privacy-bundle', 'symfony/security-core'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // The kit and the components are named in the templates, which `symfony/twig-bundle` loads.
    ->ignoreErrorsOnPackages(['phil/ux-kit-bundle', 'symfony/twig-bundle', 'symfony/ux-twig-component'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreUnknownFunctions([
        'Symfony\Component\DependencyInjection\Loader\Configurator\inline_service',
        'Symfony\Component\DependencyInjection\Loader\Configurator\service',
        'Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator',
    ]);
