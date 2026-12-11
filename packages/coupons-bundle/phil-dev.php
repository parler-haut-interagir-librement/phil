<?php

declare(strict_types=1);

use Phil\CouponsBundle\Domain\CodeFormat;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        'words' => ['cryptographiquement', 'fuzzé'],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'deptrac' => [
        // The store and its tables read and write through Doctrine DBAL.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
    ],
    'fuzz' => [
        // On texts nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            // The reading of a code as a person typed it.
            'coupons-code' => 'tests/Fuzz/coupons-code.php',
            // The import of a CSV file of codes, its cells read as terms.
            'coupons-import' => 'tests/Fuzz/coupons-import.php',
        ],
    ],
    'infection' => [
        'mutators' => [
            // The capacity stops at PHP_INT_MAX once one more character would pass it. `>=` instead of `>` differs only
            // when the capacity equals PHP_INT_MAX divided by the size of the alphabet, which no power of 2 to 36
            // characters reaches: 2^63 - 1 is no such power plus less than its base.
            'GreaterThan' => [
                'ignore' => [CodeFormat::class.'::capacity'],
            ],
        ],
    ],
];
