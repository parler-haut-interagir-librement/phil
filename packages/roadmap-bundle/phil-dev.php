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
        // The values an editor types, read strictly: kept within their bounds, or refused with InvalidRoadmapItem alone.
        'targets' => ['roadmap-values' => 'tests/Fuzz/roadmap-values.php'],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'infection' => [
        'mutators' => [
            // Doctrine counts the rows it deletes or updates as an integer; the zero is for the type only.
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*return \\\\is_int\\(\\$deleted\\) \\? \\$deleted : 0;.*',
                    '.*return \\\\is_int\\(\\$changed\\) \\? \\$changed : 0;.*',
                ],
            ],
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*return \\\\is_int\\(\\$deleted\\) \\? \\$deleted : 0;.*',
                    '.*return \\\\is_int\\(\\$changed\\) \\? \\$changed : 0;.*',
                ],
            ],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
