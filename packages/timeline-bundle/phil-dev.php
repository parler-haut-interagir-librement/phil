<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'twig' => ['paths' => ['templates']],
    'infection' => [
        'mutators' => [
            // An hour comes with its minute, checked above: the two are null together or given together.
            'LogicalOr' => ['ignoreSourceCodeByRegex' => ['.*null === \\$hour \\|\\| null === \\$minute \\? null.*']],
            // Year 0 falls in era 0 either way: intdiv(-399, 400) is 0, as intdiv(0, 400) is.
            'GreaterThanOrEqualTo' => ['ignoreSourceCodeByRegex' => ['.*\\$era = intdiv\\(\\$year >= 0 \\? \\$year : \\$year - 399, 400\\);.*']],
        ],
    ],
    'deptrac' => [
        // The store "doctrine" and its table read and write through Doctrine DBAL, in src/Integration/Doctrine.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
    ],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        // The notation of dates the documentation quotes, and the French dates its tables show beside the English.
        'words' => ['EDTF', 'fuzzés', 'fuzzées', 'années', 'printemps', 'siècle'],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // Dates nobody wrote, from the seeds of tests/Fuzz/corpus/timeline-date.
        'targets' => [
            'timeline-date' => 'tests/Fuzz/timeline-date.php',
        ],
    ],
];
