<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'fuzz' => [
        // The two readers on files nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'case-reader' => 'tests/Fuzz/case-reader.php',
            'csv-reader' => 'tests/Fuzz/csv-reader.php',
        ],
    ],
    'infection' => [
        'mutators' => [
            // `isset()` is true for a stored `false` as for a stored `true`: the marker only has to exist.
            'TrueValue' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$seen\\[\\$association->key\\(\\)\\] = true;.*',
                    '.*\\$seen\\[\\$target->competencyId\\] = true;.*',
                ],
            ],
            // `preg_replace()` cannot fail here: `mb_strtolower()` has already replaced any invalid UTF-8 sequence.
            'CastString' => [
                'ignoreSourceCodeByRegex' => ['.*\\(string\\) preg_replace\\(.*mb_strtolower\\(trim\\(\\$header\\).*'],
            ],
        ],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
];
