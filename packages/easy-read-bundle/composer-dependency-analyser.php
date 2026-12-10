<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * The optional integrations — `doctrine/orm` for the schema, `phil/privacy-bundle` for the export and the erasure,
 * `symfony/form`, `symfony/options-resolver` and `symfony/translation-contracts` for the forms, `twig/twig` for the runtime of the templates — are
 * required in development only and suggested: their classes are wired only when the application installs them.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['doctrine/orm', 'phil/privacy-bundle', 'symfony/form', 'symfony/options-resolver', 'symfony/translation-contracts', 'twig/twig'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
