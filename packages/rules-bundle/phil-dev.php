<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The Doctrine store turns the refusal of a name already taken into a stale rule.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'infection' => [
        'mutators' => [
            'CastString' => [
                'ignoreSourceCodeByRegex' => [
                    // The key of an array is the same text or the same whole number to `unset()`, and a capacity of at least one leaves a first key.
                    '.*unset\\(\\$this->compiled\\[\\(string\\) array_key_first.*',
                    // Without the `u` flag `preg_replace()` cannot fail, so it never returns null.
                    '.*\\(string\\) preg_replace\\(.*',
                    // The table prints a whole number as the text of it.
                    '.*\\(string\\) \\$rule->revision\\(\\).*',
                ],
            ],
            // PHP turns a scope named by digits into a whole number key, which the declared `array<string, ConditionTypes>` leaves out:
            // the text of each key is only a guard for a caller that does not respect that type.
            'UnwrapArrayMap' => [
                'ignoreSourceCodeByRegex' => ['.*array_map\\(strval\\(\\.\\.\\.\\), array_keys\\(\\$(this->)?scopes\\)\\).*'],
            ],
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    // Only whether a rule is broken matters, not how many: two broken rules fail as one does.
                    '.*\\$brokenCount \\+= null === \\$problem \\? 0 : 1;.*',
                    // A draw of 0 or 1 among a billion is not one a test meets.
                    '.*random_int\\(1, self::FIRST\\).*',
                ],
            ],
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*random_int\\(1, self::FIRST\\).*']],
            // `array_keys($named)` keeps the scope whatever the value stored.
            'TrueValue' => [
                'ignoreSourceCodeByRegex' => ['.*\\$named\\[\\$scope\\] = true;.*'],
            ],
        ],
    ],
];
