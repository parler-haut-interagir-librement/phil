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
    // Only the templates of the package name the kit, and the tests register it.
    ->ignoreErrorsOnPackages(['phil/ux-kit-bundle'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnPackages([
        'doctrine/orm',
        'phil/moderation-bundle',
        'phil/privacy-bundle',
        'phil/qa-bundle',
        'phil/trust-levels',
        'phil/trust-levels-bundle',
        'psr/log',
        'symfony/http-foundation',
        'symfony/http-kernel',
        'symfony/lock',
        'symfony/messenger',
        'symfony/routing',
        'symfony/security-core',
        'symfony/security-csrf',
        'symfony/translation-contracts',
        'twig/twig',
    ], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
