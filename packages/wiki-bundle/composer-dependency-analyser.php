<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own. phil/edit-lock-bundle is
 * suggested: only the integration and the bundle class, which registers it when it is enabled, use it. The fuzz target
 * resumes the instrumentation of php-fuzzer, whose stream wrapper php-fuzzer brings when it runs the target. The
 * `AsciiSlugger` of symfony/string, which makes the slugs, refuses to run without symfony/translation-contracts, which
 * no line of the package names.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPath(__DIR__.'/src/Integration', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackages(['phil/edit-lock-bundle'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackages(['symfony/translation-contracts'], [ErrorType::UNUSED_DEPENDENCY])
    ->ignoreUnknownClasses(['Nikic\IncludeInterceptor\Stream']);
