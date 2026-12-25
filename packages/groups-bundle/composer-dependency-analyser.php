<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 *
 * The pages — `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-core`,
 * `symfony/security-csrf` and `twig/twig` — are used by the production code but only required in development and
 * suggested: the bundle registers its controller only when TwigBundle and SecurityBundle are.
 *
 * phil/privacy-bundle is only suggested: the export and the erasure are registered when it is installed.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages([
        'phil/privacy-bundle',
        'symfony/http-foundation',
        'symfony/http-kernel',
        'symfony/routing',
        'symfony/security-core',
        'symfony/security-csrf',
        'twig/twig',
    ], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
