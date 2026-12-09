<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'deptrac' => [
        // PHP's HTML5 parser reads the HTML of the entries and the pages that announce feeds as a browser does.
        'allow' => ['^Dom\\\\.*'],
    ],
    'infection' => [
        'mutators' => [
            // The doublings stop at 2^20: past 2^19, the shortest delay, 60 seconds, already passes seven days, the
            // longest, so a cap of 19 or 21 gives the same delays.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*<< min\\(20, .*']],
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*<< min\\(20, .*']],
        ],
    ],
    'fuzz' => [
        // The feed reader, on texts nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        // phil-dev keys the targets of every package by name: this one carries the package's, so as not to replace another's.
        'targets' => [
            'feed-import-reader' => 'tests/Fuzz/feed-import-reader.php',
        ],
    ],
];
