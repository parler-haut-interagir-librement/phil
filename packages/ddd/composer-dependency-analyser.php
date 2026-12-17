<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 *
 * `phpstan/phpstan`, and the `PhpParser` nodes its rule signatures name, are a development requirement, for the rule
 * tests: only `src/PHPStan` imports them, and only PHPStan loads that directory, through `extension.neon`.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackageAndPath(
        'phpstan/phpstan',
        __DIR__.'/src/PHPStan',
        [ErrorType::DEV_DEPENDENCY_IN_PROD],
    )
    ->ignoreErrorsOnPackage('nikic/php-parser', [ErrorType::SHADOW_DEPENDENCY]);
