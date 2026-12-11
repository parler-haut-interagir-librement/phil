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
    'infection' => [
        'mutators' => [
            // The steps wait no less than the one before, so those whose wait has passed are always the first ones:
            // array_filter keeps them as a list already.
            'UnwrapArrayValues' => ['ignoreSourceCodeByRegex' => ['return array_values\\(array_filter\\(\\$this->steps, .*']],
        ],
    ],
    'fuzz' => [
        // A search as a visitor's form hands it, and a scanned QR code: any string.
        // phil-dev keys the targets of every package by name: these carry the package's, so as not to replace another's.
        'targets' => [
            'matchmaking-query' => 'tests/Fuzz/matchmaking-query.php',
            'matchmaking-contact-code' => 'tests/Fuzz/matchmaking-contact-code.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
