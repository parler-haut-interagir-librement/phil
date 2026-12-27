<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/config', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    // A function of the container configurator, in a file no autoloader names.
    ->ignoreUnknownFunctions(['Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator'])
    // The layout of the pages is named in a string and in the templates.
    ->ignoreErrorsOnPackages(['phil/ux-kit-bundle'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    // Optional: the pages use it only when the application has it, as `suggest` says.
    ->ignoreErrorsOnPackages(['symfony/security-csrf'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
