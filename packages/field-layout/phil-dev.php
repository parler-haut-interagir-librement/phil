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
        // The definition reader on layouts nobody wrote, from the seeds of tests/Fuzz/corpus/layout.
        'targets' => [
            'layout' => 'tests/Fuzz/layout.php',
        ],
    ],
    'infection' => [
        'mutators' => [
            // The sets of names are arrays keyed by name, read with isset() or array_keys(): what a key holds is not read,
            // so `true` and `false` cannot be told apart.
            'TrueValue' => ['ignoreSourceCodeByRegex' => ['\\$(known|tabNames|handles|read)\\[.*\\] = true;']],
        ],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
];
