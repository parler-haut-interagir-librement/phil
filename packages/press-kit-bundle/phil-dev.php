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
        // The name of the tool whose structure the kits follow.
        'words' => ['presskit'],
    ],
    'phpstan' => [
        // The fuzz target runs inside nikic/php-fuzzer, which gives it `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'deptrac' => [
        // The store and its table read and write through Doctrine DBAL.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
    ],
    'fuzz' => [
        // The reading of a stored press kit, on JSON nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'press-kit-document' => 'tests/Fuzz/press-kit-document.php',
        ],
    ],
];
