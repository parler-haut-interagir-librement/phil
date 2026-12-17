<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. The functions of the
 * container's configurators load with their file only, which the analyser does not follow. The privacy exporter and
 * the console command load only when their packages are installed: both are suggested. The services dispatch through
 * the container's `event_dispatcher`, which the kernel registers only when symfony/event-dispatcher is required.
 * phil/ddd-bundle is the shared vocabulary every bundle with a Domain layer requires; its errors and events come
 * through phil/ddd, which it requires.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreUnknownFunctions([
        'Symfony\Component\DependencyInjection\Loader\Configurator\inline_service',
        'Symfony\Component\DependencyInjection\Loader\Configurator\service',
    ])
    ->ignoreErrorsOnPackages(['phil/privacy-bundle', 'symfony/console'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackages(['symfony/event-dispatcher', 'phil/ddd-bundle'], [ErrorType::UNUSED_DEPENDENCY]);
