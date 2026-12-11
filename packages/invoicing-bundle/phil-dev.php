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
            // An invoice is issued with its date and its terms at once: once the date is there, so are the terms.
            'NullSafeMethodCall' => ['ignoreSourceCodeByRegex' => ['.*\\$this->terms\\?->(dueOn|discountUntil)\\(\\$this->issuedOn\\).*']],
            // SQLite, the database of the tests, counts the rows an update matches; MySQL counts those it changed,
            // none when an invoice is saved unchanged, and the lookup then keeps it from being inserted twice.
            'LogicalAnd' => ['ignoreSourceCodeByRegex' => ['.*0 === \\$this->connection->update\\(.*']],
        ],
    ],
    'fuzz' => [
        // A stored invoice, read strictly: refused with InvalidInvoice alone, or written back as it was read.
        'targets' => ['invoicing-document' => 'tests/Fuzz/invoice-document.php'],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
