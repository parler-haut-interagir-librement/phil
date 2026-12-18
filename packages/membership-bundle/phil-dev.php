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
    'deptrac' => [
        // The repository queries the memberships through the Doctrine ORM.
        'allow' => ['^Doctrine\\\\ORM\\\\.*'],
    ],
    'fuzz' => [
        // Any scanned card code: refused, or read back as 32 lowercase hexadecimal digits.
        'targets' => [
            'membership-card-code' => 'tests/Fuzz/card-code.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
