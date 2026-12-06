<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'infection' => [
        'mutators' => [
            // The token pattern leaves only digits in the expiry: compared with an integer, PHP reads that numeric string as the same number.
            'CastInt' => [
                'ignoreSourceCodeByRegex' => ['.*\\(int\\) \\$expiry <= \\$at->getTimestamp\\(\\).*'],
            ],
            // The default bound of an export, 50000 rows: reaching it takes 50001 deliverables, a minute and a half on the
            // in-memory fakes, for a value the tests of the bound already check given explicitly.
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => ['private int \\$maxRows = 50_000,'],
            ],
            // The bound of an export, as for `DecrementInteger`. And the counts of the record built before anything is
            // written, only to check the request: any count of zero or more passes the same checks.
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    'private int \\$maxRows = 50_000,',
                    'new ExportRecord\\(\\$id, \\$period, \\$benefit, \\$requestedBy, \\$at, \\$expiresAt, 0, 0\\);',
                ],
            ],
        ],
    ],
    'phpstan' => [
        // The fuzz target runs inside nikic/php-fuzzer, which gives it `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // Download tokens nobody signed, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'benefit-deliverables-token' => 'tests/Fuzz/benefit-deliverables-token.php',
        ],
    ],
];
