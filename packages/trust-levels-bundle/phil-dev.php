<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The directories that use a package the bundle only suggests, or Doctrine DBAL: the Doctrine stores, the
        // trusted hiders of the moderation, the compiler pass that points the moderation at them, the export and the
        // erasure of the privacy requests, and the notices of a change.
        'integrations' => ['Infrastructure/Doctrine', 'Infrastructure/Moderation', 'Infrastructure/DependencyInjection', 'Infrastructure/Privacy', 'Infrastructure/Notifications'],
        // The rules of the integrations are the default ones, plus Doctrine DBAL: other packages of the monorepo allow
        // it, so it is a layer of its own rather than a suggested package.
        'ruleset' => [
            'PhilTrustLevelsBundleIntegration' => [
                'PhilTrustLevelsBundleDomain',
                'PhilTrustLevelsBundleApplication',
                'PhilTrustLevelsBundleInfrastructure',
                'DefaultAllowed',
                'Forbidden',
                'PhilTrustLevels',
                'PhilModerationBundleDomain',
                'PhilModerationBundleApplication',
                'PhilModerationBundleInfrastructure',
                'PhilModerationBundle',
                'SuggestedDoctrineORM',
                'AllowedDoctrineDBAL',
            ],
        ],
    ],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        // The French name of the trusted members who hide content.
        'words' => ['masqueurs'],
    ],
];
