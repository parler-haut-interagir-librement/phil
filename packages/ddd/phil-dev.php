<?php

declare(strict_types=1);

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // The PHPStan rules the library ships, which every project that installs it loads the same way.
        'includes' => ['extension.neon'],
        'ignoreErrors' => [
            // The fixtures of the rule tests, which carry no @phpstan-ignore since the tests would not see an ignored
            // error: the counts fail the analysis if a rule stops reporting one.
            [
                'identifier' => 'philDdd.integrationEventNotFinalReadonly',
                'path' => 'tests/Unit/PHPStan/Fixture/Mutable.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.integrationEventId',
                'path' => 'tests/Unit/PHPStan/Fixture/Mutable.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.integrationEventOccurredAt',
                'path' => 'tests/Unit/PHPStan/Fixture/Mutable.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.sharedContractNotInterface',
                'path' => 'tests/Unit/PHPStan/Fixture/Mutable.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.sharedContractNotInterface',
                'path' => 'tests/Unit/PHPStan/Fixture/PriceList.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.integrationEventNotFinalReadonly',
                'path' => 'tests/Unit/PHPStan/Fixture/ProductAbstracted.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.integrationEventNotFinalReadonly',
                'path' => 'tests/Unit/PHPStan/Fixture/ProductLeaked.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.integrationEventId',
                'path' => 'tests/Unit/PHPStan/Fixture/ProductLeaked.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.integrationEventOccurredAt',
                'path' => 'tests/Unit/PHPStan/Fixture/ProductLeaked.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.integrationEventProperty',
                'path' => 'tests/Unit/PHPStan/Fixture/ProductLeaked.php',
                'count' => 5,
            ],
            // à corriger : new static() dans une classe abstraite, constructeur à rendre final ou fabrique à revoir.
            [
                'identifier' => 'new.staticInAbstractClassStaticMethod',
                'path' => 'src/Identifier/Identifier.php',
                'count' => 2,
            ],
        ],
    ],
    'deptrac' => [
        // The PHPStan rules are loaded by PHPStan alone: they see PHPStan and its parser, and the rest of the library
        // sees neither.
        'allow' => ['^PHPStan\\\\.*', '^PhpParser\\\\.*'],
        'layers' => [
            'PhilDdd' => '^Phil\\\\Ddd\\\\(?!PHPStan\\\\).*',
            'PhilDddPhpstan' => '^Phil\\\\Ddd\\\\PHPStan\\\\.*',
        ],
        'ruleset' => [
            'PhilDdd' => ['DefaultAllowed'],
            'PhilDddPhpstan' => ['PhilDdd', 'DefaultAllowed', 'AllowedPHPStan', 'AllowedPhpParser', 'Forbidden'],
        ],
    ],
    // The package is released from its own repository: its CHANGELOG uses every section.
    'docs' => ['public' => true],
];
