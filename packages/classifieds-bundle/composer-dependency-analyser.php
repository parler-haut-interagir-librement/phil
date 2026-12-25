<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * `symfony/polyfill-php86` gives `\SortDirection` before PHP 8.6. `phil/calendar-bundle` and `phil/privacy-bundle` are
 * optional: their services are registered only when the application registers their bundles.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    // The service `clock` of the application exists only once its component is installed.
    ->ignoreErrorsOnPackages(['symfony/clock'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnPackages(['phil/calendar-bundle', 'phil/privacy-bundle'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
