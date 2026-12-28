<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    // Only the templates call it.
    ->ignoreErrorsOnPackage('phil/ux-kit-bundle', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    // Adapters an application registers when it has the package they adapt; phil/ddd and phil/publishing come with
    // phil/content-bundle.
    ->ignoreErrorsOnPackages([
        'phil/audit-bundle',
        'phil/ddd',
        'phil/publishing',
        'phil/resource',
        'phil/scheduled-transitions-bundle',
        'phil/trash-bundle',
        'symfony/console',
        'symfony/workflow',
    ], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
