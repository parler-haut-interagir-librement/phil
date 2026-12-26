<?php

declare(strict_types=1);

use Phil\ReputationBundle\Application\NoSerialVotes;
use Phil\ReputationBundle\Infrastructure\Lock\SymfonyMemberLocks;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'twig' => ['paths' => ['templates']],
    'deptrac' => [
        // The defaults, plus the layer where phil/qa-bundle keeps the recognitions the bundle decorates.
        'ruleset' => ['PhilReputationBundle' => [
            'PhilReputationBundleDomain',
            'PhilReputationBundleApplication',
            'PhilReputationBundleInfrastructure',
            'DefaultAllowed',
            'Forbidden',
            'PhilReputation',
            'PhilUxKit',
            'PhilModerationBundleDomain',
            'PhilModerationBundleApplication',
            'PhilModerationBundleInfrastructure',
            'PhilModerationBundle',
            'PhilPrivacyBundleDomain',
            'PhilPrivacyBundleApplication',
            'PhilPrivacyBundleInfrastructure',
            'PhilPrivacyBundle',
            'PhilQaBundleDomain',
            'PhilQaBundleApplication',
            'PhilQaBundleInfrastructure',
            'PhilQaBundle',
            'PhilQaBundleIntegration',
            'PhilTrustLevels',
            'PhilTrustLevelsBundleDomain',
            'PhilTrustLevelsBundleApplication',
            'PhilTrustLevelsBundleInfrastructure',
            'PhilTrustLevelsBundle',
            'AllowedDoctrineDBAL',
            'AllowedDoctrineORM',
        ]],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'infection' => [
        'mutators' => [
            // The memory keeps no list of serial votes: the answer is empty whatever the limit.
            'DecrementInteger' => ['ignore' => [NoSerialVotes::class.'::latest']],
            // The lock is always released by hand: releasing it once more when the object dies changes nothing.
            'FalseValue' => ['ignore' => [SymfonyMemberLocks::class.'::synchronized']],
            'IncrementInteger' => ['ignore' => [NoSerialVotes::class.'::latest']],
        ],
    ],
];
