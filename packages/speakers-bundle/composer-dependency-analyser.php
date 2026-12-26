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
    // The adapter to its public profiles is an example in doc/extension-points.md until the monorepo installs it.
    ->ignoreErrorsOnPackages(['phil/profiles-bundle'], [ErrorType::UNUSED_DEPENDENCY])
    // Its service `clock`, which exists only once the component is installed.
    ->ignoreErrorsOnPackages(['symfony/clock'], [ErrorType::UNUSED_DEPENDENCY])
    // Optional: each is used only when the application has it, as `suggest` says.
    ->ignoreErrorsOnPackages(['phil/privacy-bundle', 'phil/upload-scan', 'symfony/http-foundation', 'symfony/http-kernel', 'symfony/mailer', 'symfony/messenger', 'symfony/mime', 'symfony/routing', 'symfony/security-core', 'symfony/security-csrf', 'symfony/translation-contracts', 'twig/twig'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
