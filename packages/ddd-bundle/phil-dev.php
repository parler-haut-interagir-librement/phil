<?php

declare(strict_types=1);

use Rector\DeadCode\Rector\ClassMethod\RemoveEmptyClassMethodRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPublicMethodParameterRector;

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The directories that use a package the bundle only suggests: Doctrine DBAL, the HttpKernel and Serializer
        // components, and MakerBundle. The bundle class registers each one when its package is installed.
        'integrations' => [
            'Infrastructure/Doctrine',
            'Infrastructure/HttpKernel',
            'Infrastructure/Serializer',
            'Infrastructure/Maker',
        ],
        // The rules of the integration are the default ones, with phil/ddd, plus Doctrine DBAL: other packages of the
        // monorepo allow it, so it is a layer of its own rather than a suggested package, and only the Doctrine
        // integration uses it.
        'ruleset' => [
            'PhilDddBundleIntegration' => [
                'PhilDdd',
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
            // Casts for the analyser only: the paths come from a folder that was just listed, and an array turns the
            // name of an entity manager that is a number into an integer again.
            'CastString' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\(string\\) file_get_contents\\(\\$path\\).*',
                    '.*\\(string\\) realpath\\(\\$directory\\).*',
                    '.*\\$managers\\[\\(string\\) \\$name\\].*',
                ],
            ],
            // The separator of Windows: these paths hold none elsewhere.
            'UnwrapStrReplace' => [
                'ignoreSourceCodeByRegex' => [
                    '.*str_replace\\(.*, \\$directory\\).*',
                    '.*yield \\$path => str_replace\\(.*',
                ],
            ],
        ],
    ],
    'rector' => [
        'skip' => [
            // Handlers that Messenger calls with their message, which an attribute registers: Rector sees no interface,
            // and would remove the message argument a handler of the tests leaves unused, or the empty method itself.
            RemoveUnusedPublicMethodParameterRector::class => [
                'tests/Functional/App/Membership/CountMembersHandler.php',
                'tests/Functional/App/Membership/ShoutingHandler.php',
                'tests/Unit/Infrastructure/Messenger/Fixture/*',
            ],
            RemoveEmptyClassMethodRector::class => [
                'tests/Unit/Infrastructure/Messenger/Fixture/*',
            ],
        ],
    ],
    'phpstan' => [
        // La dette de phil/dev-tools v2 : ce que ses règles relèvent et qui reste à corriger.
        'ignoreErrors' => [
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
            // à corriger : déplacer les exceptions dans un espace de noms Exception (rupture de l’API publique).
            [
                'identifier' => 'symplify.requireExceptionNamespace',
                'paths' => [
                    'tests/Functional/App/Membership/EmailAlreadyRegistered.php',
                    'tests/Functional/App/Membership/UnknownMember.php',
                    'tests/Unit/Infrastructure/Messenger/Fixture/ExampleDomainError.php',
                ],
            ],
        ],
    ],
    // The package is released from its own repository: its CHANGELOG uses every section.
    'docs' => ['public' => true],
];
