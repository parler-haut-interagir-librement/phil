<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * phil/access-links, phil/url, Symfony Mailer, Messenger and Mime, and phil/commerce-logistics-bundle are used by the
 * production code but only required in development and suggested: the bundle registers the claim links, their message
 * and the delivery options of the logistics module only when their packages are there. Twig components and
 * twig/intl-extra's `format_currency` are used by the templates, which are not a scanned path. The service
 * configurators' functions live in the file of ContainerConfigurator, which no autoloader names. phil/ddd-bundle is the
 * shared vocabulary every bundle with a Domain layer requires; its errors come through phil/ddd.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['phil/access-links', 'phil/commerce-logistics-bundle', 'phil/url', 'symfony/mailer', 'symfony/messenger', 'symfony/mime'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackages(['symfony/ux-twig-component'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnPackages(['phil/ddd-bundle', 'twig/intl-extra'], [ErrorType::UNUSED_DEPENDENCY])
    ->ignoreUnknownFunctions(['Symfony\Component\DependencyInjection\Loader\Configurator\service', 'Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator']);
