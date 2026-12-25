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
    // The service `clock` exists only once its component is installed, and the schedule of the purge runs on Messenger.
    ->ignoreErrorsOnPackages(['symfony/clock', 'symfony/messenger'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    // The configurator functions, which the analyser does not find in Composer's autoload.
    ->ignoreUnknownFunctions(['Symfony\\Component\\DependencyInjection\\Loader\\Configurator\\service'])
    // Optional: each is used only when the application has it, as `suggest` says.
    ->ignoreErrorsOnPackages(['phil/conversation-bundle', 'phil/notifications-bundle', 'phil/privacy-bundle', 'phil/user-blocks', 'symfony/console', 'symfony/http-foundation', 'symfony/http-kernel', 'symfony/routing', 'symfony/security-core', 'symfony/security-csrf', 'symfony/translation-contracts', 'twig/twig'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
