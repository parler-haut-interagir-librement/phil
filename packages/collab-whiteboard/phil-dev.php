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
        // What participants send and the exports they import: refused with InvalidWhiteboard alone, or read.
        'targets' => [
            'collab-whiteboard-operations' => 'tests/Fuzz/operations.php',
            'collab-whiteboard-png' => 'tests/Fuzz/png.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'deptrac' => [
        // The SVG export builds its document with the DOM API of PHP 8.4, part of ext-dom.
        'allow' => ['^Dom\\\\.*'],
    ],
    'infection' => [
        'mutators' => [
            // An edge is read between two placeholder cards whose box no check reads: any position and size passes.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => [".*'type' => 'text', 'text' => ''.*"]],
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => [".*'type' => 'text', 'text' => ''.*"]],
            // Facing a card above or below, the vertical distance is never 0: a card level with another faces it sideways.
            'LessThan' => ['ignoreSourceCodeByRegex' => ['.*\$dy < 0 \? Side::Top.*']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
