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
        // Any zone a browser may report: refused, or a zone of the tz database under the very name sent.
        'targets' => [
            'timezone-display-reported' => 'tests/Fuzz/reported.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'js' => ['paths' => ['assets', 'tests/js']],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
