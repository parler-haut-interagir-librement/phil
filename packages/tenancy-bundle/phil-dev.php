<?php

declare(strict_types=1);

use Phil\TenancyBundle\Infrastructure\Doctrine\RowLevelSecurity\TenantSession;
use Phil\TenancyBundle\Infrastructure\Doctrine\TenantScopedState;

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => [
        'public' => true,
        'words' => ['DMARC'],
    ],
    'phpstan' => [
        // La dette de phil/dev-tools v2 : ce que ses règles relèvent et qui reste à corriger.
        'ignoreErrors' => [
            // à corriger : API interne de Symfony à remplacer par une API publique.
            [
                'identifier' => 'method.internal',
                'path' => 'tests/Unit/Infrastructure/Console/TenantOptionTest.php',
                'count' => 1,
            ],
            // à corriger : API interne de Doctrine à remplacer par une API publique.
            [
                'identifier' => 'new.internalClass',
                'path' => 'tests/Unit/PhilTenancyBundleTest.php',
                'count' => 1,
            ],
            // à corriger : fixture qui étend une classe concrète.
            [
                'identifier' => 'symplify.forbiddenExtendOfNonAbstractClass',
                'paths' => [
                    'tests/Unit/Infrastructure/Doctrine/Fixture/ScopedSubclass.php',
                    'tests/Unit/Infrastructure/Doctrine/Fixture/UnscopedSubclass.php',
                    'tests/Unit/Infrastructure/Doctrine/Fixture/Switching/Gift.php',
                ],
            ],
            // Symfony envoie les cookies de cette liste en plus du dernier écrit, et ne la nomme nulle part ailleurs : un
            // cookie qui y resterait sans son locataire partirait dans la réponse.
            [
                'identifier' => 'classConstant.internal',
                'paths' => [
                    'src/Infrastructure/Security/TenantRememberMeHandler.php',
                    'tests/Unit/Infrastructure/Security/TenantRememberMeHandlerTest.php',
                ],
            ],
            // CacheFactory de Doctrine déclare ClassMetadata sans son type générique : ni le répéter ni le préciser ne
            // satisfait à la fois la règle des génériques et celle de la contravariance.
            [
                'identifier' => 'method.childParameterType',
                'path' => 'src/Infrastructure/Doctrine/TenantSecondLevelCacheFactory.php',
                'count' => 2,
            ],
            // Un flux est une ressource, que PHP ne sait pas typer nativement : readStream() de Flysystem et l'aide du
            // test qui en ouvre un ne peuvent déclarer leur retour qu'en PHPDoc.
            [
                'identifier' => 'typeCoverage.returnTypeCoverage',
                // La couverture se calcule sur les fichiers analysés : une analyse des seuls fichiers indexés ne la
                // relève pas toujours.
                'reportUnmatched' => false,
                'paths' => [
                    'src/Infrastructure/Storage/TenantScopedFilesystem.php',
                    'tests/Unit/Infrastructure/Storage/TenantScopedFilesystemTest.php',
                ],
            ],
        ],
    ],
    'infection' => [
        'mutators' => [
            // Le WeakMap ne sert que par ses clés, les connexions ouvertes : la valeur rangée en face n'est jamais lue.
            // Les pools déjà rangés et les définitions déjà parcourues ne sont lus que par `isset()`, que la valeur
            // rangée soit vraie ou fausse. De même pour les entités déjà visitées.
            'TrueValue' => [
                'ignore' => [TenantSession::class.'::attach'],
                'ignoreSourceCodeByRegex' => ['.*\\$(scoped|seen|visited)\\[(\\$(id|parent)|\\(string\\) \\$provider|spl_object_id\\(\\$entity\\))\\] = true;'],
            ],
            // Une collection de Doctrine ne contient que des entités : le filtre ne le dit qu'à PHPStan.
            'UnwrapArrayFilter' => [
                'ignore' => [TenantScopedState::class.'::related'],
            ],
            // Sans la mémoire des associations déjà lues, elles sont relues des mêmes métadonnées.
            'Coalesce' => [
                'ignore' => [TenantScopedState::class.'::collectionsOf'],
            ],
            // Les fermetures qui lisent et écrivent les métadonnées d'un élément sont gardées une fois liées : les lier
            // de nouveau à chaque appel donne la même fermeture.
            'AssignCoalesce' => [
                'ignoreSourceCodeByRegex' => ['.*self::\\$(newTags|setNewTags|setTags) \\?\\?= .*'],
            ],
        ],
    ],
];
