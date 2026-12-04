<?php

declare(strict_types=1);

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    'infection' => [
        'mutators' => [
            // The pattern of the control characters a URL loses has no u modifier and a possessive quantifier:
            // preg_replace() never fails on it nor gives null, so the cast changes nothing.
            'CastString' => [
                'ignoreSourceCodeByRegex' => ['\\$url = \\(string\\) preg_replace\\(.*'],
            ],
            // The tree always gives `single_server` its default `false`: the fallback of the null coalescing is never read.
            'FalseValue' => [
                'ignoreSourceCodeByRegex' => ['.*\\$config\\[\'single_server\'\\] \\?\\? false.*'],
            ],
            // The monotonic duration in milliseconds: dividing the nanoseconds by one more or one less than a million
            // changes the whole milliseconds only when the duration falls within a few nanoseconds of a whole millisecond
            // (or after about 1,000 seconds), which the real clock a test reads never sets on purpose.
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    'return \\(int\\) \\(\\(hrtime\\(true\\) - \\$started\\) / 1_?000_?000\\);',
                ],
            ],
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    'return \\(int\\) \\(\\(hrtime\\(true\\) - \\$started\\) / 1_?000_?000\\);',
                ],
            ],
        ],
    ],
    // The package is released from its own repository: its CHANGELOG uses every section.
    'docs' => ['public' => true],
];
