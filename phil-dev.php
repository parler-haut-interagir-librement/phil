<?php

declare(strict_types=1);

use Rector\Doctrine\CodeQuality\Rector\Property\ColumnTypeToTypesConstantRector;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;

/*
 * What phil/dev-tools reads of this monorepo: the globs of its packages, each of which keeps its own paths and
 * exceptions in its own phil-dev.php, and the terms no package names. See vendor/phil/dev-tools/doc/configuration.md
 * for every section.
 */
return [
    // Every class lives in a package; the root keeps only the bootstrap of the test runs.
    'paths' => ['tests'],
    'packages' => ['packages/*'],

    // Each member is released from its split repository, named after its directory, where its tags are.
    'bc' => ['repository' => 'https://github.com/parler-haut-interagir-librement/{package}.git'],

    'twig' => ['loader' => 'tests/twig-loader.php'],

    'unused' => [
        // The root holds no code of its own, only the packages it develops: composer-unused counts its `php`
        // requirement as a package nothing uses.
        'ignore' => ['php'],
    ],

    'quiet' => [
        // The locked packages without a release for more than 24 months that phil keeps, each with its reason. None
        // is a runtime requirement of a package of the monorepo: each comes with a tool or an optional integration,
        // and leaves the lock with it. nyholm/psr7 and php-http/discovery, quiet in December 2026, have released since
        // (1.8.3 and 1.21.0) and are locked at those versions.
        'ignore' => [
            'phar-io/manifest' => 'Development only: PHPUnit requires it to read the manifest of a PHAR; maintained with PHPUnit, which releases it when its format changes.',
            'phar-io/version' => 'Development only: PHPUnit and phar-io/manifest require it to compare versions; finished, maintained with PHPUnit.',
            'staabm/side-effects-detector' => 'Development only: PHPUnit requires it to tell a test file without side effects; small and finished, released when PHPUnit needs it.',
            'php-http/httplug' => 'Interfaces of HTTPlug, finished as the PSR interfaces are; minishlink/web-push, the optional Web Push sender of phil/notifications-bundle, requires them.',
            'php-http/promise' => 'The promise interface of HTTPlug, finished; php-http/httplug requires it for minishlink/web-push.',
            'spomky-labs/base64url' => 'A finished encoder of RFC 4648, section 5, which no longer changes; minishlink/web-push, the optional Web Push sender of phil/notifications-bundle, requires it.',
            'willdurand/negotiation' => 'Content negotiation of RFC 9110, finished; api-platform/symfony, the optional JSON Schema integration of phil/enums-bundle, requires it.',
        ],
    ],

    'deptrac' => [
        // What every library and every domain may use: the default of phil/dev-tools — the Symfony components and
        // contracts, the polyfills and the PSR interfaces —, the Doctrine mapping attributes, which the domain models
        // of the bundles carry, the rest of Doctrine staying outside the domain, the URI extension of PHP 8.5, whose
        // WHATWG parser reads an address as a browser does, as phil/url does on it, and `\SortDirection`, an enum of
        // PHP 8.6 that symfony/polyfill-php86 brings to PHP 8.5 and Doctrine Collections orders by. The PSR-3 logger
        // is named on its own as well: phil/dev-tools allows it by that exact expression, which would otherwise make
        // it a layer of its own, outside the default every package may use. The driver interfaces of DBAL are named for
        // the same reason: the `allow` of phil/dev-tools 0.9 for them takes the name of the layer of the packages that
        // allow the whole of DBAL, `AllowedDoctrineDBAL`, and replaces it.
        'default' => [
            '^Psr\\\\Log\\\\LoggerInterface$',
            '^SortDirection$',
            '^Uri\\\\.*',
            '^Symfony\\\\Component\\\\.*',
            '^Symfony\\\\Contracts\\\\.*',
            '^Symfony\\\\Polyfill\\\\.*',
            '^Psr\\\\.*',
            '^Doctrine\\\\ORM\\\\Mapping\\\\.*',
            '^Doctrine\\\\DBAL\\\\Driver.*',
        ],
    ],

    'rector' => [
        'skip' => [
            // A test of phil/commerce-bundle names the processor of phil/commerce-promotions-bundle by a string: the
            // bundle does not depend on that module, which the monorepo alone loads next to it, and `::class` would
            // make the test require it.
            StringClassNameToClassConstantRector::class => [
                'packages/commerce-bundle/tests/Unit/PhilCommerceBundleLifeTest.php',
            ],
            // Replacing a column type's name by a constant of `Doctrine\DBAL\Types\Types` would bring DBAL into a
            // `Domain` layer, where only the mapping attributes are admitted: the shared configuration skips the rule
            // under its former name, and this skips it under the name the current Rector gives it. The domain models of
            // the test applications are mapped the same way.
            ColumnTypeToTypesConstantRector::class => [
                'packages/*/src/Domain/*',
                'packages/*/tests/*/Domain/*',
            ],
        ],
    ],

    'docs' => [
        // The French mirrors catch up with the English documentation: their findings are reported, not blocking.
        'translations' => 'advisory',
    ],
];
