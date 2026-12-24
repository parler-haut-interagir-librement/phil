<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own. Two exceptions:
 * `phil/ux-kit-bundle`, whose Twig function and recipes only the templates call, and `easycorp/easyadmin-bundle` and `phil/tenancy-bundle`, required in development only and suggested, since the bundle
 * registers its voter only when EasyAdmin is enabled and partitions the tuples by tenant only when the tenancy bundle
 * is.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['easycorp/easyadmin-bundle', 'phil/tenancy-bundle'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackage('phil/ux-kit-bundle', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV]);
