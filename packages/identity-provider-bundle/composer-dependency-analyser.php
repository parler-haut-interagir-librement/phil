<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * The optional integrations — `phil/audit-bundle` for the audit trail, `phil/privacy-bundle` for the export and the
 * erasure of an account's data, `phil/rate-limit-bundle` for the channel of abuse, `symfony/console` for the commands,
 * `symfony/key-management` for the encryption of secrets, `symfony/mailer`, `symfony/mime`, `symfony/twig-bridge` and
 * `symfony/translation-contracts` for the emails and the locale of the work kept until after the response,
 * `symfony/notifier` for the SMS codes, `symfony/messenger` and `symfony/http-client-contracts` for the back-channel
 * logout — are used by the production code but only required in development and suggested: the bundle registers each
 * only when it is installed and the configuration asks for it.
 *
 * phil/ddd-bundle is the shared vocabulary every bundle with a Domain layer requires; its errors come through phil/ddd,
 * which it requires.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages([
        'phil/audit-bundle',
        'phil/privacy-bundle',
        'phil/rate-limit-bundle',
        'symfony/console',
        'symfony/http-client-contracts',
        'symfony/key-management',
        'symfony/mailer',
        'symfony/messenger',
        'symfony/mime',
        'symfony/notifier',
        'symfony/translation-contracts',
        'symfony/twig-bridge',
    ], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackage('phil/ddd-bundle', [ErrorType::UNUSED_DEPENDENCY]);
