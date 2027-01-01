<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['facebook', 'PKCE']],
    'phpstan' => [
        // The fuzz target runs inside nikic/php-fuzzer, which gives it `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'infection' => [
        'mutators' => [
            // The keys of a session come back as integers when they are numeric, and `str_starts_with()` called by the
            // engine takes them all the same: `strval()` only tells PHPStan the keys are strings, `array_values()` that
            // they are a list.
            'UnwrapArrayMap' => [
                'ignoreSourceCodeByRegex' => ['.*array_values\\(array_filter\\(array_map\\(strval\\(\\.\\.\\.\\).*'],
            ],
            'UnwrapArrayValues' => [
                'ignoreSourceCodeByRegex' => ['.*array_values\\(array_filter\\(array_map\\(strval\\(\\.\\.\\.\\).*'],
            ],
        ],
    ],
    'fuzz' => [
        // What Facebook says of a person, on JSON nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'facebook-profile' => 'tests/Fuzz/facebook-profile.php',
        ],
    ],
];
