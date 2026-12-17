<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // The fuzz target runs inside nikic/php-fuzzer, which gives it `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // Any cell text: refused by its field, or written to a CSV line that reads back as given, never as a formula.
        'targets' => [
            'open-data-csv' => 'tests/Fuzz/csv.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        // The W3C vocabulary of catalogues, and the plural the Québec regulation gives its register.
        'words' => ['DCAT', 'anonymizations'],
    ],
];
