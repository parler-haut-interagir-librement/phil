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
        // The reading of stored unlocks nobody wrote, from the seeds of tests/Fuzz/corpus/milestones-unlocks.
        'targets' => [
            'milestones-unlocks' => 'tests/Fuzz/unlocks.php',
        ],
    ],
    'infection' => [
        'mutators' => [
            // Both ends of the day count are midnights of the start's zone: moving one of them by a minute or an hour
            // leaves less than a day of difference, and DateInterval's `%a` only counts whole days.
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$firstDay = \\$start->setTime\\(0, 0\\);.*']],
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$today = \\$now->setTimezone\\(\\$start->getTimezone\\(\\)\\)->setTime\\(0, 0\\);.*',
                ],
            ],
            // `%a` is a numeric string: adding 1 to it gives the same integer with or without the cast.
            'CastInt' => ['ignoreSourceCodeByRegex' => ['.*\\(int\\) \\$firstDay->diff\\(\\$today\\)->format\\(\'%a\'\\) \\+ 1;.*']],
            // The goal orders its milestones by threshold, so the ones a counter reaches are always the first of them:
            // their keys are already 0, 1, 2 and array_values() only gives PHPStan the list type.
            'UnwrapArrayValues' => [
                'ignoreSourceCodeByRegex' => [
                    '.*return array_values\\(array_filter\\(\\$this->goal->milestones, fn \\(Milestone \\$milestone\\): bool => \\$milestone->isReachedAt\\(\\$this->value\\)\\)\\);.*',
                ],
            ],
        ],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
];
