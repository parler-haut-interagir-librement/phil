<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // OPML and Freeplane files are read and written with the DOM API of PHP 8.4, part of ext-dom.
        'allow' => ['^Dom\\\\.*'],
    ],
    'phpstan' => [
        // The fuzz target runs inside nikic/php-fuzzer, which gives it `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // Any bytes as each format read: refused, or written back to what reads back the same.
        'targets' => [
            'mind-map-files' => 'tests/Fuzz/files.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        'words' => ['Freeplane', 'FreeMind', 'Markmap', 'XMind'],
    ],
];
