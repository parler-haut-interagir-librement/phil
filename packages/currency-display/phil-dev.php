<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The DOM extension of PHP 8.4 reads the European Central Bank's XML, as phil/commerce-carrier-canada-post does.
        // Twig runs the filter and the menu of the bundle.
        'allow' => ['^Dom\\\\.*', '^Twig\\\\.*'],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'infection' => [
        'mutators' => [
            // One byte past the limit is enough to tell an oversized CSV; reading two past it refuses the same files.
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => ['.*\\$csv = \\$zip->getFromIndex\\(0, self::MAX_CSV_BYTES \\+ 1\\);'],
            ],
        ],
    ],
    'fuzz' => [
        // Any rate text: refused or exact, its inverse exact; any answer of either bank: rates or "unavailable"; any
        // page to go back to after the menu: a path of the site or its home.
        'targets' => [
            'currency-display-rates' => 'tests/Fuzz/rates.php',
            'currency-display-sources' => 'tests/Fuzz/sources.php',
            'currency-display-return' => 'tests/Fuzz/return.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        'words' => ['CLDR'],
    ],
];
