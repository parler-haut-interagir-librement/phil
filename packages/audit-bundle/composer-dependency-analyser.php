<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own. One exception: the optional
 * integrations — `doctrine/dbal` and `doctrine/orm` for the table of the trail and the changes of entities,
 * `symfony/console` for the four commands and the end of commands, `symfony/http-client-contracts` and `phil/url` for
 * the OpenTelemetry exporter, `symfony/messenger` for the dispatch of rows, the feed after each one and the messages,
 * `symfony/security-core` and `symfony/security-http` for the current account and the events of Security,
 * `symfony/http-kernel` and `symfony/http-foundation` for the unit of work of a request and the profiler's panel,
 * `symfony/workflow` for the transitions, `phil/tenancy-bundle` for the tenant and `phil/privacy-bundle` for a person's requests —, required in
 * development only and suggested: the bundle registers each only when it is installed or configured.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['doctrine/dbal', 'doctrine/orm', 'phil/privacy-bundle', 'phil/tenancy-bundle', 'phil/url', 'symfony/console', 'symfony/http-client-contracts', 'symfony/http-foundation', 'symfony/http-kernel', 'symfony/messenger', 'symfony/security-core', 'symfony/security-http', 'symfony/workflow'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // Symfony AI Mate loads the tool of src/Integration/Mate itself, with its own Process component.
    ->ignoreErrorsOnPath(__DIR__.'/src/Integration/Mate', [ErrorType::DEV_DEPENDENCY_IN_PROD]);
