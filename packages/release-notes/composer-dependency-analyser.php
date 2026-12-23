<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 *
 * `Feed\ReleaseNotesFeed` is an optional integration: `phil/feed-bundle`, and the `phil/publishing` of its contract,
 * are required in development only and suggested.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['phil/feed-bundle', 'phil/publishing'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
