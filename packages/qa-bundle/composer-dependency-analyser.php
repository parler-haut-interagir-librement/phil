<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. The reputation and
 * the blocks are suggested: only the integrations and the bundle class, which registers each when it is named, use them.
 * `phil/privacy-bundle` is suggested too: the export and the erasure are registered only when it is installed.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPath(__DIR__.'/src/Integration', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackages(['phil/privacy-bundle', 'phil/reputation', 'phil/user-blocks'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
