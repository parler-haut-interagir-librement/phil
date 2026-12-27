<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The shopping lists are kept through Doctrine DBAL.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // A paste as a buyer hands it, any bytes.
        // phil-dev keys the targets of every package by name: this one carries the package's, so as not to replace another's.
        'targets' => [
            'quick-order-paste' => 'tests/Fuzz/quick-order-paste.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'infection' => [
        'mutators' => [
            // A resolved line always has a quantity: the `?? 0` only gives the type an int.
            // The catalogue's reserved sales answer for a buyer, never for a quantity, which their port asks for.
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => [
                '.*\\$wanted\\[\\$index\\]->quantity \\?\\? 0.*',
                '.*->covers\\(\\$reference, 1, \\$cart\\).*',
            ]],
            // The same `?? 0` and the same quantity; and the modifier sets the line's quantity whatever the pricing context
            // says.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => [
                '.*\\$wanted\\[\\$index\\]->quantity \\?\\? 0.*',
                '.*->covers\\(\\$reference, 1, \\$cart\\).*',
                '.*PricingContext::of\\(1, \\$at\\).*',
            ]],
            // Every wanted line gets a line of the preview: once sorted, the keys already run from 0.
            'UnwrapArrayValues' => ['ignoreSourceCodeByRegex' => ['.*new QuickOrderPreview\\(\\$mode, array_values\\(\\$lines\\)\\).*']],
            // A change the core did not refuse leaves at least one unit: the cart holds the line.
            'NullSafePropertyCall' => ['ignoreSourceCodeByRegex' => ['.*\\$cart->line\\(\\$reference\\)\\?->quantity.*']],
            // A quantity comes from a row already split at the line breaks: it never ends with one.
            'PregMatchRemoveFlags' => ['ignoreSourceCodeByRegex' => ['.*preg_match\\(\'/\\^\\[\\+-\\]\\?\\\\d\\+\\$/D\'.*']],
            // A code already in capitals is only looked up once: the array_unique spares the second lookup.
            'UnwrapArrayUnique' => ['ignoreSourceCodeByRegex' => ['.*array_unique\\(\\[\\$code, strtoupper\\(\\$code\\)\\]\\).*']],
        ],
    ],
];
