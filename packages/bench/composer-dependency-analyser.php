<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. One exception: PHPUnit,
 * which the budgets of `src/PHPUnit` call, is suggested: a package that checks a budget in its tests has it already.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['phpunit/phpunit'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
