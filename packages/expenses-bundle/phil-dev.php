<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'deptrac' => [
        // The repository queries the claims through the Doctrine ORM, and the command flushes its changes.
        'allow' => ['^Doctrine\\\\ORM\\\\.*'],
    ],
    'fuzz' => [
        'targets' => [
            // Any bytes typed as a distance: refused, or read back as the same decimal of one place.
            'expense-distance' => 'tests/Fuzz/distance.php',
            // Any bytes given as a receipt's name: refused, or a name without a path, a control or an invisible character.
            'expense-receipt-name' => 'tests/Fuzz/receipt-name.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
