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
    'infection' => [
        'mutators' => [
            // A line is inspected whole or not at all: its units accepted are there whenever its unit price is.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$this->unitCash\\?->multiply\\(\\$this->accepted \\?\\? 0\\).*']],
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$this->unitCash\\?->multiply\\(\\$this->accepted \\?\\? 0\\).*']],
            // SQLite, the database of the tests, counts the rows an update matches; MySQL counts those it changed,
            // none when a trade-in is saved unchanged, and the lookup then keeps it from being inserted twice.
            'LogicalAnd' => ['ignoreSourceCodeByRegex' => ['.*0 === \\$this->connection->update\\(.*']],
        ],
    ],
    'fuzz' => [
        // A stored trade-in, read strictly: refused with InvalidTradeIn alone, or written back as it was read.
        'targets' => ['trade-in-document' => 'tests/Fuzz/trade-in-document.php'],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
