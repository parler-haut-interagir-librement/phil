<?php

declare(strict_types=1);

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    // The package is released from its own repository: its CHANGELOG uses every section.
    'docs' => ['public' => true],
    'infection' => [
        'mutators' => [
            // symfony/intl gives the codes of a numeric code as a list of strings, typed as a bare array: the filter
            // and the reindexing only tell PHPStan, and change nothing at run time.
            'UnwrapArrayFilter' => [
                'ignoreSourceCodeByRegex' => ['.*array_filter\\(Currencies::forNumericCode\\(.*'],
            ],
            'UnwrapArrayValues' => [
                'ignoreSourceCodeByRegex' => ['.*array_values\\(array_filter\\(Currencies::forNumericCode\\(.*'],
            ],
        ],
    ],
];
