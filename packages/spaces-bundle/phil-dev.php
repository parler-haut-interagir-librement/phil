<?php

declare(strict_types=1);

use Phil\SpacesBundle\Infrastructure\Doctrine\DoctrineSpaceStore;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'twig' => ['paths' => ['templates']],
    'infection' => [
        'mutators' => [
            // Doctrine refreshes as soon as the hint is set, whatever its value.
            'TrueValue' => ['ignore' => [DoctrineSpaceStore::class.'::find']],
        ],
    ],
    'docs' => ['translations' => 'blocking'],
];
