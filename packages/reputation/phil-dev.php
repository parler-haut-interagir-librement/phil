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
    'fuzz' => [
        // The rules reader, on any JSON a configuration file could give.
        'targets' => [
            'reputation-rules' => 'tests/Fuzz/reputation-rules.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'infection' => [
        'mutators' => [
            // The first entry of a ledger always opens its day and resets both counters, and with no entry the capped points
            // counted today are zero whichever way the counter starts.
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$used = 0;.*',
                    // Every message of the rules comes from the name of the time zone, at most 64 bytes, which is never
                    // wider than the 64 columns the message keeps.
                    '.*mb_strimwidth\\(mb_scrub\\(\\$name, .*',
                ],
            ],
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*mb_strimwidth\\(mb_scrub\\(\\$name, .*']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
