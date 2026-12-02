<?php

declare(strict_types=1);

use Phil\Enums\Meta\AbstractMetaProperty;
use Phil\Enums\Meta\Reflection;

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // The PHPStan extensions the library ships, which every project that installs it loads the same way.
        'includes' => ['extension.neon'],
        'ignoreErrors' => [
            // à corriger : type d’argument trop large relevé par bleedingEdge, une fois par enum qui emploie le trait.
            [
                'identifier' => 'argument.type',
                'path' => 'src/Traits/AsMetadatableEnumTrait.php',
                'count' => 17,
            ],
            // à corriger : new static() dans une classe abstraite, constructeur à rendre final ou fabrique à revoir.
            [
                'identifier' => 'new.staticInAbstractClassStaticMethod',
                'path' => 'src/Meta/AbstractMetaProperty.php',
                'count' => 1,
            ],
            // The fixtures of the rule test, which carry no @phpstan-ignore since the test would not see an ignored
            // error: the counts fail the analysis if the rule stops reporting one.
            [
                'identifier' => 'philEnums.foreignTransition',
                'path' => 'tests/Fixture/StrayTransition.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philEnums.foreignTransition',
                'path' => 'tests/Fixture/PHPStan/StrayTransitions.php',
                'count' => 3,
            ],
            // An alias that is no string and a weight that is no integer, which the declaration rule skips.
            [
                'identifier' => 'argument.type',
                'path' => 'tests/Fixture/PHPStan/Declaration/Spelled.php',
                'count' => 1,
            ],
            [
                'identifier' => 'argument.type',
                'path' => 'tests/Fixture/PHPStan/Declaration/Weighed.php',
                'count' => 1,
            ],
            // The mistakes of the declaration rule, one enum for each file, that its test reads.
            [
                'identifier' => 'philEnums.defaultCase',
                'path' => 'tests/Fixture/PHPStan/Declaration/Crowded.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philEnums.negativeWeight',
                'path' => 'tests/Fixture/PHPStan/Declaration/Crowded.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philEnums.requiredMetaUndeclared',
                'path' => 'tests/Fixture/PHPStan/Declaration/Crowded.php',
                'count' => 2,
            ],
            [
                'identifier' => 'philEnums.defaultCase',
                'path' => 'tests/Fixture/PHPStan/Declaration/DoubleDefault.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philEnums.notBitFlags',
                'path' => 'tests/Fixture/PHPStan/Declaration/Flags.php',
                'count' => 3,
            ],
            [
                'identifier' => 'philEnums.ambiguousAlias',
                'path' => 'tests/Fixture/PHPStan/Declaration/Numbered.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philEnums.notBitFlags',
                'path' => 'tests/Fixture/PHPStan/Declaration/PureFlags.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philEnums.ambiguousAlias',
                'path' => 'tests/Fixture/PHPStan/Declaration/Spelled.php',
                'count' => 4,
            ],
            [
                'identifier' => 'philEnums.notBitFlags',
                'path' => 'tests/Fixture/PHPStan/Declaration/TextFlags.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philEnums.requiredMetaUndeclared',
                'path' => 'tests/Fixture/PHPStan/Declaration/Undeclared.php',
                'count' => 1,
            ],
            [
                'identifier' => 'philEnums.negativeWeight',
                'path' => 'tests/Fixture/PHPStan/Declaration/Weighed.php',
                'count' => 2,
            ],
        ],
    ],
    'infection' => [
        'mutators' => [
            // The caches of the metadata properties, of the deprecated cases and of the transitions: the attributes do
            // not count their instances and the reflection instantiates nothing, so reading the enum again at each call
            // changes nothing a test can see. The cache of the values stays checked by a property that counts its
            // instances.
            'AssignCoalesce' => [
                'ignore' => [
                    Reflection::class.'::metaProperties',
                    Reflection::class.'::isDeprecated',
                    Reflection::class.'::transitions',
                ],
            ],
            // `Alias` is a property of type `string`; the filter only tells PHPStan, which reads the values of metadata
            // as `mixed`.
            'UnwrapArrayFilter' => [
                'ignore' => [
                    Reflection::class.'::parse',
                ],
            ],
            // The `customMethodName()` hook, which the child overrides to name its accessor: made private, it stays
            // overridable, since `static::customMethodName()` calls the child's protected override from the parent's
            // scope. The custom name stays checked.
            'ProtectedVisibility' => [
                'ignore' => [
                    AbstractMetaProperty::class.'::customMethodName',
                ],
            ],
        ],
    ],
    'deptrac' => [
        // The PHPStan extensions are loaded by PHPStan alone: they see the rest of the world, PHPStan and its parser,
        // and the rest of the library sees neither. Allowing them names their layers, which tools in the same
        // workspace may have allowed too.
        'allow' => ['^PHPStan\\\\.*', '^PhpParser\\\\.*'],
        'layers' => [
            'PhilEnums' => '^Phil\\\\Enums\\\\(?!PHPStan\\\\).*',
            'PhilEnumsPhpstan' => '^Phil\\\\Enums\\\\PHPStan\\\\.*',
        ],
        'ruleset' => [
            'PhilEnums' => ['DefaultAllowed'],
            'PhilEnumsPhpstan' => ['PhilEnums', 'DefaultAllowed', 'AllowedPHPStan', 'AllowedPhpParser', 'Forbidden'],
        ],
    ],
    // The package is released from its own repository: its CHANGELOG uses every section.
    'docs' => ['public' => true],
];
