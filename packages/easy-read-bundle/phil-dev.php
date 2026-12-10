<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The directories that use a package the bundle only suggests, or Doctrine DBAL: the Doctrine store and its
        // schema, the export and the erasure of the privacy requests, the forms and the Twig runtime.
        'integrations' => ['Infrastructure/Doctrine', 'Infrastructure/Privacy', 'Infrastructure/Form', 'Infrastructure/Twig'],
        // The rules of the integrations are the default ones, plus Doctrine DBAL: other packages of the monorepo allow
        // it, so it is a layer of its own rather than a suggested package.
        'ruleset' => [
            'PhilEasyReadBundleIntegration' => [
                'PhilEasyReadBundleDomain',
                'PhilEasyReadBundleApplication',
                'PhilEasyReadBundleInfrastructure',
                'DefaultAllowed',
                'Forbidden',
                'PhilEasyRead',
                'SuggestedDoctrineORM',
                'AllowedDoctrineDBAL',
            ],
        ],
    ],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        // The French initials of easy read, the French verb the passive voice looks for, and the MySQL type of the text.
        'words' => ['FALC', 'être', 'MEDIUMTEXT'],
    ],
];
