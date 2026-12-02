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
    // NoPrivateNetworkHttpClient, which keeps the link verification off private networks, reads the addresses with
    // IpUtils of HttpFoundation and refuses to run without it.
    ->ignoreErrorsOnPackages(['symfony/http-foundation'], [ErrorType::UNUSED_DEPENDENCY]);
