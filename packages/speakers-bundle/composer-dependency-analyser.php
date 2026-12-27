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
    // The layout of the pages is named in a template, and its recipes too.
    ->ignoreErrorsOnPackages(['phil/ux-kit-bundle'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    // Its service `clock`, which exists only once the component is installed.
    ->ignoreErrorsOnPackages(['symfony/clock'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    // Functions the files of the configurator declare, which no autoloader loads.
    ->ignoreUnknownFunctions([
        'Symfony\Component\DependencyInjection\Loader\Configurator\inline_service',
        'Symfony\Component\DependencyInjection\Loader\Configurator\service',
    ])
    // Optional: each is used only when the application has it, as `suggest` says.
    ->ignoreErrorsOnPackages(['phil/privacy-bundle', 'phil/upload-scan', 'psr/log', 'symfony/http-foundation', 'symfony/http-kernel', 'symfony/mailer', 'symfony/messenger', 'symfony/mime', 'symfony/routing', 'symfony/security-core', 'symfony/security-csrf', 'symfony/translation-contracts', 'twig/twig'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
