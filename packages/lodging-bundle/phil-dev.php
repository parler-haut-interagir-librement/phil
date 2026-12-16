<?php

declare(strict_types=1);

use Phil\LodgingBundle\Infrastructure\Doctrine\DbalLodgingStore;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The directories that use a package the bundle only suggests, or Doctrine DBAL: the Doctrine store and its
        // schema, and the export and the erasure of the privacy requests.
        'integrations' => ['Infrastructure/Doctrine', 'Infrastructure/Privacy'],
        // The rules of the integrations are the default ones, plus Doctrine DBAL: other packages of the monorepo allow
        // it, so it is a layer of its own rather than a suggested package.
        'ruleset' => [
            'PhilLodgingBundleIntegration' => [
                'PhilLodgingBundleDomain',
                'PhilLodgingBundleApplication',
                'PhilLodgingBundleInfrastructure',
                'DefaultAllowed',
                'Forbidden',
                'SuggestedDoctrineORM',
                'AllowedDoctrineDBAL',
            ],
        ],
    ],
    'infection' => [
        'mutators' => [
            // A row the UPDATE found would only see its INSERT refused, in a save point, then caught: no result changes.
            'ReturnRemoval' => ['ignore' => [DbalLodgingStore::class.'::upsert']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
