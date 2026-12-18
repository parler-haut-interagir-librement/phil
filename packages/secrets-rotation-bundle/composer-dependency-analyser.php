<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * - Symfony Console is optional: the commands are registered only when the application has it.
 * - The Scheduler is optional: the daily advance is scheduled only when it is installed.
 * - Symfony AI Mate is optional: it loads the tool of src/Integration/Mate itself, with its own Process component.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['symfony/console', 'symfony/scheduler'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPath(__DIR__.'/src/Integration/Mate', [ErrorType::DEV_DEPENDENCY_IN_PROD]);
