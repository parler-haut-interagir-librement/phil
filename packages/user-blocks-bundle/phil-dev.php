<?php

declare(strict_types=1);

use Phil\UserBlocksBundle\Infrastructure\Doctrine\DbalInstanceBlocksStore;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\DbalUserBlocksStore;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The directories that use a package the bundle only suggests, or Doctrine DBAL: the Doctrine store and its
        // schema, the export and the erasure of the privacy requests, and Twig for the settings page and its functions.
        'integrations' => ['Infrastructure/Doctrine', 'Infrastructure/Privacy', 'Infrastructure/Http', 'Infrastructure/Twig'],
        // The rules of the integrations are the default ones, plus Doctrine DBAL: other packages of the monorepo allow
        // it, so it is a layer of its own rather than a suggested package.
        'ruleset' => [
            'PhilUserBlocksBundleIntegration' => [
                'PhilUserBlocksBundleDomain',
                'PhilUserBlocksBundleApplication',
                'PhilUserBlocksBundleInfrastructure',
                'DefaultAllowed',
                'Forbidden',
                'PhilUserBlocks',
                'SuggestedDoctrineORM',
                'SuggestedTwig',
                'AllowedDoctrineDBAL',
            ],
        ],
    ],
    'infection' => [
        'mutators' => [
            // Doctrine DBAL counts the rows a DELETE removed as a numeric string only past PHP_INT_MAX, and PHP adds two
            // numeric strings into an integer: the casts of the purge change no result.
            'CastInt' => ['ignore' => [DbalUserBlocksStore::class.'::purgeExpired']],
            // SQLite and InnoDB both read a table in the order of its integer primary key, so no test sees the ORDER BY
            // go; SQL alone does not promise that order, hence the clause.
            'ConcatOperandRemoval' => ['ignore' => [DbalInstanceBlocksStore::class.'::all']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
