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
        // Any bytes as a stored plan: refused, or read into a plan whose writing reads back the same.
        'targets' => [
            'meal-planning-json' => 'tests/Fuzz/meal-plan-json.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    // The French for pescatarian, which the French dictionary lacks.
    'docs' => ['public' => true, 'words' => ['pescétarien'], 'translations' => 'blocking'],
];
