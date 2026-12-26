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
    // Its service `clock`, which exists only once the component is installed.
    ->ignoreErrorsOnPackages(['symfony/clock'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    // Optional: each is used only when the application has it, as `suggest` says.
    ->ignoreErrorsOnPackages(['phil/privacy-bundle', 'symfony/cache-contracts', 'symfony/console', 'symfony/security-core', 'twig/twig'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
