<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 *
 * The functions of the container configurator are not seen as declared by `symfony/dependency-injection` although
 * that package defines them.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/config', isDev: false)
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreUnknownFunctions([
        'Symfony\Component\DependencyInjection\Loader\Configurator\param',
        'Symfony\Component\DependencyInjection\Loader\Configurator\service',
        'Symfony\Component\DependencyInjection\Loader\Configurator\service_closure',
        'Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator',
    ])
    // Only the templates call it.
    ->ignoreErrorsOnPackage('phil/ux-kit-bundle', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV]);
