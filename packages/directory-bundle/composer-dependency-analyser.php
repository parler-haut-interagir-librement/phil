<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * `symfony/property-access` and `symfony/property-info` are never named by the code: the Serializer's `ObjectNormalizer`
 * needs them to read the query strings `#[MapQueryString]` maps. The others are suggested
 * integrations: `phil/privacy-bundle`, `phil/search-bundle`, and those a genre takes its data from.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['symfony/property-access', 'symfony/property-info'], [ErrorType::UNUSED_DEPENDENCY])
    ->ignoreErrorsOnPackages(['phil/custom-fields', 'phil/custom-fields-bundle', 'phil/moderation-bundle', 'phil/money', 'phil/money-bundle', 'phil/opening-hours', 'phil/opening-hours-bundle', 'phil/privacy-bundle', 'phil/resource', 'phil/search-bundle', 'phil/taxonomy-bundle'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
