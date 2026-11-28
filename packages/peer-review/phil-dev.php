<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'infection' => [
        'mutators' => [
            // A reviewer met twice only recomputes the same status under the same key.
            'UnwrapArrayUnique' => [
                'ignoreSourceCodeByRegex' => ['.*\\$reviewers = array_unique\\(\\[.*'],
            ],
        ],
    ],
];
