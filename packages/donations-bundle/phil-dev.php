<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The directories that use a package the application may not have.
        'integrations' => ['Infrastructure/Console', 'Infrastructure/DependencyInjection', 'Infrastructure/Privacy', 'Infrastructure/ReceiptEmail', 'Infrastructure/Subscription'],
    ],
    'phpstan' => [
        // The fuzz target runs inside nikic/php-fuzzer, which gives it `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // Any string as the sellable identifier of a gift's line, as a cart sends it: refused, or read into a line
        // that writes the same identifier back.
        'targets' => [
            'donation-line' => 'tests/Fuzz/donation-line.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'infection' => [
        'mutators' => [
            // Any priority above zero runs before the passes of symfony/messenger.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*new OptionalServicesPass\\(\\), priority: 1.*']],
            // DBAL makes the columns of a primary key NOT NULL whatever their own flag says: an identifier column made
            // nullable is the same table.
            'TrueValue' => ['ignoreSourceCodeByRegex' => ['.*self::identifier\\(\'id\', true, .*']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
