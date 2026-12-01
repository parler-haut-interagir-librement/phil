<?php

declare(strict_types=1);

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // La dette de phil/dev-tools v2 : ce que ses règles relèvent et qui reste à corriger.
        'ignoreErrors' => [
            // Sans gestionnaire d'entités, l'extension Doctrine de PHPStan ne passe pas par le mapper de types par
            // propriété : une colonne sans type lui semble une chaîne.
            [
                'identifier' => 'doctrine.columnType',
                'path' => 'tests/Functional/App/Entity/Event.php',
                'count' => 2,
            ],
            // à corriger : API interne de Doctrine à remplacer par une API publique.
            [
                'identifier' => 'new.internalClass',
                'path' => 'tests/Unit/PhilRecurrenceBundleTest.php',
                'count' => 1,
            ],
            // à corriger : ?? null superflu selon la forme déclarée, à vérifier à l’exécution.
            [
                'identifier' => 'nullCoalesce.unnecessary',
                'path' => 'src/Infrastructure/Form/RecurrenceRuleTransformer.php',
                'count' => 1,
            ],
        ],
    ],
    'infection' => [
        'mutators' => [
            // The ICU formatters of the rules: creating them again gives the same result, only the cost changes.
            'AssignCoalesce' => [
                'ignoreSourceCodeByRegex' => [
                    '\\$formatter = \\$this->formatters\\[\\$locale\\]\\[\\$pattern\\].* \\?\\?= new IntlDateFormatter\\(.*',
                ],
            ],
        ],
    ],
    // The package is released from its own repository: its CHANGELOG uses every section.
    'docs' => ['public' => true],
];
