<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. The polls, the console and
 * the privacy bundle are suggested: only the integrations, the eraser among them, the command and the bundle class,
 * which registers them when they are turned on or installed, use them.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPath(__DIR__.'/src/Integration', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPath(__DIR__.'/src/Infrastructure/Console', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackages(['phil/poll', 'phil/poll-bundle', 'phil/privacy-bundle', 'phil/resource', 'symfony/console'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
