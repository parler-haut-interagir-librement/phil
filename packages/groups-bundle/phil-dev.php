<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'infection' => [
        'mutators' => [
            // A point read of one instant holds at most one occurrence, whatever the limit above 1.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => [
                '.*\\$this->between\\(\\$meeting, \\$start, \\$start, 1\\).*',
                // Only the order of the roles matters, and the member comes last whatever its rank above 1.
                '.*GroupRole::Member => 2,.*',
            ]],
            // Only the order of the roles matters, and the organizer comes first whatever its rank below 1.
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*GroupRole::Organizer => 0,.*']],
            // The format sets every field of the instant, so the reset of the others by "!" changes nothing.
            'ConcatOperandRemoval' => ['ignoreSourceCodeByRegex' => ['.*createFromFormat\\(\'!\'\\.self::KEY.*']],
            // The list is sorted by the callers, or only counted, which gives the same rows with or without new keys.
            'UnwrapArrayValues' => ['ignoreSourceCodeByRegex' => ['.*return array_values\\(array_filter\\(\\$this->memberships\\[\\$groupId\\].*']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
