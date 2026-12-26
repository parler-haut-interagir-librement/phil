<?php

declare(strict_types=1);

use Phil\ThemeBuilder\Format\ShadcnFormat;
use Phil\ThemeBuilder\Theme;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests', 'config'],
    'twig' => ['paths' => ['templates']],
    'js' => ['paths' => ['assets']],
    // The page is rendered by the Twig of the application; Symfony and phil/ux-css are allowed to every package.
    'deptrac' => ['allow' => ['^Twig\\\\.*']],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'infection' => [
        'mutators' => [
            // No byte of a colour picker gives the threshold of the sRGB curve, 0.04045 (10.3 / 255), where both of its
            // pieces meet anyway; nor does a colour of four decimals the one of its inverse.
            'LessThanOrEqualTo' => ['ignoreSourceCodeByRegex' => [
                '.*return \\$channel <= 0\\.04045 \\?.*',
                '.*\\$encoded = \\$channel <= 0\\.0031308 \\?.*',
            ]],
            // A power above the largest adds a chroma sRGB never has, which is refused.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*const int LARGEST_POWER = .*']],
            // From one below, the same powers reach the same chroma, 0 included.
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$inside = 0;.*']],
            // White and black tie at one irrational luminance only, near 0.179, and a ratio of exactly 4.5:1 needs a
            // luminance just as exact: `>` and `>=` differ on no colour a test can write.
            'GreaterThanOrEqualTo' => ['ignoreSourceCodeByRegex' => [
                '.*return \\$white->contrastWith\\(\\$background\\) >= .*',
                // The same for a contrast of exactly 4.5:1 between two colours of four decimals.
                '.*\\$violation->ratio >= ContrastRule::TEXT,.*',
            ]],
            // preg_replace() returns null only on a backtracking error, out of reach of this pattern; every name of a
            // sheet has a value. The casts only tell PHPStan so.
            'CastString' => ['ignore' => [ShadcnFormat::class.'::read', Theme::class.'::withDependents']],
        ],
    ],
    'fuzz' => [
        // The readers of the colours a person types and of the two files of a theme, on any bytes.
        'targets' => [
            'color-input' => 'tests/Fuzz/color-input.php',
            'dtcg-format' => 'tests/Fuzz/dtcg-format.php',
            'shadcn-format' => 'tests/Fuzz/shadcn-format.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => [
        'translations' => 'blocking',
        'words' => ['OKLCH', 'WCAG', 'DTCG', 'shadcn', 'sRGB', 'fuzzé'],
    ],
];
