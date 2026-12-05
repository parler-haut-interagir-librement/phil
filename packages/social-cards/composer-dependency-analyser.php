<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The library's declared dependencies, checked against the library installed on its own: PHP with its ctype, DOM, GD,
 * intl, libxml, mbstring and URI extensions, phil/fonts and phil/url. `ext-imagick` is suggested, not required: only
 * `ImagickCardRenderer` and `ImagickTextMeasure` use it. Where it is installed its classes are a dependency the
 * composer.json does not list; where it is not, they are unknown. Each case is ignored only where it occurs, since an
 * ignore that never applies fails the check too.
 */
$configuration = new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true);

return extension_loaded('imagick')
    ? $configuration->ignoreErrorsOnExtension('ext-imagick', [ErrorType::SHADOW_DEPENDENCY])
    : $configuration->ignoreUnknownClassesRegex('~^Imagick(Draw|Pixel)?(Exception)?$~');
