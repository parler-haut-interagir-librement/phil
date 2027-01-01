<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own. The optional parts — the schema
 * of the ORM, the commands, the privacy module and the accessories of a room — are wired only when their package is
 * installed.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages([
        'doctrine/orm',
        'phil/privacy-bundle',
        'phil/reservation-bundle',
        'symfony/console',
    ], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // The templates draw the recipes of the kit with the component tag, which the analyser does not read.
    ->ignoreErrorsOnPackages(['symfony/ux-twig-component'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    // Without it, twig/intl-extra writes the dates and the amounts in English only.
    ->ignoreErrorsOnExtension('ext-intl', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV]);
