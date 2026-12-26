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
        // What anybody types in a search box, from the seeds of tests/Fuzz/corpus/search-query.
        'targets' => ['search-query' => 'tests/Fuzz/search-query.php'],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'infection' => [
        'mutators' => [
            // A bare value never starts with a quotation mark: whichever is tried first reads the same.
            'Coalesce' => ['ignoreSourceCodeByRegex' => ['.*return Quotes::read\\(\\$this->cursor\\) \\?\\? .*']],
        ],
    ],
    'docs' => ['translations' => 'blocking'],
];
