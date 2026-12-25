<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * The functions of the container configurator that the bundle class and the test kernel call are defined by
 * `symfony/dependency-injection`, which the analyser does not see as declaring them.
 *
 * `phil/privacy-bundle` is suggested: the export and the erasure of the wish lists are registered when it is installed.
 *
 * phil/ddd-bundle is the shared vocabulary every bundle with a Domain layer requires; its errors and events come
 * through phil/ddd.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackage('phil/privacy-bundle', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackage('phil/ddd-bundle', [ErrorType::UNUSED_DEPENDENCY])
    ->ignoreUnknownFunctions([
        'Symfony\Component\DependencyInjection\Loader\Configurator\param',
        'Symfony\Component\DependencyInjection\Loader\Configurator\service',
        'Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator',
    ]);
