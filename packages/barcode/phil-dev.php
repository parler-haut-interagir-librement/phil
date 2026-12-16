<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // The GS1 readers on any bytes, read back from their data and legend; the Code 128 encoder read back by
        // the reader of the tests.
        'targets' => [
            'gs1' => 'tests/Fuzz/gs1.php',
            'code128' => 'tests/Fuzz/code128.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'infection' => [
        'mutators' => [
            // A digit read from a string checked as digits: PHP takes "7" as 7 both in arithmetic and as the key of a
            // list, with or without the cast, which PHPStan asks for.
            'CastInt' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\$sum \+= \$weight \* \(int\) \$digits\[\$i\];.*',
                    '.*\$sum \+= \(10 - \$i\) \* \(int\) \$digit;.*',
                    '.*self::EAN13_PARITY\[\(int\) \$digits\[0\]\].*',
                    '.*\$parity = self::UPCE_PARITY\[\(int\) \$digits\[7\]\];.*',
                    '.*\$l = self::L\[\(int\) \$digit\];.*',
                    '.*\$sum = self::WEIGHT_.*',
                    '.*checkdate\(\$month, \$day, \(int\) substr\(\$value, 0, 2\) \+ 2000\).*',
                    '.*\(int\) substr\(\$value, 6, 2\) <= 23 && \(int\) substr\(\$value, 8\) <= 59;.*',
                ],
            ],
            // preg_replace() gives null only on a pattern error; these patterns are constant and valid.
            'CastString' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\$text = \(string\) preg_replace\(\'/\[\\\\x00-\\\\x1F\\\\x7F\]/\', \' \', \$data\);.*',
                    '.*\$text = \(string\) preg_replace\(\'/\^\\\\\]\[A-Za-z\]\\\\d/\', \'\', \$data\);.*',
                ],
            ],
            // Set C writes digits by pairs the plan has checked: a second digit always follows, the zero is never read.
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\(\$characters\[\$i \+ 1\] \?\? 48\).*',
                    // (10 - sum % 10) is 1 to 10; modulo 11, the 10 is not found and array_search() gives false, cast
                    // to the 0 the table holds first, as modulo 10 gives.
                    '.*array_search\(\(10 - \$sum % 10\) % 10, self::WEIGHT_5_MINUS, true\).*',
                    // Bars of 2 mm at least, at 72 dpi at least: five pixels, above the floor of the PNG, 1 or 2.
                    '.*\$height = max\(1, \(int\) round\(.*',
                ],
            ],
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\(\$characters\[\$i \+ 1\] \?\? 48\).*',
                    // GD clips a rectangle to the image: a bar from row -1 or to row height is the same bar.
                    '.*imagefilledrectangle\(\$image, \$x, 0, .*',
                    '.*\$height = max\(1, \(int\) round\(.*',
                ],
            ],
            'Minus' => ['ignoreSourceCodeByRegex' => ['.*imagefilledrectangle\(\$image, \$x, 0, .*']],
            // The table of the symbols is built once per process; built at each call, it is the same table.
            'AssignCoalesce' => ['ignoreSourceCodeByRegex' => ['.*\$table \?\?= array_map\(.*']],
            // Every character a caller gives is ASCII or FNC1: 128 is never one. A barcode has a start, a stop and data
            // between, dozens of modules wide: a PNG one pixel wide is never asked for.
            // A split at the end of a value leaves no data, which `fromData()` refuses: the loop may run to it or stop
            // before.
            'LessThan' => ['ignoreSourceCodeByRegex' => ['.*\$c >= 32 && \$c < 128\);.*', '.*if \(\$width < 1 \|\| \$width > self::MAX_WIDTH\) \{.*', '.*\$split < \$length; \+\+\$split\) \{.*']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['GDTI', 'GRAI', 'GSIN', 'GSRN', 'ITIP', 'SSCC', 'symbologies', 'Symbologies']],
];
