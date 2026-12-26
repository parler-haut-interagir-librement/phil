<?php

declare(strict_types=1);

use Phil\UserListsBundle\Infrastructure\Http\ListFeedController;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The directories that use a package the bundle only suggests: the schema of the ORM, the privacy requests, the
        // membership rule on phil/user-blocks, and Twig and phil/data-table-export for the pages.
        'integrations' => ['Infrastructure/Doctrine', 'Infrastructure/Http', 'Infrastructure/Policy', 'Infrastructure/Privacy', 'Infrastructure/Twig'],
    ],
    'twig' => ['paths' => ['templates']],
    'infection' => [
        'mutators' => [
            // The directory is asked for a list, whose keys nothing reads.
            'UnwrapArrayValues' => ['ignore' => [ListFeedController::class.'::__invoke']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
