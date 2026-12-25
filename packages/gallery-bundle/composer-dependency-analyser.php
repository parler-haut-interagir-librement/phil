<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * The optional integrations — phil/calendar-bundle for the participants of an event, phil/taxonomy-bundle and
 * phil/resource for smart albums by term, phil/moderation-bundle for the moderation queue, Twig for
 * `gallery_images()`, ext-exif for the capture dates — are used by the production code but only required in
 * development and suggested: the bundle wires each only when it is installed.
 *
 * phil/privacy-bundle is only suggested: the export and the erasure are registered when it is installed.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['phil/calendar-bundle', 'phil/moderation-bundle', 'phil/privacy-bundle', 'phil/resource', 'phil/taxonomy-bundle', 'twig/twig'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnExtensions(['ext-exif'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
