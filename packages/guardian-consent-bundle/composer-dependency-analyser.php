<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. The functions of the
 * container's configurators load with their file only, which the analyser does not follow. The privacy module and the
 * console command load only when their packages are installed: both are suggested. DoctrineBundle receives the
 * mapping of the domain's models and serves the entity manager, by its extension and its service ids, which no class
 * names. phil/ddd-bundle is the shared vocabulary every bundle with a Domain layer requires; its errors come through
 * phil/ddd, which it requires.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreUnknownFunctions([
        'Symfony\Component\DependencyInjection\Loader\Configurator\service',
    ])
    ->ignoreErrorsOnPackages(['phil/privacy-bundle', 'symfony/console'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackage('doctrine/doctrine-bundle', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnPackage('phil/ddd-bundle', [ErrorType::UNUSED_DEPENDENCY]);
