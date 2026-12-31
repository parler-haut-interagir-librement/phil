<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. The pages and the integrations
 * are for an application that has what they lean on, as `suggest` says.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/config', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    // Only the templates and the kernel of the tests name the kit.
    ->ignoreErrorsOnPackages(['phil/ux-kit-bundle'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnPackages([
        'phil/almanac-bundle',
        'phil/booking-bundle',
        'phil/calendar-bundle',
        'phil/calendar-import',
        'phil/privacy-bundle',
        'symfony/console',
        'symfony/scheduler',
        'symfony/security-core',
        'symfony/security-csrf',
    ], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
