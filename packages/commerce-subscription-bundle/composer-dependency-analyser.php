<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * The functions of the container configurator that the bundle class calls are defined by
 * `symfony/dependency-injection`, which the analyser does not see as declaring them.
 *
 * The console, the lock, Scheduler, phil/benefit-deliverables and phil/privacy-bundle are used by the production code
 * but only required in development and suggested: the bundle registers the purge command, the lock, the schedule, the
 * addresses of the shipping exports and the privacy part only when their package is installed.
 *
 * phil/ddd-bundle is the shared vocabulary every bundle with a Domain layer requires; its errors come through phil/ddd,
 * which it requires.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreUnknownFunctions([
        'Symfony\Component\DependencyInjection\Loader\Configurator\service',
    ])
    ->ignoreErrorsOnPackages([
        'phil/benefit-deliverables',
        'phil/privacy-bundle',
        'symfony/console',
        'symfony/lock',
        'symfony/scheduler',
    ], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackage('phil/ddd-bundle', [ErrorType::UNUSED_DEPENDENCY]);
