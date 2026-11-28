<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'fuzz' => [
        // The codec on stored draws and rules nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'codec' => 'tests/Fuzz/codec.php',
        ],
    ],
    'infection' => [
        'mutators' => [
            // `isset()` is true for a stored `false` as for a stored `true`: the marker only has to exist.
            'TrueValue' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$blocked\\[\\$pair->giver\\]\\[\\$pair->receiver\\] = true;.*',
                    '.*\\$membership\\[\\$member\\]\\[\\$index\\] = true;.*',
                    '.*\\$seen\\[\\$current\\] = true;.*',
                ],
            ],
            // Each of these lists is already a list, or is sorted or indexed again straight after: the keys never show.
            'UnwrapArrayValues' => [
                'ignoreSourceCodeByRegex' => [
                    '.*keepApartAll\\(\\[array_values\\(\\$members\\)\\]\\);.*',
                    '.*return \\[array_values\\(\\$receivers\\), (true|false)\\];.*',
                    '.*return array_values\\(\\$receiverOf\\);.*',
                    '.*\\$list = array_values\\(\\$seen\\);.*',
                ],
            ],
            // Taking the shorter membership list to walk is only a speed-up: the answer is the same either way.
            'LessThan' => [
                'ignoreSourceCodeByRegex' => ['.*\\\\count\\(\\$theirs\\) < \\\\count\\(\\$mine\\).*'],
            ],
            'LessThanNegotiation' => [
                'ignoreSourceCodeByRegex' => ['.*\\\\count\\(\\$theirs\\) < \\\\count\\(\\$mine\\).*'],
            ],
            // Only whether a count is zero is read: counting down gives zero in the same cases.
            'Increment' => [
                'ignoreSourceCodeByRegex' => ['.*\\+\\+\\$incoming\\[\\$j\\];.*'],
            ],
            // `Draw` refuses a malformed identifier as `Identifier::check()` does, when the joined draw is built.
            'MethodCallRemoval' => [
                'ignoreSourceCodeByRegex' => ['.*Identifier::check\\(\\$participant\\);.*'],
            ],
            // Any negative number marks "none yet": every read of these is a test of `< 0` or `>= 0`.
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$loop = array_fill\\(0, \\$n, -1\\);.*',
                    '.*\\$(receiverOf|giverOf) = array_fill\\(0, \\$n, -1\\);.*',
                    '.*\\$found = -1;.*',
                ],
            ],
        ],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
];
