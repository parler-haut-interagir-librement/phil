<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 *
 * The optional integrations — `phil/privacy-bundle` for the export and the erasure, `phil/notifications-bundle` with
 * the Notifier, Routing, Uid and translation contracts of Symfony for the sender — are required in development only and
 * suggested: the bundle wires their classes only when the application installs them and turns them on.
 *
 * phil/ddd-bundle is the shared vocabulary every bundle with a Domain layer requires; its errors come through phil/ddd,
 * which it requires.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages([
        'phil/notifications-bundle',
        'phil/privacy-bundle',
        'symfony/notifier',
        'symfony/routing',
        'symfony/translation-contracts',
        'symfony/uid',
    ], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackage('phil/ddd-bundle', [ErrorType::UNUSED_DEPENDENCY]);
