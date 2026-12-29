<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * `league/flysystem`, `symfony/cache`, `symfony/console`, `symfony/doctrine-orm-key-management`, `symfony/mailer`,
 * `symfony/messenger`, `symfony/security-bundle` and `twig/twig` are suggested, not required: the storages scoped to the
 * tenant, the cache pools scoped to the tenant, the `--tenant` option, the data keys of each tenant, the mail of each
 * tenant, the Messenger middleware, the scoped sessions and the Twig functions are registered only when their component
 * is installed, and their classes are loaded only then; `symfony/key-management` and `symfony/doctrine-dbal-key-management` come with the Doctrine ORM bridge of
 * KeyManagement; `psr/cache` and `symfony/cache-contracts` come with `symfony/cache`;
 * `symfony/mime`, `symfony/security-core` and `symfony/security-http` come with them — the token storage of the latter, which tells a visitor
 * from a signed-in account, is read only when SecurityBundle registers it. The configurator functions of `symfony/dependency-injection` are declared in a
 * file Composer does not autoload by name. `phil/ddd-bundle` is the shared vocabulary every bundle with a Domain layer
 * requires; its errors come through `phil/ddd`, which it requires.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['league/flysystem', 'psr/cache', 'symfony/cache', 'symfony/cache-contracts', 'symfony/console', 'symfony/doctrine-dbal-key-management', 'symfony/doctrine-orm-key-management', 'symfony/key-management', 'symfony/mailer', 'symfony/messenger', 'symfony/mime', 'symfony/security-bundle', 'symfony/security-core', 'symfony/security-http', 'twig/twig'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackage('phil/ddd-bundle', [ErrorType::UNUSED_DEPENDENCY])
    ->ignoreUnknownFunctions([
        'Symfony\Component\DependencyInjection\Loader\Configurator\inline_service',
        'Symfony\Component\DependencyInjection\Loader\Configurator\service',
        'Symfony\Component\DependencyInjection\Loader\Configurator\service_locator',
        'Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator',
    ]);
