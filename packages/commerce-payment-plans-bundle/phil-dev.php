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
        // Any total, count, interval and start: refused, or a schedule that sums to the total, the cents left over on
        // the first instalments, the dates in order.
        'targets' => [
            'schedule' => 'tests/Fuzz/schedule.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'infection' => [
        'mutators' => [
            // DBAL makes the columns of a primary key NOT NULL whatever their own flag says: a key column made
            // nullable is the same table.
            'TrueValue' => ['ignoreSourceCodeByRegex' => ['.*self::column\\(\'(order_number|position)\', Types::(STRING|SMALLINT), true.*']],
            // DBAL counts the rows of an UPDATE as a numeric string only past PHP_INT_MAX, and this one changes one row.
            'CastInt' => ['ignoreSourceCodeByRegex' => ['.*0 === \\(int\\) \$updated.*']],
            // The stores ask the next instalment of active plans only, and an active plan always has one: it completes
            // with its last instalment.
            'NullSafePropertyCall' => ['ignoreSourceCodeByRegex' => ['.*nextInstalment\\(\\)\\?->dueAt.*']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
