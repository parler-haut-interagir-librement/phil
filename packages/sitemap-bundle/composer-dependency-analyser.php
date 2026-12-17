<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * `symfony/clock` gives the time the container is built, which `lastmod: now` stands for, and the `clock` service whose
 * time zone the route provider reads. `phil/indexing-consent` is required in development only and suggested:
 * a record can only withdraw from the sitemap through its contract, so without it every record is listed.
 * `symfony/asset-mapper` is suggested too: its compressor is only called when the `precompress` option is on.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackage('phil/indexing-consent', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackage('symfony/asset-mapper', [ErrorType::DEV_DEPENDENCY_IN_PROD]);
