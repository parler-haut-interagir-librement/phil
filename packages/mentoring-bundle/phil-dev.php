<?php

declare(strict_types=1);

use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineMentorshipRepository;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['mentee', 'mentees']],
    'deptrac' => [
        // PHP's own sort direction, which the ORM takes, comes from symfony/polyfill-php86 on PHP 8.5, in the global
        // namespace that the default layers do not cover.
        'allow' => ['^SortDirection$'],
    ],
    'infection' => [
        'mutators' => [
            // Only the number of distinct keys is read: what a key holds is not.
            'TrueValue' => ['ignoreSourceCodeByRegex' => ['.*\\$keys\\[\\$key\\] = true;.*']],
            // A mentor's capacity is at least 1, so a mentor without a live mentorship (0 or -1 live) is never full.
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*liveCounts\\(\\$program, \\[\\$mentor\\]\\)\\[\\$mentor\\] \\?\\? 0.*',
                    // Doctrine's execute() of a DELETE always gives the count: the fallback is only there for the type.
                    '.*return \\\\is_int\\(\\$removed\\) \\? \\$removed : 0;.*',
                ],
            ],
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*return \\\\is_int\\(\\$removed\\) \\? \\$removed : 0;.*',
                    // The last meeting is the first of the list: asking for two gives the same first.
                    '.*return \\$this->ofMentorship\\(\\$mentorship, 1\\)\\[0\\] \\?\\? null;.*',
                ],
            ],
            // SQLite gives COUNT() as an integer already; other drivers give a string, which the cast turns into one.
            'CastInt' => ['ignoreSourceCodeByRegex' => ['.*\\$counts\\[\\$row\\[\'mentor\'\]\\] = \\(int\\) \\$row\\[\'live\'\\];.*']],
            // Doctrine expands an empty list to NULL: the query finds nothing and the result is the same empty array.
            'ReturnRemoval' => ['ignore' => [DoctrineMentorshipRepository::class.'::liveCounts']],
        ],
    ],
];
