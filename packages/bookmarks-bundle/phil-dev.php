<?php

declare(strict_types=1);

use Phil\BookmarksBundle\Infrastructure\Doctrine\DoctrineBookmarkRepository;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'infection' => [
        'mutators' => [
            // A DQL update or delete always answers an integer: the value given otherwise is never read.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*return \\\\is_int\\(\\$(changed|removed)\\) \\? \\$(changed|removed) : 0;.*']],
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*return \\\\is_int\\(\\$(changed|removed)\\) \\? \\$(changed|removed) : 0;.*']],
            // The identity map of the entity manager of the bundle holds its two entities only, each with a member: the
            // condition negated keeps the same objects.
            'LogicalOrAllSubExprNegation' => ['ignore' => [DoctrineBookmarkRepository::class.'::forget']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
