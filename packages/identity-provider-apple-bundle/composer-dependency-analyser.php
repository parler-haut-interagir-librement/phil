<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * symfony/cache-contracts is the cache Symfony's `OidcDiscovery` keeps Apple's discovery document in: the bundle hands
 * it the configured pool by service name, never naming the contract's classes, and symfony/security-http does not
 * require it.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->addPathToScan(__DIR__.'/config', isDev: false)
    ->ignoreErrorsOnPackages(['symfony/cache-contracts'], [ErrorType::UNUSED_DEPENDENCY]);
