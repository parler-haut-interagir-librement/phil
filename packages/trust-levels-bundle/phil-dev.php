<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    // No `Integration` layer: in the monorepo, an integrating bundle that suggests doctrine/orm makes phil/dev-tools
    // generate `SuggestedDoctrineORM` for all of `Doctrine\ORM`, mapping attributes included, and every domain of the
    // monorepo that maps an entity then breaks the rule. The Doctrine stores stay in the infrastructure, with the use
    // of Doctrine DBAL the other bundles of the monorepo make there, until the generated layer leaves out what the
    // default covers.
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        // The French name of the trusted members who hide content.
        'words' => ['masqueurs'],
    ],
];
