<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 *
 * phil/moderation-bundle, phil/privacy-bundle and phil/comments-bundle, with phil/resource that names the comments'
 * resources, are used by the production code but only required in development and suggested: the bundle registers each
 * integration only with its package.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['phil/comments-bundle', 'phil/moderation-bundle', 'phil/privacy-bundle', 'phil/resource'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
