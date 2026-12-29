<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * `symfony/config` is imported for the configuration tree, and also needed because the `AbstractBundle` of
 * `symfony/dependency-injection` implements an interface from it. The functions of the container configurator that
 * the bundle class calls are defined by `symfony/dependency-injection`, which the analyser does not see as declaring
 * them. The Mailer adapter is used only when the application installs `symfony/mailer` and enables `code_mail`.
 * `phil/privacy-bundle` is suggested: the export and the erasure of the store credits are registered when it is
 * installed. `phil/ddd-bundle` is the shared vocabulary every bundle with a Domain layer requires; its errors come through
 * `phil/ddd`.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['phil/privacy-bundle', 'symfony/mailer', 'symfony/mime'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackages(['phil/ddd-bundle'], [ErrorType::UNUSED_DEPENDENCY])
    ->ignoreUnknownFunctions([
        'Symfony\Component\DependencyInjection\Loader\Configurator\service',
    ]);
