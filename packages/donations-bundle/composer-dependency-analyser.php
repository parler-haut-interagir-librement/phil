<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. The ORM is suggested only:
 * the bundle adds its tables to the schema the ORM generates when it is installed.
 *
 * phil/ddd-bundle is the shared vocabulary every bundle with a Domain layer requires; its errors come through phil/ddd,
 * which it requires.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    // A function of symfony/dependency-injection the analyser does not see as declared.
    ->ignoreUnknownFunctions(['Symfony\Component\DependencyInjection\Loader\Configurator\service'])
    // Optional: each is used only when the application has it, as `suggest` says.
    ->ignoreErrorsOnPackages(['doctrine/orm', 'phil/commerce-subscription-bundle', 'phil/privacy-bundle', 'phil/receipt-email', 'psr/log', 'symfony/console', 'symfony/mailer', 'symfony/messenger', 'symfony/mime'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnExtensions(['ext-intl'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // Their services `clock` and `translator`, which exist only once the components are installed: `src` names no class
    // of theirs.
    ->ignoreErrorsOnPackages(['symfony/clock', 'symfony/translation'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnPackage('phil/ddd-bundle', [ErrorType::UNUSED_DEPENDENCY]);
