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
    'infection' => [
        'mutators' => [
            // A tax code that passed its pattern starts with a letter, never an integer key: the cast only gives
            // the type a string.
            'CastString' => ['ignoreSourceCodeByRegex' => ['.*\\$accounts\\[\\(string\\) \\$code\\] = Account::of\\(\\$account\\);']],
        ],
    ],
    'fuzz' => [
        // A narration written as CSV: read back cell for cell, never left to run as a formula.
        'targets' => ['accounting-csv' => 'tests/Fuzz/csv-journal.php'],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
