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
        'words' => ['fuzzés', 'fuzzées'],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // Packages and texts nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'content-transfer-package' => 'tests/Fuzz/content-transfer-package.php',
            'content-transfer-links' => 'tests/Fuzz/content-transfer-links.php',
        ],
    ],
];
