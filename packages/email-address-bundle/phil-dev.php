<?php

declare(strict_types=1);

use Phil\EmailAddressBundle\Infrastructure\Cache\CacheBounceHistoryRepository;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'infection' => [
        'mutators' => [
            // A Symfony lock releases itself when it goes out of scope, at the return of the operation or on an
            // exception: the explicit release only says when.
            'MethodCallRemoval' => [
                'ignoreSourceCodeByRegex' => ['\\$lock\\?->release\\(\\);'],
            ],
            'UnwrapFinally' => [
                'ignore' => [CacheBounceHistoryRepository::class.'::locked'],
            ],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking', 'words' => ['Maildir']],
];
