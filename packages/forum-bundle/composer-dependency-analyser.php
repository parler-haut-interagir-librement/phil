<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. The moderation queue, the
 * trust levels, the blocks, the privacy requests and the console are suggested: only the integrations, the command and
 * the bundle class, which registers them when they are named or installed, use them.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPath(__DIR__.'/src/Integration', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPath(__DIR__.'/src/Infrastructure/Console', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackages(['phil/moderation-bundle', 'phil/privacy-bundle', 'phil/trust-levels', 'phil/user-blocks', 'symfony/console'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // Declared in Symfony's ContainerConfigurator.php, which the autoloader maps to no function.
    ->ignoreUnknownFunctions(['Symfony\Component\DependencyInjection\Loader\Configurator\inline_service']);
