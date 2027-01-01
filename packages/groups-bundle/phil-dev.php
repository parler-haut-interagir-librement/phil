<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'infection' => [
        'mutators' => [
            // A point read of one instant holds at most one occurrence, whatever the limit above 1.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => [
                '.*\\$this->between\\(\\$meeting, \\$start, \\$start, 1\\).*',
                // Only the order of the roles matters, and the member comes last whatever its rank above 1.
                '.*GroupRole::Member => 2,.*',
                // Any number of rows read beyond a page tells that a next one exists; one is the least.
                '.*\\$this->pages->directory\\(self::PER_PAGE \\+ 1,.*',
            ]],
            // Only the order of the roles matters, and the organizer comes first whatever its rank below 1.
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*GroupRole::Organizer => 0,.*']],
            // Doctrine asks whether the hint is set, never for its value.
            'TrueValue' => ['ignoreSourceCodeByRegex' => ['.*setHint\\(Query::HINT_REFRESH, true\\).*']],
            // The format sets every field of the instant, so the reset of the others by "!" changes nothing.
            'ConcatOperandRemoval' => ['ignoreSourceCodeByRegex' => ['.*createFromFormat\\(\'!\'\\.self::KEY.*']],
            // The list is sorted by the callers, or only counted, which gives the same rows with or without new keys.
            'UnwrapArrayValues' => ['ignoreSourceCodeByRegex' => ['.*return array_values\\(array_filter\\(\\$this->memberships\\[\\$groupId\\].*']],
        ],
    ],
    'fuzz' => [
        // The form of a group, from the seeds of tests/Fuzz/corpus/group-form.
        'targets' => ['group-form' => 'tests/Fuzz/group-form.php'],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
