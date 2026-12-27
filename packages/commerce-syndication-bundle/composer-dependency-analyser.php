<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * `symfony/config` is imported for the configuration tree, and also needed because the `AbstractBundle` of
 * `symfony/dependency-injection` implements an interface from it. The console commands are optional: the bundle
 * registers them only when `symfony/console` is installed, so it stays a development dependency, suggested. The
 * transport sends through `phil/safe-http`, a dependency. The functions of the container configurator that the
 * bundle class calls are defined by `symfony/dependency-injection`, which the analyser does not see as declaring
 * them. `phil/ddd-bundle` is the shared vocabulary every bundle with a Domain layer requires; its errors come
 * through `phil/ddd`.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['symfony/console'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackages(['phil/ddd-bundle'], [ErrorType::UNUSED_DEPENDENCY])
    ->ignoreUnknownFunctions([
        'Symfony\Component\DependencyInjection\Loader\Configurator\inline_service',
        'Symfony\Component\DependencyInjection\Loader\Configurator\service',
        'Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator',
    ]);
