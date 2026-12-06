<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * The optional integrations — `doctrine/orm` for the schema, `symfony/lock` for the lock per member,
 * `symfony/messenger` and `symfony/scheduler` for the evaluations by message and on a schedule, `symfony/console` for
 * the command, `phil/moderation-bundle` for its trusted hiders, `phil/privacy-bundle` for the export and the erasure,
 * `phil/notifications-bundle` for the notices of a change — are required in development only and suggested:
 * their classes are wired only when the application installs them.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['doctrine/orm', 'phil/moderation-bundle', 'phil/notifications-bundle', 'phil/privacy-bundle', 'symfony/console', 'symfony/lock', 'symfony/messenger', 'symfony/scheduler'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
