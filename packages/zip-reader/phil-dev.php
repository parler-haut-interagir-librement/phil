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
        // Any bytes as an archive: read within the limits, or refused with ArchiveRefused.
        'targets' => [
            'zip-reader' => 'tests/Fuzz/zip-reader.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => [
        'translations' => 'blocking',
        'words' => ['CRC', 'libzip', 'MACOSX', 'mebibyte'],
    ],
];
