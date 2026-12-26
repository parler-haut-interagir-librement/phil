<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 *
 * The optional integrations — `phil/forms-bundle` for the questions, `phil/commerce-stored-value-bundle` for the
 * packages, `phil/analytics-bundle` for the count of cancellations, `phil/privacy-bundle` for the export and the erasure,
 * `symfony/console` for the purge — are required in development only and suggested: their classes are wired only when
 * the application installs them.
 *
 * `symfony/asset`, `symfony/security-csrf`, `symfony/twig-bridge` and `twig/intl-extra` serve the templates and the
 * form, and `symfony/clock` the service `clock`: `src` names no class of theirs.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->addPathToScan(__DIR__.'/config', isDev: false)
    ->ignoreErrorsOnPackages(['phil/analytics-bundle', 'phil/commerce-stored-value-bundle', 'phil/forms-bundle', 'phil/privacy-bundle', 'symfony/console'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnExtension('ext-intl', [ErrorType::UNUSED_DEPENDENCY])
    ->ignoreErrorsOnPackages(['symfony/asset', 'symfony/clock', 'symfony/security-csrf', 'symfony/twig-bridge', 'twig/intl-extra'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV]);
