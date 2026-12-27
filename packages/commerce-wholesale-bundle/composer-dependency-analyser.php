<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * One exception, and it is the opposite of an omission: `symfony/config` is imported by the tests only, but the
 * `AbstractBundle` of `symfony/dependency-injection` implements an interface from `symfony/config`, which
 * `symfony/dependency-injection` only requires in development; without the declaration, the module installed on its
 * own fails to load its own class. The functions of the container configurator that the bundle class calls are
 * defined by `symfony/dependency-injection`, which the analyser does not see as declaring them.
 * phil/commerce-logistics-bundle is optional: the authorization on credit is registered only when its port is
 * installed. `phil/ddd-bundle` is the shared vocabulary every bundle with a Domain layer requires; its errors come
 * through `phil/ddd`.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackage('symfony/config', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnPackage('phil/commerce-logistics-bundle', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackages(['phil/ddd-bundle'], [ErrorType::UNUSED_DEPENDENCY])
    ->ignoreUnknownFunctions([
        'Symfony\Component\DependencyInjection\Loader\Configurator\service',
    ]);
