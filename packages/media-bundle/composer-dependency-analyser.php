<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * Twig, Symfony's form, validator, AssetMapper and WebLink, Twig components, Symfony UX Image, EasyAdmin,
 * phil/browser-security-bundle, phil/creation-disclosure and phil/svg-sanitizer are optional: the bundle wires what uses
 * them only when they are installed, so they are development requirements and suggestions. The DOM and libxml
 * extensions are read by the SVG minifier only, wired with phil/svg-sanitizer, which requires them.
 *
 * `symfony/property-access` and `symfony/property-info` are never named by the code: the Serializer's `ObjectNormalizer`
 * needs them to read the query strings `#[MapQueryString]` maps. The `service()` function of the container
 * configurator, which the back office kernel of the functional tests calls, is not seen as declared by
 * `symfony/dependency-injection` although that package defines it.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['twig/twig', 'symfony/form', 'symfony/options-resolver', 'symfony/validator', 'symfony/asset-mapper', 'symfony/ux-twig-component', 'easycorp/easyadmin-bundle', 'phil/browser-security-bundle', 'phil/creation-disclosure', 'phil/svg-sanitizer', 'symfony/web-link', 'psr/link', 'symfony/ux-image'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnExtensions(['ext-dom', 'ext-libxml'], [ErrorType::SHADOW_DEPENDENCY])
    ->ignoreErrorsOnPackages(['symfony/property-access', 'symfony/property-info'], [ErrorType::UNUSED_DEPENDENCY])
    ->ignoreUnknownFunctions(['Symfony\Component\DependencyInjection\Loader\Configurator\service']);
