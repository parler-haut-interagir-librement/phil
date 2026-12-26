<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'infection' => [
        'mutators' => [
            // A ticket's number is 1 or more, and one equal to the highest is refused already, as given twice.
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$highest = 0;.*']],
            'LessThan' => ['ignoreSourceCodeByRegex' => ['.*\\$number < \\$highest.*']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'fuzz' => [
        // The codec on stored lines nobody wrote, from the seeds of tests/Fuzz/corpus/virtual-queue-line.
        'targets' => [
            'virtual-queue-line' => 'tests/Fuzz/codec.php',
        ],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
];
