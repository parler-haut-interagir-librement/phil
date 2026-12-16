<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests', 'config'],
    'phpstan' => [
        // The fuzz target runs inside nikic/php-fuzzer, which gives it `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // Any page the age form may name to come back to: kept when it is a path of the site, `/` otherwise.
        'targets' => [
            'age-gate-bundle-target' => 'tests/Fuzz/target.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'twig' => ['paths' => ['templates']],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
