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
        // Any bytes as stored information: refused, or read into information whose writing reads back the same.
        'targets' => [
            'accessibility-info-json' => 'tests/Fuzz/accessibility-info-json.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['Deafblind', 'wayfinding', 'sourdaveugles']],
];
