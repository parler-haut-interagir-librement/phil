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
        // Any bytes as a stored group: refused, or read into a group whose writing reads back the same.
        'targets' => [
            'expense-split-json' => 'tests/Fuzz/group-json.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    // Spliit: the open-source app whose link without an account the secret links follow.
    'docs' => ['public' => true, 'words' => ['Spliit'], 'translations' => 'blocking'],
];
