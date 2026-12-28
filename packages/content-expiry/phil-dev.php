<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // Doctrine DBAL stays in the store.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
        'layers' => [
            'PhilContentExpiry' => '^Phil\\\\ContentExpiry\\\\(?!(Action\\\\(?!ExpiryActions|MarkExpired)|Audit\\\\|Dbal\\\\|Publishing\\\\|Scheduling\\\\|Trash\\\\)).*',
            'PhilContentExpiryDbal' => '^Phil\\\\ContentExpiry\\\\Dbal\\\\.*',
            // What an application registers with the package it adapts.
            'PhilContentExpiryAdapters' => '^Phil\\\\ContentExpiry\\\\(Action\\\\(?!ExpiryActions|MarkExpired)|Audit\\\\|Publishing\\\\|Scheduling\\\\|Trash\\\\).*',
        ],
        'ruleset' => [
            // It is a rule on the contents of phil/content-bundle, and names them everywhere.
            'PhilContentExpiry' => ['DefaultAllowed', 'PhilContentBundleDomain', 'PhilContentBundleApplication', 'PhilLocaleDimensions'],
            'PhilContentExpiryDbal' => ['PhilContentExpiry', 'DefaultAllowed', 'PhilContentBundleDomain', 'PhilContentBundleApplication', 'AllowedDoctrineDBAL'],
            'PhilContentExpiryAdapters' => [
                'PhilContentExpiry',
                'DefaultAllowed',
                'PhilAuditBundleDomain',
                'PhilAuditBundleApplication',
                'PhilContentBundleDomain',
                'PhilContentBundleApplication',
                'PhilContentBundleInfrastructure',
                'PhilDdd',
                'PhilLocaleDimensions',
                'PhilPublishing',
                'PhilResource',
                'PhilScheduledTransitionsBundleDomain',
                'PhilScheduledTransitionsBundleApplication',
                'PhilTrashBundleDomain',
                'PhilTrashBundleApplication',
            ],
        ],
    ],
    'infection' => [
        'mutators' => [
            // `Connection::update()` is typed `int|string`: every driver tested gives a number.
            'CastInt' => ['ignoreSourceCodeByRegex' => ['return 1 === \\(int\\) \\$this->connection->update\\(.*']],
            // The texts that are never null are the primary key, whose columns Doctrine DBAL makes so by itself.
            'FalseValue' => ['ignoreSourceCodeByRegex' => ['private function textColumn\\(.*']],
            // The type of Doctrine DBAL gives null or an instant, or throws: the last case is there for PHPStan.
            'LogicalOrAllSubExprNegation' => ['ignoreSourceCodeByRegex' => ['return null === \\$instant \\|\\| .*']],
            'Throw_' => ['ignoreSourceCodeByRegex' => ['return null === \\$instant \\|\\| .*']],
        ],
    ],
    'phpstan' => [
        'ignoreErrors' => [
            // Without an entity manager, PHPStan does not know the type phil/ddd-bundle gives to an identifier.
            ['identifier' => 'doctrine.columnType', 'path' => 'tests/Functional/App/Entity/Article.php', 'count' => 2],
            ['identifier' => 'doctrine.columnType', 'path' => 'tests/Functional/App/Entity/Procedure.php', 'count' => 2],
        ],
    ],
    'twig' => ['paths' => ['templates']],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
