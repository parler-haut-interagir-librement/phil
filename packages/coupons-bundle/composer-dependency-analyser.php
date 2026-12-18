<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 *
 * The optional integrations — `phil/commerce-bundle` for the coupon of the next order, `phil/notifications-bundle`
 * with Symfony Routing for the codes sent, psr/log for what could not be — are required in development only and
 * suggested: the bundle wires their classes only when the application installs them.
 *
 * phil/ddd-bundle is the shared vocabulary every bundle with a Domain layer requires; its errors come through phil/ddd,
 * which it requires.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages([
        'phil/commerce-bundle',
        'phil/notifications-bundle',
        'psr/log',
        'symfony/routing',
    ], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackage('phil/ddd-bundle', [ErrorType::UNUSED_DEPENDENCY]);
