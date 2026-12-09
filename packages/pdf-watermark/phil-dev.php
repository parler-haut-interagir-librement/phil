<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'phpstan' => [
        // The fuzz target runs inside nikic/php-fuzzer, which gives it `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'rector' => [
        // The classes Infection leaves out below are internal: PHPStan refuses `::class` on them from this file, which
        // sits outside their namespace, and on Rector's own rules, which it cannot see. Rector leaves this file as is.
        'skip' => ['phil-dev.php'],
    ],
    'fuzz' => [
        // The stamp of any bytes, from the seeds of tests/Fuzz/corpus/<target>: three small PDFs, one per kind of
        // cross-reference.
        'targets' => [
            'pdf-stamp' => 'tests/Fuzz/pdf-stamp.php',
        ],
    ],
    'infection' => [
        'mutators' => [
            // A size that is no integer counts as 0 or as -1 alike: the other term of max() is 0 or more.
            'DecrementInteger' => [
                'ignore' => ['Phil\\PdfWatermark\\Pdf\\Document::size'],
            ],
            // A tie between left and up returns the same byte either way: equal distances with different values put
            // the corner at their middle, at a distance of 0, and the corner wins.
            'LessThanOrEqualTo' => [
                'ignore' => ['Phil\\PdfWatermark\\Pdf\\Filters::paeth'],
            ],
            // A stream of length 0 read by its length or found by the search for its endstream gives the same empty
            // bytes and the same position.
            'GreaterThanOrEqualTo' => [
                'ignore' => ['Phil\\PdfWatermark\\Pdf\\Parser::streamData'],
            ],
            // octdec() of 1 to 3 octal digits is an integer already; the cast is there for PHPStan.
            'CastInt' => [
                'ignore' => ['Phil\\PdfWatermark\\Pdf\\Parser::escaped'],
            ],
        ],
    ],
];
