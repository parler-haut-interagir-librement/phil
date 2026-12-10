<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        // The French of fuzzing.
        'words' => ['fuzzé'],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // Search Console answers nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'search-console-answers' => 'tests/Fuzz/search-console-answers.php',
        ],
    ],
];
