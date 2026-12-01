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
                'path' => 'tests/Functional/App/Entity/Book.php',
                'count' => 2,
            ],
            // à corriger : API interne de Doctrine à remplacer par une API publique.
            [
                'identifier' => 'new.internalClass',
                'path' => 'tests/Unit/PhilContentWarningsBundleTest.php',
                'count' => 1,
            ],
        ],
    ],
    // The package is released from its own repository: its CHANGELOG uses every section.
    'docs' => ['public' => true],
];
