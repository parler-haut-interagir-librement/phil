<?php

declare(strict_types=1);

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The directories that use a package the bundle only suggests: Doctrine DBAL, the HttpKernel and Serializer
        // components, and MakerBundle. The bundle class registers each one when its package is installed. PHPStan
        // loads the rules of Infrastructure/PHPStan itself, through extension.neon.
        'integrations' => [
            'Infrastructure/Doctrine',
            'Infrastructure/HttpKernel',
            'Infrastructure/Serializer',
            'Infrastructure/Maker',
            'Infrastructure/PHPStan',
        ],
        // The rules of the integration are the default ones, plus Doctrine DBAL: other packages of the monorepo allow
        // it, so it is a layer of its own rather than a suggested package, and only the Doctrine integration uses it.
        'ruleset' => [
            'PhilDddBundleIntegration' => [
                'PhilDddBundleDomain',
                'PhilDddBundleApplication',
                'PhilDddBundleInfrastructure',
                'DefaultAllowed',
                'Forbidden',
                'AllowedDoctrineDBAL',
            ],
        ],
    ],
    'infection' => [
        'mutators' => [
            // preg_split() only fails on a pattern error, and the pattern is a constant: the fallback is never taken.
            'ArrayItemRemoval' => [
                'ignoreSourceCodeByRegex' => [
                    '.*return false === \\$words \\? \\[\\$name\\] : \\$words;.*',
                ],
            ],
        ],
    ],
    'phpstan' => [
        // The PHPStan rules the bundle ships, which every project that installs it loads the same way.
        'includes' => ['extension.neon'],
        // La dette de phil/dev-tools v2 : ce que ses règles relèvent et qui reste à corriger.
        'ignoreErrors' => [
            // The fixtures of the rule tests, which carry no @phpstan-ignore since the tests would not see an ignored
            // error: the counts fail the analysis if a rule stops reporting one.
            [
                'identifier' => 'philDdd.integrationEventNotFinalReadonly',
                'path' => 'tests/Unit/Infrastructure/PHPStan/Fixture/Mutable.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.integrationEventId',
                'path' => 'tests/Unit/Infrastructure/PHPStan/Fixture/Mutable.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.integrationEventOccurredAt',
                'path' => 'tests/Unit/Infrastructure/PHPStan/Fixture/Mutable.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.sharedContractNotInterface',
                'path' => 'tests/Unit/Infrastructure/PHPStan/Fixture/Mutable.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.sharedContractNotInterface',
                'path' => 'tests/Unit/Infrastructure/PHPStan/Fixture/PriceList.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.integrationEventNotFinalReadonly',
                'path' => 'tests/Unit/Infrastructure/PHPStan/Fixture/ProductAbstracted.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.integrationEventNotFinalReadonly',
                'path' => 'tests/Unit/Infrastructure/PHPStan/Fixture/ProductLeaked.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.integrationEventId',
                'path' => 'tests/Unit/Infrastructure/PHPStan/Fixture/ProductLeaked.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.integrationEventOccurredAt',
                'path' => 'tests/Unit/Infrastructure/PHPStan/Fixture/ProductLeaked.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philDdd.integrationEventProperty',
                'path' => 'tests/Unit/Infrastructure/PHPStan/Fixture/ProductLeaked.php',
                'count' => 5,
            ],
            // Sans gestionnaire d'entités, l'extension Doctrine de PHPStan ne passe pas par le mapper de types par
            // propriété : une colonne d'identifiant sans type lui semble une chaîne.
            [
                'identifier' => 'doctrine.columnType',
                'path' => 'tests/Functional/Doctrine/App/Domain/Model/Ticket.php',
                'count' => 4,
            ],
            // à corriger : API dépréciée de Doctrine à remplacer.
            [
                'identifier' => 'method.deprecated',
                'path' => 'tests/Integration/Infrastructure/Doctrine/IdentifierTypeRoundTripTestCase.php',
                'count' => 1,
            ],
            // à corriger : new static() dans une classe abstraite, constructeur à rendre final ou fabrique à revoir.
            [
                'identifier' => 'new.staticInAbstractClassStaticMethod',
                'path' => 'src/Domain/Identifier/Identifier.php',
                'count' => 2,
            ],
            // à corriger : déplacer les exceptions dans un espace de noms Exception (rupture de l’API publique).
            [
                'identifier' => 'symplify.requireExceptionNamespace',
                'paths' => [
                    'tests/Functional/App/Membership/EmailAlreadyRegistered.php',
                    'tests/Functional/App/Membership/UnknownMember.php',
                    'tests/Unit/Infrastructure/Messenger/Fixture/ExampleDomainError.php',
                ],
            ],
            // à corriger : déplacer les interfaces dans un espace de noms Contract (rupture de l’API publique).
            [
                'identifier' => 'symplify.requiredInterfaceContractNamespace',
                'paths' => [
                    'src/Application/Bus/Command.php',
                    'src/Application/Bus/CommandBus.php',
                    'src/Application/Bus/CommandHandler.php',
                    'src/Application/Bus/Query.php',
                    'src/Application/Bus/QueryBus.php',
                    'src/Application/Bus/QueryHandler.php',
                    'src/Domain/Event/DomainEvent.php',
                ],
            ],
        ],
    ],
    // The package is released from its own repository: its CHANGELOG uses every section.
    'docs' => ['public' => true],
];
